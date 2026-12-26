<?php

/**
 * Joomla 3 on SQLite, for the browser playground: Joomla 3's PDO MySQL driver on top of WP_MySQL_On_SQLite.
 *
 * @license    GNU General Public License version 2 or later
 */

defined('JPATH_PLATFORM') or die;

require_once JPATH_ROOT . '/libraries/playground/autoload.php';

class JDatabaseDriverMysqlonsqlite extends JDatabaseDriverPdomysql
{
    private $playgroundSql = '';

    public static function isSupported()
    {
        return in_array('sqlite', PDO::getAvailableDrivers(), true);
    }

    public function connect()
    {
        if ($this->connection) {
            return;
        }

        $file             = JPATH_ROOT . '/' . $this->options['database'];
        $this->connection = new WP_MySQL_On_SQLite(
            'mysql-on-sqlite:path=' . str_replace(';', ';;', $file) . ';dbname=joomla',
            null,
            null,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );

        $functions = JoomlaPlayground\Database\SqliteFunctions::class;
        $sqlite    = $this->connection->get_sqlite_pdo();
        $sqlite->sqliteCreateFunction('CONCAT_WS', [$functions, 'concatWs'], -1);
        $sqlite->sqliteCreateFunction('SOUNDEX', [$functions, 'soundex'], 1);
        $sqlite->sqliteCreateFunction('FIND_IN_SET', [$functions, 'findInSet'], 2);

        $this->utf8mb4 = true;
        $this->connection->query("SET @@SESSION.sql_mode = ''");
    }

    public function disconnect()
    {
        $this->freeResult();
        $this->connection = null;
    }

    public function connected()
    {
        return $this->connection !== null;
    }

    /**
     * The emulator has no prepare(): the query runs in execute(), with its bound values filled in.
     */
    public function setQuery($query, $offset = null, $limit = null, $driverOptions = [])
    {
        $this->connect();
        $this->freeResult();

        if (is_string($query)) {
            $query = $this->getQuery(true)->setQuery($query);
        }

        $sql = (string) $query;

        if ($query instanceof JDatabaseQueryLimitable && $offset !== null && $limit !== null) {
            $sql = $query->processLimit($sql, $limit, $offset);
        }

        // After building the SQL: this stores the limit in the query, which would then add it again
        JDatabaseDriver::setQuery($query, (int) $offset, (int) $limit);
        $this->playgroundSql = $this->replacePrefix($sql);

        return $this;
    }

    public function execute()
    {
        $this->connect();
        $sql   = $this->playgroundSql;
        $bound = $this->sql instanceof JDatabaseQueryPreparable ? $this->sql->getBounded() : [];

        if ($bound) {
            krsort($bound);

            foreach ($bound as $key => $item) {
                $value = is_int($item->value) ? (string) $item->value : $this->connection->quote((string) $item->value);
                $sql   = str_replace($key, $value, $sql);
            }
        }

        $this->count++;

        // Table locks mean nothing with one visitor
        if (preg_match('/^\s*(UN)?LOCK\s+TABLES/i', $sql)) {
            return true;
        }

        try {
            $this->prepared = $this->connection->query($sql);
            $this->executed = true;
        } catch (PDOException $e) {
            $this->errorNum = (int) $e->getCode();
            $this->errorMsg = $e->getMessage();

            throw new JDatabaseExceptionExecuting($sql, $this->errorMsg, $this->errorNum, $e);
        }

        return $this->prepared;
    }

    /**
     * The binary columns are text columns here (see install.php), so the values must be text too.
     */
    public function quoteBinary($data)
    {
        return $this->quote($data);
    }

    public function getNumRows($cursor = null)
    {
        $rows = $this->connection->query($this->playgroundSql)->fetchAll();

        return count($rows);
    }

    public function getCollation()
    {
        return 'utf8mb4_unicode_ci';
    }

    public function getConnectionCollation()
    {
        return 'utf8mb4_unicode_ci';
    }

    public function getVersion()
    {
        return '8.0.0';
    }
}
