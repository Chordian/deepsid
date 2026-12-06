<?php
/**
 * DeepSID
 *
 * Accept uploading one or more SID files for testing in the JS emulators.
 * 
 * @uses        $_FILES[count]
 * 
 * @used-by     main.js
 */

require_once("setup.php");
require_once("lib/functions.sid_header.php");

if (!isset($_SERVER['HTTP_X_REQUESTED_WITH']) || $_SERVER['HTTP_X_REQUESTED_WITH'] != 'XMLHttpRequest')
    die("Direct access not permitted.");

$files_ext = array();

foreach ($_FILES as $sid) {

    if (!isset($sid['error']) || is_array($sid['error']))
        die(json_encode(array('status' => 'error', 'message' => 'Invalid parameters.')));

    if ($sid['error'] !== UPLOAD_ERR_OK)
        die(json_encode(array('status' => 'error', 'message' => 'File upload failed.')));

    if ($sid['size'] > 1000000)
        die(json_encode(array('status' => 'error', 'message' => 'File size limit exceeded.')));

    $file = @file_get_contents($sid['tmp_name']);

    if ($file === false)
        die(json_encode(array('status' => 'error', 'message' => 'Could not read SID file.')));

    // Parse the SID file header
    try {
        $info = parseSIDHeader($file);
    } catch (InvalidArgumentException $e) {
        die(json_encode(array('status' => 'error', 'message' => $e->getMessage())));
    }

    $info['filename'] = basename($sid['name']);
    $info['player'] = 'an undetermined player';

    // Default song lengths if none are embedded in the SID file
    if ($info['lengths'] === null)
        $info['lengths'] = rtrim(str_repeat('20:00 ', $info['subtunes']));

    $info['stil'] = '<i>This is a temporary SID file for emulator testing.</i>';
    $info['rating'] = 0;

    // Save the temporary SID file
    if (file_put_contents('../temp/test/'.$info['filename'], $file) !== strlen($file))
        die(json_encode(array('status' => 'error', 'message' => 'Could not save the temporary SID file.')));

    $files_ext[] = $info;
}

echo json_encode(array(
    'status' => 'ok',
    'files'  => $files_ext
));
?>