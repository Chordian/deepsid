<?php

require_once dirname(__DIR__).'/lib/class.account.php';

$root = __DIR__.'/../../music/';
$prefix = '_High Voltage SID Collection/';

$db = $account->getDB();

$select = $db->prepare(
    'SELECT id, collection_path FROM files
     WHERE LEFT(collection_path, CHAR_LENGTH(?)) = ?
     AND collection_path LIKE ?'
);

$select->execute([$prefix, $prefix, '%.sid']);

$missing = 0;

while ($row = $select->fetch(PDO::FETCH_ASSOC)) {
    if (!is_file($root.$row['collection_path'])) {
        echo 'Missing: ID '.$row['id'].' — '.
            htmlspecialchars($row['collection_path']).'<br />';
        $missing++;
    }
}

echo '<br />Total missing physical files: '.$missing;