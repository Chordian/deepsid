<?php

	/**
	 * DeepSID / Index
	 */

	require_once("php/lib/class.account.php"); // Includes setup
	$user_id = $account->checkLogin() ? $account->userID() : 0;
	$is_admin = $user_id && $account->isAdmin();

	$maintenance_mode = (int)$account->getAdminSetting('maintenance_mode');

	if ($maintenance_mode && !$is_admin) {
		die('DeepSID is being updated. Please return again in a few minutes.');
	}

	$backup_due = false;

	$backup_dir = __DIR__ . '/backups/';
	$timestamp_file = $backup_dir . 'last_backup.txt';

	if (!file_exists($timestamp_file) || (time() - filemtime($timestamp_file)) > 86400)
		$backup_due = true;

	// @link https://stackoverflow.com/a/60199374/2242348
	// $inside_iframe = isset($_SERVER['HTTP_SEC_FETCH_DEST']) && $_SERVER['HTTP_SEC_FETCH_DEST'] == 'iframe';

	// Detect and block if the URL contains unwanted characters
	// Example: https://deepsid.chordian.net/?file=%3E%3Ch1%3Efoobarbaz
	$special_chars = array('[', ']', '<', '>', ';', ',', '*');
	$url = urldecode("https://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]");
	foreach ($special_chars as $char)
		if (strpos($url, $char) !== false)
			die("Malignant switch contents detected. Please fix the URL and try again.");

	function miniPlayer() {
		return isset($_GET['mini'])
			? $_GET['mini']
			: 0;
	}

	function popUp() {
		return isset($_GET['popup'])
			? $_GET['popup']
			: 0;
	}

	function isMobile() {
		return isset($_GET['mobile'])
			? $_GET['mobile']
			: preg_match("/(android|avantgo|blackberry|bolt|boost|cricket|docomo|fone|hiptop|mini|mobi|palm|phone|pie|tablet|up\.browser|up\.link|webos|wos)/i", $_SERVER["HTTP_USER_AGENT"]);
	}

	function isEmulator($emulator) {
		return (isset($_GET['emulator']) && strtolower($_GET['emulator']) == $emulator) ||
			(isset($_COOKIE['emulator']) && strtolower($_COOKIE['emulator']) == $emulator);
	}

	function isLemon() {
		$lemon = isset($_GET['lemon']) ? $_GET['lemon'] : 0;
		if ($lemon) {
			if (!isset($_SESSION)) session_start();
			$_SESSION['lemon'] = true;
			return true;
		} else if (!isset($_GET['lemon']) && isset($_SESSION) && isset($_SESSION['lemon'])) {
			return true;
		} else {
			if (!isset($_SESSION)) session_start();
			$_SESSION['lemon'] = null;
			unset($_SESSION['lemon']);
			return false;
		}
	}
?>

<!DOCTYPE html>
<html lang="en-US" style="overflow:scroll-x;">

	<head>

		<meta charset="utf-8" />
		<script type="text/javascript">

			var viewport = document.createElement("meta");
			viewport.setAttribute("name", "viewport");
			viewport.setAttribute("content", "width="+(screen.width < 450 ? "450" : "1320"));
			document.head.appendChild(viewport);

			var DEEPSID_BACKUP_DUE = <?php echo $backup_due ? 'true' : 'false'; ?>;

		</script>

		<meta name="description" content="A modern online SID player for the High Voltage and Compute's Gazette SID collections." /> <!-- Max 150 characters -->
		<meta name="keywords" content="c64,commodore 64,sid,6581,8580,hvsc,high voltage,cgsc,compute's gazette,visualizer,stil,websid,hermit,asid,webusb,usbsid" />
		<meta name="author" content="Jens-Christian Huus" />
		<title>DeepSID | Chordian.net</title>
		<link rel="stylesheet" type="text/css" href="https://fonts.googleapis.com/css?family=Open+Sans%3A400%2C700%2C400italic%2C700italic%7CQuestrial%7CMontserrat&#038;subset=latin%2Clatin-ext" />
		<link rel="stylesheet" type="text/css" href="https://fonts.googleapis.com/css?family=Asap+Condensed" />
		<link rel="stylesheet" type="text/css" href="https://fonts.googleapis.com/css?family=Kanit" />

		<?php if ($_SERVER['HTTP_HOST'] == LOCALHOST) : ?>
			<link rel="stylesheet" type="text/css" href="http://chordian/wordpress/wp-content/themes/olivi/style.css" />
		<?php else: ?>
			<link rel="stylesheet" type="text/css" href="//blog.chordian.net/wordpress/wp-content/themes/olivi/style.css" />
		<?php endif ?>

		<link rel="stylesheet" type="text/css" href="css/chartist.css?v=<?php echo filemtime('css/chartist.css') ?>" />
		<link rel="stylesheet" type="text/css" href="css/style.css?v=<?php echo filemtime('css/style.css') ?>" />
		<?php if (isLemon()): ?>
			<!-- For Lemon64: START -->
			<link rel="stylesheet" type="text/css" href="https://www.lemon64.com/assets/c64/external/deepsid/style.css" />
			<!-- For Lemon64: END -->
		<?php endif ?>
		<script type="text/javascript" src="https://ajax.googleapis.com/ajax/libs/jquery/3.3.1/jquery.min.js"></script>
		<script type="text/javascript">
			var supportsWASM = false;
			try { // @link https://stackoverflow.com/a/47880734/2242348
				if (typeof WebAssembly === "object"
					&& typeof WebAssembly.instantiate === "function") {
					const module = new WebAssembly.Module(Uint8Array.of(0x0, 0x61, 0x73, 0x6d, 0x01, 0x00, 0x00, 0x00));
					if (module instanceof WebAssembly.Module)
						supportsWASM = new WebAssembly.Instance(module) instanceof WebAssembly.Instance;
				}
			} catch (e) { /* Nothing */ }
			if (!supportsWASM) {
				document.write('\
					<div style="padding-left:24px;">\
						<h2>WebAssembly not detected</h2>\
						<p>DeepSID needs WASM for its most advanced SID emulators.</p>\
					</div>\
				');
				window.stop();
			}
			window.WASM_SEARCH_PATH = "js/handlers/"; // Used by all of JW's emulators

			// Visitor tracking
			const KEY = "deepsid_visitor_id";

			let visitorID = localStorage.getItem(KEY);

			if (!visitorID) {
				visitorID = generateVisitorID();
				localStorage.setItem(KEY, visitorID);
			}

			window.deepSIDVisitorID = visitorID;
			$.post("tracking.php", { visitor_id: visitorID });

			function generateVisitorID() {
				if (
					window.crypto &&
					typeof window.crypto.randomUUID === "function"
				) {
					return window.crypto.randomUUID();
				}

				const bytes = new Uint8Array(16);

				if (window.crypto && typeof window.crypto.getRandomValues === "function") {
					window.crypto.getRandomValues(bytes);
				} else {
					for (let i = 0; i < bytes.length; i++)
						bytes[i] = Math.floor(Math.random() * 256);
				}

				bytes[6] = (bytes[6] & 0x0f) | 0x40;
				bytes[8] = (bytes[8] & 0x3f) | 0x80;

				const hex = Array.from(bytes, byte =>
					byte.toString(16).padStart(2, "0")
				).join("");

				return (
					hex.slice(0, 8) + "-" +
					hex.slice(8, 12) + "-" +
					hex.slice(12, 16) + "-" +
					hex.slice(16, 20) + "-" +
					hex.slice(20)
				);
			}

		</script>

		<?php if (isset($_GET['websiddebug'])): ?>
			<script type="text/javascript" src="http://www.wothke.ch/tmp/scriptprocessor_player.min.js"></script>
			<script type="text/javascript" src="http://www.wothke.ch/tmp/backend_websid.js"></script>
		<?php else: ?>
			<script type="text/javascript" src="js/handlers/scriptprocessor_player.min.js?v=<?php echo filemtime('js/handlers/scriptprocessor_player.min.js') ?>"></script>
			<script type="text/javascript" src="js/handlers/backend_tinyrsid.js?v=<?php echo filemtime('js/handlers/backend_tinyrsid.js') ?>"></script>
			<script type="text/javascript" src="js/handlers/backend_websid.js?v=<?php echo filemtime('js/handlers/backend_websid.js') ?>"></script>
			<script type="text/javascript" src="js/handlers/backend_websidplay.js?v=<?php echo filemtime('js/handlers/backend_websidplay.js') ?>"></script>
		<?php endif ?>

		<script>// User and administrator settings
			window.DeepSID = window.DeepSID || {};
			DeepSID.userSettings = <?= json_encode($account->getAllUserSettings(), JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) ?>;
			DeepSID.adminSettings = <?= json_encode($account->getAllAdminSettings(), JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) ?>;
		</script>

		<!--<script type="text/javascript" src="js/handlers/jsidplay2.js"></script>-->
		<script type="text/javascript" src="js/handlers/jsSID-modified.js?v=<?php echo filemtime('js/handlers/jsSID-modified.js') ?>"></script>
		<?php // USBSID-Player. Its wasm and ES modules are in 'js/handlers/usplayer/' and are imported on demand ?>
		<script type="text/javascript" src="js/handlers/backend_usplayer.js?v=<?php echo filemtime('js/handlers/backend_usplayer.js') ?>"></script>
		<script type="text/javascript" src="js/chartist.min.js?v=<?php echo filemtime('js/chartist.min.js') ?>"></script>
		<?php // @link https://github.com/madmurphy/cookies.js ?>
		<script type="text/javascript" src="js/cookies.min.js?v=<?php echo filemtime('js/cookies.min.js') ?>"></script>
		<script type="text/javascript" src="js/select.js?v=<?php echo filemtime('js/select.js') ?>"></script>
		<script type="text/javascript" src="js/player.js?v=<?php echo filemtime('js/player.js') ?>"></script>
		<script type="text/javascript" src="js/commands.js?v=<?php echo filemtime('js/commands.js') ?>"></script>
		<script type="text/javascript" src="js/controls.js?v=<?php echo filemtime('js/controls.js') ?>"></script>
		<script type="text/javascript" src="js/browser.js?v=<?php echo filemtime('js/browser.js') ?>"></script>
		<script type="text/javascript" src="js/lib/opl.js?v=<?php echo filemtime('js/lib/opl.js') ?>"></script>
		<script type="text/javascript" src="js/opljs-if.js?v=<?php echo filemtime('js/opljs-if.js') ?>"></script>

		<?php if (isset($_GET['websiddebug'])): ?>
			<script type="text/javascript" src="http://www.wothke.ch/tmp/channelstreamer.js"></script>
		<?php else: ?>
			<script type="text/javascript" src="js/handlers/channelstreamer.min.js?v=<?php echo filemtime('js/handlers/channelstreamer.min.js') ?>"></script>
		<?php endif ?>
		<script type="text/javascript" src="js/viz.js?v=<?php echo filemtime('js/viz.js') ?>"></script>
		<script type="text/javascript" src="js/main.js?v=<?php echo filemtime('js/main.js') ?>"></script>
		<?php if (isLemon()): ?>
			<!-- For Lemon64: START -->
			<script type="text/javascript" src="https://www.lemon64.com/assets/c64/external/deepsid/main.js"></script>
			<!-- For Lemon64: END -->
		<?php endif ?>
		<script type="text/javascript">
			var colorTheme = 0;
			function setTheme() {
				colorTheme = localStorage.getItem("theme");
				if (colorTheme === null) {
					// No theme stored yet – use admin default
					if (GetAdminSetting("default_theme") === "dark")
						$("body").attr("data-theme", "dark");
				} else if (colorTheme == 1) {
					// Stored theme = dark
					$("body").attr("data-theme", "dark");
				}
			}
		</script>
		<link rel="icon" href="images/deepsid_icon_32x32.png" sizes="32x32" />
		<link rel="apple-touch-icon-precomposed" href="//chordian.net/images/avatar_c_olivi_128x128.png" />
		<meta name="msapplication-TileImage" content="//chordian.net/images/avatar_c_olivi_128x128.png" />
		<?php // @link https://developers.facebook.com/tools/debug/sharing/ and https://cards-dev.twitter.com/validator ?>
		<meta property="fb:app_id" content="285373918828438" />
		<meta property="og:title" content="<?php
			// Example: Rob Hubbard - Commando
			$file = isset($_GET['file']) ? $_GET['file'] : '';
			if (empty($file) || substr($file, 0, 2) == '/!' || substr($file, 0, 2) == '/$') {
				echo 'DeepSID';
			} else {
				if (substr($file, 0, 6) == '/DEMOS' || substr($file, 0, 6) == '/GAMES' || substr($file, 0, 10) == '/MUSICIANS')
					$file = '_High Voltage SID Collection'.$file;
				else if (substr($file, 0, 12) == '/SID Happens')
					$file = str_replace('/SID', '_SID', $file);

				try {
					$db = $account->getDB();

					if (substr($file, -4) == '.sid' || substr($file, -4) == '.mus') {
						// It's a specific file
						$select = $db->prepare('SELECT name, author FROM files WHERE collection_path = :collection_path LIMIT 1');
						$select->execute(array(':collection_path' => $file));
						$select->setFetchMode(PDO::FETCH_OBJ);
						if ($select->rowCount()) {
							// Rob Hubbard - Commando
							$row = $select->fetch();
							$author = $row->author;
							if (substr($author, -1) == ')')
								// If the handle is present in brackets, only show that
								$author = substr($author, strrpos($author, '(') + 1, -1);
							$title = $author.' - '.$row->name;
						} else {
							// Fallback: Commando.sid
							$array = explode('/', $file);
							$title = substr(end($array), 0);
						}
					} else {
						// It's a composer folder
						$select = $db->prepare('SELECT full_name FROM composers
							WHERE collection_path = :collection_path LIMIT 1');
						$select->execute(array(':collection_path' => substr($file, 0, -1)));
						$select->setFetchMode(PDO::FETCH_OBJ);
						if ($select->rowCount()) {
							// Rob Hubbard
							$title = $select->fetch()->full_name;
						} else {
							// Fallback: Composer
							$title = 'Composer';
						}
					}
				} catch(PDOException $e) {
					// Use default then
					$title = 'DeepSID';
				}
				echo $title;
			}
		?>" />
		<meta property="og:type" content="website" />
		<meta property="og:image" content="<?php

			function mergeImage($image) {

				// @link https://stackoverflow.com/a/2269459/2242348
				$png = imagecreatefrompng('images/og_overlay.png');
				$jpeg = imagecreatefromjpeg('images/composers/'.$image);

				list($width, $height) = getimagesize('images/composers/'.$image);
				list($new_width, $new_height) = getimagesize('images/og_overlay.png');
				$out = imagecreatetruecolor($new_width, $new_height);
				imagecopyresampled($out, $jpeg, 0, 0, 0, 0, $new_width, $new_height, $width, $height);
				imagecopyresampled($out, $png, 0, 0, 0, 0, $new_width, $new_height, $new_width, $new_height);

				// 100 is best quality
				imagejpeg($out, $_SERVER['DOCUMENT_ROOT'].'/deepsid/images/composers/play/'.$image, 100);
				echo HOST.'images/composers/play/'.$image;
			}

			if (isset($_GET['file']) && (strtolower(substr($_GET['file'], 0, 10))) == '/musicians') {
				$file = substr($_GET['file'], -4) == '.sid'
					? substr($_GET['file'], 0, strrpos($_GET['file'], '/'))
					: $_GET['file'];
				$image = strtolower(str_replace('/', '_', trim($file, '/'))).'.jpg';
				if (file_exists('images/composers/'.$image))
					if (substr($_GET['file'], -4) == '.sid' || substr($_GET['file'], -4) == '.mus')
						mergeImage($image);
					else
						echo 'https://chordian.net/deepsid/images/composers/'.$image;
				else if (substr($_GET['file'], -4) == '.sid')
					echo 'https://chordian.net/deepsid/images/example_play.png';
				else
					echo 'https://chordian.net/deepsid/images/composer.png';
			} else if (isset($_GET['file']) && (strtolower(substr($_GET['file'], 0, 12))) == '/sid happens') {
				$image = '';
				try {
					$db = $account->getDB();

					// Get the ID of the SH file
					$select = $db->prepare('SELECT id FROM files WHERE collection_path = :collection_path LIMIT 1');
					$select->execute(array(':collection_path' => str_replace('/SID', '_SID', $_GET['file'])));
					$select->setFetchMode(PDO::FETCH_OBJ);

					if ($select->rowCount()) {

						// Get the ID of the composer profile
						$select_upload = $db->query('SELECT composers_id FROM uploads WHERE files_id = '.$select->fetch()->id.' LIMIT 1');
						$select_upload->setFetchMode(PDO::FETCH_OBJ);

						if ($select_upload->rowCount()) {

							// Get the full path to the real composer profile
							$select_comp = $db->query('SELECT collection_path FROM composers WHERE id = '.$select_upload->fetch()->composers_id.' LIMIT 1');
							$select_comp->setFetchMode(PDO::FETCH_OBJ);

							if ($select_comp->rowCount()) {

								// Figure out the name of the thumbnail (if it exists)
								$collection_path = str_replace('_High Voltage SID Collection/', '', $select_comp->fetch()->collection_path);
								$collection_path = str_replace("_Compute's Gazette SID Collection/", "cgsc_", $collection_path);
								$collection_path = strtolower(str_replace('/', '_', $collection_path));
								$image = $collection_path.'.jpg';
							}
						}
					}
				} catch(PDOException $e) {
					// Never mind then
				}

				if (!empty($image) && file_exists('images/composers/'.$image))
					mergeImage($image);
				else if (substr($_GET['file'], -4) == '.sid')
					echo 'https://chordian.net/deepsid/images/example_play.png';
				else
					echo 'https://chordian.net/deepsid/images/composers/_sh.png';
			} else
				echo 'https://chordian.net/deepsid/images/example.png';
		?>" />
		<meta property="og:url" content="<?php echo (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]"; ?>" />
		<meta property="og:description" content="<?php
			// Example: /MUSICIANS/H/Hubbard_Rob/Commando.sid
			$hvsc = 'High Voltage SID Collection';
			$cgsc = "Compute's Gazette SID Collection";
			if (empty($_GET['file']))
				echo "A modern online SID player for the High Voltage and Compute's Gazette SID collections.";
			else if (strpos($_GET['file'], $hvsc))
				echo substr($_GET['file'], strpos($_GET['file'], $hvsc) + strlen($hvsc));
			else if (strpos($_GET['file'], $cgsc))
				echo substr($_GET['file'], strpos($_GET['file'], $cgsc) + strlen($cgsc));
			else
				echo $_GET['file'];
		?>" />
		<meta name="twitter:card" content="summary" />

	</head>

	<!-- Google tag (gtag.js) -->
	<script async src="https://www.googletagmanager.com/gtag/js?id=G-8WGW8WKDN4"></script>
	<script>
		window.dataLayer = window.dataLayer || [];
		function gtag(){dataLayer.push(arguments);}
		gtag('js', new Date());
		gtag('config', 'G-8WGW8WKDN4');
	</script>

	<body class="entry-content" data-mobile="<?php echo isMobile(); ?>" data-theme="" data-radio="" data-mini="<?php echo miniPlayer(); ?>" data-popup="<?php echo popUp(); ?>" data-notips="<?php echo isLemon() ? 1 : 0; ?>" data-admin="<?php echo $is_admin ? 1 : 0; ?>">
		<?php if (!isLemon()): ?>
			<script type="text/javascript">setTheme();</script>
		<?php endif ?>

		<div id="dialog-cover"></div>
		<div id="click-to-play-cover">
			<div class="center">
				<div class="play"></div>
				<span class="text-below"><?php echo isMobile() ? 'Touch' : 'Click'; ?> to play</span>
			</div>
		</div>
		<img id="zoomed" src="" alt="Zoomed screenshot" />

		<div id="dialog-register" class="dialog-box">
			<div class="dialog-text"></div>
			<div class="dialog-buttons"><button class="dialog-button-yes">Yes</button><button class="dialog-button-no">No</button></div>
		</div>

		<div id="dialog-tags" class="dialog-box">
			<a href="tags.htm" target="_blank" style="position:absolute;top:20px;right:21px;font-size:14px;">Guidelines</a>
			<div class="dialog-text"></div>
			<select id="dialog-all-tags" name="all-tags" multiple></select>
			<div class="dialog-transfer">
				<button id="dialog-tags-left" class="dialog-to-left" title="Move selected tags left">
					<svg height="24" viewBox="0 0 48 48" xmlns="http://www.w3.org/2000/svg"><path d="M30.83 32.67l-9.17-9.17 9.17-9.17-2.83-2.83-12 12 12 12z"/><path d="M0-.5h48v48h-48z" fill="none"/></svg>
				</button>
				<button id="dialog-tags-right" class="dialog-to-right" style="margin-left:2px;" title="Move selected tags right">
					<svg height="24" viewBox="0 0 48 48" xmlns="http://www.w3.org/2000/svg"><path d="M17.17 32.92l9.17-9.17-9.17-9.17 2.83-2.83 12 12-12 12z"/><path d="M0-.25h48v48h-48z" fill="none"/></svg>
				</button><br />
				<button id="dialog-tags-music" class="dialog-transfer-tag" style="margin-top:6px;" title="Toggle 'Music' tag">
					<img src="images/composer_doublenote.svg" alt="" />
				</button><br />
				<button id="dialog-tags-collection" class="dialog-transfer-tag" title="Toggle 'Collection' tag">
					<img src="images/composer_doublenote.svg" alt="" /><img style="margin-left:4px;" src="images/visuals_memory.svg" />
				</button><br />
				<button id="dialog-tags-magic-wand" class="dialog-transfer-tag">
					<img src="images/wand.svg" alt="" />
				</button>
			</div>
			<select id="dialog-song-tags" name="song-tags" size="6" multiple></select>
			<div class="dialog-new">
				<label for="new-tag">New tag:</label><br />
				<form onsubmit="return false;" autocomplete="off"><input type="text" name="new-tag" id="new-tag" maxlength="32" />
				<button id="dialog-tags-plus" class="disabled" style="float:right;">
					<svg height="16" style="enable-background:new 0 0 512 512;" viewBox="0 0 512 512" xmlns="http://www.w3.org/2000/svg"><polygon points="448,224 288,224 288,64 224,64 224,224 64,224 64,288 224,288 224,448 288,448 288,288 448,288 "/></svg>
				</button></form>
			</div>
			<div class="dialog-connect">
				<label for="start-tags">Connect this tag:</label><br />
				<select id="dialog-list-start-tag" name="start-tags"></select>
				<label for="end-tags">With this tag:</label><br />
				<select id="dialog-list-end-tag" name="end-tags"></select>
			</div>
			<div class="dialog-buttons" style="width:136px;"><button class="dialog-button-yes dialog-auto" style="float:left;margin:0;">OK</button><button class="dialog-button-no dialog-auto" style="float:right;margin:0;">Cancel</button></div>
		</div>

		<div id="dialog-ev-subtunes" class="dialog-box dialog-wizard">
			<div class="dialog-text"></div>
			<div style="margin-top:16px;">
				<label for="dd-subtune">Subtune&nbsp;&nbsp;</label>
				<select id="ev-dd-subtune" name="dd-subtune"></select>
			</div>
			<div class="dialog-buttons"><a href="#" class="dialog-cancel">Cancel</a><button class="dialog-button-yes dialog-auto">Next</button></div>
		</div>

		<div id="dialog-playlist-rename" class="dialog-box">
			<div class="dialog-text"></div>
			<form id="form-edit-file" onsubmit="return false;" autocomplete="off">
				<div style="margin-top:16px;">
					<label for="dd-newplname" style="width:100px;">New name&nbsp;&nbsp;</label>
					<input type="text" name="dd-newplname" id="pr-newplname" maxlength="128" value="My favorites" />
				</div>
			</form>
			<div style="font-size:13px;margin-top:16px;">If you skip this, it will just have the filename. However, you can rename it later by right-clicking it in the root.</div>
			<div class="dialog-buttons"><a href="#" class="dialog-cancel">Skip</a><button class="dialog-button-yes dialog-auto">Rename</button></div>
		</div>

		<div id="dialog-edit-videos" class="dialog-box">
			<div class="dialog-text"></div>
			<fieldset style="height:200px;"><legend>Song</legend>
				<div class="ev-tabs">
					<span>Tab</span>
					<span><input type="checkbox" id="ev-cb-1" /></span>
					<span><input type="checkbox" id="ev-cb-2" /></span>
					<span><input type="checkbox" id="ev-cb-3" /></span>
					<span><input type="checkbox" id="ev-cb-4" /></span>
					<span><input type="checkbox" id="ev-cb-5" /></span>
				</div>
				<div class="ev-default">
					<span>Default</span>
					<span><input type="radio" name="ev-rb" id="ev-rb-1" disabled /></span>
					<span><input type="radio" name="ev-rb" id="ev-rb-2" disabled /></span>
					<span><input type="radio" name="ev-rb" id="ev-rb-3" disabled /></span>
					<span><input type="radio" name="ev-rb" id="ev-rb-4" disabled /></span>
					<span><input type="radio" name="ev-rb" id="ev-rb-5" disabled /></span>
				</div>
				<div class="ev-channel">
					<span>Channel name</span>
					<form onsubmit="return false;" autocomplete="off">
						<span><input type="text" id="ev-tb-cn-1" maxlength="32" disabled /> <button id="ev-se-1" type="button" class="disabled"><img src="images/search.svg" alt="" /></button></span>
						<span><input type="text" id="ev-tb-cn-2" maxlength="32" disabled /> <button id="ev-se-2" type="button" class="disabled"><img src="images/search.svg" alt="" /></button></span>
						<span><input type="text" id="ev-tb-cn-3" maxlength="32" disabled /> <button id="ev-se-3" type="button" class="disabled"><img src="images/search.svg" alt="" /></button></span>
						<span><input type="text" id="ev-tb-cn-4" maxlength="32" disabled /> <button id="ev-se-4" type="button" class="disabled"><img src="images/search.svg" alt="" /></button></span>
						<span><input type="text" id="ev-tb-cn-5" maxlength="32" disabled /> <button id="ev-se-5" type="button" class="disabled"><img src="images/search.svg" alt="" /></button></span>
					</form>
				</div>
				<div class="ev-video">
					<span>Video ID</span>
					<form onsubmit="return false;" autocomplete="off">
						<span><input type="text" id="ev-tb-vi-1" maxlength="20" disabled /></span>
						<span><input type="text" id="ev-tb-vi-2" maxlength="20" disabled /></span>
						<span><input type="text" id="ev-tb-vi-3" maxlength="20" disabled /></span>
						<span><input type="text" id="ev-tb-vi-4" maxlength="20" disabled /></span>
						<span><input type="text" id="ev-tb-vi-5" maxlength="20" disabled /></span>
					</form>
				</div>
				<div class="ev-position">
					<span>Position</span>
					<span><button id="ev-up-1" type="button" class="disabled">Up</button> <button id="ev-dn-1" type="button" class="disabled">Dn</button></span>
					<span><button id="ev-up-2" type="button" class="disabled">Up</button> <button id="ev-dn-2" type="button" class="disabled">Dn</button></span>
					<span><button id="ev-up-3" type="button" class="disabled">Up</button> <button id="ev-dn-3" type="button" class="disabled">Dn</button></span>
					<span><button id="ev-up-4" type="button" class="disabled">Up</button> <button id="ev-dn-4" type="button" class="disabled">Dn</button></span>
					<span><button id="ev-up-5" type="button" class="disabled">Up</button> <button id="ev-dn-5" type="button" class="disabled">Dn</button></span>
				</div>
				<div id="ev-dd2">
					<input type="checkbox" id="ev-dd2-checkbox" />
					<label for="ev-dd2-checkbox" class="disabled">Edit subtune&nbsp;</label>
					<select id="ev-dd2-subtune" class="disabled" disabled></select>
					<label for="ev-dd2-checkbox" class="disabled">&nbsp;next</label>
				</div>
			</fieldset>
			<div class="dialog-buttons"><a href="#" class="dialog-cancel">Cancel</a><button class="dialog-button-yes dialog-auto">Save</button></div>
		</div>

		<div id="dialog-edit-file" class="dialog-box">
			<div class="dialog-text"></div>
			<form id="form-edit-file" onsubmit="return false;" autocomplete="off">
				<label id="label-edit-file-name" for="edit-file-name" style="margin-bottom:15px;">Name</label>
				<input type="text" name="edit-file-name" id="edit-file-name-input" maxlength="64" style="margin-bottom:11px;" /><br />
				<label id="label-edit-file-player" for="edit-file-player" style="margin-bottom:15px;">Player</label>
				<input type="text" name="edit-file-player" id="edit-file-player-input" maxlength="48" style="margin-bottom:11px;" /><br />
				<label id="label-edit-file-author" for="edit-file-author">Author</label>
				<input type="text" name="edit-file-author" id="edit-file-author-input" maxlength="128" /><br />
				<label id="label-edit-file-released" for="edit-file-released">Released</label>
				<input type="text" name="edit-file-released" id="edit-file-released-input" maxlength="128" />
			</form>
			<div class="dialog-buttons"><a href="#" class="dialog-cancel">Cancel</a><button class="dialog-button-yes dialog-auto">OK</button></div>
		</div>

		<div id="dialog-delete-file" class="dialog-box">
			<div class="dialog-text"></div>
			<div id="file-name-delete" class="clink-text ellipsis"></div>
			<div class="dialog-buttons"><button class="dialog-button-yes">Yes</button><button class="dialog-button-no">No</button></div>
		</div>

		<div id="dialog-add-clink" class="dialog-box">
			<div class="dialog-text"></div>
			<form onsubmit="return false;" autocomplete="off">
				<label id="label-clink-name" for="edit-clink-name">Name</label>
				<input type="text" name="edit-clink-name" id="edit-clink-name-input" maxlength="128" /><br />
				<label id="label-clink-url" for="edit-clink-url">URL</label>
				<input type="text" name="edit-clink-url" id="edit-clink-url-input" maxlength="512" /><br />
			</form>
			<div class="dialog-buttons"><a href="#" class="dialog-cancel">Cancel</a><button class="dialog-button-yes dialog-auto">Save</button></div>
		</div>

		<div id="dialog-delete-clink" class="dialog-box">
			<div class="dialog-text"></div>
			<div id="clink-name-delete" class="clink-text ellipsis"></div>
			<div id="clink-url-delete" class="clink-text ellipsis"></div>
			<div class="dialog-buttons"><button class="dialog-button-yes">Yes</button><button class="dialog-button-no">No</button></div>
		</div>

		<div id="dialog-infinity-radio" class="dialog-box">
			<div class="dialog-text"></div>
			<div class="dialog-buttons"><button class="dialog-button-yes">Yes</button><button class="dialog-button-no">No</button></div>
		</div>

		<input id="upload-new" type="file" accept=".sid" style="display:none;" />
		<div id="dialog-upload-wiz2" class="dialog-box dialog-wizard">
			<div class="dialog-text"></div>
			<div class="dialog-buttons"><a href="#" class="dialog-cancel">Cancel</a><button class="dialog-button-no dialog-auto">Back</button><button class="dialog-button-yes dialog-auto">Next</button></div>
		</div>
		<div id="dialog-upload-wiz3" class="dialog-box dialog-wizard">
			<div class="dialog-text"></div>
			<label for="upload-profile">Connect <b>profile</b> page from HVSC/MUSICIANS:</label>
			<select id="dropdown-upload-profile" name="upload-profile"></select>
			<label for="upload-csdb">Connect <b>CSDb</b> ID:</label><form onsubmit="return false;" autocomplete="off" style="float:right;"><span class="url">https://csdb.dk/release/?id<span style="margin:0 2px;">=</span></span><input type="text" name="upload-csdb" id="upload-csdb-id" onkeypress='return event.charCode >= 48 && event.charCode <= 57;' maxlength="6" value="0" /></form>
			<label id="label-lengths" for="upload-lengths" style="white-space:nowrap;">Define <b>lengths</b> of tunes:</label><br />
			<form id="form-lengths" onsubmit="return false;" autocomplete="off"><input type="text" name="upload-lengths" id="upload-lengths-list" onkeypress='return event.charCode >= 48 && event.charCode <= 57 || event.key == ":" || event.charCode == 32 || event.key == ".";' /></form>
			<p>If you don't know the <span id="span-lengths">lengths just leave them</span> as is for now. You can edit the file again later.</p>
			<div class="dialog-buttons"><a href="#" class="dialog-cancel">Cancel</a><button class="dialog-button-no dialog-auto">Back</button><button class="dialog-button-yes dialog-auto">Next</button></div>
		</div>
		<div id="dialog-upload-wiz4" class="dialog-box dialog-wizard">
			<div class="dialog-text"></div>
			<form id="form-upload-file" onsubmit="return false;" autocomplete="off">
				<label id="label-upload-file-name" for="upload-file-name">Filename</label>
				<input type="text" name="upload-file-name" id="upload-file-name-input" maxlength="64" /><br />
				<div style="margin-top:16px;">
					<label id="label-upload-file-player" for="upload-file-player">Player</label>
					<input type="text" name="upload-file-player" id="upload-file-player-input" maxlength="48" /><br />
				</div>
				<div style="margin-top:16px;">
					<label id="label-upload-file-author" for="upload-file-author">Author</label>
					<input type="text" name="upload-file-author" id="upload-file-author-input" maxlength="128" /><br />
				</div>
				<div style="margin-top:6px;">
					<label id="label-upload-file-released" for="upload-file-released">Released</label>
					<input type="text" name="upload-file-released" id="upload-file-released-input" maxlength="128" />
				</div>
			</form>
			<p>This only affects the lines you see in the folder list as the top left box reflects the SID file itself.</p>
			<div class="dialog-buttons"><a href="#" class="dialog-cancel">Cancel</a><button class="dialog-button-no dialog-auto">Back</button><button class="dialog-button-yes dialog-auto">Next</button></div>
		</div>
		<div id="dialog-upload-wiz5" class="dialog-box dialog-wizard">
			<div class="dialog-text"></div>
			<label for="upload-stil">Custom text for the <b>STIL</b> tabs:</label><button id="cover-lines" style="float:right;font-size:8px;line-height:1;height:20px;margin-bottom:6px;">Cover</button>
			<textarea id="upload-stil-text" name="upload-stil" maxlength="8192"></textarea>
			<div class="dialog-buttons"><a href="#" class="dialog-cancel">Cancel</a><button class="dialog-button-no dialog-auto">Back</button><button class="dialog-button-yes dialog-auto">Finish</button></div>
		</div>

		<iframe id="download" style="display:none;"></iframe>
		<input id="upload-test" type="file" accept=".sid" style="display:none;" multiple required />

		<div id="panel">
			<div id="top">
				<div id="main-menu"><img src="images/menu.svg" alt="Menu" /></div>
				<div id="logo" class="unselectable"></div>
				<?php if (miniPlayer()) echo '<div id="minilogo">mini-player</div>'; ?>
				<select id="dropdown-topleft-emulator" name="select-topleft-emulator" style="visibility:hidden;">
					<option value="resid">reSID (BETA)</option>
					<!--<option value="resid">reSID (WebSidPlay)</option>-->
					<option value="jsidplay2">JSIDPlay2 (reSID)</option>
					<option value="websid">WebSid emulator</option>
					<option value="legacy">WebSid (Legacy)</option>
					<option value="hermit">Hermit's (+FM)</option>
					<option value="usplayfp">reSIDfp (usPlayer)</option>
					<!-- <option value="webusb">WebUSB (Hermit)</option> -->
					<option value="asid">ASID (MIDI)</option>
					<option value="usplayer">USBSID-Player</option>
					<option value="youtube">YouTube videos</option>
					<option value="download">Download SID file</option>
					<option value="silence">No SID handler</option>
				</select>
				<div id="no-play"></div>
				<div id="theme-selector" title="Click here to toggle the color theme"><div></div></div>

				<?php if (!miniPlayer()): ?>
					<?php if ($user_id) : ?>
						<div id="logged-in">
							<span id="logged-username"><?php echo $account->userName(); ?></span>
							<button id="logout" title="Log out">
								<svg height="14" viewBox="0 0 1792 1792" xmlns="http://www.w3.org/2000/svg"><path d="M704 1440q0 4 1 20t.5 26.5-3 23.5-10 19.5-20.5 6.5h-320q-119 0-203.5-84.5t-84.5-203.5v-704q0-119 84.5-203.5t203.5-84.5h320q13 0 22.5 9.5t9.5 22.5q0 4 1 20t.5 26.5-3 23.5-10 19.5-20.5 6.5h-320q-66 0-113 47t-47 113v704q0 66 47 113t113 47h312l11.5 1 11.5 3 8 5.5 7 9 2 13.5zm928-544q0 26-19 45l-544 544q-19 19-45 19t-45-19-19-45v-288h-448q-26 0-45-19t-19-45v-384q0-26 19-45t45-19h448v-288q0-26 19-45t45-19 45 19l544 544q19 19 19 45z"/></svg>
							</button>
						</div>
					<?php else : ?>
						<form id="userform" action="<?php echo $account->self(); ?>" method="post" accept-charset="UTF-8">
							<fieldset>
								<div id="response">Login or <a href="#" class="reg-new">register</a> to rate tunes</div>
								<input type="hidden" name="submitted" value="1" />
								<input type="text" class="spmhidip" name="<?php echo $account->spamTrapName(); ?>" style="display:none;" />

								<label for="username" id="label-username">User</label>
								<input type="text" name="username" id="username" value="<?php echo $account->postValue('username'); ?>" maxlength="64" />

								<label for="password" id="label-password">Pw</label>
								<input type="password" name="password" id="password" maxlength="32" />

								<label>
									<input type="submit" name="submit" value="Submit" style="display:none;" />
									<button title="Log in or register" id="reg-login-button">
										<svg height="14" viewBox="0 0 1792 1792" xmlns="http://www.w3.org/2000/svg"><path d="M1312 896q0 26-19 45l-544 544q-19 19-45 19t-45-19-19-45v-288h-448q-26 0-45-19t-19-45v-384q0-26 19-45t45-19h448v-288q0-26 19-45t45-19 45 19l544 544q19 19 19 45zm352-352v704q0 119-84.5 203.5t-203.5 84.5h-320q-13 0-22.5-9.5t-9.5-22.5q0-4-1-20t-.5-26.5 3-23.5 10-19.5 20.5-6.5h320q66 0 113-47t47-113v-704q0-66-47-113t-113-47h-312l-11.5-1-11.5-3-8-5.5-7-9-2-13.5q0-4-1-20t-.5-26.5 3-23.5 10-19.5 20.5-6.5h320q119 0 203.5 84.5t84.5 203.5z"/></svg>
									</button>
								</label>
							</fieldset>
						</form>
					<?php endif; ?>
				<?php endif ?>
			</div>
			<div id="webusb-connect" style="display:none;">
				<button id="device-connect">Connect</button>
				<label id="connect-text" for="device-connect">to USB device</label>
				<label id="status-text" for="device-connect"></label>
			</div>
			<div id="asid-midi" style="display:none;">
				<label for="select-midi-outputs">MIDI port for ASID</label>
				<!--<select id="asid-midi-outputs" name="select-midi-outputs" style="visibility:hidden;"></select>-->
				<select id="asid-midi-outputs" name="select-midi-outputs"></select>
			</div>
			<div id="usplayer-box" style="display:none;">
				<label for="select-usplayer-mode">USBSID-Player mode</label>
				<select id="select-usplayer-mode" name="select-usplayer-mode">
					<option value="webusb">WebUSB (USBSID-Pico)</option>
					<option value="serial">Web Serial (USBSID-Pico)</option>
					<option value="asid">ASID (MIDI)</option>
					<option value="sendsid">SendSID (onboard player)</option>
					<option value="audio">reSIDfp (no hardware)</option>
				</select>
				<span id="usplayer-connect" style="display:none;">
					<button id="usplayer-device-connect">Connect</button>
					<label id="usplayer-connect-text" for="usplayer-device-connect">to a USBSID-Pico</label>
				</span>
				<span id="usplayer-midi" style="display:none;">
					<label for="select-usplayer-midi">MIDI port</label>
					<select id="select-usplayer-midi" name="select-usplayer-midi"></select>
				</span>
				<label id="usplayer-status"></label>
			</div>

			<div id="youtube-tabs">
				<div class="tab unselectable selected">DeepSID</div>
			</div>
			<div id="info">
				<div id="info-composer"></div>
				<div id="info-text">
					<?php if (miniPlayer()): ?>
						<div style="text-align:center;font-size:12px;">
							<span style="position:relative;top:2px;">Please specify a tune to play with the <code style="font-size:12px;">?file=</code> URL parameter.<br />
							Optionally add <code style="font-size:12px;">&wait=100</code> to prepare the tune but not play it yet.<br />
							Optionally add <code style="font-size:12px;">&sundry=scope</code> to select the <b>Scope</b> tab as default.<br /></span>
						</div>
					<?php else : ?>
						<div style="text-align:center;font-size:12px;">
							<span style="position:relative;top:2px;">DeepSID is an online SID player for the High Voltage SID Collection and<br />
							more. It plays music created for the <a href="https://en.wikipedia.org/wiki/Commodore_64" target="_top">Commodore 64</a> home computer.</span><br />
							<span style="position:relative;top:8px;">Click any of the folder items below to start browsing the collection.</span>
						</div>
					<?php endif ?>
				</div>
				<div id="youtube">
					<div id="youtube-loading">Initializing YouTube...</div>
					<div id="youtube-player"></div>
				</div>
				<div id="memory-bar"><div id="memory-lid"></div><div id="memory-chunk"></div><div id="memory-screen"></div><div id="memory-basic">BASIC</div><div id="memory-kernel">KERNEL</div></div>
			</div>
			<div id="sundry-tabs">
				<div class="tab unselectable" data-topic="stil" id="stab-stil">News</div>
				<?php if (!miniPlayer()): ?>
					<div class="tab unselectable" data-topic="tags" id="stab-tags">Tags</div>
				<?php endif ?>
				<div class="tab unselectable" data-topic="osc" id="stab-osc">Scope</div>
				<?php if (!miniPlayer()): ?>
					<div class="tab unselectable" data-topic="filter" id="stab-filter">Filter</div>
				<?php endif ?>
				<div class="tab unselectable" data-topic="stereo" id="stab-stereo">Stereo</div>
				<div id="sundry-ctrls"></div>
			</div>
			<div id="sundry">
				<div id="stopic-stil" class="stopic"></div>
				<div id="stopic-tags" class="stopic" style="display:none;"></div>
				<div id="stopic-osc" class="stopic" style="display:none;"></div>
				<div id="stopic-filter" class="stopic" style="display:none;">
					<form onsubmit="return false;" autocomplete="off">
						<div style="float:left;width:48%;padding-bottom:2px;">
							<div class="sundry-control">
								<label class="disabled unselectable">Minimum</label>
								<input id="filter-base-edit" class="disabled" type="text" maxlength="12" onkeypress="main.numericInput(event)" disabled="disabled" />
								<input id="filter-base-slider" class="disabled" type="range" min="0" max="0.3" value="0" step="0.0012" disabled="disabled" />
							</div>
							<div class="sundry-control">
								<label class="disabled unselectable">Maximum</label>
								<input id="filter-max-edit" class="disabled" type="text" maxlength="12" onkeypress="main.numericInput(event)" disabled="disabled" />
								<input id="filter-max-slider" class="disabled" type="range" min="0" max="1" value="0" step="0.004" disabled="disabled" />
							</div>
							<div class="sundry-control">
								<label class="disabled unselectable">Steepness</label>
								<input id="filter-steepness-edit" class="disabled" type="text" maxlength="12" onkeypress="main.numericInput(event)" disabled="disabled" />
								<input id="filter-steepness-slider" class="disabled" type="range" min="1" max="1000" value="1" step="3.996" disabled="disabled" />
							</div>
							<div class="sundry-control">
								<label class="disabled unselectable">X-Offset</label>
								<input id="filter-x_offset-edit" class="disabled" type="text" maxlength="12" onkeypress="main.numericInput(event)" disabled="disabled" />
								<input id="filter-x_offset-slider" class="disabled" type="range" min="0" max="3000" value="0" step="12" disabled="disabled" />
							</div>
							<div class="sundry-control">
								<label class="disabled unselectable">Kink</label>
								<input id="filter-kink-edit" class="disabled" type="text" maxlength="12" onkeypress="main.numericInput(event)" disabled="disabled" />
								<input id="filter-kink-slider" class="disabled" type="range" min="0" max="2000" value="0" step="8" disabled="disabled" />
							</div>
						</div>
						<div style="float:right;width:48%;">
							<div class="sundry-control">
								<label class="disabled unselectable">Distortion</label>
								<input id="filter-distort-edit" class="disabled" type="text" maxlength="12" onkeypress="main.numericInput(event)" disabled="disabled" />
								<input id="filter-distort-slider" class="disabled" type="range" min="0" max="20" value="0" step="0.08" disabled="disabled" />
							</div>
							<div class="sundry-control">
								<label class="disabled unselectable">Dist. Offset</label>
								<input id="filter-distortOffset-edit" class="disabled" type="text" maxlength="12" onkeypress="main.numericInput(event)" disabled="disabled" />
								<input id="filter-distortOffset-slider" class="disabled" type="range" min="0" max="200000" value="0" step="800" disabled="disabled" />
							</div>
							<div class="sundry-control">
								<label class="disabled unselectable">Dist. Scale</label>
								<input id="filter-distortScale-edit" class="disabled" type="text" maxlength="12" onkeypress="main.numericInput(event)" disabled="disabled" />
								<input id="filter-distortScale-slider" class="disabled" type="range" min="0" max="300" value="0" step="0.16" disabled="disabled" />
							</div>
							<div class="sundry-control">
								<label class="disabled unselectable">Dist. Threshold</label>
								<input id="filter-distortThreshold-edit" class="disabled" type="text" maxlength="12" onkeypress="main.numericInput(event)" disabled="disabled" />
								<input id="filter-distortThreshold-slider" class="disabled" type="range" min="0" max="4000" value="0" step="16" disabled="disabled" />
							</div>
						</div>
						<div id="filter-revisions">
							<button id="filter-r2" class="disabled" disabled="disabled">R2</button>
							<button id="filter-r3" class="disabled" disabled="disabled">R3</button>
							<button id="filter-r4" class="disabled" disabled="disabled">R4</button>
						</div>
					</form>
					<?php // Sundry tab: reSIDfp filter for USBSID-Player ?>
					<div id="filter-usplayer" style="display:none;">
						<div style="float:left;width:48%;padding-bottom:2px;">
							<div id="filter-usp6581curve" class="sundry-control">
								<label class="unselectable">6581 curve</label>
								<input id="filter-usp6581curve-edit" type="text" maxlength="12" readonly="readonly" />
								<input id="filter-usp6581curve-slider" type="range" min="0" max="1" value="0.5" step="0.005" />
							</div>
							<div id="filter-usp6581range" class="sundry-control">
								<label class="unselectable">6581 range</label>
								<input id="filter-usp6581range-edit" type="text" maxlength="12" readonly="readonly" />
								<input id="filter-usp6581range-slider" type="range" min="0" max="1" value="0.487" step="0.005" />
							</div>
						</div>
						<div style="float:right;width:48%;">
							<div id="filter-usp8580curve" class="sundry-control">
								<label class="unselectable">8580 curve</label>
								<input id="filter-usp8580curve-edit" type="text" maxlength="12" readonly="readonly" />
								<input id="filter-usp8580curve-slider" type="range" min="0" max="1" value="0.5" step="0.005" />
							</div>
							<div class="sundry-control">
								<label class="unselectable" for="filter-usp-enabled">Filter</label>
								<input type="checkbox" id="filter-usp-enabled" class="unselectable" style="position:absolute;top:2px;right:0;" checked />
							</div>
							<div class="sundry-control">
								<label class="filter-waveforms unselectable">Waveforms</label>
								<select id="dropdown-usp-waveforms" name="select-usp-waveforms" style="position:absolute;top:0;right:0;">
									<option value="0" selected="selected">Average</option>
									<option value="1">Weak</option>
									<option value="2">Strong</option>
								</select>
							</div>
						</div>
						<div id="filter-usp-buttons">
							<button id="filter-usp-reset">Defaults</button>
						</div>
					</div>
					<div id="filter-websid" class="sundryMsg" style="display:none;">This tab requires the <button class="set-websid">WebSid</button> or the <button class="set-residfp">ReSIDfp</button> emulator.</div>
				</div>
				<div id="stopic-stereo" class="stopic" style="display:none;">
					<?php // Sundry tab: Stereo controls for WebSid ?>
					<div id="stereo-websid">
						<table>
							<tr>
								<td class="stereo-header">
									<span id="stereo-sh1"><b>SID 1</b></span>
								</td>
								<td class="stereo-s1">
									<label class="voice unselectable">Voice 1</label><br />
									<div id="stereo-s1v1-scope" class="stereo-scope"><label class="stereo-letter left unselectable">L</label><input id="stereo-s1v1-slider" type="range" min="0" max="100" value="50" step="1" /><label class="stereo-letter right unselectable">R</label></div>
								</td>
								<td class="stereo-s1">
									<label class="voice unselectable">Voice 2</label><br />
									<div id="stereo-s1v2-scope" class="stereo-scope"><label class="stereo-letter left unselectable">L</label><input id="stereo-s1v2-slider" type="range" min="0" max="100" value="50" step="1" /><label class="stereo-letter right unselectable">R</label></div>
								</td>
								<td class="stereo-s1">
									<label class="voice unselectable">Voice 3</label><br />
									<div id="stereo-s1v3-scope" class="stereo-scope"><label class="stereo-letter left unselectable">L</label><input id="stereo-s1v3-slider" type="range" min="0" max="100" value="50" step="1" /><label class="stereo-letter right unselectable">R</label></div>
								</td>
							</tr>
							<tr>
								<td class="stereo-header">
									<span id="stereo-sh2" class="disabled"><b>SID 2</b></span>
								</td>
								<td class="stereo-s2">
									<label class="disabled voice unselectable">Voice 1</label><br />
									<div id="stereo-s2v1-scope" class="stereo-scope"><label class="disabled stereo-letter left unselectable">L</label><input id="stereo-s2v1-slider" class="disabled" type="range" min="0" max="100" value="50" step="1" disabled="disabled" /><label class="disabled stereo-letter right unselectable">R</label></div>
								</td>
								<td class="stereo-s2">
									<label class="disabled voice unselectable">Voice 2</label><br />
									<div id="stereo-s2v2-scope" class="stereo-scope"><label class="disabled stereo-letter left unselectable">L</label><input id="stereo-s2v2-slider" class="disabled" type="range" min="0" max="100" value="50" step="1" disabled="disabled" /><label class="disabled stereo-letter right unselectable">R</label></div>
								</td>
								<td class="stereo-s2">
									<label class="disabled voice unselectable">Voice 3</label><br />
									<div id="stereo-s2v3-scope" class="stereo-scope"><label class="disabled stereo-letter left unselectable">L</label><input id="stereo-s2v3-slider" class="disabled" type="range" min="0" max="100" value="50" step="1" disabled="disabled" /><label class="disabled stereo-letter right unselectable">R</label></div>
								</td>
							</tr>
							<tr>
								<td class="stereo-header">
									<span id="stereo-sh3" class="disabled"><b>SID 3</b></span>
								</td>
								<td class="stereo-s3">
									<label class="disabled voice unselectable">Voice 1</label><br />
									<div id="stereo-s3v1-scope" class="stereo-scope"><label class="disabled stereo-letter left unselectable">L</label><input id="stereo-s3v1-slider" class="disabled" type="range" min="0" max="100" value="50" step="1" disabled="disabled" /><label class="disabled stereo-letter right unselectable">R</label></div>
								</td>
								<td class="stereo-s3">
									<label class="disabled voice unselectable">Voice 2</label><br />
									<div id="stereo-s3v2-scope" class="stereo-scope"><label class="disabled stereo-letter left unselectable">L</label><input id="stereo-s3v2-slider" class="disabled" type="range" min="0" max="100" value="50" step="1" disabled="disabled" /><label class="disabled stereo-letter right unselectable">R</label></div>
								</td>
								<td class="stereo-s3">
									<label class="disabled voice unselectable">Voice 3</label><br />
									<div id="stereo-s3v3-scope" class="stereo-scope"><label class="disabled stereo-letter left unselectable">L</label><input id="stereo-s3v3-slider" class="disabled" type="range" min="0" max="100" value="50" step="1" disabled="disabled" /><label class="disabled stereo-letter right unselectable">R</label></div>
								</td>
							</tr>
						</table>
						<div class="edit" style="margin-top:6px;padding-right:0;">
							<label class="unselectable" style="position:relative;top:-1px;margin-right:4px;">Mode</label>
							<select id="dropdown-stereo-mode" name="select-stereo-mode" style="position:relative;top:-1px;">
								<option value="-1" selected="selected">No stereo</option>
								<option value="0">Enhance off</option>
								<option value="16384">Low enhance</option>
								<option value="24576">Medium enhance</option>
								<option value="32767">High enhance</option>
							</select>
							<div style="display:inline-block;margin-left:20px;">
								<input type="checkbox" id="stereo-headphones" name="hptoggle" class="unselectable" unchecked /><label for="stereo-headphones" class="unselectable" title="Headphones"><svg id="svg-headphones" height="16" viewBox="0 0 512 512" xmlns="http://www.w3.org/2000/svg"><path d="M256 32C114.52 32 0 146.496 0 288v48a32 32 0 0 0 17.689 28.622l14.383 7.191C34.083 431.903 83.421 480 144 480h24c13.255 0 24-10.745 24-24V280c0-13.255-10.745-24-24-24h-24c-31.342 0-59.671 12.879-80 33.627V288c0-105.869 86.131-192 192-192s192 86.131 192 192v1.627C427.671 268.879 399.342 256 368 256h-24c-13.255 0-24 10.745-24 24v176c0 13.255 10.745 24 24 24h24c60.579 0 109.917-48.098 111.928-108.187l14.382-7.191A32 32 0 0 0 512 336v-48c0-141.479-114.496-256-256-256z"/></svg></label>
							</div>
							<label class="unselectable" style="margin-right:8px;">Reverb</label><input id="stereo-reverb-slider" style="position:relative;top:3px;width:60px;" type="range" min="0" max="100" value="100" step="1" />
						</div>
					</div>
					<?php // Sundry tab: Stereo controls for JSIDPLAY2 ?>
					<div id="stereo-jsidplay2">
						<table>
							<tr>
								<td class="stereo-header">
									<span id="stereo-jp2-bh"><b>Balance</b></span>
								</td>
								<td class="stereo-jp2-b1 stereo-cell">
									<label class="voice unselectable">SID chip 1</label><br />
									<label class="stereo-letter left unselectable">L</label><input id="stereo-jp2-b1-slider" type="range" min="0" max="1" value="0.3" step="0.1" /><label class="stereo-letter right unselectable">R</label>
								</td>
								<td class="stereo-jp2-b2 stereo-cell">
									<label class="voice unselectable">SID chip 2</label><br />
									<label class="stereo-letter left unselectable">L</label><input id="stereo-jp2-b2-slider" type="range" min="0" max="1" value="0.7" step="0.1" /><label class="stereo-letter right unselectable">R</label>
								</td>
								<td class="stereo-jp2-b3 stereo-cell">
									<label class="voice unselectable">SID chip 3</label><br />
									<label class="stereo-letter left unselectable">L</label><input id="stereo-jp2-b3-slider" type="range" min="0" max="1" value="0.5" step="0.1" /><label class="stereo-letter right unselectable">R</label>
								</td>
							</tr>
							<tr>
								<td class="stereo-header">
									<span id="stereo-jp2-dh"><b>Delay</b></span>
								</td>
								<td class="stereo-jp2-d1 stereo-cell">
									<label class="voice unselectable">SID chip 1</label><br />
									<label class="stereo-letter-dense left-dense unselectable">0 ms&nbsp;&nbsp;</label><input id="stereo-jp2-d1-slider" type="range" min="0" max="50" value="10" step="1" /><label class="stereo-letter-dense right unselectable">50</label>
								</td>
								<td class="stereo-jp2-d2 stereo-cell">
									<label class="voice unselectable">SID chip 2</label><br />
									<label class="stereo-letter-dense left-dense unselectable">0 ms&nbsp;&nbsp;</label><input id="stereo-jp2-d2-slider" type="range" min="0" max="50" value="0" step="1" /><label class="stereo-letter-dense right unselectable">50</label>
								</td>
								<td class="stereo-jp2-d3 stereo-cell">
									<label class="voice unselectable">SID chip 3</label><br />
									<label class="stereo-letter-dense left-dense unselectable">0 ms&nbsp;&nbsp;</label><input id="stereo-jp2-d3-slider" type="range" min="0" max="50" value="0" step="1" /><label class="stereo-letter-dense right unselectable">50</label>
								</td>
							</tr>
						</table>
						<div class="edit" style="margin-top:6px;padding-right:0;">
							<label class="unselectable" style="position:relative;top:0;margin-right:4px;">Stereo mode</label>
							<select id="dropdown-jp2-stereo-mode" name="select-jp2-stereo-mode">
								<option value="AUTO" selected="selected">Auto</option>
								<option value="STEREO">Stereo</option>
								<option value="THREE_SID">3SID</option>
							</select>
							<div style="display:inline-block;position:relative;top:2px;margin-left:15px;">
								<input type="checkbox" id="stereo-fake" name="faketoggle" class="unselectable" unchecked /><label for="stereo-fake" class="unselectable">Fake stereo, using</label>
							</div>
							<select id="dropdown-jp2-fake-read" name="select-jp2-fake-read" style="position:relative;left:-13px;">
								<option value="FIRST_SID" selected="selected">1st SID chip</option>
								<option value="SECOND_SID">2nd SID chip</option>
								<option value="THIRD_SID">3rd SID chip</option>
							</select>
						</div>
					</div>
					<?php // Sundry tab: Stereo controls for USBSID-Player in reSIDfp mode ?>
					<div id="stereo-usplayer" style="display:none;">
						<table>
							<tr>
								<td class="stereo-header">
									<span><b>Output</b></span>
								</td>
								<td class="stereo-cell">
									<select id="dropdown-usp-stereo" name="select-usp-stereo">
										<option value="0" selected="selected">Mono</option>
										<option value="1">Stereo</option>
									</select>
								</td>
							</tr>
							<tr>
								<td class="stereo-header">
									<span class="stereo-usp-pan"><b>Multi SID</b></span>
								</td>
								<td class="stereo-cell">
									<label class="stereo-usp-pan unselectable">Layout</label>
									<select id="dropdown-usp-layout" name="select-usp-layout">
										<option value="-1" selected="selected">Tune</option>
										<option value="0">Standard</option>
										<option value="1">L/C/R</option>
										<option value="2">Center first</option>
										<option value="3">Fully centered</option>
									</select>
									<label class="stereo-usp-pan unselectable" style="margin-left:10px;">Mode</label>
									<select id="dropdown-usp-mode" name="select-usp-mode">
										<option value="-1" selected="selected">Tune</option>
										<option value="0">Direct</option>
										<option value="1">Reverse</option>
										<option value="2">Group</option>
										<option value="3">Spread</option>
									</select>
								</td>
							</tr>
							<tr>
								<td class="stereo-header">
									<span class="stereo-usp-pan"><b>Single SID</b></span>
								</td>
								<td class="stereo-cell">
									<select id="dropdown-usp-single" name="select-usp-single">
										<option value="0">Left</option>
										<option value="1" selected="selected">Center</option>
										<option value="2">Right</option>
									</select>
								</td>
							</tr>
							<tr>
								<td class="stereo-header">
									<span><b>Playing</b></span>
								</td>
								<td class="stereo-cell">
									<span id="stereo-usp-playing">No tune playing</span>
								</td>
							</tr>
						</table>
					</div>
					<div id="stereo-message" class="sundryMsg" style="display:none;"><div style="position:relative;top:-4px;"><p>This tab requires the</p><p style="margin-top:14px;"><button class="set-websid">WebSid</button> or <button class="set-residfp">ReSIDfp</button> or <button class="set-jsidplay2">JSIDPlay2</button></p>emulator.</div></div>
				</div>
				<a id="redirect-back" class="redirect continue" href="#" style="display:none"></a>
			</div>
			<div id="slider">
				<div id="slider-button" style="display:none;">
					<button id="get-all-tags" class="rect">Folder</button>
				</div>
			</div>

			<div id="interactive">
				<div id="controls">
					<button id="play-pause" class="button-ctrls button-big button-idle disabled">
						<svg id="play" height="40" viewBox="0 0 48 48"><path d="M-838-2232H562v3600H-838z" fill="none"/><path d="M16 10v28l22-14z"/><path d="M0 0h48v48H0z" fill="none"/></svg>
						<svg id="pause" height="40" viewBox="0 0 48 48" style="display:none;"><path d="M12 38h8V10h-8v28zm16-28v28h8V10h-8z"/><path d="M0 0h48v48H0z" fill="none"/></svg>
					</button>

					<button id="stop" class="button-ctrls button-big button-selected disabled">
						<svg height="40" viewBox="0 0 48 48"><path d="M0 0h48v48H0z" fill="none"/><path d="M12 12h24v24H12z"/></svg>
					</button>
					<div class="divider"></div>
					<div class="button-area">
						<div class="button-tag">Faster</div>
						<button id="faster" class="button-ctrls button-lady button-idle disabled">
							<svg height="28" viewBox="0 0 48 48"><path d="M8 36l17-12L8 12v24zm18-24v24l17-12-17-12z"/><path d="M0 0h48v48H0z" fill="none"/></svg>
						</button>
					</div>
					<div class="divider"></div>
					<?php if (miniPlayer() == 2): // Wider subtune buttons for Chris Abbott ?>
						<div class="button-area">
							<button id="subtune-minus" class="button-ctrls button-lady button-idle disabled">
								<svg height="28" style="position:relative;top:-1px;left:-2px;transform:rotate(90deg);" viewBox="0 0 48 48"><path d="M14.83 16.42l9.17 9.17 9.17-9.17 2.83 2.83-12 12-12-12z"/><path d="M0-.75h48v48h-48z" fill="none"/></svg>
							</button>
						</div>
						<div class="button-area">
							<div class="button-tag" style="position:relative;left:-36px;white-space:nowrap;">&mdash;&mdash; Subtune &mdash;&mdash;</div>
							<div id="subtune-value" class="button-counter disabled" style="position:relative;top:18px;font-size:14px;"></div>
						</div>
						<div class="button-area">
							<button id="subtune-plus" class="button-ctrls button-lady button-idle disabled" style="position:absolute;bottom:0;">
								<svg height="28"  style="position:relative;top:-1px;right:-2px;transform:rotate(90deg);" viewBox="0 0 48 48"><path d="M14.83 30.83l9.17-9.17 9.17 9.17 2.83-2.83-12-12-12 12z"/><path d="M0 0h48v48h-48z" fill="none"/></svg>
							</button>
						</div>
					<?php else : // Normal subtune buttons and also Prev/Next buttons ?>
						<div class="button-area thinner">
							<button id="subtune-plus" class="button-ctrls button-tiny button-idle disabled">
								<svg height="20" viewBox="0 0 48 48"><path d="M14.83 30.83l9.17-9.17 9.17 9.17 2.83-2.83-12-12-12 12z"/><path d="M0 0h48v48h-48z" fill="none"/></svg>
							</button>
							<div id="subtune-value" class="button-counter disabled"></div>
							<button id="subtune-minus" class="button-ctrls button-tiny button-idle disabled">
								<svg height="20" viewBox="0 0 48 48"><path d="M14.83 16.42l9.17 9.17 9.17-9.17 2.83 2.83-12 12-12-12z"/><path d="M0-.75h48v48h-48z" fill="none"/></svg>
							</button>
						</div>
						<div class="divider"></div>
						<div class="button-area">
							<div class="button-tag">Prev</div>
							<button id="skip-prev" class="button-ctrls button-lady button-idle disabled">
								<svg height="28" viewBox="0 0 48 48"><path d="M12 12h4v24h-4zm7 12l17 12V12z"/><path d="M0 0h48v48H0z" fill="none"/></svg>
							</button>
						</div>
						<div class="button-area">
							<div class="button-tag">Next</div>
							<button id="skip-next" class="button-ctrls button-lady button-idle disabled">
								<svg height="28" viewBox="0 0 48 48"><path d="M12 36l17-12-17-12v24zm20-24v24h4V12h-4z"/><path d="M0 0h48v48H0z" fill="none"/></svg>
							</button>
						</div>
					<?php endif ?>
					<div class="divider"></div>
					<div class="button-area">
						<div class="button-tag">Loop</div>
						<button id="loop" class="button-ctrls button-lady button-off disabled">
							<svg width="23" style="enable-background:new 0 0 42 28;position:relative;top:-1px;" version="1.1" viewBox="0 0 90 60"><path d="M80,11H61v14h15v21H14V25h21v11l20-18L35,0v11H10C4.477,11,0,15.477,0,21v29c0,5.523,4.477,10,10,10h70  c5.523,0,10-4.477,10-10V21C90,15.477,85.523,11,80,11z"/><g/><g/><g/><g/><g/><g/><g/><g/><g/><g/><g/><g/><g/><g/><g/></svg>
						</button>
						<input id="volume" type="range" min="0" max="100" value="100" step="1" disabled="disabled" />
						<input id="volume-fm" type="range" min="0" max="100" value="50" step="1" title="FM volume" style="display:none;" />
					</div>
				</div>
				<div id="time"><span id="time-current">0:00</span> <div id="time-bar"><div></div></div> <span id="time-length" style="position:relative;">0:00</span></div>
			</div>

			<div id="songs"<?php if (miniPlayer()) echo ' style="visibility:hidden;"'; ?>>
				<div id="songs-buttons">
					<button id="folder-root" class="button-lady browser-ctrls">
						<svg height="26" viewBox="0 0 48 48"><path d="M12 12h4v24h-4zm7 12l17 12V12z"/><path d="M0 0h48v48H0z" fill="none"/></svg>
					</button>
					<button id="folder-back" class="button-lady browser-ctrls">
						<b style="font-size:18px;position:relative;top:-6px;">..</b>
					</button> <div id="path" class="ellipsis"></div>
					<div id="sort">
						<select id="dropdown-sort" name="sort"><!-- browser.js --></select>
					</div>
				</div>
				<div id="folders" tabindex="0"><div id="kb-marker"></div><table></table>
				</div>
				<img id="loading" class="loading-spinner" src="images/loading.svg" style="display:none;" alt="" />
				<div id="search">
					<div id="search-bar">
						<select id="dropdown-search" name="search-type">
							<option value="#all#" title="Searches in (almost) everything. Filenames, STIL, author, etc.">All</option>
							<option value="fullname" title="Searches in filenames only.">Filename</option>
							<option value="author" title="Typically searches names, handles, or both. No year or affiliation.">Author</option>
							<option value="released" title="Contains year and affiliation.">Released</option>
							<option value="player" title="Searches in the prettified player names.">Player</option>
							<option value="location" title="Searches for a start location, e.g. 16384, 0x4000, or $4000.">Location</option>
							<option value="maximum" title="Searches for a maximum size, e.g. 4095, 0x0FFF, or $0FFF.">Maximum</option>
							<option value="memory" title="Searches for memory usage. Combine load=, init=, play=, start=, end= with pal, ntsc, psid, rsid, nobasic, single. Example: load=$1000 play=$1003 end=$25FF pal nobasic single">Memory</option>
							<option value="type" title='Searches for a SID type, e.g. "rsid" for those types only.'>Type</option>
							<option value="tag" title="Searches for tags. Enclose in quotes to search a tag with spaces between words.">Tags</option>
							<option value="stil" title= "Searches in STIL texts.">STIL</option>
							<option value="rating" title="Searches for your ratings. Use 1 to 5, optionally with minus. For example, typing 3- searches for tunes rated 3 stars or more.">Rating</option>
							<option value="country" title="Searches for composers from a specific country. Only a list of folders is returned here.">Country</option>
							<option value="label" title="Searches in labels, i.e. the name of the primary release.">Label</option>
							<option value="focus" title='Searches for focus letters. Use "basic" or "botb" for B types.'>Focus</option>
							<option value="new" title="Searches for all files and folders included in a specific update version of HVSC or CGSC.">Version</option>
							<option value="latest" title="Searches for the files added in the latest HVSC update by the specified composer. You can also append a different HVSC version, e.g. danko,72.">Latest</option>
							<option value="folders" style="display:none;">Folders</option>
							<option value="gb64" title="Searches for songs made for the specified game.">Game</option>
							<option value="special" style="display:none;">Special</option>
							<option value="composer" style="display:none;">Composer</option>
						</select>
						<form onsubmit="return false;" autocomplete="off">
							<div class="search-wrapper">
								<input type="text" name="search-box" id="search-box" maxlength="64" placeholder="Search..." />
								<img src="images/close.svg" id="search-clear" alt="Clear" />
							</div>
						</form>
						<div id="search-here-container">
							<input type="checkbox" id="search-here" name="shtoggle" class="unselectable" unchecked />
							<label for="search-here" class="unselectable">Here</label>
						</div>
						<button id="search-button" class="medium disabled" disabled>Search</button>
					</div>
					<div id="browser-msg"></div>
				</div>
			</div>
		</div>

		<?php if (!isMobile() && !miniPlayer()): ?>

			<div id="dexter">
				<div id="sites" class="unselectable">
					<div style="float:left;margin-left:1px;text-align:left;">
						<a id="home" href="<?php echo HOST; ?>" target="_top">Home</a>
							<span>&#9642</span>
						<a id="recommended" href="#">Recommended</a>
							<span>&#9642</span>
						<a id="players" href="#">Players</a>
							<span>&#9642</span>
						<a id="forum" href="#">Forum</a>
						<?php if ($maintenance_mode): ?>
							<span id="maintenance">Maintenance mode</span>
						<?php endif ?>
					</div>
					<!--<a href="https://blog.chordian.net/2018/05/12/deepsid/" target="_blank">Blog Post</a>
						<span>&#9642</span>-->
					<a href="https://www.facebook.com/groups/deepsid/" target="_blank">Facebook</a>
						<span>&#9642</span>
					<!--<a href="https://www.lemon64.com/forum/viewtopic.php?t=68056" target="_blank">Lemon64</a>
						<span>&#9642</span>-->
					<a href="https://bsky.app/profile/chordian.bsky.social" target="_blank">Bluesky</a>
						<span>&#9642</span>
					<a rel="me" href="https://mastodon.social/@chordian" target="_blank">Mastodon</a>
						<span>&#9642</span>
					<a href="http://csdb.chordian.net/?type=forums&roomid=14&topicid=129712" target="_blank">CSDb</a>
						<span>&#9642</span>
					<a href="https://github.com/Chordian/deepsid" target="_blank">GitHub</a>
				</div>
				<div id="tabs">
					<div class="tab unselectable" data-topic="profile" id="tab-profile">Profile</div>
					<div class="tab unselectable" data-topic="csdb" id="tab-csdb">CSDb<div id="note-csdb" class="notification csdbcolor"></div></div>
					<div class="tab unselectable" data-topic="gb64" id="tab-gb64">GB64<div id="note-gb64" class="notification gb64color"></div></div>
					<div class="tab unselectable" data-topic="remix" id="tab-remix">Remix<div id="note-remix" class="notification remixcolor"></div></div>
					<div class="tab unselectable" data-topic="player" id="tab-player">Player<div id="note-player" class="notification playercolor"></div></div>
					<div class="tab unselectable" data-topic="stil" id="tab-stil">STIL<div id="note-stil" class="notification stilcolor"></div></div>
					<div class="tab unselectable" data-topic="visuals" id="tab-visuals">Visuals</div>
					<div class="tab right unselectable" data-topic="settings" id="tab-settings" style="width:26px;">
						<svg height="12px" width="12px" style="position:relative;top:-5px;" viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg" xmlns:sketch="http://www.bohemiancoding.com/sketch/ns" xmlns:xlink="http://www.w3.org/1999/xlink"><g fill="none" fill-rule="evenodd" stroke="none" stroke-width="1"><g class="g2" transform="translate(-464.000000, -380.000000)"><g transform="translate(464.000000, 380.000000)"><path d="M17.4,11 C17.4,10.7 17.5,10.4 17.5,10 C17.5,9.6 17.5,9.3 17.4,9 L19.5,7.3 C19.7,7.1 19.7,6.9 19.6,6.7 L17.6,3.2 C17.5,3.1 17.3,3 17,3.1 L14.5,4.1 C14,3.7 13.4,3.4 12.8,3.1 L12.4,0.5 C12.5,0.2 12.2,0 12,0 L8,0 C7.8,0 7.5,0.2 7.5,0.4 L7.1,3.1 C6.5,3.3 6,3.7 5.4,4.1 L3,3.1 C2.7,3 2.5,3.1 2.3,3.3 L0.3,6.8 C0.2,6.9 0.3,7.2 0.5,7.4 L2.6,9 C2.6,9.3 2.5,9.6 2.5,10 C2.5,10.4 2.5,10.7 2.6,11 L0.5,12.7 C0.3,12.9 0.3,13.1 0.4,13.3 L2.4,16.8 C2.5,16.9 2.7,17 3,16.9 L5.5,15.9 C6,16.3 6.6,16.6 7.2,16.9 L7.6,19.5 C7.6,19.7 7.8,19.9 8.1,19.9 L12.1,19.9 C12.3,19.9 12.6,19.7 12.6,19.5 L13,16.9 C13.6,16.6 14.2,16.3 14.7,15.9 L17.2,16.9 C17.4,17 17.7,16.9 17.8,16.7 L19.8,13.2 C19.9,13 19.9,12.7 19.7,12.6 L17.4,11 L17.4,11 Z M10,13.5 C8.1,13.5 6.5,11.9 6.5,10 C6.5,8.1 8.1,6.5 10,6.5 C11.9,6.5 13.5,8.1 13.5,10 C13.5,11.9 11.9,13.5 10,13.5 L10,13.5 Z"/></g></g></g></svg>
					</div>
					<?php if ($is_admin): ?>
						<div class="tab right unselectable" data-topic="admin" id="tab-admin" style="color:var(--color-text-csdb-direct);">Admin</div>
					<?php endif ?>
					<div class="tab right unselectable" data-topic="changes" id="tab-changes" style="width:80px;">Changes</div>
					<div class="tab right unselectable" data-topic="faq" id="tab-faq">FAQ</div>
					<div class="tab right unselectable" data-topic="about" id="tab-about">About</div>
				</div>
				<?php if ($is_admin): ?>
					<div id="sticky-admin"><h2 style="margin-top:0;">Admin</h2>
						<div class="admin-cat-buttons">
							<button class="admin-cat-button ac-sid button-off" data-category="sid">SID</button>
							<button class="admin-cat-button ac-logs button-on" data-category="logs">Logs</button>
							<button class="admin-cat-button ac-settings button-off" data-category="settings">Set</button>
							<button class="admin-cat-button ac-scripts button-off" data-category="scripts">PHP</button>
							<button class="admin-cat-button ac-test button-off" data-category="test">Test</button>
							<button class="admin-cat-button ac-notes button-off" data-category="notes">Note</button>
							<button id="adminer" data-category="db">Adminer<img src="images/external_link.svg" alt="" /></button>
						</div>
					</div>
				<?php endif ?>
				<div id="sticky-csdb"><h2 style="margin-top:0;">CSDb</h2></div>
				<div id="sticky-gb64"><h2 style="margin-top:0;">GameBase64</h2></div>
				<div id="sticky-remix"><h2 style="margin-top:0;">Remix64</h2></div>
				<div id="sticky-player"><h2 style="margin-top:0;">Players / Editors</h2></div>
				<div id="sticky-stil"><h2 style="margin-top:0;">STIL / Lyrics</h2></div>
				<div id="sticky-visuals"><h2 style="margin-top:0;">Visuals</h2>
					<div class="visuals-buttons" data-selected-visual="">
						<button class="visuals-button icon-piano button-off" data-visual="piano">Piano</button>
						<button class="visuals-button icon-graph button-on" data-visual="graph">Graph</button>
						<button class="visuals-button icon-memory button-on" data-visual="memory">Memo</button>
						<button class="visuals-button icon-stats button-on" data-visual="stats">Stats</button>
					</div>
					<img class="waveform-colors" src="images/waveform_colors.png" alt="Waveform Colors" />
					<div id="sticky-right-buttons">
						<span id="visuals-toggle">
							<label for="tab-visuals-toggle" class="unselectable" style="margin-right:1px;">Enabled</label>
							<button id="tab-visuals-toggle" class="button-edit button-toggle button-on">On</button>
							<span class="viz-warning viz-msg-enable" style="position:relative;top:-1px;"> <img src="images/composer_arrowleft.svg" style="position:relative;top:5px;height:18px;" alt="" /> Click this to enable the visuals</span>
						</span>
						<span id="memory-lc">
							<label for="memory-lc-toggle" class="unselectable" style="margin-right:1px;">Lower case C64 font</label>
							<button id="memory-lc-toggle" class="button-edit button-toggle button-on">On</button>
						</span>
					</div>
				</div>
				<div id="page" tabindex="0">

					<div id="topic-visuals" class="topic ext" style="display:none;">
						<div id="visuals-piano" class="visuals" style="display:none;">
							<div class="edit" style="height:42px;width:683px;">
								<label class="unselectable" style="margin-right:2px;">Emulator</label>
								<button class="button-edit button-radio button-off viz-emu viz-resid" data-group="viz-emu" data-emu="resid">ReSID</button>
								<button class="button-edit button-radio button-off viz-emu viz-jsidplay2" data-group="viz-emu" data-emu="jsidplay2">JSIDPl2</button>
								<button class="button-edit button-radio button-off viz-emu viz-websid" data-group="viz-emu" data-emu="websid">WebSid</button>
								<button class="button-edit button-radio button-off viz-emu viz-legacy" data-group="viz-emu" data-emu="legacy">Legacy</button>
								<button class="button-edit button-radio button-off viz-emu viz-hermit" data-group="viz-emu" data-emu="hermit">Hermit</button>
								<button class="button-edit button-radio button-off viz-emu viz-usplayfp" data-group="viz-emu" data-emu="usplayfp">ReSIDfp</button>
								<span class="viz-warning viz-msg-emu" style="position:relative;top:-1px;"> <img src="images/composer_arrowleft.svg" style="position:relative;top:5px;height:18px;" alt="" /> You need one of these</span>
								<span class="viz-warning viz-msg-buffer" style="position:relative;top:-1px;">Decrease if too slow <img src="images/composer_arrowright.svg" style="position:relative;top:4px;height:18px;" alt="" /></span>
								<div class="viz-buffer">
									<label for="dropdown-piano-buffer" class="dropdown-buffer-label unselectable">Buffer size</label>
									<select id="dropdown-piano-buffer" class="dropdown-buffer">
										<!--<option value="256">256</option>
										<option value="512">512</option>-->
										<option value="1024">1024</option>
										<option value="2048">2048</option>
										<option value="4096">4096</option>
										<option value="8192">8192</option>
										<option value="16384" selected="selected">16384</option>
									</select>
								</div>
							</div>
							<div class="edit" style="height:42px;width:683px;">
								<button id="piano-gate" class="button-edit button-toggle button-on">On</button>
								<label for="piano-gate" class="unselectable">Gate bit</label>
								<button id="piano-noise" class="button-edit button-toggle button-on">On</button>
								<label for="piano-noise" class="unselectable">Noise waveform</label>
								<button id="piano-slow" class="button-edit button-toggle button-off">Off</button>
								<label for="piano-slow" class="unselectable">Slow speed</label>
								<span id="piano-combine-area" style="float:right;">
									<label for="piano-combine" class="unselectable" style="margin-right:1px;">Combine into top piano</label>
									<button id="piano-combine" class="button-edit button-toggle button-off">Off</button>
									<span>2SID</span>
								</span>
							</div>
							<?php require_once("php/piano.php"); ?>
							<h3 style="display:inline-block;margin-top:16px;">Help</h3><button id="info-piano-button" style="position:relative;top:-2px;left:8px;width:60px;">SHOW</button>
							<div id="info-piano-text" style="display:none;">
								<p>
									If the playback is choppy, try increasing the buffer size. Smaller values mean faster and
									smoother updating (1024 is the lowest possible) but also require a fast computer with a nifty web browser.
								</p>
								<p>
									The piano is always updated as fast as possible when using the normal WebSid emulator, regardless of buffer
									size. However, larger buffer sizes may introduce flickering notes. Decrease the buffer size to avoid this.
								</p>
								<p>
									The top right waveform legend explains the colors of notes on the keyboards. Red is pulse,
									green is triangle and blue is sawtooth. Gray is noise. Waveforms may be combined, but 31, 61
									and 71 are only audible on the 8580 SID chip.
								</p>
								<p>
									The numbers above the bars are <a href="https://simple.wikipedia.org/wiki/Hexadecimal_numeral_system" target="_blank">hexadecimal</a>.
									Pulse width has 12 bits and goes from 0 to 4095.
									The triangle indicates that it's most audible in the middle. The filter cutoff has 11 bits
									and thus goes from 0 to 2047.
								</p>
								<p>
									The small yellow bar is the filter resonance. It can go from 0 to 15 (maximum resonance).
									Resonance is a peaking effect which emphasizes frequency components at the cutoff frequency
									of the filter, causing a sharper sound.
								</p>
								<p>
									RM is ring modulation (non-harmonic overtones) and HS is hard synchronization (complex
									harmonic structures). Both effects require two voices &ndash; the previous voice as the
									carrier and the current voice as the modulator.
								</p>
								<p>
									Sometimes the use of gate bit (i.e. when the piano key is depressed then later released) make
									notes too quick to sense, or it may in some cases even hide them. Turning it off with the
									toggle button in top can amend this.
								</p>
								<p>
									Click the green buttons to toggle voices ON or OFF. You can also type
									<code>1</code>, <code>2</code> and <code>3</code> or alternatively <code>q</code>, <code>w</code>
									and <code>e</code>. (You can also use <code>4</code> and <code>r</code> for digi if you are using
									legacy WebSid, but it is not reflected on this page.)
								</p>
								<p>
									2SID and 3SID tunes are supported. Each keyboard will automatically combine
									to host an entire chip (i.e. 3 voices). The square voice buttons will toggle entire SID
									chips ON or OFF when playing these types of tunes.
								</p>
								<p>If you want to "solo" a voice/chip, hold down <code>Shift</code> while pressing the hotkey.</p>
							</div>
						</div>

						<div id="visuals-graph" class="visuals" style="display:none;">
							<div class="edit" style="height:42px;width:683px;">
								<label class="unselectable" style="margin-right:2px;">Emulator</label>
								<button class="button-edit button-radio button-off viz-emu viz-resid" data-group="viz-emu" data-emu="resid">ReSID</button>
								<button class="button-edit button-radio button-off viz-emu viz-jsidplay2" data-group="viz-emu" data-emu="jsidplay2">JSIDPl2</button>
								<button class="button-edit button-radio button-off viz-emu viz-websid" data-group="viz-emu" data-emu="websid">WebSid</button>
								<button class="button-edit button-radio button-off viz-emu viz-legacy" data-group="viz-emu" data-emu="legacy">Legacy</button>
								<button class="button-edit button-radio button-off viz-emu viz-hermit" data-group="viz-emu" data-emu="hermit">Hermit</button>
								<button class="button-edit button-radio button-off viz-emu viz-usplayfp" data-group="viz-emu" data-emu="usplayfp">ReSIDfp</button>
								<span class="viz-warning viz-msg-emu" style="position:relative;top:-1px;"> <img src="images/composer_arrowleft.svg" style="position:relative;top:5px;height:18px;" alt="" /> You need one of these</span>
								<span class="viz-warning viz-msg-buffer" style="position:relative;top:-1px;">Decrease if too slow <img src="images/composer_arrowright.svg" style="position:relative;top:4px;height:18px;" alt="" /></span>
								<div class="viz-buffer">
									<label for="dropdown-graph-buffer" class="dropdown-buffer-label unselectable">Buffer size</label>
									<select id="dropdown-graph-buffer" class="dropdown-buffer">
										<!--<option value="256">256</option>
										<option value="512">512</option>-->
										<option value="1024">1024</option>
										<option value="2048">2048</option>
										<option value="4096">4096</option>
										<option value="8192">8192</option>
										<option value="16384" selected="selected">16384</option>
									</select>
								</div>
							</div>
							<div class="edit" style="height:42px;width:683px;">
								<button id="graph-pw" class="button-edit button-toggle button-off">Off</button>
								<label for="graph-pw" class="unselectable">Pulse coat</label>
								<button id="graph-mods" class="button-edit button-toggle button-on">On</button>
								<label for="graph-mods" class="unselectable">Modulations</label>
								<span style="float:right;">
									<label class="unselectable" style="margin-right:2px;">Layout</label>
									<button class="button-edit button-icon button-left button-on viz-layout viz-cols" data-group="viz-layout"><img src="images/visuals_graph_bold.svg" alt="" /></button><button
										class="button-edit button-icon button-right button-off viz-layout viz-rows" data-group="viz-layout"><img src="images/visuals_graph_bold.svg" style="transform:rotate(90deg);" alt="" /></button>
								</span>
							</div>
							<div id="graph">
								<div id="graph0" class="graph-area"></div>
								<div id="graph1" class="graph-area"></div>
								<div id="graph2" class="graph-area"></div>
								<div id="graph3" class="graph-area"></div>
								<div id="graph4" class="graph-area"></div>
								<div id="graph5" class="graph-area"></div>
								<div id="graph6" class="graph-area"></div>
								<div id="graph7" class="graph-area"></div>
								<div id="graph8" class="graph-area"></div>
							</div>
						</div>

						<div id="visuals-memory" class="visuals" style="display:none;">
							<div class="edit sid-info sid-info-left">
								<div class="label">Player size</div><span class="si si-size"></span><br />
								<div class="label">Load address</div><span class="si si-load"></span><br />
								<div class="label">Init address</div><span class="si si-init"></span><br />
								<div class="label">Play address</div><span class="si si-play"></span><br />
								<div class="label">Default subtune</div><span class="si si-subtune"></span>
							</div>
							<div class="edit sid-info sid-info-right">
								<div class="label">SID file type</div><span class="si si-type"></span><br />
								<div class="label">Target system</div><span class="si si-enc"></span><br />
								<div class="label">Playback mode</div><span class="si si-pace"></span><br />
								<div class="label">SID model</div><span class="si si-model"></span><br />
								<div class="label">SID addresses</div><span class="si si-sid"></span>
							</div>
							<div class="monitor">
								<table id="block-memory">
									<tr>
										<td class="block-info">
											<b>Zero Page</b><br />$0000-$00FF</td>
										<td class="block-data block-zp"></td>
									</tr>
									<tr>
										<td class="block-info">
											<b>Player Block</b><br />
											<span id="player-addr"></span>
											<button class="player-to-left disabled">
												<svg height="24" viewBox="0 0 48 48" xmlns="http://www.w3.org/2000/svg"><path d="M30.83 32.67l-9.17-9.17 9.17-9.17-2.83-2.83-12 12 12 12z"/><path d="M0-.5h48v48h-48z" fill="none"/></svg>
											</button>
											<button class="player-to-right" style="margin-left:4px;">
												<svg height="24" viewBox="0 0 48 48" xmlns="http://www.w3.org/2000/svg"><path d="M17.17 32.92l9.17-9.17-9.17-9.17 2.83-2.83 12 12-12 12z"/><path d="M0-.25h48v48h-48z" fill="none"/></svg>
											</button>
										</td>
										<td class="block-data block-player"></td>
									</tr>
								</table>
							</div>
						</div>

						<div id="visuals-stats" class="visuals" style="display:none;">
							<table id="table-stats">
								<tr>
									<th class="stats-bg stats-1">Voice 1<button id="stats-solo-1" class="stats-solo button-edit button-toggle button-off">Solo</button><div id="stats-h-1"><span></span></div></th>
									<th class="stats-bg stats-2">Voice 2<button id="stats-solo-2" class="stats-solo button-edit button-toggle button-off">Solo</button><div id="stats-h-2"><span></span></div></th>
									<th class="stats-bg stats-3">Voice 3<button id="stats-solo-3" class="stats-solo button-edit button-toggle button-off">Solo</button><div id="stats-h-3"><span></span></div></th>
								</tr>
								<tr>
									<td class="stats-bg stats-1">
										<div id="stats-v1-1-V">Probably uses vibrato (or slide)<span></span></div>
										<div id="stats-v1-3-P">Repeatedly changes pulse width<span></span></div>

										<div id="stats-v1-4-1" class="stats-space">Uses $1x waveform (triangle)<span></span></div>
										<div id="stats-v1-4-2">Uses $2x waveform (sawtooth)<span></span></div>
										<div id="stats-v1-4-3">Uses $3x waveform (tri+saw)<span></span></div>
										<div id="stats-v1-4-4">Uses $4x waveform (pulse)<span></span></div>
										<div id="stats-v1-4-5">Uses $5x waveform (tri+pulse)<span></span></div>
										<div id="stats-v1-4-6">Uses $6x waveform (saw+pulse)<span></span></div>
										<div id="stats-v1-4-7">Uses $7x waveform (tri+saw+pulse)<span></span></div>
										<div id="stats-v1-4-8">Uses $8x waveform (noise)<span></span></div>

										<div id="stats-v1-4-T" class="stats-space">Uses the test bit<span></span></div>
										<div id="stats-v1-4-X">Uses an illegal waveform<span></span></div>

										<div id="stats-v1-4-H" class="stats-space">Uses hard synchronization<span></span></div>
										<div id="stats-v1-4-R">Uses ring modulation<span></span></div>
										<div id="stats-v1-4-M">Uses both combined<span></span></div>

										<div id="stats-v1-6-A" class="stats-space">Repeatedly changes the ADSR<span></span></div>
									</td>
									<td class="stats-bg stats-2">
										<div id="stats-v2-1-V">Probably uses vibrato (or slide)<span></span></div>
										<div id="stats-v2-3-P">Repeatedly changes pulse width<span></span></div>

										<div id="stats-v2-4-1" class="stats-space">Uses $1x waveform (triangle)<span></span></div>
										<div id="stats-v2-4-2">Uses $2x waveform (sawtooth)<span></span></div>
										<div id="stats-v2-4-3">Uses $3x waveform (tri+saw)<span></span></div>
										<div id="stats-v2-4-4">Uses $4x waveform (pulse)<span></span></div>
										<div id="stats-v2-4-5">Uses $5x waveform (tri+pulse)<span></span></div>
										<div id="stats-v2-4-6">Uses $6x waveform (saw+pulse)<span></span></div>
										<div id="stats-v2-4-7">Uses $7x waveform (tri+saw+pulse)<span></span></div>
										<div id="stats-v2-4-8">Uses $8x waveform (noise)<span></span></div>

										<div id="stats-v2-4-T" class="stats-space">Uses the test bit<span></span></div>
										<div id="stats-v2-4-X">Uses an illegal waveform<span></span></div>

										<div id="stats-v2-4-H" class="stats-space">Uses hard synchronization<span></span></div>
										<div id="stats-v2-4-R">Uses ring modulation<span></span></div>
										<div id="stats-v2-4-M">Uses both combined<span></span></div>

										<div id="stats-v2-6-A" class="stats-space">Repeatedly changes the ADSR<span></span></div>
									</td>
									<td class="stats-bg stats-3">
										<div id="stats-v3-1-V">Probably uses vibrato (or slide)<span></span></div>
										<div id="stats-v3-3-P">Repeatedly changes pulse width<span></span></div>

										<div id="stats-v3-4-1" class="stats-space">Uses $1x waveform (triangle)<span></span></div>
										<div id="stats-v3-4-2">Uses $2x waveform (sawtooth)<span></span></div>
										<div id="stats-v3-4-3">Uses $3x waveform (tri+saw)<span></span></div>
										<div id="stats-v3-4-4">Uses $4x waveform (pulse)<span></span></div>
										<div id="stats-v3-4-5">Uses $5x waveform (tri+pulse)<span></span></div>
										<div id="stats-v3-4-6">Uses $6x waveform (saw+pulse)<span></span></div>
										<div id="stats-v3-4-7">Uses $7x waveform (tri+saw+pulse)<span></span></div>
										<div id="stats-v3-4-8">Uses $8x waveform (noise)<span></span></div>

										<div id="stats-v3-4-T" class="stats-space">Uses the test bit<span></span></div>
										<div id="stats-v3-4-X">Uses an illegal waveform<span></span></div>

										<div id="stats-v3-4-H" class="stats-space">Uses hard synchronization<span></span></div>
										<div id="stats-v3-4-R">Uses ring modulation<span></span></div>
										<div id="stats-v3-4-M">Uses both combined<span></span></div>

										<div id="stats-v3-6-A" class="stats-space">Repeatedly changes the ADSR<span></span></div>
									</td>
								</tr>
							</table>
							<table id="table-global-stats">
								<tr>
									<th colspan="2">Global</th>
								</tr>
								<tr>
									<td>
										<div id="stats-global-C">Repeatedly changes filter cutoff<span></span></div>

										<div id="stats-global-1" class="stats-space">Uses filtering in voice 1<span></span></div>
										<div id="stats-global-2">Uses filtering in voice 2<span></span></div>
										<div id="stats-global-3">Uses filtering in voice 3<span></span></div>

										<div id="stats-global-R" class="stats-space">Repeatedly changes filter resonance<span></span></div>
										<div id="stats-global-O">Uses resonance values other than 0 or F<span></span></div>

										<div id="stats-global-V" class="stats-space">Repeatedly changes volume<span></span></div>
									</td>
									<td>
										<div id="stats-fmode-1">Uses $1x filter mode (Low-Pass)<span></span></div>
										<div id="stats-fmode-2">Uses $2x filter mode (Band-Pass)<span></span></div>
										<div id="stats-fmode-3">Uses $3x filter mode (LP+BP)<span></span></div>
										<div id="stats-fmode-4">Uses $4x filter mode (High-Pass)<span></span></div>
										<div id="stats-fmode-5">Uses $5x filter mode (LP+HP)<span></span></div>
										<div id="stats-fmode-6">Uses $6x filter mode (BP+HP)<span></span></div>
										<div id="stats-fmode-7">Uses $7x filter mode (LP+BP+HP)<span></span></div>

										<div id="stats-global-M" class="stats-space">Mutes voice 3<span></span></div>
										<div id="stats-global-I">Sets the external input bit<span></span></div>
									</td>
								</tr>
							</table>
							<div id="stats-notes">
								<h3 style="display:inline-block;margin:0;">Notes</h3>
								<p style="margin-top:10px;">Use the smallest buffer size (1024) for best effect. Especially the vibrato detector needs this.</p>
								<p>Lines detecting repeated changes typically requires about four unique values to occur.</p>
								<p>Using illegal waveform to lock noise, then unlock it with test bit, can be used to create <a href="//deepsid.chordian.net/?file=SID%20Happens/2020/Example_Test_Bit_Noise.sid">unique sounds</a>.</p>
								<p>Only the first SID chip is examined.</p>
							</div>
						</div>

					</div>

					<div id="topic-profile" class="topic ext" style="display:none;"></div>

					<div id="topic-csdb" class="topic ext" style="display:none;">
						<p>This tab will show release lists and pages from CSDb as you click SID files.</p>
						<p>
							CSDb, short for <a href="https://csdb.dk/help.php?section=intro" target="_blank">The Commodore
							64 Scene Database</a>, is the largest and most comprehensive database about C64 releases
							pertaining to the demo scene. It's where all the cool dudes go to hang out.
						</p>
						<br />
						<p>
							<i>This does not work in
							<a href="http://www.c64music.co.uk/" target="_blank">Compute's Gazette SID Collection</a>.</i>
						</p>
					</div>

					<div id="topic-gb64" class="topic ext" style="display:none;">
						<p>This tab will show links to game entries in GameBase64 as you click SID files that were
							used in at least one C64 game, released or unreleased (these are listed as a preview).</p>
						<p>
							<a href="https://gb64.com/" target="_blank">GameBase64</a> is a large database
							for C64 games with credits, details and screenshots.
						</p>
						<br />
						<p>
							<i>This does not work in
							<a href="http://www.c64music.co.uk/" target="_blank">Compute's Gazette SID Collection</a>.</i>
						</p>
					</div>

					<div id="topic-player" class="topic ext" style="display:none;">
						<p>If available, this tab will show information about the editor/player that made the song.</p>
					</div>

					<div id="topic-stil" class="topic ext" style="display:none;">
						<p>This tab will sometimes show one of two things depending on the SID collection you're browsing.
							It will display the same contents as the first tab in the box just above the player controls.
						</p>

						<h3>STIL</h3>
						<p>
							If you're clicking a song in the <b>High Voltage SID Collection</b> that has a STIL entry, this will be
							shown here as well as in the box. Any subtunes mentioned have green buttons that you can click.
						</p>
						<p>
							STIL stands for <i>SID Tune Information List</i> and contains information beyond the standard
							<b>TITLE</b>, <b>AUTHOR</b>, and <b>RELEASED</b> fields. This includes cover information,
							interesting facts, useless trivia, comments by the composers themselves, etc. The STIL, though,
							is limited to factual data and does not try to provide an encyclopedia about every original artist.
						</p>
						<p>
							For more information about STIL, please refer to <a href="https://www.hvsc.c64.org/download/C64Music/DOCUMENTS/STIL.faq" target="_blank">this FAQ</a>.
						</p>

						<h3>Lyrics</h3>
						<p>
							If you're clicking a song in <b>Compute's Gazette SID Collection</b> that has lyrics, this will
							be shown here and in the box.
						</p>
						<p>
							Technically, lyrics are always added in a separate WDS file that accompanies the MUS file that
							contains the actual music data. However, not all MUS files have a WDS file. Roughly one third
							of the MUS files in the collection have lyrics.
						</p>
					</div>

					<div id="topic-remix" class="topic ext" style="display:none;">
						<p>If you click a SID file that has been remixed into modern forms, this tab will show
							those entries from Remix64.</p>
						<p>
							<a href="http://www.remix64.com/" target="_blank">Remix64</a> is a portal to the unified world
								of Commodore 64 and Amiga music remixing, containing news, reviews, charts and chat. Remixes
								can be uploaded and rated here. It's maintained by Markus Klein, also known as
								<a href="//deepsid.chordian.net/?file=/MUSICIANS/L/LMan/">LMania</a>.
						</p>
						<br />
						<p>
							<i>This does not work in
							<a href="http://www.c64music.co.uk/" target="_blank">Compute's Gazette SID Collection</a>.</i>
						</p>
					</div>

					<div id="topic-settings" class="topic ext" style="display:none;">
						<h2>Settings</h2>
						<?php if (!$user_id) : ?>
							<i>If you register and log in, you can adjust your settings here.</i>
						<?php else : ?>
							<p>Changing a setting here will save it immediately.</p>
							<div class="edit">

								<h3>Properties</h3>

								<label for="old-password" class="unselectable" style="margin:0 2px 0 0;">Change old </label>
								<input type="password" name="old-password" id="old-password" maxlength="32" />
								<label for="new-password" class="unselectable" style="margin: 0 2px;">password to</label>
								<input type="password" name="new-password" id="new-password" maxlength="32" />
								<label for="new-password" class="unselectable" style="margin: 0 6px 0 2px;">instead</label>
								<button id="new-password-button" class="medium disabled">Go</button>
								<b id="new-password-msg" style="display:none;font-size:12px;margin-left:6px;"></b>

								<div class="space"></div>

								<button id="export" class="medium">Export</button>
								<label for="export" class="unselectable">Click this button to export your ratings to
									a <b>CSV file</b> that can be loaded into e.g. Excel</label>

								<div class="space splitline"></div>

								<h3>Defaults</h3>

								<button id="setting-first-subtune" class="button-edit button-toggle button-off">Off</button>
								<label for="setting-first-subtune" class="unselectable">Always start at the <b>first subtune</b> in a song instead of the default set by HVSC</label>

								<div class="space"></div>

								<button id="setting-primary-release" class="button-edit button-toggle button-off">Off</button>
								<label for="setting-primary-release" class="unselectable">Show <b>primary release</b> in the CSDb and GB64 tabs when this factoid has been defined for the song</label>

								<div class="space splitline"></div>

								<h3>Auto-progress</h3>
								<p>Determine what will happen when a tune has finished playing.</p>

								<button id="setting-delay-next" class="button-edit button-toggle button-off">Off</button>
								<label for="setting-delay-next" class="unselectable">Auto-progress should <b>stop and delay</b> playing the next song or subtune for</label>
								<input type="text" name="delay-duration" id="delay-duration" maxlength="5" onkeypress="main.numericInput(event)" />
								<label for="delay-duration" style="margin-left:-13px;">milliseconds</label>

								<div class="space"></div>

								<button id="setting-skip-tune" class="button-edit button-toggle button-off">Off</button>
								<label for="setting-skip-tune" class="unselectable">Auto-progress should proceed to the <b>next song</b> instead of the next subtune</label>

								<div class="space"></div>

								<button id="setting-mark-tune" class="button-edit button-toggle button-off">Off</button>
								<label for="setting-mark-tune" class="unselectable">Auto-progress should <b>select and center</b> the next song as it proceeds to it</label>

								<div class="space"></div>

								<button id="setting-skip-bad" class="button-edit button-toggle button-off">Off</button>
								<label for="setting-skip-bad" class="unselectable">Auto-progress should automatically skip the songs I have rated <b>two stars or less</b></label>

								<!--div class="space"></div>

								<button id="setting-skip-long" class="button-edit button-toggle button-off">Off</button>
								<label for="setting-skip-long" class="unselectable">Auto-progress should leave for the next song if playing for <b>more than ten minutes</b></label>-->

								<div class="space"></div>

								<button id="setting-skip-short" class="button-edit button-toggle button-off">Off</button>
								<label for="setting-skip-short" class="unselectable">Auto-progress should automatically skip songs and subtunes that lasts <b>less than ten seconds</b></label>

								<div class="space splitline"></div>

								<h3>Factoids</h3>
								<p>Factoids let you choose which extra information is shown in each SID row.</p>

								<div class="factoid-box">
									<label for="dropdown-settings-factoid-top" class="dropdown-factoid-label unselectable">Inline factoid</label>
									<select id="dropdown-settings-factoid-top" class="dropdown-factoid">
										<option value="0">Nothing / Upload date</option>
										<option value="2">Song Length</option>
										<option value="3">Type (PSID/RSID) + version</option>
										<option value="4">Compatibility (e.g. BASIC)</option>
										<option value="5">Clock speed (PAL/NTSC)</option>
										<option value="6">SID model (6581/8580)</option>
										<option value="7">Size in bytes (decimal)</option>
										<option value="8">Start and end address (hex)</option>
										<option value="9">HVSC/CGSC update version</option>
										<option value="11">Number of CSDb entries</option>
										<option value="12">Primary release (label)</option>
										<?php if ($is_admin): ?>
											<option class="factoid-admin" value="1000">Database ID</option>
											<option class="factoid-admin" value="1001">SID ID on CSDb</option>
										<?php endif ?>
									</select>
								</div><span class="factoid-more">Shown on the first line between the SID title and rating stars.</span>

								<div class="space"></div>

								<div class="factoid-box">
									<label for="dropdown-settings-factoid-bottom" class="dropdown-factoid-label unselectable">Detail factoid</label>
									<select id="dropdown-settings-factoid-bottom" class="dropdown-factoid">
										<option value="0">Nothing / Upload date</option>
										<option value="1">Show tags</option>
										<option value="2">Song Length</option>
										<option value="3">Type (PSID/RSID) + version</option>
										<option value="4">Compatibility (e.g. BASIC)</option>
										<option value="5">Clock speed (PAL/NTSC)</option>
										<option value="6">SID model (6581/8580)</option>
										<option value="7">Size in bytes (decimal)</option>
										<option value="8">Start and end address (hex)</option>
										<option value="9">HVSC/CGSC update version</option>
										<option value="11">Number of CSDb entries</option>
										<option value="12">Primary release (label)</option>
										<?php if ($is_admin): ?>
											<option class="factoid-admin" value="1000">Database ID</option>
											<option class="factoid-admin" value="1001">SID ID on CSDb</option>
										<?php endif ?>
									</select>
								</div><span class="factoid-more">Shown on the second line at the far right. Only this factoid can display tags.</span>

								<div class="space splitline"></div>

								<h3>SID handler
									<select id="dropdown-settings-emulator" name="select-settings-emulator">
										<option value="resid">reSID (BETA)</option>
										<!--<option value="resid">reSID (WebSidPlay)</option>-->
										<option value="jsidplay2">JSIDPlay2</option>
										<option value="websid">WebSid emulator</option>
										<option value="legacy">WebSid (Legacy)</option>
										<option value="hermit">Hermit's (+FM)</option>
										<option value="usplayfp">reSIDfp (usPlayer)</option>
										<!-- <option value="webusb">WebUSB (Hermit)</option> -->
										<option value="asid">ASID (MIDI)</option>
										<option value="usplayer">USBSID-Player</option>
										<option value="youtube">YouTube videos</option>
										<option value="download">Download SID file</option>
										<option value="silence">No SID handler</option>
									</select>
								</h3>

								<p>These are settings that applies to the currently selected SID handler.</p>

								<h4>Buffer size</h4>
								<p>If the currently selected SID handler supports it, you can change its buffer size here.
									Higher values can reduce stuttering or eliminate it entirely.
									However, some emulators also update the <b>Visuals</b> tab slowly when using higher values.
								</p>

								<select id="dropdown-settings-buffer" class="dropdown-buffer">
									<!--<option value="256">256</option>
									<option value="512">512</option>-->
									<option value="1024">1024</option>
									<option value="2048">2048</option>
									<option value="4096">4096</option>
									<option value="8192">8192</option>
									<option value="16384" selected="selected">16384</option>
								</select>
								<label for="dropdown-settings-buffer" class="dropdown-buffer-label unselectable">Buffer size <span id="settings-emu-msg" style="display:none;">for <span id="settings-emu-type">?</span> emulator<span></label>

								<h4>Advanced settings</h4>
								<p>This section will change if you select a different SID handler.</p>
								<div class="settings-advanced-resid settings-advanced-websid settings-advanced-legacy settings-advanced-hermit settings-advanced-asid settings-advanced-usplayfp settings-advanced-youtube settings-advanced-download settings-advanced-silence settings-advanced">
									<label class="dropdown-unstyled-label unselectable">There are no advanced settings for this SID handler.</label>
								</div>
								<div class="settings-advanced-usplayer settings-advanced">
									<select id="dropdown-adv-usplayer-mode" class="dropdown-unstyled">
										<option value="webusb" selected="selected">WebUSB (USBSID-Pico)</option>
										<option value="serial">Web Serial (USBSID-Pico)</option>
										<option value="asid">ASID (MIDI)</option>
										<option value="sendsid">SendSID (onboard player)</option>
										<option value="audio">reSIDfp (no hardware)</option>
									</select>
									<label for="dropdown-adv-usplayer-mode" class="dropdown-unstyled-label unselectable">Mode</label>

									<div class="space"></div>

									<p>The first four modes play the tune on real or cloned SID chips. <b>WebUSB</b> and
										<b>Web Serial</b> talk to a
										<a href="https://github.com/LouDnl/USBSID-Pico" target="_blank">USBSID-Pico</a>
										board, <b>ASID</b> sends the register writes over MIDI to any ASID capable
										device, and <b>SendSID</b> hands the file to the board's own onboard player.
										Web Serial is the one to use in a browser without WebUSB, such as Firefox.</p>
									<p><b>reSIDfp</b> synthesises the sound in this page and needs no hardware at all.
										It is also available as a SID handler of its own: <b>reSIDfp (usPlayer)</b>.</p>
									<p>The mode can also be chosen in top. Changing it reloads the page, as changing
										the SID handler itself does.</p>
								</div>
								<div class="settings-advanced-jsidplay2 settings-advanced">
									<select id="dropdown-adv-jsidplay2-defemu" class="dropdown-unstyled">
										<option value="RESID" selected="selected">reSID</option>
										<option value="RESIDFP">reSIDfp</option>
									</select>
									<label for="dropdown-adv-jsidplay2-defemu" class="dropdown-unstyled-label unselectable">Default emulation</label>

									<select id="dropdown-adv-jsidplay2-sampmethod" class="dropdown-unstyled" style="margin-left:10px;">
										<option value="DECIMATE" selected="selected">Decimate</option>
										<option value="RESAMPLE">Resample</option>
									</select>
									<label for="dropdown-adv-jsidplay2-sampmethod" class="dropdown-unstyled-label unselectable">Sampling method</label><span style="font-family:'Asap Condensed',sans-serif;font-size:14px;">(Resample is better quality but consumes more CPU time)</span>

									<div class="space"></div>

									<div id="filname-jsidplay2-resid" style="display:none;">
										<select id="dropdown-adv-jsidplay2-fil6581resid" class="dropdown-unstyled">
											<option>FilterLightest6581</option>
											<option>FilterLighter6581</option>
											<option>FilterLight6581</option>
											<option selected="selected">FilterAverage6581</option>
											<option>FilterDark6581</option>
											<option>FilterDarker6581</option>
											<option>FilterDarkest6581</option>
										</select>
										<label for="dropdown-adv-jsidplay2-fil6581resid" class="dropdown-unstyled-label unselectable">Filter name (6581)</label>

										<select id="dropdown-adv-jsidplay2-fil8580resid" class="dropdown-unstyled" style="margin-left:10px;">
											<option>FilterLight8580</option>
											<option selected="selected">FilterAverage8580</option>
											<option>FilterDark8580</option>
										</select>
										<label for="dropdown-adv-jsidplay2-fil8580resid" class="dropdown-unstyled-label unselectable">Filter name (8580)</label>
									</div>

									<div id="filname-jsidplay2-residfp" style="display:none;">
										<select id="dropdown-adv-jsidplay2-fil6581residfp" class="dropdown-unstyled">
											<option>FilterReSID6581</option>
											<option selected="selected">FilterAlankila6581R4AR_3789</option>
											<option>FilterAlankila6581R3_3984_1</option>
											<option>FilterAlankila6581R3_3984_2</option>
											<option>FilterLordNightmare6581R3_4285</option>
											<option>FilterLordNightmare6581R3_4485</option>
											<option>FilterLordNightmare6581R4_1986S</option>
											<option>FilterZrX6581R3_0384</option>
											<option>FilterZrX6581R3_1984</option>
											<option>FilterZrx6581R3_3684</option>
											<option>FilterZrx6581R3_3985</option>
											<option>FilterZrx6581R4AR_2286</option>
											<option>FilterTrurl6581R3_0784</option>
											<option>FilterTrurl6581R3_0486S</option>
											<option>FilterTrurl6581R3_3384</option>
											<option>FilterTrurl6581R3_4885</option>
											<option>FilterTrurl6581R4AR_3789</option>
											<option>FilterTrurl6581R4AR_4486</option>
											<option>FilterNata6581R3_2083</option>
											<option>FilterGrue6581R4AR_3488</option>
											<option>FilterKruLLo</option>
											<option>FilterEnigma6581R3_4885</option>
											<option>FilterEnigma6581R3_1585</option>
										</select>
										<label for="dropdown-adv-jsidplay2-fil6581residfp" class="dropdown-unstyled-label unselectable">Filter name (6581)</label>

										<select id="dropdown-adv-jsidplay2-fil8580residfp" class="dropdown-unstyled" style="margin-left:10px;">
											<option>FilterTrurl8580R5_1489</option>
											<option selected="selected">FilterTrurl8580R5_3691</option>
										</select>
										<label for="dropdown-adv-jsidplay2-fil8580residfp" class="dropdown-unstyled-label unselectable">Filter name (8580)</label>
									</div>
								</div>
							</div>
						<?php endif ?>
					</div>

					<?php if ($is_admin): ?>
						<div id="topic-admin" class="topic" style="display:none;"></div>
					<?php endif ?>

					<div id="topic-about" class="topic" style="display:none;">
						<h2>About</h2>
						<p>
							DeepSID is an online SID player that can play music originally composed for the
							<a href="https://en.wikipedia.org/wiki/Commodore_64" target="_top">Commodore 64</a>, a home computer
							that was very popular back in the 80's and 90's. This computer had an amazing sound chip
							called <a href="https://en.wikipedia.org/wiki/MOS_Technology_SID" target="_top">SID</a>.
						</p>

						<img src="images/6581.jpg" alt="6581" />

						<p>
							The SID chip was really ahead of its time. Although it only had 3 voices, it offered
							oscillators of 8 octaves, ADSR, four waveforms, pulse width modulation, multi mode filtering,
							ring modulation, and hard synchronization. It really was like a tiny synthesizer, and you
							could even make it play digi samples along with the SID voices.
						</p>

						<h2>Credits</h2>

						<h3>UI design and programming</h3>
						<p>
							Jens-Christian Huus (<a href="//chordian.net/" target="_top">Chordian</a>)<br />
							<a href="//blog.chordian.net/2018/05/12/deepsid/" target="_top">https://blog.chordian.net/2018/05/12/deepsid/</a><br />
							<a href="//blog.chordian.net/2022/05/07/the-story-of-deepsid/" target="_top">https://blog.chordian.net/2022/05/07/the-story-of-deepsid/</a>
						</p>
						<p>
							Scopes by Jürgen Wothke (<a href="http://www.wothke.ch/tinyrsid/index.php" target="_top">Tiny'R'Sid</a>)<br />
						</p>

						<h3>SID handlers</h3>
						<p>
							WebSid HQ and Legacy emulators by Jürgen Wothke (Tiny'R'Sid)<br />
							<a href="http://www.wothke.ch/tinyrsid/index.php" target="_top">http://www.wothke.ch/tinyrsid/index.php</a><br />
							<a href="http://www.wothke.ch/websid/" target="_top">http://www.wothke.ch/websid/</a>
						</p>
						<p>
							Web port of 'libsidplayfp' (WebSidPlay a.k.a. reSID) by Jürgen Wothke<br />
							<a href="https://github.com/libsidplayfp/libsidplayfp" target="_top">https://github.com/libsidplayfp/libsidplayfp</a><br />
							<a href="https://www.wothke.ch/websidplayfp/" target="_top">https://www.wothke.ch/websidplayfp/</a>
						</p>
						<p>
							JSIDPlay2 emulator by Ken Händel, Antti S. Lankila and Wilfred Bos<br />
							<a href="https://sourceforge.net/projects/jsidplay2/" target="_top">https://sourceforge.net/projects/jsidplay2/</a><br />
							<a href="https://haendel.ddns.net:8443/static/teavm/c64jukebox.vue" target="_top">https://haendel.ddns.net:8443/static/teavm/c64jukebox.vue</a><br />
						</p>
						<p>
							reSID engine (used by WebSidPlay and JSIDPlay2) by Dag Lem<br />
							SidTune work by Michael Schwendt<br />
							Main libsidplay2 code by Simon White<br />
							Distortion Simulation by Antti Lankila<br />
							Code refactoring by Leandro Nini
						</p>
						<p>
							jsSID emulator by Mihály Horváth (<a href="http://csdb.chordian.net/?type=scener&id=18806" target="_top">Hermit</a>)
						</p>
						<p>
							ASID (MIDI) implementation by Thomas Jansson<br />
							FM playback for Hermit's emulator by Thomas Jansson<br />
							<a href="https://github.com/thomasj" target="_top">https://github.com/thomasj</a><br />
							<a href="https://www.youtube.com/@tubesockor" target="_top">https://www.youtube.com/@tubesockor</a><br />
						</p>
						<p>
							WebUSB implementation by LouD<br/>
							<a href="https://github.com/LouDnl" target="_top">https://github.com/LouDnl</a><br />
							<a href="https://www.youtube.com/@LouDnl" target="_top">https://www.youtube.com/@LouDnl</a><br />
						</p>
						<p>
							USBSID-Player, reSIDfp (usPlayer) and the USBSID-Pico board by LouD<br />
							A cycle exact C64, played through reSIDfp in the page or on SID chips over WebUSB, Web Serial and ASID<br />
							<a href="https://github.com/LouDnl/USBSID-Player" target="_top">https://github.com/LouDnl/USBSID-Player</a><br />
							<a href="https://github.com/LouDnl/USBSID-Pico" target="_top">https://github.com/LouDnl/USBSID-Pico</a><br />
						</p>
						<p>
							reSIDfp engine (used by USBSID-Player) by Dag Lem, Antti Lankila and Leandro Nini<br />
							<a href="https://github.com/libsidplayfp/libsidplayfp" target="_top">https://github.com/libsidplayfp/libsidplayfp</a><br />
						</p>

						<p>
							OPL3 emulator (FM playback) by Adam Nielsen<br />
							<a href="https://github.com/Malvineous/opljs" target="_top">https://github.com/Malvineous/opljs</a><br />
						</p>

						<h3>Libraries of SID tunes</h3>
						<p>
							High Voltage SID Collection #86<br />
							<a href="https://www.hvsc.c64.org/" target="_top">https://www.hvsc.c64.org/</a>
						</p>
						<p>
							Compute's Gazette SID Collection #149<br />
							<a href="http://www.c64music.co.uk/" target="_top">http://www.c64music.co.uk/</a>
						</p>

						<h3>Remixes of SID tunes</h3>
						<p>
							Remix64 API by Markus Klein (<a href="https://markus-klein-artwork.de/music/" target="_top">LMania</a>)<br />
							<a href="https://www.remix64.com/" target="_top">https://www.remix64.com/</a>
						</p>
						<p>
							Hosting by Jan Lund Thomsen (QED)<br />
							<a href="http://remix.kwed.org/" target="_top">http://remix.kwed.org/</a>
						</p>


						<h3>Composer profile images</h3>
						<p>
							The images for composer profiles come from all over the internet. I have tried
							to be fair and not use images that the composer did not already have available on a personal
							web site, social media, interview, or another public place.
						</p>
						<ul>
							<li>Most are publically available profile images from Facebook or LinkedIn.</li>
							<li>A lot of older retro images (typically lo-res) are from the musicians photos download at <a href="https://gb64.com/downloads.php" target="_top">GameBase64</a>.</li>
							<li>Some were originally taken by Andreas Wallström (<a href="http://www.c64.com/" target="_top">C64.com</a>).</li>
							<li>A few were taken from the <a href="http://www.vgmpf.com/Wiki/index.php" target="_top">Video Game Music Preservation Foundation</a> wikipedia.</li>
							<li>Some from the <a href="https://8bitlegends.com/" target="_top">8BitLegends.com</a> web site.</li>
							<li>And several other places I can't remember anymore.</li>
						</ul>
						<p>
							If you feel you should be credited, let me know and I will add you to this section. Also, if
							you don't like an image of you here, just let me know and I will of course remove it. You are
							also welcome to send me a replacement image.
						</p>

						<h3>Other resources used</h3>
						<p>
							Player-ID by Wilfred Bos (<a href="https://github.com/WilfredC64/player-id" target="_top">WilfredC64</a>)<br />
							<a href="http://csdb.chordian.net/?type=release&id=232676" target="_top">https://csdb.dk/release/?id=232676</a>
						</p>
						<p>
							SIDInfo by Matti Hämäläinen (ccr)<br />
							<a href="http://csdb.chordian.net/?type=release&id=164751" target="_top">https://csdb.dk/release/?id=164751</a><br />
						</p>
						<p>
							Chartist.js by Gion Kunz (<a href="https://github.com/gionkunz" target="_top">GitHub</a>)<br />
							<a href="https://gionkunz.github.io/chartist-js/" target="_top">https://gionkunz.github.io/chartist-js/</a>
						</p>
					</div>

					<div id="topic-faq" class="topic" style="display:none;">
						<h2>Frequently Asked Questions</h2>

						<h3>How do I register?</h3>
						<p>
							The previous method of registering has been reworked for clarity. Now just click the 'Register' link
							above the user name and password boxes to begin the registration process.
						</p>
						<p>
							The annex box also has information about what you can do when logged in: <a class="annex-link" href="3">Registering</a>
						</p>

						<h3>Can you please make an app or an offline version?</h3>
						<p>
							I wanted to make an awesome online web player for SID tunes and I believe I have accomplished
							that. It was never my intention to make an app or an offline player. An online player gives me
							immediate access to e.g. HVSC and CGSC without having to download anything first. Just
							everything ready to play, search through and rate no matter if I'm on my desktop, on my iPhone
							or on my iPad.
						</p>
						<!--<p>
							However, it's possible to use an offline player with DeepSID. Just select the
							<code>Download</code> option in the top drop-down box and start clicking rows. Make sure you
							associate your offline player with automatically playing the tunes.
						</p>-->

						<!--<h3>Where did the Disqus tab go?</h3>
						<p>
							It was removed in late November 2020 together with all of its script code. It affected the performance
							of DeepSID, especially when triggering new SID tunes. Because this comment system was already rarely
							used by users, I decided to remove it altogether. The comments are still stored on their side and can
							be exported.
						</p>-->

						<h3>How do I make my own playlists?</h3>
						<p>
							You need to be using a mouse to create and manage playlists. This cannot be done on a mobile
							device (although you can enjoy your existing playlists there). Also, you must of course be
							logged in.
						</p>
						<p>
							The annex box has the basic instructions: <a class="annex-link" href="0">Playlists</a>
						</p>
						<p>
							Published playlists appear further up in the root and can be seen by everyone (even those that
							are not logged in) but you're still the only one that may edit it. When you enter a public
							playlist, you can see who made it.
						</p>

						<h3>What are those options in the top left drop-down box?</h3>
						<p>
							The annex box has a complete list: <a class="annex-link" href="4">SID handlers</a>
						</p>

						<h3>Why can't I see the right text area on mobile devices?</h3>
						<p>
							That's by design, actually. Only the player pane is supposed to be visible on mobile devices
							because of the limited screen space. This right text area is only really available for desktop
							computers.
						</p>

						<h3>Can you add a playlist randomizer?</h3>
						<p>
							You can achieve the same thing by selecting the <code>Shuffle</code> option in the sort
							drop-down box.
						</p>

						<h3>Can I search for a range of ratings?</h3>
						<p>
							Yes, if you type e.g. <code>3-</code> for a search for ratings, you will get a list of all the
							SID tunes and folders you have rated three stars or more. If you type <code>1-</code>, you will
							see <i>all</i> of your ratings.
						</p>
						<p>
							The annex box can show you a list of all the search options: <a class="annex-link" href="5">Searching</a>
						</p>

						<h3>Can I turn voices on and off?</h3>
						<p>
							Yes. Use keys <code>1</code>, <code>2</code>, <code>3</code>
							and <code>4</code> or alternatively <code>q</code>, <code>w</code>, <code>e</code> and
							<code>r</code>. The first three are for the normal SID voices and the fourth is for toggling any
							digi stuff (WebSid (Legacy) emulator only).
						</p>
						<p>If you want to "solo" a voice, hold down <code>Shift</code> while pressing the hotkey.</p>
						<p>In the piano view, you can also click the green number buttons.</p>

						<h3>Any other hotkeys worth knowing about?</h3>
						<p>
							The annex box can show you a complete list: <a class="annex-link" href="7">Hotkeys</a>
						</p>
						<p>
							If you hold down <code>Shift</code> while clicking rating stars, you will clear them. (However,
							it's usually easier just to click the same star again if you want to clear the rating.)
						</p>

						<h3>Why doesn't this work in Internet Explorer?</h3>
						<p>
							You're kidding, right?
						</p>

						<h3>Why can't I see the load/end addresses and size of the SID tune?</h3>
						<p>
							Actually, you can. The annex box has the answer: <a class="annex-link" href="1">Memory bar</a>
						</p>

						<h3>What URL parameters are available?</h3>
						<p>
							The annex box can show you a complete list: <a class="annex-link" href="8">URL parameters</a>
						</p>
						<p>
							An example to show a specific folder:<br />
							<a href="//deepsid.chordian.net?file=/MUSICIANS/J/JCH/">//deepsid.chordian.net?file=/MUSICIANS/J/JCH/</a>
						</p>
						<p>
							An example to play a SID tune:<br />
							<a href="//deepsid.chordian.net?file=/MUSICIANS/H/Hubbard_Rob/Commando.sid&emulator=hermit&subtune=2">//deepsid.chordian.net?file=/MUSICIANS/H/Hubbard_Rob/Commando.sid&emulator=hermit&subtune=2</a>
						</p>
						<p>
							An example to show a CSDb entry:<br />
							<a href="//deepsid.chordian.net?tab=csdb&csdbtype=release&csdbid=153519">//deepsid.chordian.net?tab=csdb&csdbtype=release&csdbid=153519</a>
						</p>

					</div>

					<div id="topic-changes" class="topic" style="display:none;">
						<h2>Changes</h2>

						<h3>January 2, 2027</h3>
						<ul>
							<li>You can now show or hide the groups table in the 'Profile' tab.</li>
						</ul>

						<h3>December 31, 2026</h3>
						<ul>
							<li>Song lengths now accept periods for milliseconds in the 'SID Happens' upload wizard.</li>
							<li>The 'SID Happens' upload wizard now recognizes the latest player types.</li>
							<li>The groups table in the profile tab is now cached for several days, resulting in faster loading and considerably fewer requests to the CSDb web service.</li>
						</ul>

						<h3>December 30, 2026</h3>
						<ul>
							<li>Fixed an issue that froze the SID row when disabled rows appeared at the top or bottom of the list.</li>
							<li>Fixed an issue where temporary testing allowed playback of tunes not supported by the selected emulator.</li>
							<li>Fixed an issue where additional SID chip addresses were not always displayed for multi-SID tunes.</li>
							<li>Tags now remain visible when opening a pop-up window using the 'P' hotkey.</li>
						</ul>

						<h3>December 29, 2026</h3>
						<ul>
							<li>Added <a href="https://deepsid.chordian.net/?player=132&type=player&search=magsid">MagSID</a> to the list of players/editors.</li>
						</ul>

						<h3>December 27, 2026</h3>
						<ul>
							<li>Updated the handprint file to recognize additional player types. You can now also find the following players: AMID, Cantus/Obliterator, Cycleburner_Digi_2, GoatFM, Liz_Deal, MagSID, SIDbase, TRS/8bitDigi, Sidbang64_3/Warp8, and FM_Player. Some of these are displayed with prettified names.</li>
							<li>Added <a href="https://deepsid.chordian.net/?player=131&type=player&search=sidbase">SIDbase</a> to the list of players/editors. Thanks to Slaygon for helping fill in the fields.</li>
						</ul>

						<h3>December 26, 2026</h3>
						<ul>
							<li>The <a href="https://www.hvsc.c64.org/" target="_top">High Voltage SID Collection</a> has been upgraded to the latest version #86.</li>
							<li>Finished adding composer profiles for the new folders in HVSC #86.</li>
						</ul>

						<h3>December 19, 2026</h3>
						<ul>
							<li>Fixed an issue where some CGSC tunes were not assigned the default song length of 5:00.</li>
							<li>The first step of the upload wizard for 'SID Happens' now displays more information about the SID file.</li>
							<li>Improved SID chip count detection. The piano view now also switches to 3SID mode for tunes using more than three SID chips. (Hey, at least it's an improvement over the previous 1SID mode.)</li>
						</ul>

						<h3>December 13, 2026</h3>
						<ul>
							<li>DeepSID's copy of Compute's Gazette SID Collection has now been upgraded to version 1.49.</li>
						</ul>

						<h3>December 12, 2026</h3>
						<ul>
							<li>The drop-down menu in the folder root now includes a "None" option for hiding all playlists.</li>
							<li>A confirmation dialog box is now shown when you try to delete one of your playlists.</li>
							<li>Calls to the CSDb web service are working again. Thanks to KLR at CSDb for fixing it.</li>
						</ul>

						<h3>December 6, 2026</h3>
						<ul>
							<li>DeepSID now supports the new SID v5 format. Currently, only the following SID handlers support this format: reSIDfp, ASID (MIDI), and USBSID-Player. JSIDPlay2 will also soon support it.
								<ul>
									<li>SID v5 files can be uploaded both to the 'SID Happens' folder and for temporary testing. Any embedded song lengths will be added automatically.</li>
									<li>SID v5 files included in the next HVSC update should be parsed and added correctly.</li>
									<li>SID v5 files are disabled when using a SID handler that does not support the new format.</li>
								</ul>
							</li>
							<li>Upgraded USBSID-Player with various fixes and improvements.</li>
							<li>Extended the REST API to provide the additional metadata introduced with the SID v5 format.</li>
						</ul>						

						<h3>November 22, 2026</h3>
						<ul>
							<li>DeepSID's copy of Compute's Gazette SID Collection has now been upgraded to version 1.48.</li>
						</ul>

						<h3>November 21, 2026</h3>
						<ul>
							<li>Fixed an issue that prevented playlists from being downloaded.</li>
							<li>Fixed GB64 screenshots not being displayed.</li>
						</ul>

						<h3>November 8, 2026</h3>
						<ul>
							<li>Replaced the plain text indicating AI involvement on CSDb release pages with labels.</li>
						</ul>

						<h3>October 31, 2026</h3>
						<ul>
							<li>Upgraded USBSID-Player with various fixes and improvements.</li>
						</ul>

						<h3>October 17, 2026</h3>
						<ul>
							<li>CSDb pages in both DeepSID and CShellDB can now indicate whether AI was used to generate the content.</li>
						</ul>

						<h3>October 15, 2026</h3>
						<ul>
							<li>Fixed an issue where folders would sometimes appear empty on mobile devices.</li>
							<li>The same SID file can now be added to a playlist multiple times with different subtunes selected. Thanks to ElSomers for the fix.</li>
						</ul>

						<h3>October 11, 2026</h3>
						<ul>
							<li>Fixed an ID bug when downloading a playlist as a ZIP file. Files that no longer exist, such as deleted files in the SH folder, are now simply ignored.</li>
							<li>Fixed an issue where uploading a SID file for testing ('L' hotkey) and then playing it resulted in an error.</li>
						</ul>

						<h3>October 6, 2026</h3>
						<ul>
							<li>Added a new 'Memory' entry to the search drop-down menu for searching memory usage. Combine load=, init=, play=, start=, or end= with pal, ntsc, psid, rsid, nobasic, or single. Thanks to mrr19121970 for this update.</li>
						</ul>

						<h3>October 5, 2026</h3>
						<ul>
							<li>The reSIDfp SID handler now supports slow speed, fast forward, and updating byte contents in MEMO view. Buffer sizes below 200 ms now also take effect.</li>
							<li>For the WebUSB part of USBSID-Player, socket configuration, FM/OPL slot, and other board reads are now in sync again on firmware using the FastReads interface.</li>
							<li>Both the reSIDfp SID handler and its counterpart in USBSID-Player now support the 'Scope', 'Filter', and 'Stereo' tabs, allowing you to view the oscilloscope, tweak the filter, and adjust various stereo effects.</li>
							<ul>
								<li><b>Scope:</b> Uses reSIDfp's per-voice output, synchronized with the audio. A single SID shows the standard three boxes, while 2SID and 3SID show a mosaic with one column per chip. Clicking a box toggles its chip, just like the keyboard hotkeys. There is no fourth box, as there is no digi channel.</li>
								<li><b>Filter:</b> Provides reSIDfp's own controls for enabling or disabling the filter, adjusting the 6581 curve and range, the 8580 curve, combined waveforms, and restoring defaults. The curve for the chip model not used by the tune is dimmed.</li>
								<li><b>Stereo:</b> Provides Mono/Stereo output, SID v5 panning layout and mode (using the tune's settings by default), single-SID positioning, and placement of each chip during playback. Mono is the default.</li>
							</ul>
						</ul>

						<h3>October 3, 2026</h3>
						<ul>
							<li>Added fixes for USBSID-Pico; fixed WebUSB crashes in Windows, added fmopl volume slider when using ReSIDFp, and fixed issues when reading the configuration.</li>
							<li>The reSIDfp output of USBSID-Player is now a SID handler of its own: <b>reSIDfp (usPlayer)</b>. It needs no hardware at all; the same cycle-exact C64 as USBSID-Player plays the tune, with the sound synthesised by reSIDfp in the page. It plays RSID, BASIC and digi tunes, and SID tunes with up to four chips. The <b>USBSID-Player</b> SID handler still offers reSIDfp too, as the last of its modes after WebUSB, Web Serial, ASID and SendSID.</li>
						</ul>

						<h3>September 26, 2026</h3>
						<ul>
							<li>Removed the 'WebUSB' SID handler.</li>
							<li>The 'USBSID-Player' SID handler has been updated.</li>
						</ul>

						<h3>September 5, 2026</h3>
						<ul>
							<li>Infinity Radio: The alert about not being able to find a suitable random file no longer appears. It now simply tries a different folder instead.</li>
						</ul>

						<h3>September 2, 2026</h3>
						<ul>
							<li>The "." (period) hotkey can now be used to center the currently selected SID row in the folder. If no SID row is selected, it centers on the keyboard marker instead.</li>
						</ul>

						<h3>August 29, 2026</h3>
						<ul>
							<li>Fixed the 'Profile' and 'CSDb' tabs not updating in Infinity Radio mode.</li>
							<li>Fixed various issues with the enabled and disabled states of the 'Skip Prev' and 'Skip Next' buttons.</li>
							<li>Fixed a toggle button in the 'Settings' tab not being restored correctly when returning to the site.</li>
							<li>Fixed "plinks" not acquiring the correct subtune number, causing song lengths to be shown as 0:00.</li>
							<li>The dialog box for stopping Infinity Radio no longer appears when using the "stop and delay" feature.</li>
							<li>Infinity Radio now disables the toggle buttons in the 'Settings' tab that has no effect in this mode.</li>
							<li>Enabled Sound Expander mode in JSIDPlay2, allowing it to play tunes in the <a href="https://deepsid.chordian.net/?file=/SID%20Happens/">SID+FM</a> folder.</li>
							<li>A temporary emulator URL switch no longer prevents selecting a different SID handler.</li>
						</ul>

						<h3>August 23, 2026</h3>
						<ul>
							<li>Introducing <b>Infinity Radio</b>. It keeps playing random tunes from random folders until you stop it. You can start it using the dark red button in the root or select it from the main menu. More details are provided in the dialog box that appears when you start it.</li>
						</ul>

						<h3>August 21, 2026</h3>
						<ul>
							<li>A new <a href="https://github.com/LouDnl/USBSID-Player">USBSID-Player</a> SID handler has been added by LouD. This emulates a cycle-exact C64, with four outputs; reSIDfp in the page, WebUSB, Web Serial, and ASID. WebUSB and Web Serial is used with the <a href="https://github.com/LouDnl/USBSID-Pico">USBSID-Pico</a> board, and ASID sends the register writes over MIDI to any ASID capable device.</li>
						</ul>

						<h3>August 20, 2026</h3>
						<ul>
							<li>Fixed missing database information for <a href="https://deepsid.chordian.net/?file=/MUSICIANS/F/Flotsam/ZooZoZ6.sid">ZooZoZ6.sid</a> by Flotsam.</li>
						</ul>

						<h3>August 15, 2026</h3>
						<ul>
							<li>Fixed credits not being shown in CSDb lists.</li>
						</ul>

						<h3>August 14, 2026</h3>
						<ul>
							<li>SID files used are no longer hidden for 'C64 Music' releases on (cache refreshed) CSDb release pages.</li>
							<li>Toggling factoids or tags using hotkeys or menu items now also works for users who are not logged in.</li>
						</ul>

						<h3>August 9, 2026</h3>
						<ul>
							<li>Added a new user setting for specifying the pause between songs in milliseconds when using auto-progress.</li>
							<li>The 'Copyright' field has been renamed to 'Released' instead.</li>
						</ul>

						<h3>August 2, 2026</h3>
						<ul>
							<li>External links now use favicons instead of thumbnail images.</li>
						</ul>

						<h3>August 1, 2026</h3>
						<ul>
							<li>Fixed the blue notification indicator for the 'CSDb' tab not working correctly.</li>
							<li>Added tooltips to all options in the search drop-down menu.</li>
							<li>You can now browse MEMO pages more efficiently. Clicking a page button moves one page, as before.
								Holding Shift moves five pages. Middle-clicking a page button jumps directly to the first or last page.</li>
							<li>The credit list on individual 'CSDb' release pages (cache refreshed) is now always shown in full.</li>
						</ul>

						<h3>July 31, 2026</h3>
						<ul>
							<li>Added two new 'Top 10' lists to the front page; most visited composer folders and most used music players.</li>
						</ul>

						<h3>July 30, 2026</h3>
						<ul>
							<li>The playback mode and speed multiplier detection have been completely overhauled. Playback mode is now determined directly from the SID file header instead of being calculated from the CIA timer, resulting in more consistent detection across all SID handlers.</li>
							<li>Changed the order of event and developer tags. Event tags are now always displayed before developer tags, including the special 'GameBase64' tag.</li>
						</ul>

						<h3>July 29, 2026</h3>
						<ul>
							<li>Fixed REST API methods. All examples should now return proper data again.</li>
							<li>Added the 4SID tunes <a href="https://deepsid.chordian.net/?file=/Exotic%20SID%20Tunes%20Collection/Example_Tune_4SID.sid">4SID Example-Tune</a> and <a href="//deepsid.chordian.net/?file=/Exotic%20SID%20Tunes%20Collection/Mega_Chase_Theme_4SID.sid">Mega Chase Theme</a> to the Exotic SID Tunes Collection.</li>
							<li>Changed how the "n" hotkey works. Instead of toggling the silent SID handler, it now toggles a 'No Play' mode, indicated by a small red dot below the top-left logo. When enabled, selecting or skipping songs no longer starts playback automatically. You always have to press the 'Play' button to start playback.</li>
						</ul>

						<h3>July 28, 2026</h3>
						<ul>
							<li>Tweaked the player name definitions for Rock Monitor tunes. You can now search specifically for tunes made with Rock Monitor II, which were conspicuously missing before.</li>
							<li>All player names have been updated to ensure they link to the correct player/editor page when clicked from a SID song. In addition, selecting a player/editor from its list now correctly finds the corresponding songs.</li>
							<li>Fixed color strips not showing up for the appropriate players.</li>
							<li>Fixed songs in Compute's Gazette SID Collection not showing the player/editor page for Compute's SidPlayer.</li>
							<li>Added the CSDb music competitions related to HVSC #85.</li>
							<li>The external links have been moved from the 'Profile' tab to the 'Links' tab in the annex box.</li>
						</ul>

						<h3>July 26, 2026</h3>
						<ul>
							<li>Player names can now be searched using their displayed names instead of the underlying raw names.</li>
						</ul>

						<h3>July 18, 2026</h3>
						<ul>
							<li>Player names have been cleaned up and significantly prettified.</li>
						</ul>

						<h3>July 16, 2026</h3>
						<ul>
							<li>All new files in HVSC update #85 are now connected to CSDb entries.</li>
						</ul>

						<h3>July 12, 2026</h3>
						<ul>
							<li>The player identification system has been completely overhauled. DeepSID now uses Wilfred Bos's latest identification tool together with the newest configuration file. Support for multiple player signatures has also been greatly expanded, resulting in more accurate player information throughout the site. Note that some player names may currently appear a little unusual and will be refined over time.</li>
						</ul>

						<h3>July 10, 2026</h3>
						<ul>
							<li>Fixed a bug that prevented the new auto-progress option from being saved in your user settings.</li>
						</ul>

						<h3>July 5, 2026</h3>
						<ul>
							<li>You can now enable a new auto-progress option that inserts a one-and-a-half-second pause between songs. See your user settings
								to turn it on.</li>
						</ul>

						<h3>June 29, 2026</h3>
						<ul>
							<li>The <a href="https://www.hvsc.c64.org/" target="_top">High Voltage SID Collection</a> has been upgraded to the latest version #85.</li>
							<li>Finished adding composer profiles for the new folders in HVSC #85.</li>
						</ul>

						<h3>June 26, 2026</h3>
						<ul>
							<li>Fixed tag bracket lines sometimes disappearing when browsing and editing tags.</li>
						</ul>

						<h3>June 24, 2026</h3>
						<ul>
							<li>The ratings cache feature, which showed a small star for folders that were 100% rated, has been removed because it began to
								affect site performance. As it was mainly a power-user feature, the trade-off was no longer worth the added delays. This also
								eliminates the 5-second startup delay for logged-in users.</li>
						</ul>

						<h3>June 20, 2026</h3>
						<ul>
							<li>Removed the 'Lemon's MP3 files' SID handler. Since the MP3 files were recorded using JSIDPlay2, and JSIDPlay2 is now
								available as a SID handler in its own right, keeping both no longer made much sense.</li>
							<li>The CSDb tab once again shows a 'To top' button whenever scrolling is required.</li>
							<li>Voice boxes in the 'Graph' view are now clickable. Click to toggle a voice on or off, or hold Shift and click to solo it.</li>
						</ul>

						<h3>June 19, 2026</h3>
						<ul>
							<li>If a composer has tunes from the current year, the year next to the new green dot (i.e. at the end of the
								activity bar in the annex box) is now a link that will show their recent songs from the 'SID Happens' folder.</li>
							<li>Moved the activity bar above the groups table, as large group lists could otherwise push it out of view.</li>
							<li>New custom search commands: +jan/+harries/+diabelez, +peters/+softmaster, +djb</li>
							<li>Upgraded the JSIDPlay2 emulator to v4.14.</li>
							<li>Fixed a bug that prevented new users from registering.</li>
						</ul>

						<h3>June 17, 2026</h3>
						<ul>
							<li>The activity bar in the annex box now reaches the current year when the composer has qualifying
								tunes in the 'SID Happens' folder. This is indicated by a green dot at the end.</li>
						</ul>

						<h3>June 14, 2026</h3>
						<ul>
							<li>Your SID handler preference is now stored in the database when logged in.</li>
						</ul>

						<h3>June 12, 2026</h3>
						<ul>
							<li>Fixed an issue where the final character of a search query could trigger a hotkey.</li>
							<li>Fixed an SQL query bug when searching for tags within a big playlist.</li>
						</ul>

						<h3>June 7, 2026</h3>
						<ul>
							<li>New custom search commands: +follin, +martin, +jozz, +flex, +rand/+randall, +edwin/+santen, +aman/+diemer,
								+4mat, +xayne, +6r6/+grg, +chris/+hulsbeck, +joseph, +dane, +page, +stein, +rock, +guy, +steel, +steve</li>
							<li>The "g" hotkey can now be used to refresh the recommendation boxes on the front page.</li>
						</ul>

						<h3>June 4, 2026</h3>
						<ul>
							<li>Tooltips for group names now show the full name, which is helpful when it has been ellipsized.</li>
							<li>Recommendation boxes for composers now include a brand image when available.</li>
						</ul>

						<h3>May 29, 2026</h3>
						<ul>
							<li>More CSDb ID references in comment threads are now converted into links with proper names.</li>
							<li>Links converted from CSDb ID references now also have a type icon.</li>
						</ul>

						<h3>May 24, 2026</h3>
						<ul>
							<li>The external links have been moved from the 'Help' tab to the 'Profile' tab in the annex box and
								are now shown only on the front page. The list has also been renamed to "Beyond DeepSID" instead.</li>
						</ul>

						<h3>May 23, 2026</h3>
						<ul>
							<li>The "a" hotkey can now be used to toggle the annex box on or off.</li>
							<li>Bottom messages now appear inside the search box instead of in a floating box.</li>
							<li>Some CSDb ID references in comment threads are now converted into links with proper names.</li>
						</ul>

						<h3>May 18, 2026</h3>
						<ul>
							<li>The magic button in the dialog box for editing tags now also connects game and developer tags.</li>
						</ul>

						<h3>May 17, 2026</h3>
						<ul>
							<li>The right side of CSDb release list rows now have a link to the original CSDb site.</li>
						</ul>

						<h3>May 16, 2026</h3>
						<ul>
							<li>GB64 game lists now also show a primary release preview in the top right corner, whenever the
								information about this is available. It also shows a CSDb release if that is the primary release.</li>
							<li>Fixed direct CSDb lookups via URL not working correctly.</li>
						</ul>

						<h3>May 14, 2026</h3>
						<ul>
							<li>Replaced the green 'PRIMARY' label in GB64 release lists with a bow-and-arrow icon.</li>
							<li>Both a CSDb and a GB64 release page will now show a bow-and-arrow icon if it's the primary release.</li>
							<li>All composer links on the front page now redirect without refreshing the site.</li>
						</ul>

						<h3>May 13, 2026</h3>
						<ul>
							<li>Replaced the green 'PRIMARY' label in CSDb release lists with a bow-and-arrow icon.</li>
						</ul>

						<h3>May 10, 2026</h3>
						<ul>
							<li>Fixed rating composer profiles in the 'SID Happens' folder not working correctly.</li>
							<li>CSDb release lists now show a primary release preview in the top right corner, whenever the
								information about this is available. This makes it easy to access the primary release right away.</li>
							<li>When a GB64 page is the primary release (because the SID file was made for the game) then the
								primary release preview in the top right corner of the CSDb release list will reflect that too.</li>
						</ul>

						<h3>May 9, 2026</h3>
						<ul>
							<li>CSDb release lists now show a green 'PRIMARY' word next to the relevant title, whenever the information
								about this release being the primary release for the SID file is available.</li>
							<li>GB64 game lists also a green 'PRIMARY' word, according to the same rules.</li>
						</ul>

						<h3>May 3, 2026</h3>
						<ul>
							<li>Fixed an issue where tags or factoids blocked editing of subtune numbers in playlists.</li>
							<li>Fixed missing member counts for HVSC groups.</li>
						</ul>

						<h3>April 18, 2026</h3>
						<ul>
							<li><del>The "n" hotkey can now be used to toggle between the 'WebSid emulator' and 'No SID handler'. If
								another SID handler is active, pressing it will first switch to 'No SID handler'.</del></li>
							<li>A new tag type for game developers has been introduced. It typically follows a 'GameBase64' tag to
								indicate the developer of the game. This tag will be added to DeepSID gradually over time.</li>
						</ul>

						<h3>April 12, 2026</h3>
						<ul>
							<li>Fixed a NULL bug that disabled parts of DeepSID.</li>
						</ul>

						<h3>April 11, 2026</h3>
						<ul>
							<li>When the 'Primary release' feature is enabled and a primary release factoid for a GB64 page
								exists for a song, the GB64 tab opens that page directly instead of listing multiple games.
								A 'BACK' button is then also shown.</li>
							<li>When the 'Primary release' feature is enabled and a primary release factoid exists for a song,
								either the 'CSDb' or the 'GB64' tab is visually highlighted with an animation and a 'PRIMARY' label.
								The relevant tab is also selected automatically, unless you have selected a completely different tab
								than those two tabs.</li>
						</ul>

						<h3>April 6, 2026</h3>
						<ul>
							<li>The 'Production title' factoid has been renamed to 'Primary release' instead.</li>
							<li>Added a new user setting to toggle the 'Primary release' feature.</li>
							<li>When the 'Primary release' feature is enabled and a primary release factoid for a CSDb release
								exists for a song, the CSDb tab opens that release page directly instead of listing multiple releases.
								A 'BACK' button is then also shown. Use this new feature for a more focused experience.</li>
						</ul>

						<h3>April 4, 2026</h3>
						<ul>
							<li>The 'C' focus icon (for composers who were on Compunet) now appears at full size whenever shown.</li>
						</ul>

						<h3>March 28, 2026</h3>
						<ul>
							<li>CSDb information is now available again on both DeepSID and CShellDB.</li>
						</ul>

						<h3>March 8, 2026</h3>
						<ul>
							<li>Game status (RELEASE or PREVIEW) is deprecated and thus no longer available as a factoid.</li>
						</ul>

						<h3>March 7, 2026</h3>
						<ul>
							<li>It is no longer possible to add duplicate files to a playlist. You will see an error message instead.</li>
						</ul>

						<h3>February 21, 2026</h3>
						<ul>
							<li>If tags are not the current bottom factoid, toggling them now selects and displays them automatically.</li>
							<li>Click <a class="search" href="deceased" data-type="special">here</a> to see a list of deceased composers and terminated groups.</li>
							<li><del>Added song count bars to the list in the 'Players' tab.</del></li>
						</ul>

						<h3>February 8, 2026</h3>
						<ul>
							<li>The production title in the top factoid is now shown in blue for most productions, gray for music
								releases, and brown for games (GameBase64).</li>
						</ul>

						<h3>February 6, 2026</h3>
						<ul>
							<li>Clicking a permalink icon now copies the link to the clipboard instead of navigating to it.</li>
						</ul>

						<h3>January 31, 2026</h3>
						<ul>
							<li>Fixed an error when searching locally in a competition folder.</li>
						</ul>

						<h3>January 29, 2026</h3>
						<ul>
							<li>Added a new <code>?sort={text}</code> URL parameter for sorting search result folders.</li>
						</ul>

						<h3>January 28, 2026</h3>
						<ul>
							<li>Improved the overall sorting of search results.</li>
							<li>All CGSC folders and files have been moved to the end of search results, since other results are
								generally more relevant to users.</li>
						</ul>

						<h3>January 27, 2026</h3>
						<ul>
							<li>The search algorithm has been improved. Page counts are now always correct, empty pages no longer
								appear at the end, and folders are consistently shown (and sorted) on the first search pages.</li>
							<li>Fixed a bug that caused search queries to return too many folder results.</li>
						</ul>

						<h3>January 18, 2026</h3>
						<ul>
							<li>You can now browse search pages more efficiently. Clicking a page button moves one page, as before.
								Holding Shift moves five pages. Middle-clicking a page button jumps directly to the first or last page.</li>
						</ul>

						<h3>January 17, 2026</h3>
						<ul>
							<li>The default sundry tab on the front page now displays random tips and links.</li>
							<li>Search queries are no longer limited. Instead, a page selector now lets you browse all results.</li>
						</ul>

						<h3>January 4, 2026</h3>
						<ul>
							<li>Added a main menu in the top-left corner. Click the three-line icon to access it.</li>
						</ul>

						<h3>January 3, 2026</h3>
						<ul>
							<li>Fixed broken SID file information in the 'SID+FM' subfolder of the 'SID Happens' folder.</li>
						</ul>

						<h3>December 31, 2025</h3>
						<ul>
							<li>Fixed 'DEMOS' references in the STIL box not being converted correctly into links.</li>
							<li>All editing-related context menu actions now have their own section.</li>
							<li>Added the CSDb music competitions related to HVSC #84.</li>
						</ul>

						<h3>December 30, 2025</h3>
						<ul>
							<li>Improved visual updates for the JSIDPlay2 emulator. They now update smoothly and without hesitation.</li>
							<li>You can now change the buffer size used by JSIDPlay2.</li>
							<li>Fixed the JSIDPlay2 duration timer to advance correctly regardless of buffer size.</li>
							<li>Fixed a country flag bug affecting Romania.</li>
						</ul>

						<h3>December 27, 2025</h3>
						<ul>
							<li>Finished adding composer profiles for the new folders in HVSC #84.</li>
							<li>All new files in HVSC #84 are now connected to CSDb entries.</li>
						</ul>

						<h3>December 25, 2025</h3>
						<ul>
							<li>The <a href="https://www.hvsc.c64.org/" target="_top">High Voltage SID Collection</a> has been upgraded to the latest version #84.</li>
						</ul>

						<h3>December 23, 2025</h3>
						<ul>
							<li>You can now refresh the CSDb cache using a small link at the bottom of CSDb pages.
								Clicking it forces a fresh read from CSDb instead of using the existing cache.</li>
						</ul>

						<h3>December 21, 2025</h3>
						<ul>
							<li>Labels (the factoid that shows production titles) now use their own dedicated database tables and have been removed from the tags tables.</li>
							<li>You can now also search for labels.</li>
							<li>Sorting by the 'Inline' or 'Detail' factoid now works for most factoid types.</li>
							<li>The 'Tips' annex tab has been renamed to 'Help'.</li>
						</ul>

						<h3>December 18, 2025</h3>
						<ul>
							<li>Fixed a ratings cache bug that caused an alert on page load. No ratings were affected.</li>
						</ul>

						<h3>December 14, 2025</h3>
						<ul>
							<li>There are now two factoid fields in a SID row.
								The top "inline" factoid is shown on the first line between the SID title and rating stars.
								The bottom "detail" factoid is shown on the second line at the far right.</li>
							<li>You can select what factoids to show in the setup tab. Each factoid has its own drop-down box.</li>
							<li>You can also use hotkey "i" to rotate top factoids, and hotkey "u" to rotate bottom factoids.</li>
							<li>Both tags and the new tag label (with the production title) are now part of the factoid family.
								This means tags will no longer overlap a factoid since it's now a factoid itself.</li>
							<li>Only the bottom factoid can show tags, as well as bars for certain values.</li>
							<li>If you select nothing as factoid, the upload date will be shown instead in the 'SID Happens' folder.</li>
							<li>The corner buttons in the bottom of the browser have been removed.</li>
							<li>You can sort SID files by "inline" or "detail" factoids.
								This doesn't work for all types of factoids.</li>
							<li>Fixed a sorting bug when using the YouTube handler.</li>
						</ul>

						<h3>December 6, 2025</h3>
						<ul>
							<li>Added a tag label next to the rating stars showing the production a SID was made for.</li>
						</ul>

						<h3>November 29, 2025</h3>
						<ul>
							<li>A small star icon in front of a folder indicates that everything inside has been rated. This includes all subfolders.
								The feature applies only to the HVSC, CGSC, and SH collection folders.</li>
						</ul>

						<h3>November 23, 2025</h3>
						<ul>
							<li>Upgraded the JSIDPlay2 emulator to v4.13. It's now even faster and supports FM+SID playback as well as exotic SID formats such as 4SID, 8SID, and 10SID.</li>
						</ul>

						<h3>November 16, 2025</h3>
						<ul>
							<li>Virtually all folders should now have accurate file counts.</li>
						</ul>

						<h3>November 8, 2025</h3>
						<ul>
							<li>Fixed the fourth scope channel so it now grays out as intended when toggled.</li>
							<li>The fourth scope channel can now only be toggled in the legacy WebSid emulator. The standard WebSid
								emulator combines digi with SID voices, so toggling is not possible.</li>
						</ul>

						<h3>November 1, 2025</h3>
						<ul>
							<li>Unknown years (198?, 199?, 19??) are now displayed correctly by the activity bar in the annex profile.</li>
							<li>The groups table shown on profile pages now opens smoothly instead of all at once.</li>
							<li>The profile page now shows the number of games a musician composed for based on a dynamic count of GameBase64 entries. This should correct many of the misleading counts seen recently.</li>
							<li>The 'Most games covered' statistics on the front page now also use a dynamic count of GameBase64 entries.</li>
						</ul>

						<h3>October 26, 2025</h3>
						<ul>
							<li>Added a 'COVER' button to the final wizard upload step for inserting HVSC-standard keywords.</li>
							<li>The annex profile now includes an activity bar displaying the composer's active years.</li>
						</ul>

						<h3>October 25, 2025</h3>
						<ul>
							<li>The 'C' focus icon for Compunet is now a third, smaller icon displayed before the two standard focus icons.</li>
						</ul>

						<h3>October 24, 2025</h3>
						<ul>
							<li>Fixed a highlighting bug in the CSDb tab.</li>
						</ul>

						<h3>October 19, 2025</h3>
						<ul>
							<li>The annex box on the right side now has three tabs: Profile, Links, and Tips.</li>
							<li>The Tips tab in the annex box now always shows the list of topics first instead of a random tip.</li>
							<li>A new Profile tab has been added to the annex box on the right side. It shows a condensed version of the
								main profile page, featuring a larger avatar image. The advantage is that you can always view profile
								information even while browsing other page tabs.</li>
						</ul>

						<h3>October 11, 2025</h3>
						<ul>
							<li>Improved keyboard scrolling performance in Chromium-based browsers.</li>
						</ul>

						<h3>October 5, 2025</h3>
						<ul>
							<li>A few selected profile pages now show a 'See also' link when the composer has folders in both HVSC and CGSC.</li>
						</ul>

						<h3>October 4, 2025</h3>
						<ul>
							<li>The search box now shows an 'X' icon when it contains text. Clicking it empties the search box, resets the
								drop-down to 'All', and clears the 'Here' checkbox.</li>
						</ul>

						<h3>September 27, 2025</h3>
						<ul>
							<li>The header on the compo list page inside the CSDb tab now handles a long title without overflowing.</li>
						</ul>

						<h3>September 23, 2025</h3>
						<ul>
							<li>Improved folder refreshing with the "f" hotkey. If the keyboard selection is not visible, refreshing now restores
								the same scroll position but centers the selection within it.</li>
						</ul>

						<h3>September 21, 2025</h3>
						<ul>
							<li>Added a list of useful links in the annex box with self-updating thumbnails. More links will be added over time.</li>
							<li>Focus letters are now searchable; use "basic" or "botb" to separate the two 'B' types.</li>
							<li>Added a 'RETRY' button for failed CSDb page loads.</li>
						</ul>

						<h3>September 7, 2025</h3>
						<ul>
							<li>Added an 'M' focus icon for composers who only used Master Composer.</li>
							<li>Added an 'L' focus icon for composers who only used Loadstar Songsmith.</li>
							<li>Added a 'D' focus icon for composers who mostly used DefleMask.</li>
							<li>Added a green/gray 'B' focus icon for composers who mostly used BASIC programs.</li>
						</ul>

						<h3>September 6, 2025</h3>
						<ul>
							<li>After collapsing the sundry box with the "s" hotkey, it no longer expands when switching folders.</li>
						</ul>

						<h3>September 5, 2025</h3>
						<ul>
							<li>Focus icons now use SVG instead of CSS, improving letter alignment.</li>
						</ul>

						<h3>August 31, 2025</h3>
						<ul>
							<li>Added a 'C' focus icon for composers who were on Compunet.</li>
							<li>Added a 'B' focus icon for composers who were on Battle of the Bits.</li>
							<li>The path box now displays a '?' icon when browsing MUSICIANS folders that show focus icons. Hover over this '?'
								icon to see a tooltip explaining what the letters mean.</li>
							<li>The MUSICIANS profile pages now also show the 'P', 'S', 'C' and 'B' focus icons.</li>
						</ul>

						<h3>August 27, 2025</h3>
						<ul>
							<li>Refreshing the folder (hotkey "f") or switching factoids now works in search mode without losing your query.</li>
							<li>Holding down the key below Escape now supports two speeds; normal fast forward on its own, or double speed fast forward when combined with Shift.</li>
							<li>Replaced the dollar icon in folder rows with a 'P' icon for professional game composers, and added an 'S' icon
								for sceners. <del>Note that not all icons are correct yet.</del></li>
						</ul>

						<h3>August 26, 2025</h3>
						<ul>
							<li>Fixed an issue that blocked new user registrations.</li>
						</ul>

						<h3>August 24, 2025</h3>
						<ul>
							<li>You can now right-click the right triangular corner button to select a different factoid from a context menu.</li>
							<li>Standard folders can now be sorted by factoid. This is most useful for song length, file size in bytes, or number
								of CSDb entries. The largest values will appear at the top.</li>
							<li>The search limit has been reverted to 1000 results.</li>
						</ul>

						<h3>August 23, 2025</h3>
						<ul>
							<li>Added search commands. Type '+' plus a shortcut (e.g., +hub, +jammer) to jump directly to a composer folder.
								Commands match against composer folders in the database.</li>
							<li>All size-type factoids (song length, size in bytes, number of CSDb entries) now display a horizontal bar. To see
								them clearly, remember to turn off tags (using either the left triangular button or the "y" hotkey).</li>
							<li>The tag on/off state is now stored locally too.</li>
							<li>The triangular button for cycling factoids now shows the current factoid number instead of a static icon.</li>
						</ul>

						<h3>August 17, 2025</h3>
						<ul>
							<li>The info field showing song lengths in the bottom-right corner of SID rows has been expanded into a
								<i>factoid</i> field, which can now display other kinds of information. See below about how to change this.</li>
							<li>Two new triangular buttons have been added at the bottom of the song browser window. They expand when
								you move the mouse near them. The left button toggles tags on and off, while the right button cycles
								through the available factoids. You can also use the hotkeys "y" and "u" to perform the same actions.</li>
							<li>You can cycle through the following factoids:
								<table style="margin:12px 0 12px 12px;max-width:750px;">
									<tr><th style="width:330px;">0. Show nothing</th><td>The field will remain empty</td></tr>
									<tr><th>1. Internal database ID</th><td>Probably only interesting to the DeepSID programmer</td></tr>
									<tr><th>2. Song length</th><td>Default song length is shown if multiple subtunes</td></tr>
									<tr><th>3. Type (PSID/RSID) and version</th><td>RSID is for SID files that require strict C64 compliance</td></tr>
									<tr><th>4. Compatibility (e.g. BASIC)</th><td>Shown if the SID file was written in BASIC</td></tr>
									<tr><th>5. Clock speed (PAL/NTSC)</th><td>Update frequency 50 Hz (PAL) or 60 Hz (NTSC)</td></tr>
									<tr><th>6. SID model (6581/8580)</th><td>Composed using old SID chip (6581) or new (8580)</td></tr>
									<tr><th>7. Size in bytes (decimal)</th><td>The size of the SID file (player and song data)</td></tr>
									<tr><th>8. Start and end address (hexadecimal)</th><td>Where the SID file is located in C64 RAM</td></tr>
									<tr><th>9. HVSC or CGSC update version</th><td>When it was added in an update (incomplete data)</td></tr>
									<tr><th>10. CSDb SID ID</th><td>The SID ID as used by the CSDb web site</td></tr>
									<tr><th>11. Game status (RELEASE/PREVIEW)</th><td>Applies to SID files used in games (needs updating)</td></tr>
									<tr><th>12. Number of CSDb entries</th><td>Data is automatically updated as users revisit songs</td></tr>
								</table>
							</li>
							<li>The selected factoid is stored locally.</li>
						</ul>

						<h3>August 9, 2025</h3>
						<ul>
							<li>DeepSID's copy of Compute's Gazette SID Collection has now been upgraded to version 1.47.</li>
							<li>You can now see the song length in the bottom right corner of SID rows (except in the <a href="//deepsid.chordian.net/?file=/SID%20Happens/">SID Happens</a> folder).
								For songs with multiple subtunes, the song length for the default subtune is shown.</li>
						</ul>

						<h3>August 7, 2025</h3>
						<ul>
							<li>The tags can now be toggled on and off with the "y" hotkey.</li>
						</ul>

						<h3>August 4, 2025</h3>
						<ul>
							<li><del>The search limit has been increased from 1000 to 2000 results.</del></li>
						</ul>

						<h3>August 2, 2025</h3>
						<ul>
							<li>The STIL/Lyrics tab now also shows a cyan notification icon when it has contents.</li>
							<li>Fixed a console log error when browsing Compute's Gazette SID collection.</li>
							<li>The 'Noise Waveform' toggle in the 'PIANO' view has been fixed and should now work 100% correctly.</li>
							<li>The 'Slow speed' toggle  in the 'PIANO' view now remembers its slow state for Jürgen Wothke's SID emulators.</li>
							<li>The composer avatar is no longer shown in the top-left info box when using the YouTube SID handler.</li>
						</ul>

						<h3>August 1, 2025</h3>
						<ul>
							<li><del>Folder rows now display a dollar icon for professional musicians who composed music for commercial games.</del></li>
						</ul>

						<h3>July 30, 2025</h3>
						<ul>
							<li>In the 'Edit Tags' dialog box, the 'Music', 'Collection', and magic wand buttons can now be
								middle-clicked. Doing so will perform the action and automatically click the 'OK' button.</li>
						</ul>

						<h3>July 29, 2025</h3>
						<ul>
							<li>A new magic wand button has been added to the 'Edit tags' dialog box. When clicked, it presets the
								two drop-down boxes with the most logical combination of an event and production tag.</li>
						</ul>

						<h3>July 28, 2025</h3>
						<ul>
							<li>The large-font text beneath SID rows for 2SID and 3SID tunes has been removed. Instead, a new blue or
								red label is now shown at the end of the SID filename, just before the rating stars.</li>
						</ul>

						<h3>July 27, 2025</h3>
						<ul>
							<li>The "Music" and "Collection" tags now have their own toggle buttons in the 'Edit tags' dialog box.</li>
						</ul>

						<h3>July 26, 2025</h3>
						<ul>
							<li>Fixed a bug where clicking 'BACK' from a CSDb release page sometimes displayed a reduced list.</li>
						</ul>

						<h3>July 25, 2025</h3>
						<ul>
							<li>All images from CSDb are now cached after their first display to reduce the overall load on the CSDb server.</li>
							<li>DeepSID now caches CSDb data, such as release and SID pages, to improve loading times and reduce reliance on the CSDb server. Fresh content is still fetched in real-time, while older pages are served from the cache since they rarely change. If CSDb is temporarily unavailable, DeepSID will automatically fall back to cached versions when possible. The cache builds gradually as users browse, so its benefits increase over time.</li>
						</ul>

						<h3>July 24, 2025</h3>
						<ul>
							<li>You can now click the composer avatar in the top-left info box to go to the composer's home folder. This also works while already in the home folder, allowing you to reset the view.</li>
							<li>Fixed missing database information for <a href="https://deepsid.chordian.net/?file=/MUSICIANS/M/Mixer/Jungle.sid">Jungle.sid</a> by Mixer.</li>
							<li>Fixed missing database information for <a href="https://deepsid.chordian.net/?file=/MUSICIANS/N/Nordischsound/Medley.sid">Medley.sid</a> by Nordischsound.</li>
							<li>Fixed erroneous database information for <a href="https://deepsid.chordian.net/?file=/MUSICIANS/N/Nordischsound/Nordischsound_Medley.sid">Nordischsound Medley.sid</a> by Nordischsound.</li>
						</ul>

						<h3>July 22, 2025</h3>
						<ul>
							<li>Most collection folders now display the number of folders and files below the path line.</li>
							<li>The composer avatar now also appears in the top-left info box when available.</li>
						</ul>

						<h3>July 21, 2025</h3>
						<ul>
							<li>The author highlighting previously only available in the CSDb list can now also be seen on CSDb release pages.</li>
							<li>The new toggle button in CSDb lists is now only enabled when there are highlighted entries.</li>
							<li>The stars around the "Winner" tag made it too wide. I removed them and turned the tag into gold instead.</li>
						</ul>

						<h3>July 20, 2025</h3>
						<ul>
							<li>You can now use Shift+Backspace to go back from any tab page with a 'BACK' button.</li>
							<li>Added a toggle button to CSDb lists to show only highlighted entries, prioritizing those where the released line contains the group name, or where the composer's group, previous groups, real name, or handle matches.</li>
							<li><del>Fixed missing database information for <a href="https://deepsid.chordian.net/?file=/MUSICIANS/N/Nordischsound/Nordischsound_Medley.sid">Nordischsound_Medley.sid</a> by Nordischsound.</del></li>
							<li>Fixed missing database information for <a href="https://deepsid.chordian.net/?file=/Compute%27s%20Gazette%20SID%20Collection/BJ_Pools/Heaven_Knows_A.mus">Heaven_Knows_A.mus</a> by BJ Pools.</li>
						</ul>

						<h3>July 19, 2025</h3>
						<ul>
							<li>You can now navigate the SID folders using keyboard controls &mdash; specifically, the arrow
								keys (up/down), Home, End, Page Up, Page Down, and Enter to select a SID row. Press Backspace
								to go back one folder. This new feature is currently in BETA and took quite a bit of tweaking
								and testing to get right. I’ve done my best to iron out all major bugs, but there may still be
								minor glitches. Note that in some browsers, such as Chrome and Edge, keyboard navigation is
								throttled slightly to avoid stuttering. Firefox, on the other hand, has better keyboard handling
								and moves at the maximum speed possible.</li>
						</ul>

						<h3>July 9, 2025</h3>
						<ul>
							<li>The "Coll." tag has been replaced with a double note icon followed by a list icon. It now
								appears second among the blue production tags, just after the "Music" tag. You can still use
								"Collection" to search for or add it.</li>
						</ul>

						<h3>July 8, 2025</h3>
						<ul>
							<li>Fixed an issue where pressing 'Space' to pause/play would also scroll down the song list.</li>
							<li>You can now use the left and right arrow keys to skip to the previous or next SID row. The new
								selection is centered, just like when using the control buttons. If you hold down 'Shift' while
								skipping, the auto-progress setting from the setup is applied. If auto-progress is set to 'Off',
								the selection won't be centered.</li>
						</ul>

						<h3>July 7, 2025</h3>
						<ul>
							<li>Added the CSDb music competitions related to HVSC #83.</li>
							<li>In the CSDb tab, in addition to the usual rule where group names are highlighted in various colors,
								a scener's real name or handle may now also be highlighted in red if it matches a release.</li>
						</ul>

						<h3>July 6, 2025</h3>
						<ul>
							<li>You can now edit the tags for the currently selected song by hitting the "t" key.</li>
							<li><del>The "Collection" tag has been abbreviated to "Coll." in the blue tag, as it could be
								quite visually dominant. However, you can still search for and select it using "Collection".</del></li>
							<li>The cause of death for deceased composers has been replaced with their age at the time of death.</li>
							<li>If a birth year is known, the current age is shown for composers who are still with us.</li>
							<li>The "DL" download links have been removed from CSDb lists shown when there is more than one
								release for a song. You now need to open a specific CSDb release page to find any download links.</li>
							<li>Removed the double note icon in the "Compo" tags, as the new connection system for tags can make it
								more obvious what the "Compo" tag and # ranking applies to.</li>
							<li><del>2SID and 3SID tunes are now easier to spot thanks to large-font text displayed beneath the SID rows.</del></li>
						</ul>

						<h3>July 5, 2025</h3>
						<ul>
							<li>The 'Edit tags' dialog box now has two new drop-down boxes for optionally selecting a start and end tag.
								Setting both creates a horizontal line below the tags in the SID row, showing the connection between them.
								This can be used, for example, to show that a SID tune was released at a party where it was used in a demo.
								I will gradually begin using this new feature by adding connections here and there.</li>
						</ul>

						<h3>July 1, 2025</h3>
						<ul>
							<li>All new files in HVSC #83 are now connected to CSDb entries.</li>
						</ul>

						<h3>June 30, 2025</h3>
						<ul>
							<li>Fixed missing database information for <a href="https://deepsid.chordian.net/?file=/MUSICIANS/B/Blues_Muz/Gallefoss_Glenn/N0s_Intro_83.sid">N0s_Intro_83.sid</a> by Glenn Rune Gallefoss.</li>
						</ul>

						<h3>June 29, 2025</h3>
						<ul>
							<li>The blue "Music" tag (used for music releases) is now displayed as a double note icon without its name.
								It also always appears first among the blue production tags. (To add the tag in the dialog box or search
								for it in the bottom, just use the "Music" name as usual.)</li>
							<li>Validated the look-up of all players with a player/editor page and fixed those that didn't work.</li>
						</ul>

						<h3>June 28, 2025</h3>
						<ul>
							<li>The <a href="https://www.hvsc.c64.org/" target="_top">High Voltage SID Collection</a> has been upgraded to the latest version #83.</li>
							<li>Added composer profiles for the new folders in HVSC #83.</li>
						</ul>

						<h3>June 27, 2025</h3>
						<ul>
							<li>In the CSDb tab, in addition to the usual rule where group names are highlighted in yellow or blue when they
								match the group in the tune's released line, group names may now also be highlighted in green if they match
								any other group the user has been a member of. This can sometimes make it easier to find the right entries.</li>
						</ul>

						<h3>June 26, 2025</h3>
						<ul>
							<li>Fixed FlexSID tunes not showing the relevant player/editor page.</li>
						</ul>

						<h3>June 25, 2025</h3>
						<ul>
							<li>The blue "Collection" tag now shows a double note icon too, since it's for music competitions.</li>
						</ul>

						<h3>June 23, 2025</h3>
						<ul>
							<li>The left and right arrow tag icons (introduced June 19) have been revoked, as they were too confusing.</li>
							<li><del>The "Compo" tag now shows a double note icon to make it clear this tag is for music competitions only.</del></li>
						</ul>

						<h3>June 22, 2025</h3>
						<ul>
							<li>Headers on the CSDb and GB64 tabs now handle long titles without overflowing.</li>
							<li>All page tabs now use the same sticky header bar as the CSDb and GB64 tabs.</li>
							<li>The "No SID Handler" option has been added. It obviously plays no music, but can be handy when
								you just want to browse for information. The auto-play overlay is not shown either.</li>
						</ul>

						<h3>June 21, 2025</h3>
						<ul>
							<li>The dialog box for editing tags now scrolls both lists to the top when opened.</li>
							<li>After clicking a SID row in the folder list, you can now use standard navigation keys such as
								Home, End, Page Up, Page Down, and the arrow keys.</li>
							<li>Made the "Winner" tag a bit snazzier so it stands out more.</li>
						</ul>

						<h3>June 20, 2025</h3>
						<ul>
							<li>The scroll position is now remembered when refreshing the current folder with the "f" key.</li>
						</ul>

						<h3>June 19, 2025</h3>
						<ul>
							<li><del>Left and right arrow tag icons have been added. These always appear between event (green) and production (blue) tags.
								A green event tag with a right-pointing arrow toward a blue production tag (e.g. a demo) indicates that the SID file was
								created specifically for that production, which was released at the event.</del></li>
							<li><del>If the arrow points to the left instead, it means the SID file was released at the event but not made for a particular
								production and did not participate in a music competition.</del></li>
							<li>You can now refresh the current folder by hitting the "f" key. <del>This will also go back to the top of the list.</del></li>
						</ul>

						<h3>June 15, 2025</h3>
						<ul>
							<li>You can now click any screenshot (not just in the GB64 tab) to view it at three times its original size.</li>
							<li>Fixed temporary emulating testing (hotkey "l") not showing the correct number of subtunes for a song.</li>
							<li>The GB64 tab now uses the same sticky header bar as the CSDb tab.</li>
						</ul>

						<h3>June 14, 2025</h3>
						<ul>
							<li>The registration process has been reworked. There is now a 'Register' link above the user name and password fields that
								you have to click in order to register a new user. The removal of the previously automatic registration should also mean that
								automatic login on mobile devices should work properly.</li>
							<li>Upgraded the JSIDPlay2 emulator. It now uses WASM_GC (Web Assembly Garbage Collector) and is estimated to be 10%
								faster than the previous version.</li>
						</ul>

						<h3>June 13, 2025</h3>
						<ul>
							<li>The "Game" search type now searches the imported GB64 database directly. Note that you will only get results if the game
								you're looking for actually uses a SID file in the High Voltage SID Collection.</li>
							<li>You can now click a GB64 screenshot on a game page to view it at three times its original size.</li>
							<li>Fixed scroll position not being restored when browsing back from a search state.</li>
							<li>Fixed SID row not centering correctly when skipping to the previous or next tune.</li>
						</ul>

						<h3>June 9, 2025</h3>
						<ul>
							<li>The "Game" and "Game Prev" tags will automatically be removed if a "GameBase64" tag either
								exists or is added when GB64 entries are detected. The tags will not be affected if the SID row does not have any GB64 entries.</li>
						</ul>

						<h3>June 8, 2025</h3>
						<ul>
							<li>Fixed an issue where the GB64 tab sometimes showed irrelevant screenshots for a game.</li>
							<li>The remix tab is working again.</li>
							<li>If you click a song and DeepSID detects that it has entries in the GB64 tab, a "GameBase64" tag
								will automatically be added to it if it doesn't already have it.</li>
						</ul>

						<h3>June 7, 2025</h3>
						<ul>
							<li>The GB64 tab is back, showing game information from <a href="https://gb64.com/">GameBase64</a> whenever a SID file is used in one or more games.
								DeepSID now uses an imported database instead of scraping the site, which is both safer and faster.</li>
							<li>Clicking a game in a list of multiple GB64 entries now shows the game page instead of jumping to the site.</li>
						</ul>

						<h3>June 6, 2025</h3>
						<ul>
							<li>Improved phrase searching. Now searching e.g. filenames for "the party" (including the quotes) only return
								the entries where the words are truly consecutive.</li>
							<li>Fixed a detection bug where the filter controls didn't show or hide correctly depending on whether the SID tune clicked was
								made for 6581 or 8580.</li>
						</ul>

						<h3>May 24, 2025</h3>
						<ul>
							<li>The JSIDPlay2 SID handler now has its own unique time bar color.</li>
						</ul>

						<h3>March 15, 2025</h3>
						<ul>
							<li>Thomas Jansson (tubesockor) fixed a 6510 emulation issue in Hermit's driver causing incompatibility with some tunes.
								Some instructions were push/popping the stack in a reverse order than expected on 6510.
								Huge thanks to Anthony Bybell who discovered this anomaly.</li>
						</ul>

						<h3>February 2, 2025</h3>
						<ul>
							<li>Fixed too many bytes showing red colors in the MEMO view, when starting a tune.</li>
							<li>Fixed the pace field in the MEMO view not always showing the correct information.</li>
						</ul>

						<h3>January 12, 2025</h3>
						<ul>
							<li>Added the CSDb music competitions related to HVSC #82.</li>
						</ul>

						<h3>January 11, 2025</h3>
						<ul>
							<li>All new files in HVSC #82 are now connected to CSDb entries.</li>
						</ul>

						<hr />
						<i>Click <a href="changes.htm" target="_top">here</a> to see archived changes going back to the launch of DeepSID.</i>

					</div>

				</div>
			</div>

			<div id="annex" style="display:none;">
				<div id="annex-tabs">
					<div class="annex-tab unselectable selected" data-topic="profile" id="atab-profile">Profile</div>
					<div class="annex-tab unselectable" data-topic="links" id="atab-links">Links</div>
					<div class="annex-tab unselectable" data-topic="help" id="atab-help">Help</div>
					<div class="annex-close"></div>
					<div class="annex-topics" style="display:none;" title="Topics"></div>
				</div>
				<div id="annex-page">
					<div id="atopic-profile" class="atopic"></div>
					<div id="atopic-links" class="atopic" style="position:relative;display:none;"></div>
					<div id="atopic-help" class="atopic" style="display:none;"></div>
				</div>
			</div>

		<?php endif ?>

		<div id="measure-factoid" style="position:absolute;left:-9999px;top:-9999px;visibility:hidden;white-space:nowrap;"></div>

	</body>

</html>
