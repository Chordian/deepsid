<?php
/**
 * DeepSID
 *
 * Shared groups/work table helpers for 'composer.php' and 'groups.php'.
 * Only 'groups.php' is allowed to retrieve groups from the CSDb web service.
 */

/**
 * Read and validate a CSDb response (including additional scener handles).
 */
function getGroupsCsdbXml($type, $id) {
	$xml = curl('https://csdb.dk/webservice/?type='.$type.'&id='.$id);
	if (!is_string($xml) || $xml === '')
		return false;

	$csdb = @simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET);
	if ($csdb === false || $csdb->getName() !== 'CSDbData')
		return false;
	if ($type == 'scener' ? !isset($csdb->Handle) : !isset($csdb->Group))
		return false;

	return $csdb;
}

/**
 * Fetch and build only the CSDb parts of the group tables.
 * A failed additional handle makes the data incomplete, but still usable
 * when there is no previous cache available.
 */
function fetchGroupsCsdb($row, &$cache_complete) {
	$cache_complete = true;
	$annex_member_of = $dexter_member_of = $annex_counts = $dexter_counts = '';

	$csdb = getGroupsCsdbXml($row->csdb_type, $row->csdb_id);
	if ($csdb === false)
		return false;

	if ($row->csdb_type == 'scener') {

		// SCENER

		$count_releases = $count_credits = 0;
		$annex_groups_array = array();
		$dexter_groups_array = array();
		$founder_array = array();

		// Loop through all of the handles this user have ever had
		if (isset($csdb->Handle->Scener->Handles->Handle)) {
			$handles = $csdb->Handle->Scener->Handles->Handle;
			foreach($handles as $handle) {

				if ($handle->ID == $row->csdb_id) {
					// Already fiddling with that one (no need to get it again)
					$csdb_handle = $csdb;
					$this_handle = $csdb->Handle->Handle;
				} else {
					// There's another handle so get the XML for it now
					$csdb_handle = getGroupsCsdbXml('scener', $handle->ID);
					if ($csdb_handle === false) {
						$cache_complete = false;
						continue; // Keep existing behavior, but never cache incomplete results
					}
					$this_handle = $handle->Handle;
				}

				// Get an array of ID values for groups this user was a founder of (if any)
				if (isset($csdb_handle->Handle->Founded->Group)) {
					$founded_group = $csdb_handle->Handle->Founded->Group;
					foreach($founded_group as $grp) {
						$founder_array[] = $grp->ID;
					}
				}

				$all_dates = ['0000-00-00'];
				$annex_members_array = array();
				$dexter_members_array = array();
				$group_array = array();

				// Build left table with list of groups in the demo scene
				if (isset($csdb_handle->Handle->MemberOf)) {
					$members = $csdb_handle->Handle->MemberOf;
					foreach($members as $member) {
						if (isset($member->Group)) {
							$id = (int)$member->Group->ID;
							if (!isset($group_array[$id]))
							$group_array[$id] = array(
								'name'		=> $member->Group->Name,
								'status'	=> $member->Status,
								'founder'	=> in_array((string)$id, $founder_array)
							);

							$name = $group_array[$id]['name'];
							$status = $group_array[$id]['status'];
							$founder = $group_array[$id]['founder'];
	
							$date_start = '';
							if (isset($member->JoinYear)) {
								$date_start = $member->JoinYear;
								if (isset($member->JoinMonth)) {
									$date_start .= '-'.str_pad($member->JoinMonth, 2, '0', STR_PAD_LEFT);
									if (isset($member->JoinDay))
										$date_start .= '-'.str_pad($member->JoinDay, 2, '0', STR_PAD_LEFT);
								}
								$all_dates[] = $date_start;
							}

							$date_end = '';
							if (isset($member->LeaveYear)) {
								$date_end = $member->LeaveYear;
								if (isset($member->LeaveMonth)) {
									$date_end .= '-'.str_pad($member->LeaveMonth, 2, '0', STR_PAD_LEFT);
									if (isset($member->LeaveDay))
										$date_end .= '-'.str_pad($member->LeaveDay, 2, '0', STR_PAD_LEFT);
								}
								$all_dates[] = $date_end;
							}

							$first_column =
								'<tr>'.
									'<td>'.
										'<span class="up icon-before '.($founder ? 'icon-founder" title="'.$name.'">' : 'icon-arrowright" title="'.$name.'">').
										'<a class="group ellipsis" href="http://csdb.chordian.net/?type=group&id='.$id.'" target="_blank">'.($status == 'ex' ? '<del>'.$name.'</del>' : $name).'</a></span>'.
									'</td>';

							// Annex box
							$annex_members_array[($status == 'active' ? 'z' : $status).$date_start.$name] = // $status = 'z' or 'ex'
								$first_column.'</tr>';

							// Dexter page
							$dexter_members_array[($status == 'active' ? 'z' : $status).$date_start.$name] = // $status = 'z' or 'ex'
								$first_column.
									'<td>'.
										(empty($date_start) ? '<span class="filler">0000-00-00</span>' : $date_start).
									'</td>'.
									'<td>'.
										(empty($date_end) ? '<span class="filler">0000-00-00</span>' : $date_end).
									'</td>'.
								'</tr>';
						}
					}
				}
				sort($all_dates);

				// Annex box
				ksort($annex_members_array);
				$annex_member_of = '<tr><td class="tinyhandle">'.$this_handle.'</td></tr>
					<tr><td class="tinytop">&nbsp;</td></tr>';
				if (empty($annex_members_array)) {
					$annex_member_of .= '<tr><td class="dim">N/A</td></tr>';
				} else {
					foreach($annex_members_array as $key => $member) {
						$annex_member_of .= $member;
					}
				}
				$annex_member_of .= '<tr><td class="tinybottom">&nbsp;</td></tr>';

				// Dexter page
				ksort($dexter_members_array);
				$dexter_member_of = '<tr><td colspan="3" class="tinyhandle">'.$this_handle.'</td></tr>
					<tr><td colspan="3" class="tinytop">&nbsp;</td></tr>';
				if (empty($dexter_members_array)) {
					$dexter_member_of .= '<tr><td class="dim">N/A</td><td></td><td><span class="filler">0000-00-00</span></td></tr>';
				} else {
					foreach($dexter_members_array as $key => $member) {
						$dexter_member_of .= $member;
					}
				}
				$dexter_member_of .= '<tr><td colspan="3" class="tinybottom">&nbsp;</td></tr>';
				$annex_groups_array[end($all_dates).str_replace(' ', '_', $this_handle)] = $annex_member_of;
				$dexter_groups_array[end($all_dates).str_replace(' ', '_', $this_handle)] = $dexter_member_of;
		
				if (isset($csdb_handle->Handle->Released))
					$count_releases += $csdb_handle->Handle->Released->Release->count();
				if (isset($csdb_handle->Handle->Credits))
					$count_credits += $csdb_handle->Handle->Credits->Credit->count();
			}

			$annex_all_groups = $dexter_all_groups ='';

			// Annex box
			ksort($annex_groups_array);
			foreach($annex_groups_array as $group) {
				$annex_all_groups .= $group;
			}

			if (!empty($annex_all_groups)) {
				$annex_member_of =
					'<table class="tight" style="margin-top:0;">'.
						'<tr>'.
							'<th style="width:220px;padding:0 16px 6px 18px;"><u>Group</u></th>'.
						'</tr>'.
						$annex_all_groups.
					'</table>';
			}

			$annex_counts = '';
			if ($count_releases)
				$annex_counts = $count_releases.' release'.($count_releases == 1 ? '' : 's');
			if ($count_credits)
				$annex_counts .= (!empty($annex_counts) ? ' + ' : '').$count_credits.' credit'.($count_credits == 1 ? '' : 's');

			// Dexter page
			ksort($dexter_groups_array);
			foreach($dexter_groups_array as $group) {
				$dexter_all_groups .= $group;
			}

			if (!empty($dexter_all_groups)) {
				$dexter_member_of =
					'<table class="tight" style="margin-top:0;">'.
						'<tr>'.
							'<th style="width:220px;padding:0 16px 6px 18px;"><u>Group</u></th>'.
							'<th style="width:100px;padding-bottom:6px;"><u>Joined</u></th>'.
							'<th style="padding-bottom:6px;"><u>Quit</u></th>'.
						'</tr>'.
						$dexter_all_groups.
					'</table>';
			}

			$dexter_counts = '';
			if ($count_releases)
				$dexter_counts = $count_releases.' scener release'.($count_releases == 1 ? '' : 's');
			if ($count_credits)
				$dexter_counts .= (!empty($dexter_counts) ? ' +' : '').' Credit'.($count_credits == 1 ? '' : 's').' in '.$count_credits.' scene production'.($count_credits == 1 ? '' : 's');
		}

	} else {

		// GROUP

		// Get an array of ID values for members that founded this group (if any)
		$founder_array = array();
		if (isset($csdb->Group->Founder)) {
			$founded_group = $csdb->Group->Founder;
			foreach($founded_group as $grp) {
				$founder_array[] = $grp->Handle->ID;
			}
		}

		// Build left table with list of members in this group
		$dexter_member_of = '';
		$dexter_members_array = array();
		if (isset($csdb->Group->Member)) {
			$members = $csdb->Group->Member;
			foreach($members as $member) {
				if (isset($member->Handle)) {
					$id			= $member->Handle->ID;
					$name		= $member->Handle->Handle;
					$status		= $member->Status;
					$founder	= in_array((string)$id, $founder_array);

					$date_start = '';
					if (isset($member->JoinYear)) {
						$date_start = $member->JoinYear;
						if (isset($member->JoinMonth)) {
							$date_start .= '-'.str_pad($member->JoinMonth, 2, '0', STR_PAD_LEFT);
							if (isset($member->JoinDay))
								$date_start .= '-'.str_pad($member->JoinDay, 2, '0', STR_PAD_LEFT);
						}
					}

					$date_end = '';
					if (isset($member->LeaveYear)) {
						$date_end = $member->LeaveYear;
						if (isset($member->LeaveMonth)) {
							$date_end .= '-'.str_pad($member->LeaveMonth, 2, '0', STR_PAD_LEFT);
							if (isset($member->LeaveDay))
								$date_end .= '-'.str_pad($member->LeaveDay, 2, '0', STR_PAD_LEFT);
						}
					}

					$dexter_members_array[($status == 'active' ? 'z' : $status).$date_start.$name] = 
						'<tr>'.
							'<td>'.
								//'<span class="up icon-before icon-arrowright" title="Joined...">'.
								'<span class="up icon-before '.($founder ? 'icon-founder" title="Founder">' : 'icon-arrowright" title="Member">').
								'<a class="group ellipsis" href="http://csdb.chordian.net/?type=scener&id='.$id.'" target="_blank">'.($status == 'ex' ? '<del>'.$name.'</del>' : $name).'</a></span>'.
							'</td>'.
							'<td>'.
								$date_start.
							'</td>'.
							'<td>'.
								$date_end.
							'</td>'.
						'</tr>';
				}
			}

			ksort($dexter_members_array);
			foreach($dexter_members_array as $key => $member) {
				$dexter_member_of .= $member;
			}

			if (!empty($dexter_member_of)) {
				$dexter_member_of =
					'<table class="tight" style="margin-top:0;">'.
						'<tr>'.
							'<th style="width:220px;padding:0 16px 6px 18px;"><u>Member</u></th>'.
							'<th style="width:100px;padding-bottom:6px;"><u>Joined</u></th>'.
							'<th style="padding-bottom:6px;"><u>Quit</u></th>'.
						'</tr>'.
						$dexter_member_of.
					'</table>';
			}
		}

		$dexter_counts = '';
		if (isset($csdb->Group->Release)) {
			$count = $csdb->Group->Release->count();
			$dexter_counts = $count.' group release'.($count == 1 ? '' : 's');
		}

	}

	return array(
		'annex_member_of'	=> $annex_member_of,
		'dexter_member_of'	=> $dexter_member_of,
		'annex_counts'		=> $annex_counts,
		'dexter_counts'		=> $dexter_counts
	);
}

/**
 * Read a cache file, even if expired, and discard corrupt or invalid data.
 */
function readGroupsCache($cache_file) {
	if (!is_file($cache_file))
		return false;

	$compressed = @file_get_contents($cache_file);
	if ($compressed === false)
		return false;

	$json = @gzdecode($compressed);
	if ($json === false)
		return false;

	$data = json_decode($json, true);
	if (!is_array($data))
		return false;

	foreach (array('annex_member_of', 'dexter_member_of', 'annex_counts', 'dexter_counts') as $key) {
		if (!isset($data[$key]) || !is_string($data[$key]))
			return false;
	}

	return $data;
}

/**
 * Write complete cache data atomically, leaving the old cache intact
 * if compression or writing fails.
 */
function writeGroupsCache($cache_file, $data) {
	$cache_dir = dirname($cache_file);
	if (!is_dir($cache_dir) && !@mkdir($cache_dir, 0777, true) && !is_dir($cache_dir))
		return;

	$json = json_encode($data);
	if ($json === false)
		return;

	$compressed = gzencode($json, 9);
	if ($compressed === false)
		return;

	// Use a temporary file in the same directory for an atomic replacement.
	$temp_file = @tempnam($cache_dir, 'groups_');
	if ($temp_file === false)
		return;

	if (realpath(dirname($temp_file)) !== realpath($cache_dir) ||
		@file_put_contents($temp_file, $compressed) !== strlen($compressed) ||
		!@rename($temp_file, $cache_file))
		@unlink($temp_file);
}

/**
 * Get CSDb-only group data from local data, cache or (if allowed) CSDb.
 * Returns false if no usable data is available. The composer page calls
 * this with $allow_webservice = false and never waits on CSDb for groups.
 */
function getGroupsData($account, $row, $allow_webservice) {
	if ((int)$row->csdb_id === 0) {
		return array(
			'source' => 'local',
			'data' => array(
				'annex_member_of'	=> '',
				'dexter_member_of'	=> '',
				'annex_counts'		=> '',
				'dexter_counts'		=> ''
			)
		);
	}

	// Only recognized CSDb types and numeric IDs may be used as cache filenames.
	$cache_enabled = in_array($row->csdb_type, array('scener', 'group'), true)
		&& ctype_digit((string)$row->csdb_id) && (int)$row->csdb_id > 0;
	// This file is in php/lib, so go up TWO levels to DeepSID's cache directory.
	$cache_file = __DIR__.'/../../cache/groups/'.$row->csdb_type.'_'.$row->csdb_id.'.cache.gz';
	$cached_data = $cache_enabled ? readGroupsCache($cache_file) : false;

	if ($cached_data !== false) {
		$ttl_days = (int)$account->getAdminSetting('groups_cache_ttl_days');
		if ($ttl_days < 1)
			$ttl_days = 30;
		$ttl = $ttl_days * 24 * 60 * 60;
		$cache_mtime = @filemtime($cache_file);
		if ($cache_mtime !== false && time() - $cache_mtime < $ttl)
			return array('source' => 'cache', 'data' => $cached_data);
	}

	// Composer.php must leave missing/expired cache retrieval to groups.php.
	if (!$allow_webservice)
		return false;

	$groups_data = fetchGroupsCsdb($row, $cache_complete);
	if ($groups_data !== false && $cache_complete) {
		if ($cache_enabled)
			writeGroupsCache($cache_file, $groups_data);
	} elseif ($cached_data !== false) {
		// Prefer a complete expired cache over missing or incomplete new data.
		return array('source' => 'cache', 'data' => $cached_data);
	} elseif ($groups_data === false) {
		return false;
	}

	return array('source' => 'csdb', 'data' => $groups_data);
}

/**
 * Render both sets of table rows, adding current employment and GB64 data.
 * The composer path must already be resolved (including borrowed profiles).
 */
function buildGroupsTables($db, $collection_path, $row, $groups_data) {
	// Get count of 'GameBase64' tags. These tags are automatically added, and there are always only one tag
	// for each individual game (since GB64 can only link to one SID file) so it's fairly good for statistics.
	$select = $db->prepare('
		SELECT count(1)
		FROM files
		WHERE collection_path LIKE :collection_path
		AND EXISTS (
			SELECT 1
			FROM tags_lookup
			JOIN tags_info ON tags_info.id = tags_lookup.tags_id
			WHERE tags_lookup.files_id = files.id
			AND tags_info.name = "GameBase64"
		)
	');
	$select->execute(array(':collection_path' => $collection_path.'/%'));
	$count_gb64 = $select->rowCount() ? $select->fetchColumn() : 0;

	$annex_member_of = $groups_data['annex_member_of'];
	$dexter_member_of = $groups_data['dexter_member_of'];
	$annex_counts = $groups_data['annex_counts'];
	$dexter_counts = $groups_data['dexter_counts'];

	// Build right table with list of work (typically music and sfx for games)
	$employment = '';
	if (!empty($row->employment)) {
		$employment =
			'<tr>'.
				'<th style="width:280px;padding:0 16px 6px 19px;"><u>Work</u></th>'.
				'<th style="padding:0 16px 6px 0;"><u>Years</u></th>'.
			'</tr>';

		$jobs = explode(', ', $row->employment);
		foreach($jobs as $job) {
			$parts = explode('|', $job);

			$company = str_replace('[ds-R]', '<span class="icon-before icon-random" title="Sometimes...">', $parts[0].'</span>');
			$company = str_replace('[ds-C]', '<span class="icon-before icon-created" title="Created...">', $company.'</span>');
			$company = str_replace('[ds-W]', '<span class="icon-before icon-work" title="Employed by...">', $company.'</span>');
			$company = str_replace('[ds-X]', '<span class="icon-before icon-etc" title="...and so on"><i>Further career is unrelated to C64</i>', $company.'</span>');

			$employment .= 
				'<tr>'.
					'<td style="width:280px;padding-right:16px;">'.
						$company.
					'</td>'.
					'<td>'.
						$parts[1].
					'</td>'.
				'</tr>';
		}
		$employment = '<table class="tight" style="margin-top:0;">'.$employment.'</table>';
	}

	$annex_html =
				(!empty($annex_member_of) ? '<tr>'.
					'<td class="topline leftline rightline" style="padding:0 0 6px 10px;">'.(!empty($annex_member_of) ? $annex_member_of : '').'</td>'.
				'</tr>' : '').
				'<tr>'.
					'<td class="topline bottomline leftline rightline" style="padding-left:10px !important;">'.(!empty($annex_counts) ? '<span class="icon-before icon-swing title="Produced...">'.$annex_counts.'</span>' : '<div class="nocounts">No CSDb profile</div>').'</td>'.
				'</tr>';

	$dexter_html =
				(!empty($dexter_member_of) || !empty($employment) ? '<tr>'.
					'<td class="topline leftline" style="padding:0 0 6px 10px;width:50%;">'.(!empty($dexter_member_of) ? $dexter_member_of : '').'</td>'.
					'<td class="topline leftline rightline" style="padding:0 0 6px 10px;width:50%;">'.(!empty($employment) ? $employment : '').'</td>'.
				'</tr>' : '').
				'<tr>'.
					'<td class="topline bottomline leftline" style="padding-left:10px;width:50%;">'.(!empty($dexter_counts) ? '<span class="icon-before icon-swing title="Produced...">'.$dexter_counts.'</span>' : '<div class="nocounts">No CSDb profile</div>').'</td>'.
					'<td class="topline bottomline leftline rightline" style="padding-left:10px;">'.($count_gb64 ? '<span class="icon-before icon-note" title="Made music for...">'.$count_gb64.' game'.($count_gb64 != 1 ? 's' : '').' according to GameBase64</span>' : '<div class="nocounts">No game statistics</div>').'</td>'.
				'</tr>';

	return array('dexter_html' => $dexter_html, 'annex_html' => $annex_html);
}
