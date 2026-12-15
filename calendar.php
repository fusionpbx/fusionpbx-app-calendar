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

//check permissions
	if (!permission_exists('calendar_event_view')) {
		echo "access denied";
		exit;
	}

//set the global variables
	global $database, $settings;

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

//determine the view and the date
	$view = $_GET['view'] ?? 'month';
	if (!in_array($view, ['day', 'week', 'month', 'year'])) {
		$view = 'month';
	}
	$date = $_GET['date'] ?? '';
	if (empty($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
		$date = date('Y-m-d');
	}

//get the search string
	$search = trim($_GET['search'] ?? '');

//create token
	$object = new token;
	$token = $object->create($_SERVER['PHP_SELF']);

//create the calendar object
	$calendar = new calendar;
	$calendar->domain_uuid = $_SESSION['domain_uuid'];
	$calendar->timezone = $settings->get('domain', 'time_zone', date_default_timezone_get());

//process the http post (ics import)
	if (!empty($_POST) && !empty($_FILES['ulfile'])) {
		//validate the token
			$token_obj = new token;
			if (!$token_obj->validate($_SERVER['PHP_SELF'])) {
				message::add($text['message-invalid_token'], 'negative');
				header('Location: calendar.php');
				exit;
			}

		//check permissions
			if (!permission_exists('calendar_event_add')) {
				echo "access denied";
				exit;
			}

		//validate the uploaded file
			$upload_error = '';
			if (empty($_FILES['ulfile']['tmp_name']) || !is_uploaded_file($_FILES['ulfile']['tmp_name'])) {
				$upload_error = $text['message-no_file_selected'] ?? 'No file selected.';
			}
			elseif ($_FILES['ulfile']['error'] != UPLOAD_ERR_OK) {
				$upload_error = $text['message-upload_failed'] ?? 'The file upload failed.';
			}
			elseif (filesize($_FILES['ulfile']['tmp_name']) > 5242880) {
				$upload_error = $text['message-file_too_large'] ?? 'The file is too large (max 5 MB).';
			}
			elseif (strtolower(pathinfo(basename($_FILES['ulfile']['name'] ?? ''), PATHINFO_EXTENSION)) !== 'ics') {
				$upload_error = $text['message-invalid_file_type'] ?? 'Invalid file type. Please select an iCal (ICS) file.';
			}

		//import the events
			if (!empty($upload_error)) {
				message::add($upload_error, 'negative');
			}
			else {
				$ics_content = (string) file_get_contents($_FILES['ulfile']['tmp_name']);
				if (stripos($ics_content, 'BEGIN:VEVENT') === false) {
					message::add($text['message-invalid_ics_file'] ?? 'The uploaded file is not a valid iCal (ICS) file.', 'negative');
				}
				else {
					$results = $calendar->import_ics($ics_content);
					if ($results['imported'] > 0) {
						$message = ($text['message-ics_imported'] ?? 'Events imported').': '.$results['imported'];
						if ($results['skipped'] > 0) {
							$message .= ', '.($text['message-ics_skipped'] ?? 'Events skipped').': '.$results['skipped'];
						}
						message::add($message);
					}
					elseif ($results['invalid'] > 0) {
						message::add($text['message-ics_invalid'] ?? 'No valid events found in the ICS file.', 'negative');
					}
					else {
						message::add($text['message-ics_no_events'] ?? 'No new events to import.');
					}
				}
			}

		//redirect the browser
			header('Location: calendar.php?view='.urlencode($view).'&date='.urlencode($date));
			exit;
	}

//determine the date range for the current view
//note: end_datetime is exclusive (midnight of the day AFTER the last day in the range)
//this prevents events on the next day from leaking into the current view
	switch ($view) {
		case 'day':
			$start_datetime = $date . ' 00:00:00';
			$end_datetime = date('Y-m-d 00:00:00', strtotime($date . ' +1 day'));
			break;
		case 'week':
			$start_datetime = date('Y-m-d 00:00:00', strtotime($date.' -'.date('w', strtotime($date)).' days'));
			$end_datetime = date('Y-m-d 00:00:00', strtotime($start_datetime . ' +7 days'));
			break;
		case 'year':
			$start_datetime = date('Y', strtotime($date)) . '-01-01 00:00:00';
			$end_datetime = (date('Y', strtotime($date)) + 1) . '-01-01 00:00:00';
			break;
		case 'month':
		default:
			$start_datetime = date('Y-m-01 00:00:00', strtotime($date));
			$end_datetime = date('Y-m-d 00:00:00', strtotime($start_datetime . ' +1 month'));
			break;
	}

//get the events for the current view
	$events = $calendar->get_events($start_datetime, $end_datetime, !empty($search) ? $search : null);

//build the navigation dates
	$previous_date = $date;
	$next_date = $date;
	switch ($view) {
		case 'day':
			$previous_date = date('Y-m-d', strtotime($date . ' -1 day'));
			$next_date = date('Y-m-d', strtotime($date . ' +1 day'));
			break;
		case 'week':
			$previous_date = date('Y-m-d', strtotime($date . ' -1 week'));
			$next_date = date('Y-m-d', strtotime($date . ' +1 week'));
			break;
		case 'month':
			$previous_date = date('Y-m-d', strtotime($date . ' -1 month'));
			$next_date = date('Y-m-d', strtotime($date . ' +1 month'));
			break;
		case 'year':
			$previous_date = date('Y-m-d', strtotime($date . ' -1 year'));
			$next_date = date('Y-m-d', strtotime($date . ' +1 year'));
			break;
	}

//additional includes
	$document['title'] = $text['title-calendar'];
	require_once "resources/header.php";

//include the calendar styles
	echo "<link rel='stylesheet' type='text/css' href='resources/css/calendar.php?updated=".time()."'>\n";

//show the content
	// echo "<div class='action_bar' id='action_bar'>\n";
	// echo "	<div class='heading'><b>".$text['title-calendar']."</b></div>\n";
	// echo "	<div class='actions'>\n";
	// if (permission_exists('calendar_event_add')) {
	// 	echo button::create(['type'=>'button','label'=>$text['button-add'],'icon'=>$settings->get('theme', 'button_icon_add'),'id'=>'btn_add','name'=>'btn_add','style'=>'margin-right: 15px;','link'=>'calendar_event_edit.php?date='.urlencode($date)]);
	// }
	// echo "		<form id='form_search' class='inline' method='get'>\n";
	// echo "		<input type='hidden' name='view' value='".escape($view)."'>\n";
	// echo "		<input type='hidden' name='date' value='".escape($date)."'>\n";
	// echo "		<input type='text' class='txt list-search' name='search' id='search' value=\"".escape($search)."\" placeholder=\"".$text['label-search']."\">\n";
	// echo button::create(['label'=>$text['button-search'],'icon'=>$settings->get('theme', 'button_icon_search'),'type'=>'submit','id'=>'btn_search']);
	// if (!empty($search)) {
	// 	echo button::create(['label'=>$text['button-clear'],'icon'=>'times','type'=>'button','id'=>'btn_clear','link'=>'calendar.php?view='.urlencode($view).'&date='.urlencode($date)]);
	// }
	// echo "		</form>\n";
	// echo "	</div>\n";
	// echo "	<div style='clear: both;'></div>\n";
	// echo "</div>\n";

//show the navigation buttons, the current date title and the view controls on the same line
	echo "<div class='calendar_title'>\n";
	echo "	<div class='calendar_title_text'>\n";
	switch ($view) {
		case 'day':
			echo date('l, F j, Y', strtotime($date));
			break;
		case 'week':
			echo $text['label-week'].' '.date('W, Y', strtotime($date));
			break;
		case 'month':
			echo date('F Y', strtotime($date));
			break;
		case 'year':
			echo date('Y', strtotime($date));
			break;
	}
	if (!empty($search)) {
		echo " <span class='calendar_search_indicator'>(".$text['label-search_results'].": ".count($events).")</span>";
	}
	echo "	</div>\n";
	echo "	<div class='calendar_navigation'>\n";
	echo button::create(['type'=>'button','title'=>$text['button-previous'],'icon'=>'chevron-left','class'=>'link','link'=>'calendar.php?view='.urlencode($view).'&date='.urlencode($previous_date).(!empty($search) ? '&search='.urlencode($search) : null)]);
	echo button::create(['type'=>'button','label'=>$text['button-today'],'class'=>'link','link'=>'calendar.php?view='.urlencode($view).'&date='.urlencode(date('Y-m-d')).(!empty($search) ? '&search='.urlencode($search) : null)]);
	echo button::create(['type'=>'button','title'=>$text['button-next'],'icon'=>'chevron-right','class'=>'link','link'=>'calendar.php?view='.urlencode($view).'&date='.urlencode($next_date).(!empty($search) ? '&search='.urlencode($search) : null)]);
	echo "	</div>\n";
	echo "	<div class='calendar_views'>\n";
	echo "		<form id='form_view' class='inline' method='get'>\n";
	echo "			<input type='hidden' name='date' value='".escape($date)."'>\n";
	if (!empty($search)) {
		echo "			<input type='hidden' name='search' value='".escape($search)."'>\n";
	}
	echo "			<select name='view' id='select_view' class='formfld' onchange='this.form.submit();'>\n";
	echo "			<option value='day'".($view == 'day' ? " selected='selected'" : null).">".$text['button-day']."</option>\n";
	echo "			<option value='week'".($view == 'week' ? " selected='selected'" : null).">".$text['button-week']."</option>\n";
	echo "			<option value='month'".($view == 'month' ? " selected='selected'" : null).">".$text['button-month']."</option>\n";
	echo "			<option value='year'".($view == 'year' ? " selected='selected'" : null).">".$text['button-year']."</option>\n";
	echo "			</select>\n";
	if (permission_exists('calendar_event_view')) {
		echo button::create(['type'=>'button','label'=>$text['label-ics_export'],'icon'=>'download','id'=>'btn_ics','name'=>'btn_ics','style'=>'margin-left: 10px;','link'=>'calendar_ics.php?view='.urlencode($view).'&date='.urlencode($date).(!empty($search) ? '&search='.urlencode($search) : null)]);
	}
	echo "			<noscript>\n";
	echo button::create(['label'=>$text['button-search'],'icon'=>$settings->get('theme', 'button_icon_search'),'type'=>'submit']);
	echo "			</noscript>\n";
	echo "		</form>\n";
	if (permission_exists('calendar_event_add')) {
		echo "		<form id='form_ics_import' class='inline' method='post' enctype='multipart/form-data'>\n";
		echo "			<input type='hidden' name='".$token['name']."' value='".$token['hash']."'>\n";
		echo "			<input name='ulfile' type='file' class='formfld fileinput' id='ulfile' accept='.ics,text/calendar'>\n";
		echo button::create(['type'=>'submit','label'=>$text['label-ics_import'] ?? $text['button-import'],'icon'=>$settings->get('theme', 'button_icon_import'),'id'=>'btn_ics_import','name'=>'btn_ics_import','style'=>'margin-left: 10px;']);
		echo "		</form>\n";
	}
	echo "	</div>\n";
	echo "</div>\n";
	echo "<br />\n";

//get the visible date range for the current view (used by the export)
	switch ($view) {
		case 'day':
			$range_start = $date;
			$range_end = $date;
			break;
		case 'week':
			$range_start = date('Y-m-d', strtotime('monday this week', strtotime($date)));
			$range_end = date('Y-m-d', strtotime('sunday this week', strtotime($date)));
			break;
		case 'month':
			$range_start = date('Y-m-01', strtotime($date));
			$range_end = date('Y-m-t', strtotime($date));
			break;
		case 'year':
			$range_start = date('Y-01-01', strtotime($date));
			$range_end = date('Y-12-31', strtotime($date));
			break;
	}

//get the time format (12h or 24h)
	$time_format = $settings->get('domain', 'time_format', '24h');

//show the calendar
	switch ($view) {
		case 'day':
			echo $calendar->render_day_view($date, $events);
			//drag across the quarter hour slots to create an event for the selected range
			echo "	<script>\n";
			echo "	(function() {\n";
			echo "		var grid = document.querySelector('.calendar_day_grid');\n";
			echo "		if (!grid) { return; }\n";
			echo "		var date = grid.getAttribute('data-date');\n";
			echo "		var time_format = '".escape($time_format)."';\n";
			echo "		var drag_start = null;\n";
			echo "		var selection = null;\n";
			echo "		function convert_to_24h(time) {\n";
			echo "			var match = time.match(/^(\\d{1,2}):(\\d{2})\\s*(am|pm)$/i);\n";
			echo "			if (!match) { return time; }\n";
			echo "			var hours = parseInt(match[1], 10);\n";
			echo "			var minutes = match[2];\n";
			echo "			var suffix = match[3].toLowerCase();\n";
			echo "			if (suffix == 'pm' && hours < 12) { hours += 12; }\n";
			echo "			if (suffix == 'am' && hours == 12) { hours = 0; }\n";
			echo "			return (hours < 10 ? '0' : '') + hours + ':' + minutes;\n";
			echo "		}\n";
			echo "		function slot_time(slot) {\n";
			echo "			var time = slot.querySelector('.calendar_day_slot_time');\n";
			echo "			return time ? time.textContent.trim() : '';\n";
			echo "		}\n";
			echo "		function slot_index(slot) {\n";
			echo "			return Array.prototype.indexOf.call(grid.querySelectorAll('.calendar_day_slot'), slot);\n";
			echo "		}\n";
			echo "		function clear_selection() {\n";
			echo "			if (selection) { selection.remove(); selection = null; }\n";
			echo "			grid.querySelectorAll('.calendar_day_slot_drag').forEach(function(el) { el.classList.remove('calendar_day_slot_drag'); });\n";
			echo "		}\n";
			echo "		grid.addEventListener('mousedown', function(e) {\n";
			echo "			if (e.button !== 0) { return; }\n";
			echo "			var slot = e.target.closest('.calendar_day_slot');\n";
			echo "			if (!slot || e.target.closest('.calendar_event_chip') || e.target.closest('.calendar_day_slot_add')) { return; }\n";
			echo "			e.preventDefault();\n";
			echo "			clear_selection();\n";
			echo "			drag_start = slot_index(slot);\n";
			echo "			selection = document.createElement('div');\n";
			echo "			selection.className = 'calendar_day_drag_selection';\n";
			echo "			grid.appendChild(selection);\n";
			echo "			update_selection(slot);\n";
			echo "		});\n";
			echo "		grid.addEventListener('mouseover', function(e) {\n";
			echo "			if (drag_start === null) { return; }\n";
			echo "			var slot = e.target.closest('.calendar_day_slot');\n";
			echo "			if (slot) { update_selection(slot); }\n";
			echo "		});\n";
			echo "		document.addEventListener('mouseup', function(e) {\n";
			echo "			if (drag_start === null) { return; }\n";
			echo "			var slots = grid.querySelectorAll('.calendar_day_slot');\n";
			echo "			var start = Math.max(Math.min(drag_start, slots.length - 1), 0);\n";
			echo "			var end = Math.max(Math.min(drag_start, slots.length - 1), 0);\n";
			echo "			if (selection) {\n";
			echo "				var highlighted = [];\n";
			echo "				slots.forEach(function(slot, index) {\n";
			echo "					if (slot.classList.contains('calendar_day_slot_drag')) { highlighted.push(index); }\n";
			echo "				});\n";
			echo "				if (highlighted.length > 0) { start = Math.min.apply(null, highlighted); end = Math.max.apply(null, highlighted); }\n";
			echo "			}\n";
			echo "			var start_time = slot_time(slots[start]);\n";
			echo "			var end_index = end + 1;\n";
			echo "			var end_time = end_index < slots.length ? slot_time(slots[end_index]) : '24:00';\n";
			echo "			drag_start = null;\n";
			echo "			clear_selection();\n";
			echo "			if (!start_time) { return; }\n";
			echo "			if (time_format == '12h') {\n";
			echo "				start_time = convert_to_24h(start_time);\n";
			echo "				end_time = convert_to_24h(end_time);\n";
			echo "			}\n";
			echo "			window.location.href = 'calendar_event_edit.php?date=' + encodeURIComponent(date) + '&time=' + encodeURIComponent(start_time) + '&end=' + encodeURIComponent(end_time);\n";
			echo "		});\n";
			echo "		function update_selection(current) {\n";
			echo "			var slots = grid.querySelectorAll('.calendar_day_slot');\n";
			echo "			var current_index = slot_index(current);\n";
			echo "			var from = Math.min(drag_start, current_index);\n";
			echo "			var to = Math.max(drag_start, current_index);\n";
			echo "			slots.forEach(function(slot, index) {\n";
			echo "				slot.classList.toggle('calendar_day_slot_drag', index >= from && index <= to);\n";
			echo "			});\n";
			echo "			var slot_height = 28;\n";
			echo "			selection.style.top = (from * slot_height) + 'px';\n";
			echo "			selection.style.height = ((to - from + 1) * slot_height - 2) + 'px';\n";
			echo "		}\n";
			echo "	})();\n";
			echo "	</script>\n";
			break;
		case 'week':
			echo $calendar->render_week_view($date, $events);
			break;
		case 'month':
			echo $calendar->render_month_view($date, $events);
			break;
		case 'year':
			echo $calendar->render_year_view($date, $events);
			break;
	}

//include the footer
	require_once "resources/footer.php";

?>
