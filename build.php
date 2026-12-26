<?php

/**
 * Builds the playground with a Joomla 3 and a Joomla 6 site whose Help buttons use another help proxy.
 *
 * Usage: php build.php <joomla-playground folder> <Joomla 3 Full Package zip>
 *
 * The joomla-playground folder (https://github.com/joomla-projects/joomla-playground) must have its packages
 * installed (composer, npm) and its bundle of Joomla 6 built (npm run bundle).
 * Output: dist/, to be served as a static site.
 *
 * @license    GNU General Public License version 2 or later
 */

const HELP    = 'https://help-staging.hermanpeeren.nl/proxy?keyref=Help{major}{minor}:{keyref}&lang={langcode}';
const JOOMLA6 = '6.2.2';
const JOOMLA3 = '3.10.12';

[, $playground, $package] = $argv;
$playground = str_replace('\\', '/', realpath($playground));
$package    = realpath($package);
$work       = str_replace('\\', '/', __DIR__) . '/build';
$bundles    = "$work/web/public/joomla";

removeTree($work);
copyTree("$playground/web", "$work/web", ['dist', 'public/joomla']);
mkdir($bundles, 0755, true);

// Joomla 6: the existing bundle, without its language packs and with the other help address
copyTree("$playground/web/public/joomla/" . JOOMLA6, "$bundles/" . JOOMLA6, ['languages']);
$zip = new ZipArchive();
$zip->open("$bundles/" . JOOMLA6 . '/site.zip') === true || exit("No Joomla 6 bundle\n");
$configuration = preg_replace_callback(
    '/public \$helpurl = [^;]*;/',
    fn () => 'public $helpurl = ' . var_export(HELP, true) . ';',
    $zip->getFromName('configuration.php'),
    -1,
    $count
);
$count === 1 || exit("No helpurl in configuration.php\n");
$zip->addFromString('configuration.php', $configuration);
$zip->close();
$manifest = json_decode(file_get_contents("$bundles/" . JOOMLA6 . '/manifest.json'), true);
unset($manifest['languages']);
$manifest['siteZip'] = filesize("$bundles/" . JOOMLA6 . '/site.zip');
$manifests           = [$manifest];
writeManifest($manifest);

// Joomla 3
$site = "$work/joomla3";
$zip  = new ZipArchive();
$zip->open($package) === true && $zip->extractTo($site) || exit("Cannot unpack Joomla 3\n");
$zip->close();
passthru(implode(' ', array_map('escapeshellarg', [PHP_BINARY, '-d', 'xdebug.mode=off', __DIR__ . '/joomla3/install.php', $site, $playground]))
    . ' ' . quoted(HELP), $code);
$code === 0 || exit(1);

$out = "$bundles/" . JOOMLA3;
mkdir("$out/media", 0755, true);
$zip = new ZipArchive();
$zip->open("$out/site.zip", ZipArchive::CREATE | ZipArchive::OVERWRITE);
$mediaFiles = $mediaBytes = 0;

foreach (files($site) as $file) {
    $relative = substr($file, strlen($site) + 1);

    if (preg_match('#^(tmp|cache|administrator/(cache|logs))/(?!index\.html$)#', $relative)) {
        continue;
    }

    if (str_starts_with($relative, 'media/') && !preg_match('/\.(json|php|xml)$/', $relative)) {
        is_dir(dirname("$out/$relative")) || mkdir(dirname("$out/$relative"), 0755, true);
        copy($file, "$out/$relative");
        $zip->addFromString($relative, '');
        $mediaFiles++;
        $mediaBytes += filesize($file);

        continue;
    }

    $zip->addFile($file, $relative);
    $zip->setCompressionName($relative, ZipArchive::CM_DEFLATE, 9);
}

$zip->close();
file_put_contents("$out/package-index.json", '{}');
$manifests[] = $manifest = [
    'joomla' => JOOMLA3, 'driver' => 'mysqlonsqlite', 'built' => gmdate('c'), 'siteZip' => filesize("$out/site.zip"),
    'mediaFiles' => $mediaFiles, 'mediaBytes' => $mediaBytes, 'packageIndex' => 'package-index.json',
];
writeManifest($manifest);
file_put_contents("$bundles/versions.json", json_encode(['default' => JOOMLA6, 'versions' => $manifests], JSON_PRETTY_PRINT));
copy("$playground/web/public/joomla/joomla-core-loader.js", "$bundles/joomla-core-loader.js");
copy("$playground/web/public/joomla/joomla-favicon.svg", "$bundles/joomla-favicon.svg");

// The page
copy("$playground/package.json", "$work/package.json");
chdir($work);
passthru('node ' . quoted("$playground/node_modules/vite/bin/vite.js") . ' build --config web/vite.config.js', $code);
$code === 0 || exit(1);
removeTree(__DIR__ . '/dist');
rename("$work/web/dist", __DIR__ . '/dist');
touch(__DIR__ . '/dist/.nojekyll');
copy(__DIR__ . '/start.html', __DIR__ . '/dist/start.html');
// The demos and the overview of the official playground do not belong here
removeTree(__DIR__ . '/dist/blueprints');
file_put_contents(__DIR__ . '/dist/overview/index.html', '<!doctype html><title>Joomla Help pages</title><meta http-equiv="refresh" content="0;url=../start.html">');
echo "dist/ is ready\n";

function quoted(string $argument): string
{
    // escapeshellarg() of Windows replaces % and !, which are not in the values here
    return '"' . $argument . '"';
}

function writeManifest(array $manifest): void
{
    global $bundles;
    file_put_contents("$bundles/{$manifest['joomla']}/manifest.json", json_encode($manifest, JSON_PRETTY_PRINT) . "\n");
}

/** @return list<string> */
function files(string $folder): array
{
    $list = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        $list[] = str_replace('\\', '/', $file->getPathname());
    }

    sort($list);

    return $list;
}

function copyTree(string $from, string $to, array $without = []): void
{
    foreach (files($from) as $file) {
        $relative = substr($file, strlen($from) + 1);

        foreach ($without as $folder) {
            if (str_starts_with($relative, "$folder/")) {
                continue 2;
            }
        }

        is_dir(dirname("$to/$relative")) || mkdir(dirname("$to/$relative"), 0755, true);
        copy($file, "$to/$relative");
    }
}

function removeTree(string $folder): void
{
    if (!is_dir($folder)) {
        return;
    }

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }

    rmdir($folder);
}
