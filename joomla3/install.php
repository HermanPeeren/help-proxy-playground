<?php

/**
 * Installs Joomla 3 on SQLite for the browser playground.
 *
 * Usage: php install.php <unpacked Joomla 3 package> <joomla-playground folder> <help address>
 */

[, $site, $playground, $help] = $argv;
$site       = str_replace('\\', '/', realpath($site));
$playground = realpath($playground);

function copyTree(string $from, string $to): void
{
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS)) as $file) {
        $target = $to . '/' . substr($file->getPathname(), strlen($from) + 1);
        is_dir(dirname($target)) || mkdir(dirname($target), 0755, true);
        copy($file->getPathname(), $target);
    }
}

function removeTree(string $folder): void
{
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }

    rmdir($folder);
}

copyTree("$playground/src", "$site/libraries/playground/src");
copyTree("$playground/overlay/libraries/playground", "$site/libraries/playground");
copyTree("$playground/vendor/wordpress/mysql-on-sqlite/packages/mysql-on-sqlite/src", "$site/libraries/playground/mysql-on-sqlite");
copy(__DIR__ . '/mysqlonsqlite.php', "$site/libraries/joomla/database/driver/mysqlonsqlite.php");
@mkdir("$site/data");
file_put_contents("$site/data/.htaccess", "Require all denied\n");
@unlink("$site/data/joomla.sqlite");

// Joomla 3 is older than PHP 8: no notices about that in the pages (both index.php files start with these files)
$defines = "<?php\nerror_reporting(E_ERROR | E_PARSE);\nini_set('display_errors', '0');\n";
file_put_contents("$site/defines.php", $defines);
file_put_contents("$site/administrator/defines.php", $defines);

// configuration.php from the values of the installation template
$values = [
    'sitename' => 'Joomla 3 Playground', 'dbtype' => 'mysqlonsqlite', 'host' => 'localhost', 'user' => 'sqlite', 'password' => '',
    'db' => 'data/joomla.sqlite', 'dbprefix' => 'jos_', 'live_site' => 'http://playground.invalid', 'secret' => bin2hex(random_bytes(8)),
    'helpurl' => $help, 'tmp_path' => "$site/tmp", 'log_path' => "$site/administrator/logs", 'lifetime' => 240, 'error_reporting' => 'none',
    'gzip' => false, 'caching' => 0, 'mailonline' => false, 'mailer' => 'mail', 'sendmail' => '/usr/sbin/sendmail', 'mailfrom' => 'admin@example.invalid',
    'fromname' => 'Joomla 3 Playground', 'session_handler' => 'database', 'offset' => 'UTC', 'list_limit' => 20, 'editor' => 'tinymce',
    'offline' => 0, 'offline_message' => '', 'display_offline_message' => 1, 'offline_image' => '', 'captcha' => 0, 'access' => 1, 'debug' => 0,
    'debug_lang' => 0, 'debug_lang_const' => 1, 'ftp_enable' => 0, 'ftp_host' => '', 'ftp_port' => '', 'ftp_user' => '', 'ftp_pass' => '', 'ftp_root' => '',
    'cache_handler' => 'file', 'cachetime' => 15, 'cache_platformprefix' => 0, 'MetaDesc' => '', 'MetaKeys' => '', 'MetaTitle' => 1, 'MetaAuthor' => 1,
    'MetaVersion' => 0, 'robots' => '', 'sef' => 0, 'sef_rewrite' => 0, 'sef_suffix' => 0, 'unicodeslugs' => 0, 'feed_limit' => 10, 'feed_email' => 'none',
    'force_ssl' => 0, 'shared_session' => 0, 'cookie_domain' => '', 'cookie_path' => '', 'asset_id' => 1, 'smtpauth' => 0, 'smtpuser' => '',
    'smtppass' => '', 'smtphost' => 'localhost', 'smtpsecure' => 'none', 'smtpport' => 25, 'massmailoff' => 1, 'replyto' => '', 'replytoname' => '',
    'proxy_enable' => 0, 'sitename_pagetitles' => 0,
];
$configuration = "<?php\nclass JConfig {\n";

foreach ($values as $key => $value) {
    $configuration .= "\tpublic \$$key = " . var_export($value, true) . ";\n";
}

file_put_contents("$site/configuration.php", $configuration . "}\n");

// Joomla 3, as its command line scripts start it
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED & ~E_WARNING & ~E_NOTICE);
define('_JEXEC', 1);
define('JPATH_BASE', $site);
require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_LIBRARIES . '/import.legacy.php';
require_once JPATH_LIBRARIES . '/cms.php';
require_once "$site/configuration.php";
$db = JFactory::getDbo();

$sql = file_get_contents("$site/installation/sql/mysql/joomla.sql");
$sql = preg_replace('/\bvarbinary\((\d+)\)/i', 'varchar($1)', $sql);

foreach (JDatabaseDriver::splitSql($sql) as $query) {
    if (trim($query) !== '') {
        $db->setQuery($query)->execute();
    }
}

// The Super User; the playground sets a new password at every start
$now  = gmdate('Y-m-d H:i:s');
$user = (object) [
    'id' => 100, 'name' => 'Super User', 'username' => 'admin', 'email' => 'admin@example.invalid', 'password' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
    'block' => 0, 'sendEmail' => 0, 'registerDate' => $now, 'lastvisitDate' => '0000-00-00 00:00:00', 'activation' => '0', 'params' => '',
    'lastResetTime' => '0000-00-00 00:00:00', 'resetCount' => 0, 'otpKey' => '', 'otep' => '', 'requireReset' => 0,
];
$db->insertObject('#__users', $user);
$map = (object) ['user_id' => 100, 'group_id' => 8];
$db->insertObject('#__user_usergroup_map', $map);

// Nothing that needs a network, and no question about statistics
$db->setQuery("UPDATE #__extensions SET enabled = 0 WHERE type = 'plugin' AND ((folder = 'system' AND element IN ('stats', 'updatenotification'))"
    . " OR (folder = 'quickicon' AND element IN ('joomlaupdate', 'extensionupdate', 'eos310', 'phpversioncheck')))")->execute();
$db->setQuery("DELETE FROM #__postinstall_messages")->execute();

// The names of the extensions come from their manifests, as in Joomla's own installer
$db->setQuery("SELECT version_id FROM #__schemas WHERE extension_id = 700");

if (!$db->loadResult()) {
    $updates = array_map(fn ($file) => basename($file, '.sql'), glob("$site/administrator/components/com_admin/sql/updates/mysql/*.sql"));
    usort($updates, 'version_compare');
    $schema = (object) ['extension_id' => 700, 'version_id' => end($updates)];
    $db->insertObject('#__schemas', $schema);
}

$db->setQuery('SELECT COUNT(*) FROM #__extensions');
echo 'Extensions: ', $db->loadResult(), PHP_EOL;
$sqlite = $db->getConnection()->get_sqlite_pdo();
$sqlite->exec('PRAGMA wal_checkpoint(TRUNCATE)');
$sqlite->exec('PRAGMA journal_mode = DELETE');
$sqlite->exec('VACUUM');
unset($sqlite);
$db->disconnect();
removeTree("$site/installation");
file_put_contents("$site/configuration.php", str_replace($site, '/playground', file_get_contents("$site/configuration.php")));
echo 'Joomla ', JVERSION, ' is installed in ', $site, PHP_EOL;
