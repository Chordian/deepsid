<?php
/**
 * DeepSID
 *
 * Update the database according to the original CGSC update batch file.
 * 
 * WARNING: THIS IS A PROTOTYPE SCRIPT THAT FOR NOW ONLY PERFORMS A SUBSET. IT
 * ONLY PARSES THE MOVE LINES FOR .MUS FILES FROM AN ADAPTED TEXT FILE.
 *
 * REMEMBER TO REPLACE "\" INTO "/" INSTEAD, AND LEAVE THE "MOVE" COMMAND IN
 * PLACE IN THE BEGINNING OF EACH LINE IN THE TEXT FILE.
 * 
 * @used-by		N/A
 */

require_once dirname(__DIR__).'/lib/class.account.php';

const CGSC_VERSION	= '149'; // Remember to update this
const CGSC_PATH		= "_Compute's Gazette SID Collection/";

try {
	$db = $account->getDB();

	$update = $db->prepare(
		'UPDATE files SET collection_path = :newpath, updated = :version
		 WHERE collection_path = :oldpath'
	);

	$delete = $db->prepare(
		'DELETE FROM files WHERE collection_path = :oldpath'
	);

	foreach (file(dirname(__DIR__).'/_update/move.txt') as $line) {

		// Remove newlines and stuff
		$line = preg_replace('/\s+/', ' ', trim($line));
		$parts = explode(' ', $line);

		// Only process valid MOVE commands for MUS files
		if (count($parts) !== 3 || strtoupper($parts[0]) !== 'MOVE')
			continue;

		if (strtolower(pathinfo($parts[1], PATHINFO_EXTENSION)) !== 'mus')
			continue;

		$oldpath = CGSC_PATH.$parts[1];
		$newpath = CGSC_PATH.$parts[2];

		echo 'MOVE: Changing collection path from "'.
			htmlspecialchars($parts[1]).'" to "'.
			htmlspecialchars($parts[2]).'"';

		try {
			$update->execute([
				':newpath' => $newpath,
				':version' => CGSC_VERSION,
				':oldpath' => $oldpath
			]);

			echo $update->rowCount()
				? ' => DONE<br />'
				: ' => NO MATCH<br />';

		} catch (PDOException $e) {

			// Only handle duplicate collection paths
			if (($e->errorInfo[1] ?? 0) != 1062 ||
				strpos($e->getMessage(), 'deepsid_fullname') === false)
				throw $e;

			// The destination already exists, so remove the obsolete row
			$delete->execute([
				':oldpath' => $oldpath
			]);

			echo ' => <b style="color:orange">DUPLICATE - OLD ROW DELETED</b><br />';
		}
	}

} catch (PDOException $e) {
	echo 'ERROR: '.$e->getMessage();
}
?>