<?php
/**
 * DeepSID
 *
 * Build an HTML page with details about groups/work for a composer.
 * 
 * @uses		$_GET['fullname']			to folder
 * 
 * @used-by		browser.js
 */

require_once("lib/class.account.php"); // Includes setup
require_once("lib/functions.exotic.php");
require_once("lib/functions.groups.php");

if (!isset($_SERVER['HTTP_X_REQUESTED_WITH']) || $_SERVER['HTTP_X_REQUESTED_WITH'] != 'XMLHttpRequest')
	die("Direct access not permitted.");

$collection_path = $_GET['fullname'];
if (isset($collection_path)) {

	$collection_path = proxyExotic($collection_path);

	try {
		$db = $account->getDB();

		// If we are in a sub folder of a composer (e.g. work tunes or a previous handle) with no profile then re-use
		// NOTE: This block is also used in the 'composer.php' file.
		$folders = explode('/', $collection_path);
		if (count($folders) > 3 && $folders[1] == 'MUSICIANS' && !empty($folders[4])) {
			// Do we have a profile for the unique sub folder of this composer?
			$select = $db->prepare('SELECT 1 FROM composers WHERE collection_path = :collection_path LIMIT 1');
			$select->execute(array(':collection_path' => $collection_path));
			if ($select->rowCount() == 0)
				// No, re-use the profile of the parent composer folder then
				$collection_path = str_replace('/'.$folders[count($folders) - 1], '', $collection_path);
		}

		// Get data from the composer profile (if it exists)
		$select = $db->prepare('SELECT * FROM composers WHERE collection_path = :collection_path LIMIT 1');
		$select->execute(array(':collection_path' => $collection_path));
		$select->setFetchMode(PDO::FETCH_OBJ);

		if ($select->rowCount())
			$row = $select->fetch();
		else
			die(json_encode(array('status' => 'ok', 'dexter_html' => '', 'annex_html' => ''))); // No profile found

	} catch(PDOException $e) {
		$account->logActivityError(basename(__FILE__), $e->getMessage());
		die(json_encode(array('status' => 'error', 'message' => DB_ERROR)));
	}

} else
	die(json_encode(array('status' => 'error', 'message' => 'You must specify the proper GET variables.')));


// Read local/cached data or retrieve it asynchronously from CSDb.
try {
	$groups = getGroupsData($account, $row, true);
	if ($groups === false)
		die(json_encode(array('status' => 'error', 'warning' => '<p style="margin-top:0;"><i>Uh... CSDb? Are you there?</i></p>'.
			'<b>ID:</b> <a href="https://csdb.dk/'.$row->csdb_type.'/?id='.$row->csdb_id.'" target="_blank">'.$row->csdb_id.'</a>')));

	$tables = buildGroupsTables($db, $collection_path, $row, $groups['data']);
} catch (PDOException $e) {
	$account->logActivityError(basename(__FILE__), $e->getMessage());
	die(json_encode(array('status' => 'error', 'message' => DB_ERROR)));
}

echo json_encode(array(
	'status'		=> 'ok',
	'source'		=> $groups['source'],
	'dexter_html'	=> $tables['dexter_html'],
	'annex_html'	=> $tables['annex_html']
));
?>
