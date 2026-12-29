<?php

require_once dirname(__DIR__).'/lib/class.account.php';

$prefix = '_High Voltage SID Collection/';
$root = __DIR__.'/../../music/';
$path = $root.$prefix;

$db = $account->getDB();

$select = $db->prepare(
    'SELECT collection_path FROM files
     WHERE LEFT(collection_path, CHAR_LENGTH(?)) = ?
     AND collection_path LIKE ?'
);

$select->execute([$prefix, $prefix, '%.sid']);

$known = array_fill_keys(
    $select->fetchAll(PDO::FETCH_COLUMN),
    true
);

echo 'Database rows loaded: '.count($known).'<br />';

$missing = 0;

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator(
        $path,
        FilesystemIterator::SKIP_DOTS
    )
);

foreach ($iterator as $file) {
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'sid')
        continue;

	$collectionPath = str_replace('\\', '/', substr(
		$file->getPathname(),
		strlen($root)
	));	

    if (!isset($known[$collectionPath])) {
        echo 'Missing database row: '.
            htmlspecialchars($collectionPath).'<br />';
        $missing++;
    }
}

echo '<br />Total missing database rows: '.$missing;