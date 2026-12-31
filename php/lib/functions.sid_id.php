<?php
/**
 * DeepSID / Functions
 *
 * Detects the type of player in a SID file.
 * 
 * This was inspired by the SIDId script by Cadaver that HVSC uses. This also
 * requires the external 'sidid.cfg' file with identification bytes.
 * 
 * Many things have been simplified for the PHP version. It doesn't handle the
 * many command-line options, and it also doesn't handle multiple files.
 * 
 * @used-by		upload_new.php
 */

const T_END		= -1;
const T_ANY		= -2;
const T_AND		= -3;
const T_NAME	= -4;

// --------------------------------------------------------------------------
// FUNCTIONS
// --------------------------------------------------------------------------

/**
 * Try to identify the player used by this SID file.
 *
 * @param		string		$collection_path	full path name of SID file
 *
 * @return		string							name of player (empty if not identified)
 */
function identifyPlayer($collection_path) {

	$sid = file_get_contents($collection_path);
	if (empty($sid)) return '';
	$sid_size = filesize($collection_path);

	$player = '';
	$config_array = array();

	/***** READ CFG FILE *****/

	$cfg = fopen('../sidid.cfg', 'r');
	if ($cfg === false) return '';

	while (($line = fgets($cfg)) !== false) {

		$line = trim($line);
		if ($line === '') continue;

		$strings = preg_split('/\s+/', $line);
		$hex_array = array();

		// Player names occupy a line of their own.
		if (count($strings) == 1) {
			$player = $strings[0];
			continue;
		}

		foreach ($strings as $string) {
			if ($string == '??') $hex_array[] = T_ANY;
			else if (strtolower($string) == 'and' || $string == '&&') $hex_array[] = T_AND;
			else if (strtolower($string) == 'end') break;
			else if (strlen($string) == 2 && ctype_xdigit($string)) $hex_array[] = hexdec($string);
			else continue 2; // Ignore malformed signature lines
		}

		// Both formats use one signature per line; END is optional.
		if ($player !== '' && !empty($hex_array)) {
			$hex_array[] = T_END;
			$config_array[$player][] = $hex_array;
		}
	}

	fclose($cfg);

	/**
	 * Parse SID file.
	 *
	 * @param		array		&$chars				reference to chars array
	 * @param		array		&$signature			reference to signature array
	 * @param		int			&$sid_size			reference to size of SID file
	 *
	 * @return		bool							true if identified
	 */
	function identifyBytes(&$chars, &$signature, &$sid_size) {

		$c = 1;
		$d = 0;
		$rc = 1;
		$rd = 0;

		while ($c < $sid_size) {
			if ($d == $rd) {
				if ($chars[$c] == $signature[$d]) {
					$rc = $c + 1;
					$d++;
				}
				$c++;
			} else {
				if ($signature[$d] == T_END) return true;
				if ($signature[$d] == T_AND) {
					$d++;
					while ($c < $sid_size) {
						if ($chars[$c] == $signature[$d]) {
							$rc = $c + 1;
							$rd = $d;
							break;
						}
						$c++;
					}
					if ($c >= $sid_size) return false;
				}
				if (($signature[$d] != T_ANY) && ($chars[$c] != $signature[$d])) {
					$c = $rc;
					$d = $rd;
				} else {
					$c++;
					$d++;
				}
			}
		}
		if ($signature[$d] == T_END) return true;
		return false;
	}

	$chars = unpack('C*', $sid);
	foreach ($config_array as $player => $signatures) {
		foreach ($signatures as $signature) {
			if (identifyBytes($chars, $signature, $sid_size))
				return $player;
		}
	}
	return '';
}
?>