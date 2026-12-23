<?php
/*
	FusionPBX
	Version: MPL 1.1

	The contents of this file are subject to the Mozilla Public License Version
	1.1 (the "License"); you may not use this file except in compliance with
	the License. You may obtain a copy of the License at
	http://www.mozilla.org/MPL/

	Software distributed under the License is distributed on an "AS IS" basis,
	WITHOUT WARRANTY OF ANY KIND, either express or implied. See the License
	for the specific language governing rights and limitations under the
	License.

	The Original Code is FusionPBX

	The Initial Developer of the Original Code is
	Mark J Crane <markjcrane@fusionpbx.com>
	Portions created by the Initial Developer are Copyright (C) 2025
	the Initial Developer. All Rights Reserved.
*/

//includes files
	require_once dirname(__DIR__, 2) . "/resources/require.php";
	require_once "resources/check_auth.php";
	require_once "resources/classes/calendar.php";

//check permissions
	if (!(permission_exists('calendar_event_add') || permission_exists('calendar_event_edit'))) {
		echo "access denied";
		exit;
	}

//add multi-lingual support
	$language = new text;
	$text = $language->get();

//connect to the database
	$database = database::new();
	//set the timezone to match the domain setting so that datetime values are stored and retrieved correctly
	$time_zone = $settings->get('domain', 'time_zone', date_default_timezone_get());
	date_default_timezone_set($time_zone);
	if (!empty($database->db)) {
		$database->db->exec("SET timezone = '" . $time_zone . "'");
	}

//get the id from the request
	$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : null;
	if (!empty($id) && !is_uuid($id)) {
		echo "access denied";
		exit;
	}

//get the date from the request
	$date = is_string($_GET['date'] ?? null) ? $_GET['date'] : null;
	if (!empty($date) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
		$date = null;
	}

	//get the time from the request
	$time = is_string($_GET['time'] ?? null) ? $_GET['time'] : null;
	if (!empty($time) && !preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $time)) {
		$time = null;
	}

	//get the end time from the request (used when dragging across slots in the day view)
	$end = is_string($_GET['end'] ?? null) ? $_GET['end'] : null;
	if (!empty($end) && !preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $end)) {
		$end = null;
	}

//initialize the variables
	$calendar_event_is_global = false;
	$calendar_event_title = '';
	$calendar_event_description = '';
	$calendar_event_location = '';
	$calendar_event_timezone = !empty($time_zone) ? $time_zone : date_default_timezone_get();
	$calendar_event_start = '';
	$calendar_event_end = '';
	$calendar_event_start_date = '';
	$calendar_event_start_time = '';
	$calendar_event_end_date = '';
	$calendar_event_end_time = '';
	$calendar_event_all_day = 'false';
	$calendar_event_recurrence_rule = '';
	$calendar_event_type = 'event';
	$calendar_event_status = 'confirmed';
	$calendar_event_transparency = 'opaque';
	$calendar_event_color = '';
	$calendar_event_url = '';
	$calendar_event_reminder_enabled = 'false';
	$calendar_event_reminder_minutes = '15';
	$calendar_event_reminder_email = '';

//pre-populate the form when editing an existing event
	if (!empty($id)) {
		$sql = "select * from v_calendar_events ";
		$sql .= "where calendar_event_uuid = :calendar_event_uuid ";
		$sql .= "and (domain_uuid = :domain_uuid or domain_uuid is null) ";
		$parameters['calendar_event_uuid'] = $id;
		$parameters['domain_uuid'] = $_SESSION['domain_uuid'];
		$row = $database->select($sql, $parameters, 'row');
		unset($sql, $parameters);
		//stop when the event does not exist or belongs to another domain
		if (empty($row)) {
			echo "access denied";
			exit;
		}

		//track the domain of the event (global events have no domain_uuid)
		$calendar_event_is_global = empty($row['domain_uuid']);
		$calendar_event_title = $row['calendar_event_title'];
		$calendar_event_description = $row['calendar_event_description'];
		$calendar_event_location = $row['calendar_event_location'];
		$calendar_event_timezone = !empty($row['calendar_event_timezone']) ? $row['calendar_event_timezone'] : $calendar_event_timezone;
		$calendar_event_start = $row['calendar_event_start'];
		$calendar_event_end = $row['calendar_event_end'];
		$calendar_event_all_day = $row['calendar_event_all_day'];
		$calendar_event_recurrence_rule = $row['calendar_event_recurrence_rule'];
		$calendar_event_type = !empty($row['calendar_event_type']) ? $row['calendar_event_type'] : 'event';
		$calendar_event_status = $row['calendar_event_status'];
		$calendar_event_transparency = $row['calendar_event_transparency'];
		$calendar_event_color = $row['calendar_event_color'];
		$calendar_event_url = $row['calendar_event_url'];
		$calendar_event_reminder_enabled = ($row['calendar_event_reminder_enabled'] ?? 'false') == 'true' ? 'true' : 'false';
		$calendar_event_reminder_minutes = !empty($row['calendar_event_reminder_minutes']) ? $row['calendar_event_reminder_minutes'] : '15';
		$calendar_event_reminder_email = $row['calendar_event_reminder_email'] ?? '';
	}

//process the http post
	if (!empty($_POST)) {

		//validate the token
			$token = new token;
			if (!$token->validate($_SERVER['PHP_SELF'])) {
				message::add($text['message-invalid_token'],'negative');
				header('Location: calendar.php');
				exit;
			}

		//check permissions
			if (!empty($id)) {
				if (!permission_exists('calendar_event_edit')) {
					echo "access denied";
					exit;
				}
			}
			else {
				if (!permission_exists('calendar_event_add')) {
					echo "access denied";
					exit;
				}
			}

			//global events can only be edited by users with the domain permission
			if ($calendar_event_is_global && !permission_exists('calendar_event_domain')) {
				echo "access denied";
				exit;
			}

			//get the global flag from the request (only offered to users with the domain permission)
			$calendar_event_global = false;
			if (isset($_POST['calendar_event_global']) && permission_exists('calendar_event_domain')) {
				$calendar_event_global = ($_POST['calendar_event_global'] === 'true');
			}

			//determine the domain uuid for the event (empty string = global)
			$domain_uuid = $calendar_event_global ? '' : $_SESSION['domain_uuid'];

		//prepare the post values
			$calendar_event_title = trim($_POST['calendar_event_title'] ?? '');
			$calendar_event_description = trim($_POST['calendar_event_description'] ?? '');
			$calendar_event_location = trim($_POST['calendar_event_location'] ?? '');
			//validate the time zone against the list of supported identifiers, fall back to the domain default
			$calendar_event_timezone = trim($_POST['calendar_event_timezone'] ?? '');
			if (empty($calendar_event_timezone) || !in_array($calendar_event_timezone, DateTimeZone::listIdentifiers(), true)) {
				$calendar_event_timezone = $time_zone;
			}
			$calendar_event_all_day = (($_POST['calendar_event_all_day'] ?? 'false') == 'true') ? 'true' : 'false';
			//combine the posted start date and time into a single datetime for storage
			$start_date = trim($_POST['calendar_event_start_date'] ?? '');
			$start_time = trim($_POST['calendar_event_start_time'] ?? '');
			//for all day events the times are optional, default the start time to midnight
			if ($calendar_event_all_day == 'true' && !empty($start_date) && empty($start_time)) { $start_time = '00:00'; }
			$calendar_event_start = '';
			if (!empty($start_date) && !empty($start_time) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date) && preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $start_time)) {
				$start_timestamp = strtotime($start_date.' '.$start_time);
				if ($start_timestamp !== false) {
					$calendar_event_start = date('Y-m-d H:i:s', $start_timestamp);
				}
			}
			//combine the posted end date and time into a single datetime for storage
			$end_date = trim($_POST['calendar_event_end_date'] ?? '');
			$end_time = trim($_POST['calendar_event_end_time'] ?? '');
			//for all day events the times are optional, default the end time to the end of the day
			if ($calendar_event_all_day == 'true' && !empty($end_date) && empty($end_time)) { $end_time = '23:59'; }
			$calendar_event_end = '';
			if (!empty($end_date) && !empty($end_time) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date) && preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $end_time)) {
				$end_timestamp = strtotime($end_date.' '.$end_time);
				if ($end_timestamp !== false) {
					$calendar_event_end = date('Y-m-d H:i:s', $end_timestamp);
				}
			}
			$calendar_event_recurrence_rule = trim($_POST['calendar_event_recurrence_rule'] ?? '');
			$calendar_event_type = in_array($_POST['calendar_event_type'] ?? '', calendar::event_types) ? $_POST['calendar_event_type'] : 'event';
			$calendar_event_status = in_array($_POST['calendar_event_status'] ?? '', ['confirmed', 'tentative', 'cancelled']) ? $_POST['calendar_event_status'] : 'confirmed';
			$calendar_event_transparency = in_array($_POST['calendar_event_transparency'] ?? '', ['opaque', 'transparent']) ? $_POST['calendar_event_transparency'] : 'opaque';
			$calendar_event_color = preg_match('/^#[0-9a-fA-F]{6}$/', $_POST['calendar_event_color'] ?? '') ? $_POST['calendar_event_color'] : '';
			$calendar_event_url = trim($_POST['calendar_event_url'] ?? '');
			$calendar_event_reminder_enabled = (($_POST['calendar_event_reminder_enabled'] ?? 'false') == 'true') ? 'true' : 'false';
			$calendar_event_reminder_minutes = in_array($_POST['calendar_event_reminder_minutes'] ?? '', ['5', '10', '15', '30', '60', '120', '1440']) ? $_POST['calendar_event_reminder_minutes'] : '15';
			$calendar_event_reminder_email = trim($_POST['calendar_event_reminder_email'] ?? '');

		//validate the fields
			$error = false;
			if (empty($calendar_event_title)) {
				message::add($text['message-required_title'],'negative');
				$error = true;
			}
			//the start and end are not required for all day events
			if ($calendar_event_all_day != 'true') {
				if (empty($calendar_event_start) || empty($calendar_event_end)) {
					message::add($text['message-required_start_end'],'negative');
					$error = true;
				}
			}
			if (!$error && !empty($calendar_event_start) && !empty($calendar_event_end) && strtotime($calendar_event_end) < strtotime($calendar_event_start)) {
				message::add($text['message-invalid_date_range'],'negative');
				$error = true;
			}
			if (!$error && $calendar_event_reminder_enabled == 'true' && !empty($calendar_event_reminder_email)) {
				//validate each email address in the comma separated list
					$reminder_emails = array_filter(array_map('trim', explode(',', $calendar_event_reminder_email)));
					foreach ($reminder_emails as $reminder_email) {
						if (!valid_email($reminder_email)) {
							message::add($text['message-invalid_email'],'negative');
							$error = true;
							break;
						}
					}
			}

		//build the array and save it when the validation passed
			if (!$error) {
				//prepare the array
				$x = 0;
				$array['calendar_events'][$x]['calendar_event_uuid'] = !empty($id) ? $id : uuid();
				$array['calendar_events'][$x]['domain_uuid'] = is_uuid($domain_uuid) ? $domain_uuid : null;
				$array['calendar_events'][$x]['calendar_event_title'] = $calendar_event_title;
				$array['calendar_events'][$x]['calendar_event_description'] = $calendar_event_description;
				$array['calendar_events'][$x]['calendar_event_location'] = $calendar_event_location;
				$array['calendar_events'][$x]['calendar_event_timezone'] = $calendar_event_timezone;
				$array['calendar_events'][$x]['calendar_event_start'] = $calendar_event_start;
				$array['calendar_events'][$x]['calendar_event_end'] = $calendar_event_end;
				$array['calendar_events'][$x]['calendar_event_all_day'] = $calendar_event_all_day;
				$array['calendar_events'][$x]['calendar_event_recurrence_rule'] = $calendar_event_recurrence_rule;
				$array['calendar_events'][$x]['calendar_event_type'] = $calendar_event_type;
				$array['calendar_events'][$x]['calendar_event_status'] = $calendar_event_status;
				$array['calendar_events'][$x]['calendar_event_transparency'] = $calendar_event_transparency;
				$array['calendar_events'][$x]['calendar_event_color'] = $calendar_event_color;
				$array['calendar_events'][$x]['calendar_event_url'] = $calendar_event_url;
				$array['calendar_events'][$x]['calendar_event_reminder_enabled'] = $calendar_event_reminder_enabled;
				$array['calendar_events'][$x]['calendar_event_reminder_minutes'] = $calendar_event_reminder_minutes;
				$array['calendar_events'][$x]['calendar_event_reminder_email'] = $calendar_event_reminder_email;
				$array['calendar_events'][$x]['calendar_event_reminder_sent'] = 'false';

				//save the array
				$database->app_name = 'calendar';
				$database->app_uuid = '7002fade-467b-a5a6-0324-08dd14d143b7';
				$result = $database->save($array);
				if ($result === false) {
					//save failed - show the error message
					message::add($database->message['message'] ?? 'Save failed', 'negative');
					if (!empty($database->message['details'][0]['message'])) {
						message::add($database->message['details'][0]['message'], 'negative');
					}
				}
				else {
					//save succeeded
					unset($array);
					message::add($text['message-calendar_event_saved']);
					header('Location: calendar.php?view=day&date='.urlencode($date ?? date('Y-m-d')));
					exit;
				}
			}
	}

//split the start and end datetimes into date and time values for the form fields
	$calendar_event_start_date = '';
	$calendar_event_start_time = '';
	$calendar_event_end_date = '';
	$calendar_event_end_time = '';
	if (!empty($calendar_event_start)) {
		$calendar_event_start_timestamp = strtotime($calendar_event_start);
		if ($calendar_event_start_timestamp !== false) {
			$calendar_event_start_date = date('Y-m-d', $calendar_event_start_timestamp);
			$calendar_event_start_time = date('H:i', $calendar_event_start_timestamp);
		}
	}
	if (!empty($calendar_event_end)) {
		$calendar_event_end_timestamp = strtotime($calendar_event_end);
		if ($calendar_event_end_timestamp !== false) {
			$calendar_event_end_date = date('Y-m-d', $calendar_event_end_timestamp);
			$calendar_event_end_time = date('H:i', $calendar_event_end_timestamp);
		}
	}

//pre-populate from the URL date when adding a new event
	if (empty($id) && !empty($date) && empty($_POST)) {
		if (!empty($time)) {
			$calendar_event_start_date = $date;
			$calendar_event_start_time = $time;
			if (!empty($end)) {
				$end_timestamp = strtotime($date.' '.$end.':00');
				//the end time can be 24:00 (end of day)
				if ($end == '24:00') {
					$end_timestamp = strtotime($date.' 23:59:59') + 1;
				}
				//make sure the end is after the start
				if ($end_timestamp <= strtotime($date.' '.$time.':00')) {
					$end_timestamp = strtotime($date.' '.$time.':00 +1 hour');
				}
			}
			else {
				$end_timestamp = strtotime($date.' '.$time.':00 +1 hour');
			}
			$calendar_event_end_date = date('Y-m-d', $end_timestamp);
			$calendar_event_end_time = date('H:i', $end_timestamp);
		}
		else {
			$calendar_event_start_date = $date;
			$calendar_event_start_time = '09:00';
			$calendar_event_end_date = $date;
			$calendar_event_end_time = '10:00';
		}
	}

//build the common recurrence rule options (RRULE format)
	$recurrence_options = [
		'' => $text['option-recurrence_none'],
		'FREQ=DAILY' => $text['option-recurrence_daily'],
		'FREQ=WEEKLY' => $text['option-recurrence_weekly'],
		'FREQ=WEEKLY;BYDAY=MO' => $text['option-recurrence_weekly_monday'],
		'FREQ=WEEKLY;BYDAY=FR' => $text['option-recurrence_weekly_friday'],
		'FREQ=WEEKLY;INTERVAL=2' => $text['option-recurrence_biweekly'],
		'FREQ=MONTHLY' => $text['option-recurrence_monthly'],
		'FREQ=MONTHLY;INTERVAL=3' => $text['option-recurrence_quarterly'],
		'FREQ=YEARLY' => $text['option-recurrence_yearly'],
	];
	//when editing an existing event with a rule that is not in the common list, keep it as a custom option
	$recurrence_custom = !empty($calendar_event_recurrence_rule) && !array_key_exists($calendar_event_recurrence_rule, $recurrence_options);

//create token
	$object = new token;
	$token = $object->create($_SERVER['PHP_SELF']);

//additional includes
	$document['title'] = $text['title-calendar_event_edit'];
	require_once "resources/header.php";

//show the content
	echo "<form method='post' name='frm' id='frm'>\n";

	echo "<div class='action_bar' id='action_bar'>\n";
	echo "	<div class='heading'><b>".$text['title-calendar_event_edit']."</b></div>\n";
	echo "	<div class='actions'>\n";
	echo button::create(['type'=>'button','label'=>$text['button-back'],'icon'=>$settings->get('theme', 'button_icon_back'),'id'=>'btn_back','style'=>'margin-right: 15px;','link'=>'calendar.php']);
	echo button::create(['type'=>'submit','label'=>$text['button-save'],'icon'=>$settings->get('theme', 'button_icon_save'),'id'=>'btn_save','name'=>'action','value'=>'save']);
	echo "	</div>\n";
	echo "	<div style='clear: both;'></div>\n";
	echo "</div>\n";

	echo $text['title_description-calendar_event_edit']."\n";
	echo "<br /><br />\n";

	echo "<div class='card'>\n";
	echo "<table width='100%' border='0' cellpadding='0' cellspacing='0'>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncellreq' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_title']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	<input class='formfld' type='text' name='calendar_event_title' id='calendar_event_title' value=\"".escape($calendar_event_title)."\" maxlength='255' required>\n";
	echo "	<br />\n";
	echo "	".$text['description-calendar_event_title']."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_description']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	<textarea class='formfld' name='calendar_event_description' id='calendar_event_description' rows='6' style='width: 225px; max-width: 100%; box-sizing: border-box; height: 56px;'>".escape($calendar_event_description)."</textarea>\n";
	echo "	<br />\n";
	echo "	".$text['description-calendar_event_description']."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_location']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	<input class='formfld' type='text' name='calendar_event_location' id='calendar_event_location' value=\"".escape($calendar_event_location)."\" maxlength='255'>\n";
	echo "	<br />\n";
	echo "	".$text['description-calendar_event_location']."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_timezone']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	<select class='formfld' name='calendar_event_timezone' id='calendar_event_timezone'>\n";
	$time_zone_identifiers = DateTimeZone::listIdentifiers();
	$time_zone_previous_category = '';
	foreach ($time_zone_identifiers as $time_zone_identifier) {
		$time_zone_category = explode("/", $time_zone_identifier)[0];
		if ($time_zone_category != $time_zone_previous_category) {
			if (!empty($time_zone_previous_category)) {
				echo "		</optgroup>\n";
			}
			echo "		<optgroup label='".escape($time_zone_category)."'>\n";
			$time_zone_previous_category = $time_zone_category;
		}
		echo "		<option value='".escape($time_zone_identifier)."'".($calendar_event_timezone == $time_zone_identifier ? " selected='selected'" : null).">".escape($time_zone_identifier)."</option>\n";
	}
	if (!empty($time_zone_previous_category)) {
		echo "		</optgroup>\n";
	}
	echo "	</select>\n";
	echo "	<br />\n";
	echo "	".$text['description-calendar_event_timezone']."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncellreq' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_start']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	<input class='formfld' type='date' name='calendar_event_start_date' id='calendar_event_start_date' value=\"".escape($calendar_event_start_date)."\" style='min-width: 150px; width: 150px;' required>\n";
	echo "	<input class='formfld' type='time' name='calendar_event_start_time' id='calendar_event_start_time' value=\"".escape($calendar_event_start_time)."\" style='min-width: 130px; width: 130px; margin-left: 5px;' required>\n";
	echo "	<br />\n";
	echo "	".$text['description-calendar_event_start']."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncellreq' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_end']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	<input class='formfld' type='date' name='calendar_event_end_date' id='calendar_event_end_date' value=\"".escape($calendar_event_end_date)."\" style='min-width: 150px; width: 150px;' required>\n";
	echo "	<input class='formfld' type='time' name='calendar_event_end_time' id='calendar_event_end_time' value=\"".escape($calendar_event_end_time)."\" style='min-width: 130px; width: 130px; margin-left: 5px;' required>\n";
	echo "	<br />\n";
	echo "	".$text['description-calendar_event_end']."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_all_day']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	<input type='checkbox' name='calendar_event_all_day' id='calendar_event_all_day' value='true' ".($calendar_event_all_day == 'true' ? 'checked' : null).">\n";
	echo "	<br />\n";
	echo "	".$text['description-calendar_event_all_day']."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_recurrence_rule']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	<select class='formfld' name='calendar_event_recurrence_select' id='calendar_event_recurrence_select' onchange=\"document.getElementById('calendar_event_recurrence_rule').style.display = this.value == 'custom' ? '' : 'none';\">\n";
	foreach ($recurrence_options as $value => $label) {
		echo "		<option value=\"".escape($value)."\" ".($calendar_event_recurrence_rule == $value ? 'selected' : null).">".$label."</option>\n";
	}
	echo "		<option value='custom' ".($recurrence_custom ? 'selected' : null).">".$text['option-recurrence_custom']."</option>\n";
	echo "	</select>\n";
	echo "	<br />\n";
	echo "	<input class='formfld' type='text' name='calendar_event_recurrence_rule' id='calendar_event_recurrence_rule' value=\"".escape($calendar_event_recurrence_rule)."\" maxlength='255' style='margin-top: 5px; ".($recurrence_custom ? '' : 'display: none;')."'>\n";
	echo "	<br />\n";
	echo "	".$text['description-calendar_event_recurrence_rule']."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_type']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	<select class='formfld' name='calendar_event_type' id='calendar_event_type'>\n";
	echo "		<option value='event' ".($calendar_event_type == 'event' ? 'selected' : null).">".$text['option-type_event']."</option>\n";
	echo "		<option value='task' ".($calendar_event_type == 'task' ? 'selected' : null).">".$text['option-type_task']."</option>\n";
	echo "		<option value='birthday' ".($calendar_event_type == 'birthday' ? 'selected' : null).">".$text['option-type_birthday']."</option>\n";
	echo "		<option value='holiday' ".($calendar_event_type == 'holiday' ? 'selected' : null).">".$text['option-type_holiday']."</option>\n";
	echo "		<option value='out_of_office' ".($calendar_event_type == 'out_of_office' ? 'selected' : null).">".$text['option-type_out_of_office']."</option>\n";
	echo "		<option value='focus_time' ".($calendar_event_type == 'focus_time' ? 'selected' : null).">".$text['option-type_focus_time']."</option>\n";
	echo "		<option value='anniversary' ".($calendar_event_type == 'anniversary' ? 'selected' : null).">".$text['option-type_anniversary']."</option>\n";
	echo "		<option value='vacation' ".($calendar_event_type == 'vacation' ? 'selected' : null).">".$text['option-type_vacation']."</option>\n";
	echo "		<option value='appointment' ".($calendar_event_type == 'appointment' ? 'selected' : null).">".$text['option-type_appointment']."</option>\n";
	echo "		<option value='maintenance' ".($calendar_event_type == 'maintenance' ? 'selected' : null).">".$text['option-type_maintenance']."</option>\n";
	echo "	</select>\n";
	echo "	<br />\n";
	echo "	".$text['description-calendar_event_type']."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_status']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	<select class='formfld' name='calendar_event_status' id='calendar_event_status'>\n";
	echo "		<option value='confirmed' ".($calendar_event_status == 'confirmed' ? 'selected' : null).">".$text['option-status_confirmed']."</option>\n";
	echo "		<option value='tentative' ".($calendar_event_status == 'tentative' ? 'selected' : null).">".$text['option-status_tentative']."</option>\n";
	echo "		<option value='cancelled' ".($calendar_event_status == 'cancelled' ? 'selected' : null).">".$text['option-status_cancelled']."</option>\n";
	echo "	</select>\n";
	echo "	<br />\n";
	echo "	".$text['description-calendar_event_status']."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_transparency']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	<select class='formfld' name='calendar_event_transparency' id='calendar_event_transparency'>\n";
	echo "		<option value='opaque' ".($calendar_event_transparency == 'opaque' ? 'selected' : null).">".$text['option-transparency_opaque']."</option>\n";
	echo "		<option value='transparent' ".($calendar_event_transparency == 'transparent' ? 'selected' : null).">".$text['option-transparency_transparent']."</option>\n";
	echo "	</select>\n";
	echo "	<br />\n";
	echo "	".$text['description-calendar_event_transparency']."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_color']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	<input class='formfld' type='color' name='calendar_event_color' id='calendar_event_color' value=\"".escape($calendar_event_color ?: '#3164ad')."\">\n";
	echo "	<br />\n";
	echo "	".$text['description-calendar_event_color']."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_url']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	<input class='formfld' type='url' name='calendar_event_url' id='calendar_event_url' value=\"".escape($calendar_event_url)."\" maxlength='255'>\n";
	echo "	<br />\n";
	echo "	".$text['description-calendar_event_url']."\n";
	echo "</td>\n";
	echo "</tr>\n";

	//reminder fields
	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_reminder_enabled']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	<input type='checkbox' name='calendar_event_reminder_enabled' id='calendar_event_reminder_enabled' value='true' ".($calendar_event_reminder_enabled == 'true' ? 'checked' : null)." onchange=\"document.querySelectorAll('.reminder_options').forEach(option => {option.style.display = this.checked ? '' : 'none';});\">\n";
	echo "	<br />\n";
	echo "	".$text['description-calendar_event_reminder_enabled']."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr class='reminder_options' style='".($calendar_event_reminder_enabled == 'true' ? '' : 'display: none;')."'>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_reminder_minutes']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	<select class='formfld' name='calendar_event_reminder_minutes' id='calendar_event_reminder_minutes'>\n";
	$reminder_options = ['5' => '5 minutes', '10' => '10 minutes', '15' => '15 minutes', '30' => '30 minutes', '60' => '1 hour', '120' => '2 hours', '1440' => '1 day'];
	foreach ($reminder_options as $value => $label) {
		echo "		<option value='".$value."' ".($calendar_event_reminder_minutes == $value ? 'selected' : null).">".$label."</option>\n";
	}
	echo "	</select>\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr class='reminder_options' style='".($calendar_event_reminder_enabled == 'true' ? '' : 'display: none;')."'>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_reminder_email']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	<input class='formfld' type='text' name='calendar_event_reminder_email' id='calendar_event_reminder_email' value=\"".escape($calendar_event_reminder_email)."\" maxlength='500' placeholder='user@example.com, user2@example.com'>\n";
	echo "	<br />\n";
	echo "	".$text['description-calendar_event_reminder_email']."\n";
	echo "</td>\n";
	echo "</tr>\n";

	if (permission_exists('calendar_event_domain')) {
		echo "<tr>\n";
		echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
		echo "	".$text['select-global']."\n";
		echo "</td>\n";
		echo "<td width='70%' class='vtable' align='left'>\n";
		if ($input_toggle_style_switch) {
			echo "	<span class='switch'>\n";
		}
		echo "	<select class='formfld' name='calendar_event_global' id='calendar_event_global'>\n";
		echo "		<option value='false' ".($calendar_event_is_global ? null : "selected='selected'").">".$text['option-false']."</option>\n";
		echo "		<option value='true' ".($calendar_event_is_global ? "selected='selected'" : null).">".$text['option-true']."</option>\n";
		echo "	</select>\n";
		if ($input_toggle_style_switch) {
			echo "		<span class='slider'></span>\n";
			echo "	</span>\n";
		}
		echo "</td>\n";
		echo "</tr>\n";
	}
	echo "</table>\n";
	echo "</div>\n";

	echo "<input type='hidden' name='".$token['name']."' value='".$token['hash']."'>\n";
	echo "</form>\n";

//include the footer
	require_once "resources/footer.php";

?>
