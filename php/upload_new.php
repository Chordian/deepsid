<?php
/**
 * DeepSID
 *
 * Accept uploading one new SID file in the public upload folder.
 * 
 * Information is gathered from the SID file format header and returned in an
 * array. The user can then edit some more information in a few wizard steps,
 * after which the updated information is passed on to another PHP script for
 * uploading the file properly and inserting new rows in the database.
 * 
 * If the file is not a SID file or the filename exists, it is denied.
 * 
 * @uses        $_FILES                     object with file information
 * @uses        $_REQUEST['path']           where to upload the file
 * 
 * @used-by     browser.js
 */

require_once("lib/class.account.php"); // Includes setup
require_once("lib/functions.sid_id.php");
require_once("lib/functions.sid_header.php");

if (!isset($_SERVER['HTTP_X_REQUESTED_WITH']) || $_SERVER['HTTP_X_REQUESTED_WITH'] != 'XMLHttpRequest')
    die("Direct access not permitted.");

if (!$account->checkLogin())
    die(json_encode(array('status' => 'error', 'message' => 'You must be logged in to upload SID files.')));

if (session_status() === PHP_SESSION_ACTIVE)
    session_write_close();

// Make sure we have a clean upload folder before adding a new file to it
foreach(glob('../temp/upload/*.sid') as $filename) {
    $file_age = time() - filectime($filename);
    // Files older than 20 minutes will be deleted
    if ($file_age > (20 * 60))
        unlink($filename);
}

$sid = $_FILES[0] ?? array();
$path = $_REQUEST['path'].'/';

if (!isset($sid['error']) || is_array($sid['error']))
    die(json_encode(array('status' => 'error', 'message' => 'Invalid parameters.')));
else if ($sid['error'] !== UPLOAD_ERR_OK)
    die(json_encode(array('status' => 'error', 'message' => 'File upload failed.')));
else if ($sid['size'] > 1000000)
    die(json_encode(array('status' => 'error', 'message' => 'File size limit exceeded.')));

$file = @file_get_contents($sid['tmp_name']);

if ($file === false)
    die(json_encode(array('status' => 'error', 'message' => 'Could not read the uploaded file.')));

// Parse the SID header using the shared parser
try {
    $info = parseSIDHeader($file);
} catch (InvalidArgumentException $e) {
    die(json_encode(array('status' => 'error', 'message' => $e->getMessage())));
}

// Make sure the data fits in the database columns
if ($info['datasize'] > 65535 || $info['dataoffset'] > 65535)
    die(json_encode(array('status' => 'error', 'message' => 'SID data size or offset exceeds the supported range.')));

try {
    $db = $account->getDB();

    // Make sure the filename uses the HVSC standard (e.g. 'laurel and hardy-2.sid' = 'Laurel_and_Hardy_2.sid')
    $filename = ucwords(str_replace('_', ' ', str_replace('-', ' ', basename($sid['name']))));
    $excluded = [' a ', ' n ', ' an ', ' the ', ' in ', ' for ', ' and ', ' nor ', ' but ', ' or ', ' yet ', ' so ', ' such ', ' as ', ' at ', ' around ', ' by ', ' after ', ' along ', ' for ', ' from ', ' of ', ' on ', ' to ', ' with ', ' without '];
    foreach($excluded as $no_cap)
        $filename = str_replace(ucwords($no_cap), strtolower($no_cap), $filename);
    $sid['name'] = str_replace(' ', '_', $filename);

    // No repeated underscores
    $sid['name'] = preg_replace('/_{2,}/', '_', $sid['name']);

    // Make sure the extension is all lower case
    $sid['name'] = substr($sid['name'], 0, -4).'.sid';

    // Make sure a file of the same name doesn't already exist in the database
    $exists = $db->prepare('SELECT 1 FROM files WHERE collection_path = :collection_path LIMIT 1');
    $exists->execute(array(':collection_path' => $path.$sid['name']));
    if ($exists->fetchColumn())
        die(json_encode(array('status' => 'error', 'message' => 'There is already a SID file of that name here. Duplicate names are not allowed. Try renaming it first.')));

    // Add information not provided by the SID header parser
    $info['fullname'] = $path.$sid['name'];
    $info['filename'] = $sid['name'];
    $info['player'] = identifyPlayer($sid['tmp_name']);

    // Preserve the original embedded song lengths for the upload wizard
    $info['embedded_lengths'] = $info['lengths'];

    // Use embedded song lengths if available, otherwise default to 5 minutes
    if ($info['lengths'] === null)
        $info['lengths'] = rtrim(str_repeat('5:00 ', $info['subtunes']));

    // Upload the file to a temp folder until it is decided to move it
    // NOTE: Can't rely on 'tmp_name' since the PHP script deletes it when completed.
    if (file_put_contents('../temp/upload/'.$sid['name'], $file) !== strlen($file))
        die(json_encode(array('status' => 'error', 'message' => 'Could not save the temporary SID file.')));

} catch(PDOException $e) {
    $account->logActivityError(basename(__FILE__), $e->getMessage());
    die(json_encode(array('status' => 'error', 'message' => DB_ERROR)));
}

echo json_encode(array(
    'status'    => 'ok',
    'info'      => $info
));
?>