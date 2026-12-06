<?php
/**
 * DeepSID
 *
 * This script us used both for finalizing editing and uploading.
 * 
 * EDIT:
 * 
 * The existing two rows in the database are updated with the new information
 * about the profile, CSDb ID, song lengths and custom STIL text. An additional
 * wizard step was later added to also update the player, author and released
 * text as well as rename the file itself both physically and in the database.
 * 
 * UPLOAD:
 * 
 * Finally move the new SID file in the public upload folder and also create
 * the two new rows in the database.
 * 
 * This is called when the upload wizard is finished. The 'upload_new.php'
 * script should have been called earlier by the upload wizard to upload the
 * new file to a temporary location and gather information about the profile,
 * CSDb ID, song lengths and custom STIL text.
 * 
 * @uses		$_POST['info']				the updated info array
 * @uses		$_POST['path']				where to upload the file
 * 
 * @used-by		browser.js
 */

require_once("lib/class.account.php"); // Includes setup
require_once("lib/functions.sid_header.php");

if (!isset($_SERVER['HTTP_X_REQUESTED_WITH']) || $_SERVER['HTTP_X_REQUESTED_WITH'] != 'XMLHttpRequest')
	die("Direct access not permitted.");

if (!$account->checkLogin())
	die(json_encode(array('status' => 'error', 'message' => 'You must be logged in to edit/upload SID files.')));

$username = $account->userName();

if (session_status() === PHP_SESSION_ACTIVE)
    session_write_close();

$info = $_POST['info'];
$path = $_POST['path'].'/';

try {
	$db = $account->getDB();

	// Is this editing or uploading?
	$select = $db->prepare('SELECT id FROM files WHERE collection_path = :collection_path LIMIT 1');
	$select->execute(array(':collection_path' => $info['fullname']));
	$select->setFetchMode(PDO::FETCH_OBJ);

	// Spaces are not allowed in the filename
	$info['newname'] = str_replace(' ', '_', $info['newname']);

	// Make sure the extension is there and is lower case
	$info['newname'] = pathinfo($info['newname'])['filename'].'.sid';

	if ($select->rowCount()) {
		
		// EDIT

		$files_id = $select->fetch()->id;

		$array = explode('/', $info['fullname']);
		$filename = end($array);

		$new_name = substr($info['fullname'], 0, strrpos($info['fullname'], '/') + 1).$info['newname'];

		// Update the general database row
		$update = $db->prepare('UPDATE files SET
				collection_path	= :newername,
				player			= :player,
				lengths 		= :lengths,
				stil 			= :stil,
				author 			= :author,
				released		= :released,
				csdb_type 		= :csdb_type,
				csdb_id			= :csdb_id
			WHERE id = '.$files_id.' LIMIT 1');
		$update->execute(array(
				':newername'	=> $new_name,
				':player'		=> $info['player'],
				':lengths'		=> $info['lengths'],
				':stil'			=> $info['stil'],
				':author'		=> $info['author'],
				':released'		=> $info['released'],
				':csdb_type'	=> $info['csdbid'] ? 'release' : '',
				':csdb_id'		=> $info['csdbid'],
			));

		// Get the ID of the specified composer profile
		$select = $db->prepare('SELECT id FROM composers WHERE collection_path = :profile LIMIT 1');
		$select->execute(array(':profile' => str_replace('HVSC/', '_High Voltage SID Collection/', $info['profile'])));
		$select->setFetchMode(PDO::FETCH_OBJ);

		$composers_id = $select->rowCount() ? $select->fetch()->id : 0;

		// Update the composer profile in the special database row
		$update = $db->query('UPDATE uploads SET composers_id = '.$composers_id.' WHERE files_id = '.$files_id.' LIMIT 1');

		// Rename the physical file too if needed
		if ($info['fullname'] != $new_name)
			rename(ROOT_HVSC.'/'.$info['fullname'], ROOT_HVSC.'/'.$new_name);

		// Finally log it
		$account->logActivity('User "'.$username.'" edited the "'.$filename.'" file'.
			($info['fullname'] != $new_name ? ' (renamed to "'.$info['newname'].'")' : ''));

	} else {

		// UPLOAD

		// Read the temporary SID file and obtain its header information
		$temp_file = '../temp/upload/'.basename($info['filename']);
		$file = @file_get_contents($temp_file);

		if ($file === false)
			die(json_encode(array('status' => 'error', 'message' => 'Could not read the temporary SID file.')));

		try {
			$header = parseSIDHeader($file);
		} catch (InvalidArgumentException $e) {
			die(json_encode(array('status' => 'error', 'message' => $e->getMessage())));
		}

		if ($header['datasize'] > 65535 || $header['dataoffset'] > 65535)
			die(json_encode(array('status' => 'error', 'message' => 'SID data size or offset exceeds the supported range.')));

		// Move the new SID file to the proper location
		if (!rename($temp_file, ROOT_HVSC.'/'.$path.$info['newname']))
			die(json_encode(array('status' => 'error', 'message' => 'Could not move the SID file.')));

		// Add a new general database row for the new SID file
		$insert = $db->prepare('INSERT INTO files(
				collection_path,
				player,
				lengths,
				type,
				version,
				player_type,
				player_compat,
				clock_speed,
				sid_model,
					flags,
					sid_count,
					sid_address_config,
					sid_address_start,
					panning_layout,
					panning_mode,
					fmopl,				
				data_offset,
				data_size,
				load_addr,
				init_addr,
				play_addr,
				subtunes,
				start_subtune,
				name,
				author,
				released,
				stil,
				csdb_type,
				csdb_id
			) VALUES (
				:collection_path,
				:player,
				:lengths,
				:type,
				:version,
				:player_type,
				:player_compat,
				:clock_speed,
				:sid_model,
					:flags,
					:sid_count,
					:sid_address_config,
					:sid_address_start,
					:panning_layout,
					:panning_mode,
					:fmopl,				
				:data_offset,
				:data_size,
				:load_addr,
				:init_addr,
				:play_addr,
				:subtunes,
				:start_subtune,
				:name,
				:author,
				:released,
				:stil,
				'.($info['csdbid'] ? '"release"' : '""').',
				:csdb_id
			)');

		$insert->execute(array(			// No "_" in these
			':collection_path'    => $path.$info['newname'],

			// Information obtained directly from the SID file header
			':type'               => $header['type'],
			':version'            => $header['version'],
			':player_type'        => $header['playertype'],
			':player_compat'      => $header['playercompat'],
			':clock_speed'        => $header['clockspeed'],
			':sid_model'          => $header['sidmodel'],
			':flags'              => $header['flags'],
			':sid_count'          => $header['sidcount'],
			':sid_address_config' => $header['sidaddressconfig'],
			':sid_address_start'  => $header['sidaddressstart'],
			':panning_layout'     => $header['panninglayout'],
			':panning_mode'       => $header['panningmode'],
			':fmopl'              => $header['fmopl'],
			':data_offset'        => $header['dataoffset'],
			':data_size'          => $header['datasize'],
			':load_addr'          => $header['loadaddr'],
			':init_addr'          => $header['initaddr'],
			':play_addr'          => $header['playaddr'],
			':subtunes'           => $header['subtunes'],
			':start_subtune'      => $header['startsubtune'],
			':name'               => $header['name'],

			// Information created or modified by the upload wizard
			':player'             => $info['player'],
			':lengths'            => $info['lengths'],
			':author'             => $info['author'],
			':released'           => $info['released'],
			':stil'               => $info['stil'],
			':csdb_id'            => $info['csdbid']
		));

		$files_id = $db->lastInsertId();

		if ($insert->rowCount() == 0)
			die(json_encode(array('status' => 'error', 'message' => 'Could not create the general database entry for the "'.$info['newname'].'" file.')));

		// Get the ID of the specified composer profile
		$select = $db->prepare('SELECT id FROM composers WHERE collection_path = :profile LIMIT 1');
		$select->execute(array(':profile' => str_replace('HVSC/', '_High Voltage SID Collection/', $info['profile'])));
		$select->setFetchMode(PDO::FETCH_OBJ);

		$composers_id = $select->rowCount() ? $select->fetch()->id : 0;

		// Add the special database row that only the upload folder uses
		$insert = $db->query('INSERT INTO uploads(
				files_id,
				composers_id,
				uploaded
			) VALUES (
				'.$files_id.',
				'.$composers_id.',
				"'.date('Y-m-d H:i:s', strtotime(TIME_ADJUST)).'"
			)');

		if ($insert->rowCount() == 0)
			die(json_encode(array('status' => 'error', 'message' => 'Could not create the special database entry for the "'.$info['newname'].'" file.')));

		// If this is the 'SID+FM' subfolder then update its file count as well
		if (stripos($path, 'sid+fm'))
			$update = $db->query('UPDATE folders SET files = files + 1 WHERE collection_path = "_SID Happens/SID+FM" LIMIT 1');

		// Acknowledge that the composer is now active (this will be reflected in the root page)
		if ($composers_id)
			$db->query('UPDATE composers SET active = "'.date("Y").'" WHERE id = '.$composers_id.' LIMIT 1');

		// Finally log it
		$account->logActivity('User "'.$username.'" uploaded the "'.$info['newname'].'" file');
	}

} catch(PDOException $e) {
	$account->logActivityError(basename(__FILE__), $e->getMessage());
	die(json_encode(array('status' => 'error', 'message' => DB_ERROR)));
}
echo json_encode(array('status' => 'ok'));
?>