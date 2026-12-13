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

//create the calendar object
	$calendar = new calendar;

//get the date and view from the request (defaults to the next 90 days and the past 30 days)
	$view = check_str($_GET["view"] ?? '');
	$date = check_str($_GET["date"] ?? '');
	$search = check_str($_GET["search"] ?? '');

	if (!empty($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
		switch ($view) {
			case 'day':
				$start_date = $date;
				$end_date = $date;
				break;
			case 'week':
				$start_date = date('Y-m-d', strtotime('monday this week', strtotime($date)));
				$end_date = date('Y-m-d', strtotime('sunday this week', strtotime($date)));
				break;
			case 'month':
				$start_date = date('Y-m-01', strtotime($date));
				$end_date = date('Y-m-t', strtotime($date));
				break;
			case 'year':
				$start_date = date('Y-01-01', strtotime($date));
				$end_date = date('Y-12-31', strtotime($date));
				break;
			default:
				$start_date = date('Y-m-d', strtotime('-30 days'));
				$end_date = date('Y-m-d', strtotime('+90 days'));
				break;
		}
	}
	else {
		$start_date = date('Y-m-d', strtotime('-30 days'));
		$end_date = date('Y-m-d', strtotime('+90 days'));
	}

	$start_datetime = $start_date.' 00:00:00';
	$end_datetime = $end_date.' 23:59:59';
	$events = $calendar->get_events($start_datetime, $end_datetime, !empty($search) ? $search : null);

//generate the ICS output
	header('Content-Type: text/calendar; charset=utf-8');
	$filename = !empty($date) ? 'calendar-'.$view.'-'.$date.'.ics' : 'calendar.ics';
	header('Content-Disposition: attachment; filename="'.$filename.'"');
	header('Cache-Control: no-cache, no-store, must-revalidate');
	header('Pragma: no-cache');

	echo "BEGIN:VCALENDAR\r\n";
	echo "VERSION:2.0\r\n";
	echo "PRODID:-//FusionPBX//Calendar//EN\r\n";
	echo "CALSCALE:GREGORIAN\r\n";
	echo "METHOD:PUBLISH\r\n";

	if (!empty($events) && is_array($events)) {
		foreach ($events as $event) {
			echo "BEGIN:VEVENT\r\n";
			echo "UID:".escape($event['calendar_event_uuid'])."@fusionpbx\r\n";
			echo "DTSTAMP:".gmdate('Ymd\THis\Z')."\r\n";

			//format the start and end times
			$start_timestamp = strtotime($event['calendar_event_start']);
			$end_timestamp = !empty($event['calendar_event_end']) ? strtotime($event['calendar_event_end']) : ($start_timestamp + 3600);

			if (!empty($event['calendar_event_all_day']) && $event['calendar_event_all_day'] == 'true') {
				echo "DTSTART;VALUE=DATE:".date('Ymd', $start_timestamp)."\r\n";
				echo "DTEND;VALUE=DATE:".date('Ymd', $end_timestamp)."\r\n";
			}
			else {
				echo "DTSTART:".gmdate('Ymd\THis\Z', $start_timestamp)."\r\n";
				echo "DTEND:".gmdate('Ymd\THis\Z', $end_timestamp)."\r\n";
			}

			echo "SUMMARY:".escape_ics($event['calendar_event_title'] ?? '')."\r\n";
			if (!empty($event['calendar_event_description'])) {
				echo "DESCRIPTION:".escape_ics($event['calendar_event_description'])."\r\n";
			}
			if (!empty($event['calendar_event_location'])) {
				echo "LOCATION:".escape_ics($event['calendar_event_location'])."\r\n";
			}
			if (!empty($event['calendar_event_url'])) {
				echo "URL:".escape($event['calendar_event_url'])."\r\n";
			}
			if (!empty($event['calendar_event_recurrence_rule'])) {
				echo "RRULE:".escape($event['calendar_event_recurrence_rule'])."\r\n";
			}
			if (!empty($event['calendar_event_status'])) {
				echo "STATUS:".strtoupper(escape($event['calendar_event_status']))."\r\n";
			}
			if (!empty($event['calendar_event_transparency'])) {
				echo "TRANSP:".($event['calendar_event_transparency'] == 'transparent' ? 'TRANSPARENT' : 'OPAQUE')."\r\n";
			}

			echo "END:VEVENT\r\n";
		}
	}

	echo "END:VCALENDAR\r\n";

?>