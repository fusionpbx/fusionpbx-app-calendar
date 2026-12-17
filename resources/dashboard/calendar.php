<?php

//includes files
	require_once dirname(__DIR__, 4) . "/resources/require.php";
	require_once "resources/check_auth.php";

//check permissions
	if (!permission_exists('calendar_event_view')) {
		return;
	}

//set the global variables
	global $database, $settings, $widget_chart_type;

//convert to a key
	$widget_key = str_replace(' ', '_', strtolower($widget_name));

//add multi-lingual support
	$language = new text;
	$text = $language->get($settings->get('domain', 'language', 'en-us'), 'app/calendar');

//get the dashboard label
	$widget_label = $text['header-'.$widget_key] ?? $text['title-calendar'] ?? $widget_name;

//calendar and event links
	$calendar_link = PROJECT_PATH."/app/calendar/calendar.php";
	$event_view_link = PROJECT_PATH."/app/calendar/calendar_event_view.php?id=";
	$event_edit_link = PROJECT_PATH."/app/calendar/calendar_event_edit.php?id=";
	$show_edit_link = permission_exists('calendar_event_edit');

//set the row style
	$c = 0;
	$row_style["0"] = "row_style0";
	$row_style["1"] = "row_style1";

//set the timezone to match the domain setting so the event times display correctly, save the current values to restore them after rendering
	$php_time_zone_default = date_default_timezone_get();
	$time_zone = preg_replace('#[^A-Za-z0-9_+/-]#', '', (string) $settings->get('domain', 'time_zone', ''));
	$db_time_zone_default = null;
	if ($time_zone !== '' && in_array($time_zone, timezone_identifiers_list(), true)) {
		date_default_timezone_set($time_zone);
		if (!empty($database->db)) {
			$db_time_zone_default = $database->select("select current_setting('TimeZone')", null, 'column');
			$database->db->exec("SET timezone = '".$time_zone."'");
		}
	}

//get the upcoming events from today up to 7 days in ascending order
	$week_start = date('Y-m-d 00:00:00');
	$week_end = date('Y-m-d 00:00:00', strtotime($week_start.' +7 days'));
	$sql = "select ";
	$sql .= "calendar_event_uuid, ";
	$sql .= "calendar_event_title, ";
	$sql .= "calendar_event_location, ";
	$sql .= "calendar_event_start, ";
	$sql .= "calendar_event_all_day ";
	$sql .= "from v_calendar_events ";
	$sql .= "where (domain_uuid = :domain_uuid or domain_uuid is null) ";
	$sql .= "and calendar_event_start >= :week_start ";
	$sql .= "and calendar_event_start < :week_end ";
	$sql .= "and (calendar_event_status is null or calendar_event_status != 'cancelled') ";
	$sql .= "order by calendar_event_start asc, calendar_event_title asc ";
	$parameters['domain_uuid'] = $_SESSION['domain_uuid'];
	$parameters['week_start'] = $week_start;
	$parameters['week_end'] = $week_end;
	$events = $database->select($sql, $parameters, 'all');
	unset($sql, $parameters);

//determine the event count
	$event_count = (is_array($events)) ? @sizeof($events) : 0;

//begin widget
	echo "<div class='hud_box'>\n";

	echo "	<div class='hud_content' ".($widget_details_state == "disabled" ? '' : "onclick=\"\$('#hud_calendar_details').slideToggle('fast');\"").">\n";
	echo "		<span class='hud_title'><a onclick=\"window.open('".$widget_url."', '".$widget_target."', '".$window_parameters."')\">".escape($widget_label)."</a></span>";

//show the upcoming event count
	if ($widget_chart_type == "icon") {
		$widget_icon = !empty($widget_icon) ? $widget_icon : 'fa-solid fa-calendar';
		echo "	<div style='position: relative; display: inline-block;' title='".escape($text['label-upcoming'] ?? 'Upcoming (7 days)')."'>\n";
		echo "		<span class='hud_stat'><i class='fas ".$widget_icon."'></i></span>\n";
		echo "		<span style='background-color: ".(!empty($widget_number_background_color) ? $widget_number_background_color : '#03c04a')."; color: ".(!empty($widget_number_text_color) ? $widget_number_text_color : '#ffffff')."; font-size: 12px; font-weight: bold; text-align: center; position: absolute; top: 23px; left: 24.5px; padding: 2px 7px 1px 7px; border-radius: 10px; white-space: nowrap;'>".number_format($event_count)."</span>\n";
		echo "	</div>\n";
	}
	else {
		echo "	<span class='hud_stat' title='".escape($text['label-upcoming'] ?? 'Upcoming (7 days)')."'>".number_format($event_count)."</span>";
	}
	echo "	</div>\n";

//details
	if ($widget_details_state != 'disabled') {
		echo "<div class='hud_details hud_box' id='hud_calendar_details'>";
		echo "<table class='tr_hover' width='100%' cellpadding='0' cellspacing='0' border='0'>\n";
		echo "<tr style='position: -webkit-sticky; position: sticky; z-index: 5; top: 0;'>\n";
		echo "<th class='hud_heading'><a href='".$calendar_link."'>".$text['label-calendar_event_start']."</a></th>\n";
		echo "<th class='hud_heading'><a href='".$calendar_link."'>".$text['label-calendar_event_title']."</a></th>\n";
		echo "<th class='hud_heading'>".$text['label-calendar_event_location']."</th>\n";
		echo "</tr>\n";
		if ($event_count > 0) {
			foreach ($events as $row) {
				//set the event link
				$event_uuid = is_uuid($row['calendar_event_uuid']) ? $row['calendar_event_uuid'] : '';
				$event_link = ($show_edit_link && $event_uuid !== '') ? $event_edit_link.$event_uuid : $event_view_link.$event_uuid;
				//format the start
				$is_all_day = (!empty($row['calendar_event_all_day']) && $row['calendar_event_all_day'] == 'true');
				$start_ts = strtotime($row['calendar_event_start']);
				if ($is_all_day) {
					$start_text = date('M j', $start_ts).' '.($text['label-all_day'] ?? 'All Day');
				}
				else {
					$start_text = date('M j', $start_ts).' '.date('g:i a', $start_ts);
				}
				echo "<tr href='".$event_link."'>\n";
				echo "	<td valign='top' class='".$row_style[$c]." hud_text' style='white-space: nowrap;'>".escape($start_text)."</td>\n";
				echo "	<td valign='top' class='".$row_style[$c]." hud_text'><a href='".$event_link."' title='".($show_edit_link ? ($text['button-edit'] ?? 'Edit') : ($text['button-view'] ?? 'View'))."'>".escape($row['calendar_event_title'])."</a></td>\n";
				echo "	<td valign='top' class='".$row_style[$c]." hud_text'>".escape($row['calendar_event_location'])."</td>\n";
				echo "</tr>\n";
				$c = ($c) ? 0 : 1;
			}
			unset($events);
		}
		else {
			echo "<tr class='".$row_style[$c]."'>\n";
			echo "	<td colspan='3' class='hud_text'>".($text['label-no_events'] ?? 'No events')."</td>\n";
			echo "</tr>\n";
		}
		echo "</table>\n";
		echo "</div>";

		echo "<span class='hud_expander' onclick=\"\$('#hud_calendar_details').slideToggle('fast');\"><span class='fas fa-ellipsis-h'></span></span>\n";
	}
	echo "</div>\n";

//restore the timezone
	date_default_timezone_set($php_time_zone_default);
	if (!empty($database->db) && !empty($db_time_zone_default)) {
		$db_time_zone_default = preg_replace('#[^A-Za-z0-9_+/-]#', '', (string) $db_time_zone_default);
		if ($db_time_zone_default !== '') {
			$database->db->exec("SET timezone = '".$db_time_zone_default."'");
		}
	}

?>
