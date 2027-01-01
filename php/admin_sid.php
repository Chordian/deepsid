<?php
/**
 * DeepSID
 *
 * Show a page in the 'Admin' tab with information about the current SID file.
 * 
 * For administrators only.
 * 
 * @uses		$_GET['fullname']
 * 
 * @used-by		main.js
 */

require_once("lib/class.account.php"); // Includes setup

if (!isset($_SERVER['HTTP_X_REQUESTED_WITH']) || $_SERVER['HTTP_X_REQUESTED_WITH'] != 'XMLHttpRequest')
	die("Direct access not permitted.");
if (!$account->isAdmin())
	die("This is for administrators only.");

$fullname = isset($_GET['fullname']) ? $_GET['fullname'] : '';
if (empty($fullname))
	die(json_encode(array('status' => 'ok', 'html' => 'No SID file selected.')));

try {

	$db = $account->getDB();

	$select = $db->prepare('SELECT * FROM folders WHERE collection_path = :collection_path LIMIT 1');
	$select->execute(array(':collection_path' => substr($fullname, 0, strrpos($fullname, '/'))));
	$select->setFetchMode(PDO::FETCH_ASSOC);
	$row = $select->fetch();

	$folder = '';
	foreach ($row as $field => $value) {
		$folder .= '<tr><td>' . $field . '</td><td>' . $value . '</td></tr>';
	}

	$select = $db->prepare('SELECT * FROM files WHERE collection_path = :collection_path LIMIT 1');
	$select->execute(array(':collection_path' => $fullname));
	$select->setFetchMode(PDO::FETCH_ASSOC);
	$row = $select->fetch();

	$files = '';
	foreach ($row as $field => $value) {
		$tooltip = '';
		switch ($field) {
			case 'data_offset':
				$value = '$' . strtoupper(base_convert("$value", 10, 16)) . '&nbsp;&nbsp;(' . $value . ')';
				break;
			case 'data_size':
			case 'load_addr':
			case 'init_addr':
			case 'play_addr':
				$value = '$' . str_pad(strtoupper(base_convert("$value", 10, 16)), 4, '0', STR_PAD_LEFT) . '&nbsp;&nbsp;(' . $value . ')';
				break;
			case 'flags':
				$tooltip = 'Bit 0: SID/MUS; bit 1: PlaySID/BASIC; bits 2-3: video standard; bits 4-5: SID model; bits 6-7: panning layout; bits 8-9: panning mode; bit 10: embedded song lengths; bit 11: FM OPL support; bits 12-15: reserved.';
				$value = str_pad(base_convert("$value", 10, 2), 16, '0', STR_PAD_LEFT) . '&nbsp;&nbsp;(' . $value . ')';
				break;
			case 'sid_address_config':
				$tooltip = 'SID v5 address configuration (0-6). Extracted from the high nibble (bits 4-7) of the multi-SID configuration byte at offset $7A. Determines how additional SID chip addresses are arranged.';
				break;
			case 'sid_address_start':
				$tooltip = 'SID v5 raw SID start address byte at offset $7B. 0 = standard start address; otherwise encodes the starting address for additional SID chips. Address = $D000 + (value * 16).';
				break;
			case 'panning_layout':
				$tooltip = 'SID v5 panning layout (flags bits 6-7). 0 = Standard, 1 = L/C/R, 2 = Center First, 3 = Fully Centered.';
				break;
			case 'panning_mode':
				$tooltip = 'SID v5 panning mode (flags bits 8-9). 0 = Direct, 1 = Reverse, 2 = Group, 3 = Spread.';
				break;
		}
		$files .= '<tr><td title="' . $tooltip . '">' . $field . '</td><td>' . $value . '</td></tr>';
	}

	$font = 'style="font-size:11px;"';
	$width = 'style="width:125px;"';

	if ($select->rowCount()) {
		$html = '<h3>Database tables</h3>
			<h4>Folders</h4>
			<table ' . $font . '>
				<tr><th ' . $width . '>Field</th><th>Value</th></tr>' . $folder . '
			</table>
			<h4>Files</h4>
			<table ' . $font . '>
				<tr><th ' . $width . '>Field</th><th>Value</th></tr>' . $files . '
			</table>
		';
	} else {
		die(json_encode(array('status' => 'error', 'message' => 'No database row found.')));
	}

} catch(PDOException $e) {
	die(json_encode(array('status' => 'error', 'message' => DB_ERROR)));
}

echo json_encode(array(
	'status'	=> 'ok',
	'html'		=> $html
));
?>