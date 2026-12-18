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
	if (!permission_exists('calendar_event_add')) {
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

//get the view and the date from the request (used to return the calendar to the same view after the import)
	$view = $_POST['view'] ?? $_GET['view'] ?? 'month';
	if (!in_array($view, ['day', 'week', 'month', 'year'])) {
		$view = 'month';
	}
	$date = $_POST['date'] ?? $_GET['date'] ?? '';
	if (empty($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
		$date = date('Y-m-d');
	}
	$search = trim($_POST['search'] ?? $_GET['search'] ?? '');

//get the event type to assign to the imported events
	$calendar_event_type = $_POST['calendar_event_type'] ?? 'event';
	if (!in_array($calendar_event_type, calendar::event_types)) {
		$calendar_event_type = 'event';
	}

//get the global flag for the imported events (only offered to users with the domain permission)
	$calendar_event_global = false;
	if (isset($_POST['calendar_event_global']) && permission_exists('calendar_event_domain')) {
		$calendar_event_global = ($_POST['calendar_event_global'] === 'true');
	}

//determine the domain uuid for the imported events (empty string = global)
	$domain_uuid = $calendar_event_global ? '' : $_SESSION['domain_uuid'];

//determine if the theme uses the toggle switch style for boolean inputs (same logic as resources/header.php)
	$input_toggle_style_switch = (substr($settings->get('theme', 'input_toggle_style', 'switch_round'), 0, 6) == 'switch');

//create token
	$object = new token;
	$token = $object->create($_SERVER['PHP_SELF']);

//create the calendar object
	$calendar = new calendar;
	$calendar->domain_uuid = $_SESSION['domain_uuid'];
	$calendar->timezone = $time_zone;

//determine if the page is embedded in the calendar pop over (iframe)
	$embed = (($_GET['embed'] ?? '') === '1');

//the cancel button closes the pop over when embedded and the window when opened standalone
	$cancel_onclick = $embed ? 'if (window.parent && window.parent !== window && typeof window.parent.calendar_import_close === \'function\') { window.parent.calendar_import_close(); } else { window.close(); }' : 'window.close();';

//process the http post (ics import)
	$import_error = '';
	$import_message = '';
	$import_success = false;
	$import_results = null;
	if (!empty($_POST) && !empty($_FILES['ulfile'])) {
		//validate the token
			$token_obj = new token;
			if (!$token_obj->validate($_SERVER['PHP_SELF'])) {
				$import_error = $text['message-invalid_token'] ?? 'Invalid Token';
			}

		//validate the uploaded file
			elseif (empty($_FILES['ulfile']['tmp_name']) || !is_uploaded_file($_FILES['ulfile']['tmp_name'])) {
				$import_error = $text['message-no_file_selected'] ?? 'No file selected.';
			}
			elseif ($_FILES['ulfile']['error'] != UPLOAD_ERR_OK) {
				$import_error = $text['message-upload_failed'] ?? 'The file upload failed.';
			}
			elseif (filesize($_FILES['ulfile']['tmp_name']) > 5242880) {
				$import_error = $text['message-file_too_large'] ?? 'The file is too large (max 5 MB).';
			}
			elseif (strtolower(pathinfo(basename($_FILES['ulfile']['name'] ?? ''), PATHINFO_EXTENSION)) !== 'ics') {
				$import_error = $text['message-invalid_file_type'] ?? 'Invalid file type. Please select an iCal (ICS) file.';
			}

		//import the events
			else {
				$ics_content = (string) file_get_contents($_FILES['ulfile']['tmp_name']);
				if (stripos($ics_content, 'BEGIN:VEVENT') === false) {
					$import_error = $text['message-invalid_ics_file'] ?? 'The uploaded file is not a valid iCal (ICS) file.';
				}
				else {
					$import_results = $calendar->import_ics($ics_content, $calendar_event_type, $domain_uuid);
				}
			}

		//determine the import result message
			if (!empty($import_error)) {
				message::add($import_error, 'negative');
			}
			elseif (!empty($import_results)) {
				if ($import_results['imported'] > 0) {
					$import_message = ($text['message-ics_imported'] ?? 'Events imported').': '.$import_results['imported'];
					if ($import_results['skipped'] > 0) {
						$import_message .= ', '.($text['message-ics_skipped'] ?? 'Events skipped').': '.$import_results['skipped'];
					}
					message::add($import_message);
					$import_success = true;
				}
				elseif ($import_results['invalid'] > 0) {
					message::add($text['message-ics_invalid'] ?? 'No valid events found in the ICS file.', 'negative');
				}
				else {
					$import_message = $text['message-ics_no_events'] ?? 'No new events to import.';
					message::add($import_message);
					$import_success = true;
				}
			}
	}
//the import succeeded; close the pop over and refresh the calendar (or close the popup window)
	if ($import_success) {
		//embedded in the calendar pop over: close the pop over and refresh the calendar (the message is shown on the calendar)
			if ($embed) {
				echo "<!DOCTYPE html>\n";
				echo "<html>\n";
				echo "<head>\n";
				echo "	<title>".escape($text['title-calendar_event_import'] ?? 'Import Events')."</title>\n";
				echo "</head>\n";
				echo "<body style='margin: 0; padding: 24px; font-family: arial; font-size: 13px; text-align: center;'>\n";
				echo "	<p style='margin: 0;'>".escape(!empty($import_message) ? $import_message : ($text['message-ics_imported'] ?? 'Events imported'))."</p>\n";
				echo "	<script>\n";
				echo "		if (window.parent && window.parent !== window && typeof window.parent.calendar_import_close === 'function') {\n";
				echo "			window.parent.calendar_import_close();\n";
				echo "			window.setTimeout(function() { window.parent.location.reload(); }, 450);\n";
				echo "		}\n";
				echo "	</script>\n";
				echo "</body>\n";
				echo "</html>\n";
				exit;
			}

		//build the calendar url (with the view, date and search of the original request)
			$redirect_url = 'calendar.php?view='.urlencode($view).'&date='.urlencode($date).(!empty($search) ? '&search='.urlencode($search) : null);

		//show a short confirmation and close the popup (the message is shown on the calendar by the opener window)
			echo "<!DOCTYPE html>\n";
			echo "<html>\n";
			echo "<head>\n";
			echo "	<title>".escape($text['title-calendar_event_import'] ?? 'Import Events')."</title>\n";
			echo "</head>\n";
			echo "<body style='margin: 0; padding: 24px; font-family: arial; font-size: 13px; text-align: center;'>\n";
			echo "	<p style='margin: 0 0 12px 0;'>".escape(!empty($import_message) ? $import_message : ($text['message-ics_imported'] ?? 'Events imported'))."</p>\n";
			echo "	<script>\n";
			echo "		if (window.opener && !window.opener.closed) {\n";
			echo "			window.opener.location.href = ".json_encode($redirect_url).";\n";
			echo "			window.opener.focus();\n";
			echo "		}\n";
			echo "		window.setTimeout(function() { window.close(); }, 500);\n";
			echo "		window.setTimeout(function() { var link = document.getElementById('done_link'); if (link) { link.style.display = 'inline'; } }, 800);\n";
			echo "	</script>\n";
			echo "	<a id='done_link' href='".escape($redirect_url)."' style='display: none;'>".escape($text['button-close'] ?? 'Close')."</a>\n";
			echo "</body>\n";
			echo "</html>\n";
		exit;
	}

//build the import form and the drag and drop script (shared by the embedded and standalone views)
	ob_start();

//show the content
	echo "<div class='calendar_import_description'>".escape($text['description-ics_import'] ?? 'Upload an iCal (ICS) file to import events.')."</div>\n";

//show the import form
	echo "<form id='form_ics_import' class='calendar_import_form' method='post' enctype='multipart/form-data'>\n";
	echo "	<input type='hidden' name='".$token['name']."' value='".$token['hash']."'>\n";
	echo "	<input type='hidden' name='view' value='".escape($view)."'>\n";
	echo "	<input type='hidden' name='date' value='".escape($date)."'>\n";
	if (!empty($search)) {
		echo "	<input type='hidden' name='search' value='".escape($search)."'>\n";
	}
	echo "	<input name='ulfile' type='file' id='ulfile' class='calendar_import_input' accept='.ics,text/calendar'>\n";
	echo "	<div class='calendar_import_zone' id='calendar_import_zone'>\n";
	echo "		<span class='calendar_import_zone_icon'><i class='fa fa-upload'></i></span>\n";
	echo "		<span class='calendar_import_zone_text'>".escape($text['label-ics_import_drop'] ?? 'Drag & drop an iCal (ICS) file here')."</span>\n";
	echo "		<span class='calendar_import_zone_or'>".escape($text['label-ics_import_or'] ?? 'or')."</span>\n";
	echo "	</div>\n";
	echo "	<div class='calendar_import_file'>\n";
	echo "		".button::create(['type'=>'button','label'=>$text['button-browse'] ?? 'Browse','icon'=>'folder-open','id'=>'btn_browse','name'=>'btn_browse','onclick'=>"document.getElementById('ulfile').click();"])."\n";
	echo "		<span id='calendar_import_file_name' class='calendar_import_file_name'></span>\n";
	echo "	</div>\n";
	echo "	<div class='calendar_import_type'>\n";
	echo "		<label for='calendar_event_type'>".escape($text['label-calendar_event_type'] ?? 'Type')."</label>\n";
	echo "		<select class='formfld' name='calendar_event_type' id='calendar_event_type'>\n";
	echo "			<option value='event'".($calendar_event_type == 'event' ? " selected='selected'" : null).">".escape($text['option-type_event'] ?? 'Event')."</option>\n";
	echo "			<option value='task'".($calendar_event_type == 'task' ? " selected='selected'" : null).">".escape($text['option-type_task'] ?? 'Task')."</option>\n";
	echo "			<option value='birthday'".($calendar_event_type == 'birthday' ? " selected='selected'" : null).">".escape($text['option-type_birthday'] ?? 'Birthday')."</option>\n";
	echo "			<option value='holiday'".($calendar_event_type == 'holiday' ? " selected='selected'" : null).">".escape($text['option-type_holiday'] ?? 'Holiday')."</option>\n";
	echo "			<option value='out_of_office'".($calendar_event_type == 'out_of_office' ? " selected='selected'" : null).">".escape($text['option-type_out_of_office'] ?? 'Out of Office')."</option>\n";
	echo "			<option value='focus_time'".($calendar_event_type == 'focus_time' ? " selected='selected'" : null).">".escape($text['option-type_focus_time'] ?? 'Focus Time')."</option>\n";
	echo "			<option value='anniversary'".($calendar_event_type == 'anniversary' ? " selected='selected'" : null).">".escape($text['option-type_anniversary'] ?? 'Anniversary')."</option>\n";
	echo "			<option value='vacation'".($calendar_event_type == 'vacation' ? " selected='selected'" : null).">".escape($text['option-type_vacation'] ?? 'Vacation')."</option>\n";
	echo "			<option value='appointment'".($calendar_event_type == 'appointment' ? " selected='selected'" : null).">".escape($text['option-type_appointment'] ?? 'Appointment')."</option>\n";
	echo "			<option value='maintenance'".($calendar_event_type == 'maintenance' ? " selected='selected'" : null).">".escape($text['option-type_maintenance'] ?? 'Maintenance')."</option>\n";
	echo "		</select>\n";
	echo "	</div>\n";
	if (permission_exists('calendar_event_domain')) {
		echo "	<div class='calendar_import_type'>\n";
		echo "		<label for='calendar_event_global'>".escape($text['select-global'] ?? 'Global')."</label>\n";
		if ($input_toggle_style_switch) {
			echo "		<span class='switch'>\n";
		}
		echo "		<select class='formfld' name='calendar_event_global' id='calendar_event_global'>\n";
		echo "			<option value='false' ".($calendar_event_global ? null : "selected='selected'").">".escape($text['option-false'] ?? 'false')."</option>\n";
		echo "			<option value='true' ".($calendar_event_global ? "selected='selected'" : null).">".escape($text['option-true'] ?? 'true')."</option>\n";
		echo "		</select>\n";
		if ($input_toggle_style_switch) {
			echo "			<span class='slider'></span>\n";
			echo "		</span>\n";
		}
		echo "	</div>\n";
	}
	echo "	<div class='calendar_import_actions'>\n";
	echo "		".button::create(['type'=>'submit','label'=>$text['label-ics_import'] ?? $text['button-import'] ?? 'Import','icon'=>$settings->get('theme', 'button_icon_import'),'id'=>'btn_import','name'=>'btn_import'])."\n";
	echo "		".button::create(['type'=>'button','label'=>$text['button-cancel'] ?? 'Cancel','icon'=>$settings->get('theme', 'button_icon_cancel'),'id'=>'btn_cancel','name'=>'btn_cancel','onclick'=>$cancel_onclick])."\n";
	echo "	</div>\n";
	echo "</form>\n";
//add the drag and drop behavior
	echo "	<script>\n";
	echo "	(function() {\n";
	echo "		var zone = document.getElementById('calendar_import_zone');\n";
	echo "		var input = document.getElementById('ulfile');\n";
	echo "		var file_name = document.getElementById('calendar_import_file_name');\n";
	echo "		var no_file_message = ".json_encode($text['message-no_file_selected'] ?? 'No file selected.').";\n";
	echo "		var invalid_type_message = ".json_encode($text['message-invalid_file_type'] ?? 'Invalid file type. Please select an iCal (ICS) file.').";\n";
	echo "		function show_selected_file() {\n";
	echo "			if (input.files && input.files.length > 0) {\n";
	echo "				file_name.textContent = input.files[0].name;\n";
	echo "				file_name.classList.add('calendar_import_file_name_selected');\n";
	echo "			}\n";
	echo "			else {\n";
	echo "				file_name.textContent = '';\n";
	echo "				file_name.classList.remove('calendar_import_file_name_selected');\n";
	echo "			}\n";
	echo "		}\n";
	echo "		input.addEventListener('change', show_selected_file);\n";
	echo "		zone.addEventListener('click', function() { input.click(); });\n";
	echo "		['dragenter', 'dragover'].forEach(function(type) {\n";
	echo "			zone.addEventListener(type, function(e) { e.preventDefault(); e.stopPropagation(); zone.classList.add('calendar_import_zone_dragover'); });\n";
	echo "		});\n";
	echo "		['dragleave', 'dragend'].forEach(function(type) {\n";
	echo "			zone.addEventListener(type, function(e) { e.preventDefault(); e.stopPropagation(); zone.classList.remove('calendar_import_zone_dragover'); });\n";
	echo "		});\n";
	echo "		zone.addEventListener('drop', function(e) {\n";
	echo "			e.preventDefault();\n";
	echo "			e.stopPropagation();\n";
	echo "			zone.classList.remove('calendar_import_zone_dragover');\n";
	echo "			if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {\n";
	echo "				input.files = e.dataTransfer.files;\n";
	echo "				show_selected_file();\n";
	echo "			}\n";
	echo "		});\n";
	echo "		document.getElementById('form_ics_import').addEventListener('submit', function(e) {\n";
	echo "			if (!input.files || input.files.length === 0) {\n";
	echo "				e.preventDefault();\n";
	echo "				alert(no_file_message);\n";
	echo "				return;\n";
	echo "			}\n";
	echo "			var name = input.files[0].name || '';\n";
	echo "			if (name.toLowerCase().split('.').pop() !== 'ics') {\n";
	echo "				e.preventDefault();\n";
	echo "				alert(invalid_type_message);\n";
	echo "			}\n";
	echo "		});\n";
	echo "	})();\n";
	echo "	</script>\n";

	$form_and_script = ob_get_clean();

//show the embedded view (inside the calendar pop over)
	if ($embed) {
		echo "<!DOCTYPE html>\n";
		echo "<html>\n";
		echo "<head>\n";
		echo "	<meta charset='utf-8'>\n";
		echo "	<title>".escape($text['title-calendar_event_import'] ?? 'Import Events')."</title>\n";
		echo "	<link rel='stylesheet' type='text/css' href='".PROJECT_PATH."/resources/fontawesome/css/all.min.css.php'>\n";
		echo "	<link rel='stylesheet' type='text/css' href='".PROJECT_PATH."/themes/default/css.php'>\n";
		echo "	<link rel='stylesheet' type='text/css' href='resources/css/calendar.php?updated=".time()."'>\n";
		echo "</head>\n";
		echo "<body class='calendar_import_embed'>\n";
		//show the title (calendar icon and import)
		echo "	<div class='calendar_import_title'>\n";
		echo "		<span class='calendar_import_title_icon'><i class='fa fa-calendar'></i></span>\n";
		echo "		<span class='calendar_import_title_text'>".escape($text['label-ics_import'] ?? 'Import')."</span>\n";
		echo "	</div>\n";
		if (!empty($import_error)) {
			echo "	<div class='calendar_import_error'>".escape($import_error)."</div>\n";
		}
		echo $form_and_script;
		//slide toggle (the same behavior as the theme template, the pop over is an iframe without it)
		echo "	<script>\n";
		echo "		(function() {\n";
		echo "			var switches = document.getElementsByClassName('switch');\n";
		echo "			var toggle = function() {\n";
		echo "				this.children[0].value = (this.children[0].value == 'false' ? 'true' : 'false');\n";
		echo "				this.children[0].dispatchEvent(new Event('change'));\n";
		echo "			};\n";
		echo "			for (var i = 0; i < switches.length; i++) {\n";
		echo "				switches[i].addEventListener('click', toggle, false);\n";
		echo "			}\n";
		echo "		})();\n";
		echo "	</script>\n";
		echo "	<script language='JavaScript' type='text/javascript' src='".PROJECT_PATH."/resources/fontawesome/js/all.min.js.php' defer></script>\n";
		echo "</body>\n";
		echo "</html>\n";
		exit;
	}

//additional includes
	$document['title'] = $text['title-calendar_event_import'] ?? 'Import Events';
	require_once "resources/header.php";

//include the calendar styles (the same dynamic stylesheet used by the calendar)
	echo "<link rel='stylesheet' type='text/css' href='resources/css/calendar.php?updated=".time()."'>\n";

//show the form and the drag and drop script
	echo $form_and_script;

//include the footer
	require_once "resources/footer.php";