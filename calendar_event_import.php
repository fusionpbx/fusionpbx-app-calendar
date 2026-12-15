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
					$import_results = $calendar->import_ics($ics_content);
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
				echo "\t<title>".escape($text['title-calendar_event_import'] ?? 'Import Events')."</title>\n";
				echo "</head>\n";
				echo "<body style='margin: 0; padding: 24px; font-family: arial; font-size: 13px; text-align: center;'>\n";
				echo "\t<p style='margin: 0;'>".escape(!empty($import_message) ? $import_message : ($text['message-ics_imported'] ?? 'Events imported'))."</p>\n";
				echo "\t<script>\n";
				echo "\t\tif (window.parent && window.parent !== window && typeof window.parent.calendar_import_close === 'function') {\n";
				echo "\t\t\twindow.parent.calendar_import_close();\n";
				echo "\t\t\twindow.setTimeout(function() { window.parent.location.reload(); }, 450);\n";
				echo "\t\t}\n";
				echo "\t</script>\n";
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
			echo "\t<title>".escape($text['title-calendar_event_import'] ?? 'Import Events')."</title>\n";
			echo "</head>\n";
			echo "<body style='margin: 0; padding: 24px; font-family: arial; font-size: 13px; text-align: center;'>\n";
			echo "\t<p style='margin: 0 0 12px 0;'>".escape(!empty($import_message) ? $import_message : ($text['message-ics_imported'] ?? 'Events imported'))."</p>\n";
			echo "\t<script>\n";
			echo "\t\tif (window.opener && !window.opener.closed) {\n";
			echo "\t\t\twindow.opener.location.href = ".json_encode($redirect_url).";\n";
			echo "\t\t\twindow.opener.focus();\n";
			echo "\t\t}\n";
			echo "\t\twindow.setTimeout(function() { window.close(); }, 500);\n";
			echo "\t\twindow.setTimeout(function() { var link = document.getElementById('done_link'); if (link) { link.style.display = 'inline'; } }, 800);\n";
			echo "\t</script>\n";
			echo "\t<a id='done_link' href='".escape($redirect_url)."' style='display: none;'>".escape($text['button-close'] ?? 'Close')."</a>\n";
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
	echo "\t<input type='hidden' name='".$token['name']."' value='".$token['hash']."'>\n";
	echo "\t<input type='hidden' name='view' value='".escape($view)."'>\n";
	echo "\t<input type='hidden' name='date' value='".escape($date)."'>\n";
	if (!empty($search)) {
		echo "\t<input type='hidden' name='search' value='".escape($search)."'>\n";
	}
	echo "\t<input name='ulfile' type='file' id='ulfile' class='calendar_import_input' accept='.ics,text/calendar'>\n";
	echo "\t<div class='calendar_import_zone' id='calendar_import_zone'>\n";
	echo "\t\t<span class='calendar_import_zone_icon'><i class='fa fa-upload'></i></span>\n";
	echo "\t\t<span class='calendar_import_zone_text'>".escape($text['label-ics_import_drop'] ?? 'Drag & drop an iCal (ICS) file here')."</span>\n";
	echo "\t\t<span class='calendar_import_zone_or'>".escape($text['label-ics_import_or'] ?? 'or')."</span>\n";
	echo "\t</div>\n";
	echo "\t<div class='calendar_import_file'>\n";
	echo "\t\t".button::create(['type'=>'button','label'=>$text['button-browse'] ?? 'Browse','icon'=>'folder-open','id'=>'btn_browse','name'=>'btn_browse','onclick'=>"document.getElementById('ulfile').click();"])."\n";
	echo "\t\t<span id='calendar_import_file_name' class='calendar_import_file_name'></span>\n";
	echo "\t</div>\n";
	echo "\t<div class='calendar_import_actions'>\n";
	echo "\t\t".button::create(['type'=>'submit','label'=>$text['label-ics_import'] ?? $text['button-import'] ?? 'Import','icon'=>$settings->get('theme', 'button_icon_import'),'id'=>'btn_import','name'=>'btn_import'])."\n";
	echo "\t\t".button::create(['type'=>'button','label'=>$text['button-cancel'] ?? 'Cancel','icon'=>$settings->get('theme', 'button_icon_cancel'),'id'=>'btn_cancel','name'=>'btn_cancel','onclick'=>$cancel_onclick])."\n";
	echo "\t</div>\n";
	echo "</form>\n";
//add the drag and drop behavior
	echo "\t<script>\n";
	echo "\t(function() {\n";
	echo "\t\tvar zone = document.getElementById('calendar_import_zone');\n";
	echo "\t\tvar input = document.getElementById('ulfile');\n";
	echo "\t\tvar file_name = document.getElementById('calendar_import_file_name');\n";
	echo "\t\tvar no_file_message = ".json_encode($text['message-no_file_selected'] ?? 'No file selected.').";\n";
	echo "\t\tvar invalid_type_message = ".json_encode($text['message-invalid_file_type'] ?? 'Invalid file type. Please select an iCal (ICS) file.').";\n";
	echo "\t\tfunction show_selected_file() {\n";
	echo "\t\t\tif (input.files && input.files.length > 0) {\n";
	echo "\t\t\t\tfile_name.textContent = input.files[0].name;\n";
	echo "\t\t\t\tfile_name.classList.add('calendar_import_file_name_selected');\n";
	echo "\t\t\t}\n";
	echo "\t\t\telse {\n";
	echo "\t\t\t\tfile_name.textContent = '';\n";
	echo "\t\t\t\tfile_name.classList.remove('calendar_import_file_name_selected');\n";
	echo "\t\t\t}\n";
	echo "\t\t}\n";
	echo "\t\tinput.addEventListener('change', show_selected_file);\n";
	echo "\t\tzone.addEventListener('click', function() { input.click(); });\n";
	echo "\t\t['dragenter', 'dragover'].forEach(function(type) {\n";
	echo "\t\t\tzone.addEventListener(type, function(e) { e.preventDefault(); e.stopPropagation(); zone.classList.add('calendar_import_zone_dragover'); });\n";
	echo "\t\t});\n";
	echo "\t\t['dragleave', 'dragend'].forEach(function(type) {\n";
	echo "\t\t\tzone.addEventListener(type, function(e) { e.preventDefault(); e.stopPropagation(); zone.classList.remove('calendar_import_zone_dragover'); });\n";
	echo "\t\t});\n";
	echo "\t\tzone.addEventListener('drop', function(e) {\n";
	echo "\t\t\te.preventDefault();\n";
	echo "\t\t\te.stopPropagation();\n";
	echo "\t\t\tzone.classList.remove('calendar_import_zone_dragover');\n";
	echo "\t\t\tif (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {\n";
	echo "\t\t\t\tinput.files = e.dataTransfer.files;\n";
	echo "\t\t\t\tshow_selected_file();\n";
	echo "\t\t\t}\n";
	echo "\t\t});\n";
	echo "\t\tdocument.getElementById('form_ics_import').addEventListener('submit', function(e) {\n";
	echo "\t\t\tif (!input.files || input.files.length === 0) {\n";
	echo "\t\t\t\te.preventDefault();\n";
	echo "\t\t\t\talert(no_file_message);\n";
	echo "\t\t\t\treturn;\n";
	echo "\t\t\t}\n";
	echo "\t\t\tvar name = input.files[0].name || '';\n";
	echo "\t\t\tif (name.toLowerCase().split('.').pop() !== 'ics') {\n";
	echo "\t\t\t\te.preventDefault();\n";
	echo "\t\t\t\talert(invalid_type_message);\n";
	echo "\t\t\t}\n";
	echo "\t\t});\n";
	echo "\t})();\n";
	echo "\t</script>\n";

	$form_and_script = ob_get_clean();

//show the embedded view (inside the calendar pop over)
	if ($embed) {
		echo "<!DOCTYPE html>\n";
		echo "<html>\n";
		echo "<head>\n";
		echo "\t<meta charset='utf-8'>\n";
		echo "\t<title>".escape($text['title-calendar_event_import'] ?? 'Import Events')."</title>\n";
		echo "\t<link rel='stylesheet' type='text/css' href='".PROJECT_PATH."/resources/fontawesome/css/all.min.css.php'>\n";
		echo "\t<link rel='stylesheet' type='text/css' href='".PROJECT_PATH."/themes/default/css.php'>\n";
		echo "\t<link rel='stylesheet' type='text/css' href='resources/css/calendar.php?updated=".time()."'>\n";
		echo "</head>\n";
		echo "<body class='calendar_import_embed'>\n";
		//show the title (calendar icon and import)
		echo "\t<div class='calendar_import_title'>\n";
		echo "\t\t<span class='calendar_import_title_icon'><i class='fa fa-calendar'></i></span>\n";
		echo "\t\t<span class='calendar_import_title_text'>".escape($text['label-ics_import'] ?? 'Import')."</span>\n";
		echo "\t</div>\n";
		if (!empty($import_error)) {
			echo "\t<div class='calendar_import_error'>".escape($import_error)."</div>\n";
		}
		echo $form_and_script;
		echo "\t<script language='JavaScript' type='text/javascript' src='".PROJECT_PATH."/resources/fontawesome/js/all.min.js.php' defer></script>\n";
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