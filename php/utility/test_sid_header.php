<?php
/**
 * DeepSID / Utility / Test SID header parser
 * LOCALHOST only. Read-only comparison; no database access.
 */
require_once dirname(__DIR__).'/lib/functions.sid_header.php';
set_time_limit(0);

//const HVSC_ROOT = 'C:/Wamp/www/chordian/deepsid/music/_High Voltage SID Collection';
const HVSC_ROOT = 'C:/Wamp/www/chordian/deepsid/music/SIDv5_Test';

const SIDINFO_EXE = 'C:/Wamp/www/chordian/deepsid/utility/sidinfo/sidinfo.exe';

/*const TEST_LIMIT = 1000; // 0 = all eligible files
const TEST_VERSIONS = []; // e.g. [5, 0x4E]; empty = all
const SHUFFLE_FILES = true;
const SHOW_MATCHES = false;*/

const TEST_LIMIT = 0;
const TEST_VERSIONS = [5];
const SHUFFLE_FILES = false;
const SHOW_MATCHES = false;
const SHOW_NEW_METADATA = true;

if (PHP_SAPI !== 'cli' && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true))
    die('Localhost only.');
if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
}
function report(string $text = ''): void {
    echo $text.PHP_EOL;
}
function referenceInfo(string $filename): array {
    $relative = substr(str_replace('\\', '/', $filename), strlen(HVSC_ROOT) + 1);
    $path = basename(HVSC_ROOT).'/'.$relative;
    $process = proc_open([SIDINFO_EXE, $path], [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']], $pipes, dirname(HVSC_ROOT), null, ['bypass_shell' => true]);
    if (!is_resource($process))
        throw new RuntimeException('Could not launch SIDInfo.');
    fclose($pipes[0]);
    // SIDInfo emits only a small, bounded report for a single file.
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    if ($exit !== 0 || trim($stdout) === '')
        throw new RuntimeException('SIDInfo exit '.$exit.': '.trim($stderr));
    $map = [
        'Type'=>'type', 'Version'=>'version', 'Player type'=>'playertype',
        'Player compatibility'=>'playercompat', 'Video clock speed'=>'clockspeed',
        'SID model'=>'sidmodel', 'Data offset'=>'dataoffset', 'Data size'=>'datasize',
        'Load address'=>'loadaddr', 'Init address'=>'initaddr', 'Play address'=>'playaddr',
        'Songs'=>'subtunes', 'Start song'=>'startsubtune', 'Name'=>'name',
        'Author'=>'author', 'Copyright'=>'released', 'Hash'=>'hash'
    ];
    $result = [];
    foreach (preg_split('/\R/', $stdout) as $line) {
        if (preg_match('/^(.+?)\s*:\s*(.*)$/', $line, $m) && isset($map[trim($m[1])]))
            $result[$map[trim($m[1])]] = trim($m[2]);
    }
    if (!$result)
        throw new RuntimeException('No recognized SIDInfo fields. '.trim($stderr));
    return $result;
}
function printable($value): string {
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
}
if (!is_dir(HVSC_ROOT)) die('HVSC folder not found: '.HVSC_ROOT);
if ((!TEST_VERSIONS || array_intersect(TEST_VERSIONS, [1,2,3,4])) && !is_file(SIDINFO_EXE))
    die('SIDInfo.exe not found: '.SIDINFO_EXE);
$files = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(HVSC_ROOT, FilesystemIterator::SKIP_DOTS)) as $entry) {
    if ($entry->isFile() && strtolower($entry->getExtension()) === 'sid')
        $files[] = $entry->getPathname();
}
sort($files, SORT_NATURAL | SORT_FLAG_CASE);
if (SHUFFLE_FILES) shuffle($files);
$fields = ['type','version','playertype','playercompat','clockspeed','sidmodel','dataoffset','datasize','loadaddr','initaddr','playaddr','subtunes','startsubtune','name','author','released','hash'];
$numeric = ['dataoffset','datasize','loadaddr','initaddr','playaddr','subtunes','startsubtune'];
$stats = array_fill_keys(['processed','matched','different','php_only','php_errors','reference_errors','omitted_files'], 0);
$versions = $differences = $omissions = [];
$start = microtime(true);
report('Found '.count($files).' SID files.');
report('Test limit: '.(TEST_LIMIT ?: 'all').'; shuffled: '.(SHUFFLE_FILES ? 'yes' : 'no'));
report();
foreach ($files as $filename) {
    if (TEST_LIMIT > 0 && $stats['processed'] >= TEST_LIMIT) break;
    $file = @file_get_contents($filename);
    $version = $file !== false && strlen($file) >= 6 ? unpack('n', substr($file,4,2))[1] : null;
    if (TEST_VERSIONS && !in_array($version, TEST_VERSIONS, true)) continue;
    $stats['processed']++;
    $v = $version === null ? 'unreadable' : sprintf('0x%02X', $version);
    $versions[$v] = ($versions[$v] ?? 0) + 1;
    $path = str_replace('\\','/', $filename);
    try {
        if ($file === false) throw new RuntimeException('Cannot read file.');
        $info = parseSIDHeader($file);
    } catch (Throwable $e) {
        $stats['php_errors']++;
        report('PHP ERROR: '.$path.' — '.$e->getMessage());
        continue;
    }
    if (!in_array($version, [1,2,3,4], true)) {
        $stats['php_only']++;
        report('PHP ONLY: '.$path.' ('.$info['version'].')');
        if (SHOW_NEW_METADATA) report('  '.printable($info));
        continue;
    }
    try {
        $ref = referenceInfo($filename);
    } catch (Throwable $e) {
        $stats['reference_errors']++;
        report('SIDINFO ERROR: '.$path.' — '.$e->getMessage());
        continue;
    }
    $messages = [];
    $different = $omitted = false;
    foreach ($fields as $key) {
        if (!array_key_exists($key, $ref)) {
            $omitted = true;
            $omissions[$key] = ($omissions[$key] ?? 0) + 1;
            $messages[] = '  OMITTED '.$key.': PHP='.printable($info[$key]);
            continue;
        }
        $a = $ref[$key]; $b = $info[$key];
        $equal = in_array($key, $numeric, true)
            ? (preg_match('/^\d+$/D', $a) && (int)$a === $b)
            : ($a === $b);
        if (!$equal) {
            $different = true;
            $differences[$key] = ($differences[$key] ?? 0) + 1;
            $messages[] = '  '.$key.': SIDInfo='.printable($a).' | PHP='.printable($b);
        }
    }
    if ($omitted) $stats['omitted_files']++;
    if ($different) $stats['different']++;
    elseif (!$omitted) $stats['matched']++;
    if ($messages || SHOW_MATCHES) {
        report(($different ? 'DIFFERENCE' : ($omitted ? 'OMISSION' : 'MATCH')).': '.$path);
        foreach ($messages as $message) report($message);
    }
}
report();
report('--- SUMMARY ---');
foreach ($stats as $key => $count) report(str_pad($key, 22).number_format($count));
report('Versions: '.printable($versions));
arsort($differences); arsort($omissions);
report('Differences by field: '.printable($differences));
report('Omissions by field: '.printable($omissions));
report('Elapsed: '.number_format(microtime(true)-$start, 2).' seconds');
