<?php

//includes files
	require_once dirname(__DIR__, 3) . "/resources/require.php";
	require_once "resources/check_auth.php";

//check permissions
	if (!permission_exists('calendar_event_view')) {
		return;
	}

//add multi-lingual support
	$language = new text;
	$text = $language->get($settings->get('domain', 'language', 'en-us'), 'app/calendar');

//get the dashboard label
	$widget_label = $text['title-calendar'] ?? 'Calendar';

//set the row style
	$c = 0;
	$row_style["0"] = "row_style0";
	$row_style["1"] = "row_style1";

//get today's events count
	$today = date('Y-m-d');
	$sql = "select count(*) ";
	$sql .= "from v_calendar_events ";
	$sql .= "where domain_uuid = :domain_uuid ";
	$sql .= "and (calendar_event_all_day = 'true' or (calendar_event_start >= :today_start and calendar_event_start < :today_end)) ";
	$parameters['domain_uuid'] = $_SESSION['domain_uuid'];
	$parameters['today_start'] = $today . ' 00:00:00';
	$parameters['today_end'] = date('Y-m-d 00:00:00', strtotime($today . ' +1 day'));
	$today_count = $database->select($sql, $parameters, 'column');
	unset($parameters);
	$today_count = (int)$today_count;

//get upcoming events count (next 7 days)
	$sql = "select count(*) ";
	$sql .= "from v_calendar_events ";
	$sql .= "where domain_uuid = :domain_uuid ";
	$sql .= "and calendar_event_start >= :now ";
	$sql .= "and calendar_event_start < :week_end ";
	$sql .= "and calendar_event_status != 'cancelled' ";
	$parameters['domain_uuid'] = $_SESSION['domain_uuid'];
	$parameters['now'] = date('Y-m-d H:i:s');
	$parameters['week_end'] = date('Y-m-d H:i:s', strtotime('+7 days'));
	$upcoming_count = $database->select($sql, $parameters, 'column');
	unset($parameters);
	$upcoming_count = (int)$upcoming_count;

//get the calendar link
	$calendar_link = PROJECT_PATH . "/app/calendar/calendar.php";

//show the content
	echo "<table class='tr' style='width: 100%;'>\n";
	echo "<tr class='" . $row_style[$c] . "'>\n";
	echo "	<td class='v'></td>\n";
	echo "	<td style='white-space: pre;'><a href='" . $calendar_link . "'>" . $widget_label . "</a></td>\n";
	echo "	<td style='text-align: right; white-space: pre;'>" . number_format($today_count) . "</td>\n";
	echo "</tr>\n";
	echo "<tr class='" . $row_style[$c] . "'>\n";
	echo "	<td class='v'></td>\n";
	echo "	<td style='white-space: pre;'>" . ($text['label-upcoming'] ?? 'Upcoming (7 days)') . "</td>\n";
	echo "	<td style='text-align: right; white-space: pre;'>" . number_format($upcoming_count) . "</td>\n";
	echo "</tr>\n";
	echo "</table>\n";

?>
