<?php
/**
 * DeepSID / HVSC Update / Import SID header metadata
 *
 * Recursively scans HVSC and imports SID header metadata into files_import.
 * Uses the shared PHP parser instead of SIDInfo.exe.
 *
 * @used-by     LOCALHOST only
 */

if (PHP_SAPI !== 'cli' && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true))
    die('Localhost only.');

require_once dirname(__DIR__).'/lib/class.account.php';
require_once dirname(__DIR__).'/lib/functions.sid_header.php';

set_time_limit(0);
ignore_user_abort(true);

// Maximum number of SID files to process; 0 = all
const TEST_LIMIT = 0;
const HVSC_ROOT =
    'C:/Wamp/www/chordian/deepsid/music/_High Voltage SID Collection';
const COMMIT_INTERVAL = 1000;
const CLEAR_IMPORT_TABLE = true;

function output(string $text): void {
    if (PHP_SAPI === 'cli') {
        echo $text.PHP_EOL;
    } else {
        echo htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'<br>';
    }
}

function getCollectionPath(string $filename): string {
    $filename = str_replace('\\', '/', $filename);
    $root = rtrim(str_replace('\\', '/', HVSC_ROOT), '/');
    return '_High Voltage SID Collection'.substr($filename, strlen($root));
}

if (!is_dir(HVSC_ROOT))
    die('HVSC folder not found: '.HVSC_ROOT);

$started = microtime(true);
output('Scanning HVSC...');
$files = [];
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator(HVSC_ROOT, FilesystemIterator::SKIP_DOTS)
);
foreach ($iterator as $file) {
    if ($file->isFile() && strtolower($file->getExtension()) === 'sid')
        $files[] = $file->getPathname();
}
sort($files, SORT_NATURAL | SORT_FLAG_CASE);
if (TEST_LIMIT > 0)
    $files = array_slice($files, 0, TEST_LIMIT);
$total = count($files);
output('Found '.number_format($total).' SID files to process.');
if (!$total)
    die('No SID files found. Import table left unchanged.');

// Database column => key returned by parseSIDHeader().
// Song lengths are still handled by the separate HVSC lengths import.
$map = [
    'type'               => 'type',
    'version'            => 'version',
    'player_type'        => 'playertype',
    'player_compat'      => 'playercompat',
    'clock_speed'        => 'clockspeed',
    'sid_model'          => 'sidmodel',
    'data_offset'        => 'dataoffset',
    'data_size'          => 'datasize',
    'load_addr'          => 'loadaddr',
    'init_addr'          => 'initaddr',
    'play_addr'          => 'playaddr',
    'subtunes'           => 'subtunes',
    'start_subtune'      => 'startsubtune',
    'name'               => 'name',
    'author'             => 'author',
    'released'           => 'released',
    'hash'               => 'hash',
    'flags'              => 'flags',
    'sid_count'          => 'sidcount',
    'sid_address_config' => 'sidaddressconfig',
    'sid_address_start'  => 'sidaddressstart',
    'panning_layout'     => 'panninglayout',
    'panning_mode'       => 'panningmode',
    'fmopl'              => 'fmopl'
];
$columns = array_merge(['collection_path'], array_keys($map));
$sql = 'INSERT INTO files_import (`'.implode('`, `', $columns).'`) VALUES ('.
    implode(', ', array_fill(0, count($columns), '?')).')';

$db = $account->getDB();
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$completed = $inserted = $errors = 0;
$versions = [];
$failed = [];
$aborted = false;
$pending = 0;

try {
    // Check the expected columns before clearing the staging table.
    $db->query('SELECT `'.implode('`, `', $columns).'` FROM files_import LIMIT 0');
    $insert = $db->prepare($sql);
    if (CLEAR_IMPORT_TABLE) {
        $db->exec('TRUNCATE TABLE files_import');
        output('Cleared files_import.');
    }
    output('');
    output('Parsing SID headers using PHP...');
    output('');
    $db->beginTransaction();
    foreach ($files as $filename) {
        $path = getCollectionPath($filename);
        $completed++;
        try {
            $file = @file_get_contents($filename);
            if ($file === false)
                throw new RuntimeException('Could not read SID file.');
            $info = parseSIDHeader($file);
            // Avoid silent truncation in the existing VARCHAR(8) version column.
            if (strlen($info['version']) > 8)
                throw new RuntimeException('Version label exceeds database column width.');
            if ($info['datasize'] > 65535 || $info['dataoffset'] > 65535)
                throw new RuntimeException('Data size or offset exceeds database column range.');
        } catch (InvalidArgumentException | RuntimeException $e) {
            $errors++;
            $failed[] = $path.': '.$e->getMessage();
            output('ERROR ['.$completed.'] '.end($failed));
            continue;
        }
        $fields = [$path];
        foreach ($map as $key)
            $fields[] = $info[$key];
        $insert->execute($fields);
        $inserted++;
        $pending++;
        $version = $info['version'];
        $versions[$version] = ($versions[$version] ?? 0) + 1;
        output(str_pad($completed, 5, ' ', STR_PAD_LEFT).': '.$path);
        if ($pending >= COMMIT_INTERVAL) {
            $db->commit();
            $pending = 0;
            $db->beginTransaction();
        }
    }
    $db->commit();
    $pending = 0;
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
        $inserted -= $pending;
    }
    $aborted = true;
    output('FATAL: '.$e->getMessage());
}

output('');
output($aborted ? 'Import aborted.' : 'Finished.');
output('SID files processed: '.number_format($completed));
output('Rows inserted: '.number_format($inserted));
output('Errors: '.number_format($errors));
if (!$aborted) {
    ksort($versions);
    foreach ($versions as $version => $count)
        output('SID version '.$version.': '.number_format($count));
}
output('Elapsed: '.number_format(microtime(true) - $started, 2).' seconds');
if ($failed) {
    output('');
    output('Failed files:');
    foreach ($failed as $failure)
        output($failure);
}
if ($aborted || $errors || TEST_LIMIT > 0 || !CLEAR_IMPORT_TABLE)
    output('WARNING: Review the staging table before merging into files.');
?>
