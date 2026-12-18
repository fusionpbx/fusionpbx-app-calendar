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

//define the calendar class
class calendar {

	/**
	 * declare constant variables
	 */
	const app_name = 'calendar';
	const app_uuid = '7002fade-467b-a5a6-0324-08dd14d143b7';

	/**
	 * the allowed event types (single source of truth for the whitelists)
	 *
	 * @var array
	 */
	const event_types = ['event', 'task', 'birthday', 'holiday', 'out_of_office', 'focus_time', 'anniversary', 'vacation', 'appointment', 'maintenance'];

	/**
	 * the default color per event type (used when the event has no custom color)
	 *
	 * @var array
	 */
	const event_colors = [
		'event' => '#3164ad',
		'task' => '#795548',
		'birthday' => '#22c55e',
		'holiday' => '#2e7d32',
		'out_of_office' => '#757575',
		'focus_time' => '#3f51b5',
		'anniversary' => '#ab47bc',
		'vacation' => '#00acc1',
		'appointment' => '#ff9800',
		'maintenance' => '#607d8b',
	];

	/**
	 * the database object
	 *
	 * @var object
	 */
	public $database = null;

	/**
	 * the domain uuid
	 *
	 * @var string
	 */
	public $domain_uuid = null;

	/**
	 * the timezone
	 *
	 * @var string
	 */
	public $timezone = null;

	/**
	 * the time format (12h or 24h)
	 *
	 * @var string
	 */
	public $time_format = '24h';

	/**
	 * the constructor
	 */
	public function __construct($settings = null) {
		//connect to the database
			$this->database = database::new();

		//set the domain uuid
			if (!empty($settings['domain_uuid'])) {
				$this->domain_uuid = $settings['domain_uuid'];
			}
			elseif (!empty($_SESSION['domain_uuid'])) {
				$this->domain_uuid = $_SESSION['domain_uuid'];
			}

		//set the timezone
			$this->timezone = !empty($_SESSION['domain']['timezone']['text']) ? $_SESSION['domain']['timezone']['text'] : date_default_timezone_get();

		//set the time format
			$settings_obj = new settings(['database' => $this->database, 'domain_uuid' => $this->domain_uuid]);
			$this->time_format = $settings_obj->get('domain', 'time_format', '24h');
	}

	/**
	 * get the events for a date range, scoped to the current tenant and the global events
	 *
	 * @param string $start_date the start of the range (Y-m-d H:i:s)
	 * @param string $end_date the end of the range (Y-m-d H:i:s)
	 * @param string $search optional search string
	 * @return array
	 */
	public function get_events($start_date, $end_date, $search = null) {
		$sql = "select ";
		$sql .= "calendar_event_uuid, ";
		$sql .= "calendar_event_title, ";
		$sql .= "calendar_event_description, ";
		$sql .= "calendar_event_location, ";
		$sql .= "calendar_event_start, ";
		$sql .= "calendar_event_end, ";
		$sql .= "calendar_event_all_day, ";
		$sql .= "calendar_event_status, ";
		$sql .= "calendar_event_transparency, ";
		$sql .= "calendar_event_color, ";
		$sql .= "calendar_event_url, ";
		$sql .= "calendar_event_type, ";
		$sql .= "calendar_event_recurrence_rule ";
		$sql .= "from v_calendar_events ";
		$sql .= "where (domain_uuid = :domain_uuid or domain_uuid is null) ";
		$sql .= "and ( ";
		$sql .= "(calendar_event_start < :end_date and (calendar_event_end is null or calendar_event_end > :start_date)) ";
		$sql .= "or (calendar_event_all_day = 'true' and calendar_event_start < :end_date and (calendar_event_end is null or calendar_event_end > :start_date)) ";
		$sql .= ") ";
		$sql .= "and (calendar_event_status is null or calendar_event_status != 'cancelled') ";
		if (!empty($search)) {
			$sql .= "and ( ";
			$sql .= "lower(calendar_event_title) like :search ";
			$sql .= "or lower(calendar_event_description) like :search ";
			$sql .= "or lower(calendar_event_location) like :search ";
			$sql .= ") ";
			$parameters['search'] = '%'.$search.'%';
		}
		$sql .= "order by calendar_event_start asc ";
		$parameters['domain_uuid'] = $this->domain_uuid;
		$parameters['start_date'] = $start_date;
		$parameters['end_date'] = $end_date;
		$rows = $this->database->select($sql, $parameters, 'all');
		return $rows;
	}

	/**
	 * get the events for a single day, scoped to the current tenant
	 *
	 * @param string $date the day (Y-m-d)
	 * @return array
	 */
	public function get_events_by_day($date) {
		$start_date = $date.' 00:00:00';
		$end_date = date('Y-m-d 00:00:00', strtotime($date.' +1 day'));
		return $this->get_events($start_date, $end_date);
	}

	/**
	 * get the events for a week, scoped to the current tenant
	 *
	 * @param string $date any date within the week (Y-m-d)
	 * @return array
	 */
	public function get_events_by_week($date) {
		$timestamp = strtotime($date);
		//start on Sunday (subtract the day of week offset, Sunday = 0)
			$week_start = date('Y-m-d', strtotime($date.' -'.date('w', $timestamp).' days'));
		//end on the following Sunday (exclusive)
			$week_end = date('Y-m-d', strtotime($week_start.' +7 days'));
		return $this->get_events($week_start.' 00:00:00', $week_end.' 00:00:00');
	}

	/**
	 * get the events for a month, scoped to the current tenant
	 *
	 * @param string $date any date within the month (Y-m-d)
	 * @return array
	 */
	public function get_events_by_month($date) {
		$timestamp = strtotime($date);
		$month_start = date('Y-m-01', $timestamp);
		$month_end = date('Y-m-d', strtotime($month_start.' +1 month'));
		return $this->get_events($month_start.' 00:00:00', $month_end.' 00:00:00');
	}

	/**
	 * get the events for a year, scoped to the current tenant
	 *
	 * @param string $date any date within the year (Y-m-d)
	 * @return array
	 */
	public function get_events_by_year($date) {
		$timestamp = strtotime($date);
		$year_start = date('Y-01-01', $timestamp);
		$year_end = date('Y-01-01', strtotime($year_start.' +1 year'));
		return $this->get_events($year_start.' 00:00:00', $year_end.' 00:00:00');
	}

	/**
	 * group events by day (Y-m-d)
	 *
	 * @param array $events
	 * @return array
	 */
	public function group_events_by_day($events) {
		$grouped = [];
		if (!empty($events) && is_array($events)) {
			foreach ($events as $event) {
				//determine the first and the last day the event spans
					$start_timestamp = strtotime($event['calendar_event_start']);
					$end_timestamp = !empty($event['calendar_event_end']) ? strtotime($event['calendar_event_end']) : $start_timestamp;
					if ($end_timestamp < $start_timestamp) { $end_timestamp = $start_timestamp; }
					$loop_timestamp = strtotime(date('Y-m-d', $start_timestamp));
					$end_loop_timestamp = strtotime(date('Y-m-d', $end_timestamp));
				//add the event to each day it spans so multi-day events show on every day (capped to avoid runaway loops on bad data)
					$day_count = 0;
					while ($loop_timestamp <= $end_loop_timestamp && $day_count < 366) {
						$grouped[date('Y-m-d', $loop_timestamp)][] = $event;
						$loop_timestamp = strtotime(date('Y-m-d', $loop_timestamp).' +1 day');
						$day_count++;
					}
			}
		}
		return $grouped;
	}

	/**
	 * render the day view
	 *
	 * @param string $date the day (Y-m-d)
	 * @param array $events
	 * @return string
	 */
	public function render_day_view($date, $events) {
		$today = date('Y-m-d');

		//separate all day events
		$all_day_events = [];
		$timed_events = [];
		foreach ($events as $event) {
			if (!empty($event['calendar_event_all_day']) && $event['calendar_event_all_day'] == 'true') {
				$all_day_events[] = $event;
			}
			else {
				$timed_events[] = $event;
			}
		}

		$html = "<div class='calendar_view calendar_day_view'>\n";

		//all day events
		$html .= "		<div class='calendar_day_allday'>\n";
		if (!empty($all_day_events)) {
			foreach ($all_day_events as $event) {
				$html .= $this->render_event_chip($event);
			}
		}
		else {
			$html .= "		<div class='calendar_empty'>".escape($GLOBALS['text']['label-no_events'])."</div>\n";
		}
		$html .= "		</div>\n";

		//quarter hour time grid (00:00 through 23:45)
		$html .= "		<div class='calendar_day_grid' data-date='".escape($date)."'>\n";
		for ($slot = 0; $slot < 96; $slot++) {
			$slot_start = sprintf('%02d:%02d', intdiv($slot * 15, 60), ($slot * 15) % 60);
			$slot_start_datetime = $date.' '.$slot_start.':00';
			//format the time label using the domain time format (12h or 24h)
			if ($this->time_format == '12h') {
				$slot_start_label = date('g:i a', strtotime($slot_start_datetime));
			}
			else {
				$slot_start_label = $slot_start;
			}
			$slot_end_timestamp = strtotime($slot_start_datetime) + 900;
			$now_timestamp = time();
			$is_now_slot = ($date == $today && $now_timestamp >= strtotime($slot_start_datetime) && $now_timestamp < $slot_end_timestamp);
			$now_class = $is_now_slot ? ' calendar_day_slot_now' : '';
			$html .= "			<div class='calendar_day_slot".$now_class."'>\n";
			$html .= "				<span class='calendar_day_slot_time'>".escape($slot_start_label)."</span>\n";
			$add_url = 'calendar_event_edit.php?date='.urlencode($date).'&time='.urlencode($slot_start);
			$add_title = escape($GLOBALS['text']['label-add_event']).' '.$slot_start_label;
			$html .= "				<a class='calendar_day_slot_add' href='".escape($add_url)."' title='".escape($add_title)."'></a>\n";
			$html .= "			</div>\n";
		}

		//render the timed events once, positioned over the grid so that each
		//event spans its entire duration (each quarter hour slot is 28px tall)
		$slot_height = 28;
		$day_start_timestamp = strtotime($date.' 00:00:00');
		$blocks = [];
		$columns = []; //each column is the list of end timestamps of the events it holds
		foreach ($timed_events as $event) {
			$event_start_timestamp = strtotime($event['calendar_event_start']);
			$event_end_timestamp = !empty($event['calendar_event_end']) ? strtotime($event['calendar_event_end']) : ($event_start_timestamp + 900);
			//clamp the event to the displayed day
			$event_start_timestamp = max($event_start_timestamp, $day_start_timestamp);
			$event_end_timestamp = min($event_end_timestamp, $day_start_timestamp + 86400);
			if ($event_end_timestamp <= $event_start_timestamp) {
				continue;
			}
			//find the first column where the event fits without overlapping
			$column = null;
			foreach ($columns as $index => $column_ends) {
				$fits = true;
				foreach ($column_ends as $column_end) {
					if ($event_start_timestamp < $column_end) {
						$fits = false;
						break;
					}
				}
				if ($fits) {
					$column = $index;
					$columns[$index][] = $event_end_timestamp;
					break;
				}
			}
			if ($column === null) {
				$column = count($columns);
				$columns[$column] = [$event_end_timestamp];
			}
			//calculate the position and height of the event block
			$offset_minutes = ($event_start_timestamp - $day_start_timestamp) / 60;
			$duration_minutes = ($event_end_timestamp - $event_start_timestamp) / 60;
			$blocks[] = [
				'event' => $event,
				'column' => $column,
				'top' => round($offset_minutes / 15 * $slot_height),
				'height' => max(round($duration_minutes / 15 * $slot_height), $slot_height),
			];
		}
		//determine how many columns are used so overlapping events can share the width
		//the time label column has a fixed width (--calendar_day_gutter in the css), so the events
		//are positioned with calc() to the right of it; a percentage gutter would shrink below the
		//label column at narrow widths and make the events overlap the time labels
		$column_count = max(count($columns), 1);
		foreach ($blocks as $block) {
			$column_ratio = round($block['column'] / $column_count, 4);
			$left = 'calc(var(--calendar_day_gutter) + (100% - var(--calendar_day_gutter)) * '.$column_ratio.')';
			$width = 'calc((100% - var(--calendar_day_gutter)) / '.$column_count.' - 4px)';
			$html .= "			".$this->render_event_chip($block['event'], ['class' => ' calendar_day_event', 'style' => 'top: '.$block['top'].'px; height: '.($block['height'] - 2).'px; left: '.$left.'; width: '.$width.';']);
		}

		$html .= "		</div>\n";
		$html .= "</div>\n";
		return $html;
	}

	/**
	 * render the week view
	 *
	 * @param string $date any date within the week (Y-m-d)
	 * @param array $events
	 * @return string
	 */
	public function render_week_view($date, $events) {
		$today = date('Y-m-d');
		$timestamp = strtotime($date);
		//start on Sunday (subtract the day of week offset, Sunday = 0)
		$week_start = date('Y-m-d', strtotime($date.' -'.date('w', $timestamp).' days'));

		//group events by day
			$grouped = $this->group_events_by_day($events);

		$html = "<div class='calendar_view calendar_week_view'>\n";
		$html .= "	<div class='calendar_week_grid'>\n";
		for ($day = 0; $day < 7; $day++) {
			$day_date = date('Y-m-d', strtotime($week_start.' +'.$day.' days'));
			$is_today = ($day_date == $today) ? ' calendar_today' : '';
			$day_url = 'calendar.php?date='.urlencode($day_date).'&view=day';
			$html .= "		<div class='calendar_week_day".$is_today."'>\n";
			$html .= "			<a class='calendar_week_day_header' href='".escape($day_url)."'>\n";
			$html .= "				<span class='calendar_week_day_name'>".escape(date('D', strtotime($day_date)))."</span>\n";
			$html .= "				<span class='calendar_week_day_number'>".escape(date('j', strtotime($day_date)))."</span>\n";
			$html .= "			</a>\n";
			$html .= "			<div class='calendar_week_day_events'>\n";
			if (!empty($grouped[$day_date])) {
				foreach ($grouped[$day_date] as $event) {
					$html .= $this->render_event_chip($event);
				}
			}
			$html .= "			</div>\n";
			$html .= "		</div>\n";
		}
		$html .= "	</div>\n";
		$html .= "</div>\n";
		return $html;
	}

	/**
	 * render the month view
	 *
	 * @param string $date any date within the month (Y-m-d)
	 * @param array $events
	 * @return string
	 */
	public function render_month_view($date, $events) {
		$today = date('Y-m-d');
		$timestamp = strtotime($date);
		$month_start = strtotime(date('Y-m-01', $timestamp));
		$month_name = date('F Y', $timestamp);

		//determine the grid start (sunday before the first of the month)
			$grid_start = date('Y-m-d', strtotime(date('Y-m-01', $timestamp).' -'.date('w', $month_start).' days'));

		//group events by day
			$grouped = $this->group_events_by_day($events);

		$html = "<div class='calendar_view calendar_month_view'>\n";
		$html .= "	<div class='calendar_month_grid'>\n";

		//day name headers
			for ($day = 0; $day < 7; $day++) {
				$html .= "		<div class='calendar_month_day_name'>".escape(date('D', strtotime($grid_start.' +'.$day.' days')))."</div>\n";
			}

		//6 weeks of days
			for ($week = 0; $week < 6; $week++) {
				for ($day = 0; $day < 7; $day++) {
					$cell_date = date('Y-m-d', strtotime($grid_start.' +'.($week * 7 + $day).' days'));
					$cell_timestamp = strtotime($cell_date);
					$is_today = ($cell_date == $today) ? ' calendar_today' : '';
					$is_other_month = (date('n', $cell_timestamp) != date('n', $month_start)) ? ' calendar_other_month' : '';
					$day_url = 'calendar.php?date='.urlencode($cell_date).'&view=day';
					$html .= "		<div class='calendar_month_cell".$is_today.$is_other_month."'>\n";
					$html .= "			<a class='calendar_month_cell_number' href='".escape($day_url)."'>".escape(date('j', $cell_timestamp))."</a>\n";
					$html .= "			<div class='calendar_month_cell_events'>\n";
					if (!empty($grouped[$cell_date])) {
						$event_count = 0;
						foreach ($grouped[$cell_date] as $event) {
							if ($event_count < 3) {
								$html .= $this->render_event_chip($event);
							}
							$event_count++;
						}
						if ($event_count > 3) {
							$html .= "				<a class='calendar_month_more' href='".escape($day_url)."'>+".($event_count - 3)." ".escape($GLOBALS['text']['label-more'])."</a>\n";
						}
					}
					$html .= "			</div>\n";
					$html .= "		</div>\n";
				}
			}

		$html .= "	</div>\n";
		$html .= "</div>\n";
		return $html;
	}

	/**
	 * render the year view
	 *
	 * @param string $date any date within the year (Y-m-d)
	 * @param array $events
	 * @return string
	 */
	public function render_year_view($date, $events) {
		$today = date('Y-m-d');
		$timestamp = strtotime($date);
		$year = date('Y', $timestamp);

		//group events by month (multi-day events are added to every month they span)
			$grouped = [];
			foreach ($events as $event) {
				//determine the first and the last month the event spans
					$start_timestamp = strtotime($event['calendar_event_start']);
					$end_timestamp = !empty($event['calendar_event_end']) ? strtotime($event['calendar_event_end']) : $start_timestamp;
					if ($end_timestamp < $start_timestamp) { $end_timestamp = $start_timestamp; }
					$loop_timestamp = mktime(0, 0, 0, date('n', $start_timestamp), 1, date('Y', $start_timestamp));
					$end_loop_timestamp = mktime(0, 0, 0, date('n', $end_timestamp), 1, date('Y', $end_timestamp));
				//add the event to each month it spans (capped to avoid runaway loops on bad data)
					$month_count = 0;
					while ($loop_timestamp <= $end_loop_timestamp && $month_count < 24) {
						$grouped[date('Y-m', $loop_timestamp)][] = $event;
						$loop_timestamp = mktime(0, 0, 0, date('n', $loop_timestamp) + 1, 1, date('Y', $loop_timestamp));
						$month_count++;
					}
			}

		$html = "<div class='calendar_view calendar_year_view'>\n";
		$html .= "	<div class='calendar_year_grid'>\n";
		for ($month = 1; $month <= 12; $month++) {
			$month_key = $year.'-'.sprintf('%02d', $month);
			$month_name = date('F', mktime(0, 0, 0, $month, 1));
			$month_events = $grouped[$month_key] ?? [];
			$html .= "		<div class='calendar_year_month'>\n";
			$html .= "			<div class='calendar_year_month_header'>\n";
			$html .= "				<span class='calendar_year_month_name'>".escape($month_name)."</span>\n";
			$html .= "				<span class='calendar_year_month_count'>".count($month_events)."</span>\n";
			$html .= "			</div>\n";
			$html .= "			<div class='calendar_year_month_days'>\n";
			//day name headers
				foreach (['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'] as $day_name) {
					$html .= "				<span class='calendar_year_day_name'>".$day_name."</span>\n";
				}
			//mini grid of days (aligned to weekday, sunday start)
				$days_in_month = date('t', mktime(0, 0, 0, $month, 1, $year));
				$first_day_offset = (int)date('w', mktime(0, 0, 0, $month, 1, $year));
				$event_days = [];
				foreach ($month_events as $event) {
					//mark each day of the current month that the event spans
						$start_timestamp = strtotime($event['calendar_event_start']);
						$end_timestamp = !empty($event['calendar_event_end']) ? strtotime($event['calendar_event_end']) : $start_timestamp;
						if ($end_timestamp < $start_timestamp) { $end_timestamp = $start_timestamp; }
						$loop_timestamp = strtotime(date('Y-m-d', $start_timestamp));
						$end_loop_timestamp = strtotime(date('Y-m-d', $end_timestamp));
						$day_count = 0;
						while ($loop_timestamp <= $end_loop_timestamp && $day_count < 366) {
							if (date('Y-m', $loop_timestamp) == $month_key) {
								$event_days[date('j', $loop_timestamp)] = true;
							}
							$loop_timestamp = strtotime(date('Y-m-d', $loop_timestamp).' +1 day');
							$day_count++;
						}
				}
				for ($cell = 0; $cell < $first_day_offset + $days_in_month; $cell++) {
					$day = $cell - $first_day_offset + 1;
					if ($day < 1) {
						$html .= "				<span class='calendar_year_day calendar_year_day_empty'></span>\n";
					}
					else {
						$has_event = isset($event_days[$day]) ? ' calendar_year_day_event' : '';
						$day_date = $year.'-'.sprintf('%02d', $month).'-'.sprintf('%02d', $day);
						$day_url = 'calendar.php?date='.urlencode($day_date).'&view=day';
						$html .= "				<a class='calendar_year_day".$has_event."' href='".escape($day_url)."'>".$day."</a>\n";
					}
				}
			$html .= "			</div>\n";
			$html .= "		</div>\n";
		}
		$html .= "	</div>\n";
		$html .= "</div>\n";
		return $html;
	}

	/**
	 * get the default color for an event type
	 *
	 * @param string $event_type the event type
	 * @return string the hex color
	 */
	public static function get_event_color($event_type) {
		return isset(self::event_colors[$event_type]) ? self::event_colors[$event_type] : self::event_colors['event'];
	}

	/**
	 * render a single event chip
	 *
	 * @param array $event
	 * @return string
	 */
	public function render_event_chip($event, $options = []) {
		//use the event color when set, otherwise fall back to the default color of the event type
		$color = !empty($event['calendar_event_color']) ? escape($event['calendar_event_color']) : self::get_event_color($event['calendar_event_type'] ?? '');
		$title = !empty($event['calendar_event_title']) ? escape($event['calendar_event_title']) : '(no title)';
		$is_all_day = (!empty($event['calendar_event_all_day']) && $event['calendar_event_all_day'] == 'true');
		$time = $is_all_day ? escape($GLOBALS['text']['label-all_day']) : date('g:i a', strtotime($event['calendar_event_start']));
		$url = "calendar_event_view.php?id=".urlencode($event['calendar_event_uuid']);
		$extra_class = isset($options['class']) ? $options['class'] : '';
		$extra_style = isset($options['style']) ? $options['style'] : '';

		$html = "<a class='calendar_event_chip".$extra_class."' href='".escape($url)."' style='border-left-color: ".$color."; ".$extra_style."'>\n";
		$html .= "	<span class='calendar_event_time'>".$time."</span>\n";
		$html .= "	<span class='calendar_event_title'>".$title."</span>\n";
		$html .= "</a>\n";
		return $html;
	}

	/**
	 * get the events that are due for an email reminder
	 *
	 * Returns events where the reminder is enabled, not yet sent, the event has
	 * not started yet and the reminder window (start - reminder_minutes) has
	 * been reached.
	 *
	 * @return array
	 */
	public function get_events_due_for_reminder() {
		$sql = "select ";
		$sql .= "calendar_event_uuid, ";
		$sql .= "domain_uuid, ";
		$sql .= "calendar_event_title, ";
		$sql .= "calendar_event_description, ";
		$sql .= "calendar_event_location, ";
		$sql .= "calendar_event_start, ";
		$sql .= "calendar_event_end, ";
		$sql .= "calendar_event_all_day, ";
		$sql .= "calendar_event_timezone, ";
		$sql .= "calendar_event_reminder_minutes, ";
		$sql .= "calendar_event_reminder_email ";
		$sql .= "from v_calendar_events ";
		$sql .= "where calendar_event_reminder_enabled = 'true' ";
		$sql .= "and (calendar_event_reminder_sent is null or calendar_event_reminder_sent = 'false') ";
		$sql .= "and (calendar_event_status is null or calendar_event_status != 'cancelled') ";
		$sql .= "and calendar_event_reminder_email is not null and calendar_event_reminder_email != '' ";
		$sql .= "order by calendar_event_start asc ";
		$rows = $this->database->select($sql, null, 'all');

		//filter to the events whose reminder window has been reached
			$due = [];
			$now = time();
			if (!empty($rows) && is_array($rows)) {
				foreach ($rows as $row) {
					$start_timestamp = strtotime($row['calendar_event_start']);
					if ($start_timestamp === false) {
						continue;
					}
					//skip events that already started
						if ($start_timestamp <= $now) {
							continue;
						}
					//determine the reminder offset in minutes
						$reminder_minutes = (int)$row['calendar_event_reminder_minutes'];
						if ($reminder_minutes < 0) {
							$reminder_minutes = 0;
						}
					//the reminder is due when now >= start - offset
						$reminder_timestamp = $start_timestamp - ($reminder_minutes * 60);
						if ($now >= $reminder_timestamp) {
							$due[] = $row;
						}
				}
			}
		return $due;
	}

	/**
	 * mark an event reminder as sent
	 *
	 * @param string $calendar_event_uuid
	 * @return bool
	 */
	public function mark_reminder_sent($calendar_event_uuid) {
		if (!is_uuid($calendar_event_uuid)) {
			return false;
		}
		$sql = "update v_calendar_events ";
		$sql .= "set calendar_event_reminder_sent = 'true', ";
		$sql .= "update_date = :update_date ";
		$sql .= "where calendar_event_uuid = :calendar_event_uuid ";
		$parameters['update_date'] = date('Y-m-d H:i:s');
		$parameters['calendar_event_uuid'] = $calendar_event_uuid;
		$this->database->query($sql, $parameters);
		return true;
	}

	/**
	 * build the reminder email subject and body for an event
	 *
	 * Uses the email template owned by this app when one is installed and
	 * enabled, otherwise falls back to a built-in default. Supported template
	 * variables: ${event_title}, ${event_start}, ${event_end}, ${event_location},
	 * ${event_description}, ${event_url}, ${reminder_minutes}, ${domain_name}.
	 *
	 * @param array $event the event row
	 * @param string $domain_name the domain name
	 * @return array ['subject' => string, 'body' => string]
	 */
	public function build_reminder_email($event, $domain_name = '') {
		//defaults (the built-in fallback body is used when no template is installed)
			$subject = 'Reminder: ${event_title}';
			$body = 'You are receiving this reminder because a calendar event is starting soon.'."\n\n";
			$body .= 'Event: ${event_title}'."\n";
			$body .= 'Start: ${event_start}'."\n";
			$body .= 'Reminder: ${reminder_minutes} minute(s) before the event'."\n";

		//try to load the template from the database
			//use the domain language setting like the other apps do, with an en-us fallback
			$settings_obj = new settings(['database' => $this->database, 'domain_uuid' => $this->domain_uuid]);
			$language_code = $settings_obj->get('domain', 'language', 'en-us');
			$sql = "select template_subject, template_body from v_email_templates ";
			$sql .= "where (domain_uuid = :domain_uuid or domain_uuid is null) ";
			$sql .= "and template_language = :template_language ";
			$sql .= "and template_category = 'calendar' ";
			$sql .= "and template_subcategory = 'reminder' ";
			$sql .= "and template_type = 'html' ";
			$sql .= "and template_enabled = true ";
			$sql .= "limit 1 ";
			$parameters['domain_uuid'] = $this->domain_uuid;
			$parameters['template_language'] = $language_code;
			$row = $this->database->select($sql, $parameters, 'row');
			//fall back to en-us when the domain language has no template installed
			if (empty($row) || !is_array($row)) {
				unset($parameters['template_language']);
				$sql = "select template_subject, template_body from v_email_templates ";
				$sql .= "where (domain_uuid = :domain_uuid or domain_uuid is null) ";
				$sql .= "and template_language = 'en-us' ";
				$sql .= "and template_category = 'calendar' ";
				$sql .= "and template_subcategory = 'reminder' ";
				$sql .= "and template_type = 'html' ";
				$sql .= "and template_enabled = true ";
				$sql .= "limit 1 ";
				$row = $this->database->select($sql, $parameters, 'row');
			}
			if (!empty($row) && is_array($row)) {
				$subject = $row['template_subject'];
				$body = $row['template_body'];
			}
			unset($sql, $parameters);

		//determine the values
			$title = !empty($event['calendar_event_title']) ? $event['calendar_event_title'] : '(no title)';
			$is_all_day = (!empty($event['calendar_event_all_day']) && $event['calendar_event_all_day'] == 'true');
			$start = $is_all_day ? date('Y-m-d', strtotime($event['calendar_event_start'])) : date('Y-m-d H:i', strtotime($event['calendar_event_start']));
			$end = !empty($event['calendar_event_end']) ? ($is_all_day ? date('Y-m-d', strtotime($event['calendar_event_end'])) : date('Y-m-d H:i', strtotime($event['calendar_event_end']))) : '';
			$location = !empty($event['calendar_event_location']) ? $event['calendar_event_location'] : '';
			$description = !empty($event['calendar_event_description']) ? nl2br($event['calendar_event_description']) : '';
			$url = !empty($event['calendar_event_url']) ? $event['calendar_event_url'] : '';
			$minutes = (int)$event['calendar_event_reminder_minutes'];

		//replace the variables
			$subject = str_replace('${event_title}', $title, $subject);
			$subject = str_replace('${event_start}', $start, $subject);
			$subject = str_replace('${domain_name}', $domain_name, $subject);
			$body = str_replace('${event_title}', $title, $body);
			$body = str_replace('${event_start}', $start, $body);
			$body = str_replace('${event_end}', $end, $body);
			$body = str_replace('${event_location}', $location, $body);
			$body = str_replace('${event_description}', $description, $body);
			$body = str_replace('${event_url}', $url, $body);
			$body = str_replace('${reminder_minutes}', (string)$minutes, $body);
			$body = str_replace('${domain_name}', $domain_name, $body);

		return ['subject' => $subject, 'body' => $body];
	}

	/**
	 * queue an email reminder for an event using the email_queue app
	 *
	 * @param array $event the event row
	 * @param string $domain_name the domain name
	 * @return bool true when the email was queued
	 */
	public function queue_reminder_email($event, $domain_name = '') {
		//build the email
			$email_content = $this->build_reminder_email($event, $domain_name);

		//determine the from address
			$settings = new settings(['database' => $this->database, 'domain_uuid' => $this->domain_uuid]);
			$from_address = $settings->get('email', 'smtp_from', '');
			$from_name = $settings->get('email', 'smtp_from_name', $from_address);
			$email_from = $from_address;
			if (!empty($from_name) && $from_name != $from_address) {
				$email_from = $from_name.' <'.$from_address.'>';
			}

		//build the email queue row
			$array['email_queue'][0]['email_queue_uuid'] = uuid();
			$array['email_queue'][0]['domain_uuid'] = $event['domain_uuid'];
			$array['email_queue'][0]['hostname'] = gethostname();
			$array['email_queue'][0]['email_date'] = 'now()';
			$array['email_queue'][0]['email_from'] = $email_from;
			$array['email_queue'][0]['email_to'] = $event['calendar_event_reminder_email'];
			$array['email_queue'][0]['email_subject'] = $email_content['subject'];
			$array['email_queue'][0]['email_body'] = $email_content['body'];
			$array['email_queue'][0]['email_status'] = 'waiting';
			$array['email_queue'][0]['email_retry_count'] = 0;

		//save with temporary permission so this works from the cli (no session)
			$p = permissions::new();
			$p->add('email_queue_add', 'temp');
			$this->database->app_name = 'email_queue';
			$this->database->app_uuid = '5befdf60-a242-445f-91b3-2e9ee3e0ddf7';
			$this->database->save($array);
			$p->delete('email_queue_add', 'temp');
			unset($array);

		//return the result
			return ($this->database->message['message'] ?? '') == 'OK';
	}

	/**
	 * generate an iCal (ICS) feed for the events in a date range
	 *
	 * @param string $start_date the start of the range (Y-m-d H:i:s)
	 * @param string $end_date the end of the range (Y-m-d H:i:s)
	 * @return string the ICS content
	 */
	public function generate_ics($start_date, $end_date) {
		$events = $this->get_events($start_date, $end_date);
		$ics = "BEGIN:VCALENDAR\r\n";
		$ics .= "VERSION:2.0\r\n";
		$ics .= "PRODID:-//FusionPBX//Calendar//EN\r\n";
		$ics .= "CALSCALE:GREGORIAN\r\n";
		$ics .= "METHOD:PUBLISH\r\n";

		if (!empty($events) && is_array($events)) {
			foreach ($events as $event) {
				$uid = $event['calendar_event_uuid'].'@fusionpbx';
				$dtstamp = gmdate('Ymd\THis\Z');
				$is_all_day = (!empty($event['calendar_event_all_day']) && $event['calendar_event_all_day'] == 'true');

				$ics .= "BEGIN:VEVENT\r\n";
				$ics .= "UID:".escape_ics($uid)."\r\n";
				$ics .= "DTSTAMP:".$dtstamp."\r\n";

				//determine the start and end datetimes
					$start_timestamp = strtotime($event['calendar_event_start']);
					$end_timestamp = !empty($event['calendar_event_end']) ? strtotime($event['calendar_event_end']) : ($start_timestamp + 3600);

				if ($is_all_day) {
					$ics .= "DTSTART;VALUE=DATE:".gmdate('Ymd', $start_timestamp)."\r\n";
					$ics .= "DTEND;VALUE=DATE:".gmdate('Ymd', $end_timestamp)."\r\n";
				}
				else {
					$ics .= "DTSTART:".gmdate('Ymd\THis\Z', $start_timestamp)."\r\n";
					$ics .= "DTEND:".gmdate('Ymd\THis\Z', $end_timestamp)."\r\n";
				}

				//optional fields
					if (!empty($event['calendar_event_title'])) {
						$ics .= "SUMMARY:".escape_ics($event['calendar_event_title'])."\r\n";
					}
					if (!empty($event['calendar_event_description'])) {
						$ics .= "DESCRIPTION:".escape_ics($event['calendar_event_description'])."\r\n";
					}
					if (!empty($event['calendar_event_location'])) {
						$ics .= "LOCATION:".escape_ics($event['calendar_event_location'])."\r\n";
					}
					if (!empty($event['calendar_event_url'])) {
						$ics .= "URL:".escape_ics($event['calendar_event_url'])."\r\n";
					}
					if (!empty($event['calendar_event_recurrence_rule'])) {
						$ics .= "RRULE:".escape_ics($event['calendar_event_recurrence_rule'])."\r\n";
					}

				//status
					$status = 'CONFIRMED';
					if (!empty($event['calendar_event_status'])) {
						$status = strtoupper($event['calendar_event_status']);
					}
					$ics .= "STATUS:".$status."\r\n";

				$ics .= "END:VEVENT\r\n";
			}
		}

		$ics .= "END:VCALENDAR\r\n";
		return $ics;
	}

	/**
	 * import events from an iCal (ICS) file
	 *
	 * Parses the ICS content (RFC 5545), converts the VEVENT entries and saves
	 * them for the selected domain (or globally when the domain uuid is an empty
	 * string). Datetimes are converted to the domain
	 * timezone. Events without a start date, cancelled events and duplicates
	 * (same title and start time) are skipped.
	 *
	 * @param string $ics_content the raw ICS content
	 * @param string $event_type the event type to assign to the imported events (default: event)
	 * @param string $domain_uuid the domain uuid for the imported events (null: the current domain, empty string: global)
	 * @return array ['imported' => int, 'skipped' => int, 'invalid' => int]
	 */
	public function import_ics($ics_content, $event_type = 'event', $domain_uuid = null) {
		//validate the event type assigned to the imported events
			if (!in_array($event_type, self::event_types, true)) {
				$event_type = 'event';
			}

		//determine the domain uuid for the imported events (null: the current domain, empty string: global)
			$import_domain_uuid = $this->domain_uuid;
			if ($domain_uuid !== null) {
				$import_domain_uuid = ($domain_uuid === '') ? null : (is_uuid($domain_uuid) ? $domain_uuid : $this->domain_uuid);
			}

		//initialize the results
			$results = ['imported' => 0, 'skipped' => 0, 'invalid' => 0];

		//validate the content
			if (empty($ics_content) || !is_string($ics_content)) {
				$results['invalid']++;
				return $results;
			}

		//normalize the line endings and unfold the wrapped lines (RFC 5545 section 3.1)
			$lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $ics_content));
			$unfolded_lines = [];
			foreach ($lines as $line) {
				if ($line !== '' && ($line[0] === ' ' || $line[0] === "\t") && !empty($unfolded_lines)) {
					$unfolded_lines[count($unfolded_lines) - 1] .= substr($line, 1);
				}
				else {
					$unfolded_lines[] = $line;
				}
			}

		//parse the vevent blocks
			$events = [];
			$in_event = false;
			$event = [];
			foreach ($unfolded_lines as $line) {
				$line = trim($line);
				if (empty($line)) {
					continue;
				}
				$colon_position = strpos($line, ':');
				if ($colon_position === false) {
					continue;
				}
				$name_part = substr($line, 0, $colon_position);
				$value = substr($line, $colon_position + 1);
				$semicolon_position = strpos($name_part, ';');
				if ($semicolon_position !== false) {
					$name = strtoupper(substr($name_part, 0, $semicolon_position));
					$params = substr($name_part, $semicolon_position + 1);
				}
				else {
					$name = strtoupper($name_part);
					$params = '';
				}
				if ($name === 'BEGIN' && strtoupper(trim($value)) === 'VEVENT') {
					$in_event = true;
					$event = [];
					continue;
				}
				if ($name === 'END' && strtoupper(trim($value)) === 'VEVENT') {
					$in_event = false;
					if (!empty($event)) {
						$events[] = $event;
					}
					continue;
				}
				if (!$in_event) {
					continue;
				}
				switch ($name) {
					case 'SUMMARY': $event['title'] = unescape_ics($value); break;
					case 'DESCRIPTION': $event['description'] = unescape_ics($value); break;
					case 'LOCATION': $event['location'] = unescape_ics($value); break;
					case 'URL': $event['url'] = trim($value); break;
					case 'RRULE': $event['recurrence_rule'] = trim($value); break;
					case 'STATUS': $event['status'] = strtolower(trim($value)); break;
					case 'TRANSP': $event['transparency'] = (strtoupper(trim($value)) === 'TRANSPARENT') ? 'transparent' : 'opaque'; break;
					case 'DTSTART': $event['dtstart'] = trim($value); $event['dtstart_params'] = $params; break;
					case 'DTEND': $event['dtend'] = trim($value); $event['dtend_params'] = $params; break;
				}
			}

		//skip when the file doesn't contain any events
			if (empty($events)) {
				$results['invalid']++;
				return $results;
			}

		//determine the timezone to use for the conversion
			$timezone = $this->timezone;
			if (empty($timezone) || !in_array($timezone, timezone_identifiers_list(), true)) {
				$timezone = date_default_timezone_get();
			}

		//get the existing events to skip the duplicates (same title and start)
			$existing = [];
			$sql = "select calendar_event_title, calendar_event_start from v_calendar_events ";
			$sql .= "where (domain_uuid = :domain_uuid or domain_uuid is null) ";
			$parameters['domain_uuid'] = $this->domain_uuid;
			$rows = $this->database->select($sql, $parameters, 'all');
			unset($sql, $parameters);
			if (!empty($rows) && is_array($rows)) {
				foreach ($rows as $row) {
					$existing[mb_strtolower(trim((string) $row['calendar_event_title'])).'|'.date('Y-m-d H:i:s', strtotime($row['calendar_event_start']))] = true;
				}
			}

		//prepare the array of events to import
			$array = [];
			$x = 0;
			foreach ($events as $event) {
				//skip the cancelled events
					if (($event['status'] ?? '') === 'cancelled') {
						$results['skipped']++;
						continue;
					}

				//parse the start (required)
				if (empty($event['dtstart'])) {
					$results['invalid']++;
					continue;
				}
				$start = $this->ics_parse_datetime($event['dtstart'], $event['dtstart_params'] ?? '', $timezone);
				if (empty($start)) {
					$results['invalid']++;
					continue;
				}

				//parse the end (optional)
				$end = null;
				if (!empty($event['dtend'])) {
					$end = $this->ics_parse_datetime($event['dtend'], $event['dtend_params'] ?? '', $timezone);
				}

				//determine the end datetime
					$start_timestamp = strtotime($start['datetime']);
					$all_day = $start['all_day'];
					if ($all_day) {
						if (!empty($end) && $end['all_day'] && strtotime($end['datetime']) > $start_timestamp) {
							//the ICS all day DTEND is exclusive, convert it to an inclusive end of day
							$end_datetime = date('Y-m-d 23:59:59', strtotime($end['datetime'].' -1 day'));
						}
						else {
							$end_datetime = date('Y-m-d 23:59:59', $start_timestamp);
						}
					}
					else {
						$end_datetime = !empty($end) ? $end['datetime'] : date('Y-m-d H:i:s', $start_timestamp + 3600);
						if (strtotime($end_datetime) <= $start_timestamp) {
							$end_datetime = date('Y-m-d H:i:s', $start_timestamp + 3600);
						}
					}

				//determine the title (use a placeholder when empty)
					$title = !empty($event['title']) ? $event['title'] : '(no title)';

				//skip the duplicates (also prevents duplicates within the same file)
					$lookup = mb_strtolower(trim($title)).'|'.$start['datetime'];
					if (isset($existing[$lookup])) {
						$results['skipped']++;
						continue;
					}
					$existing[$lookup] = true;

				//build the row
					$array['calendar_events'][$x]['calendar_event_uuid'] = uuid();
					$array['calendar_events'][$x]['domain_uuid'] = $import_domain_uuid;
					$array['calendar_events'][$x]['calendar_event_title'] = $title;
					$array['calendar_events'][$x]['calendar_event_description'] = $event['description'] ?? '';
					$array['calendar_events'][$x]['calendar_event_location'] = $event['location'] ?? '';
					$array['calendar_events'][$x]['calendar_event_timezone'] = $timezone;
					$array['calendar_events'][$x]['calendar_event_start'] = $start['datetime'];
					$array['calendar_events'][$x]['calendar_event_end'] = $end_datetime;
					$array['calendar_events'][$x]['calendar_event_all_day'] = $all_day ? 'true' : 'false';
					$array['calendar_events'][$x]['calendar_event_recurrence_rule'] = $event['recurrence_rule'] ?? '';
					$array['calendar_events'][$x]['calendar_event_type'] = $event_type;
					$array['calendar_events'][$x]['calendar_event_status'] = in_array($event['status'] ?? '', ['confirmed', 'tentative']) ? $event['status'] : 'confirmed';
					$array['calendar_events'][$x]['calendar_event_transparency'] = (($event['transparency'] ?? 'opaque') === 'transparent') ? 'transparent' : 'opaque';
					$array['calendar_events'][$x]['calendar_event_color'] = '';
					$array['calendar_events'][$x]['calendar_event_url'] = $event['url'] ?? '';
					$array['calendar_events'][$x]['calendar_event_reminder_enabled'] = 'false';
					$array['calendar_events'][$x]['calendar_event_reminder_sent'] = 'false';
					$x++;
			}

		//save the events
			if ($x > 0) {
				//save with a temporary permission so this also works from the cli (no session)
					$p = permissions::new();
					$p->add('calendar_event_add', 'temp');
					$this->database->app_name = self::app_name;
					$this->database->app_uuid = self::app_uuid;
					$result = $this->database->save($array);
					$p->delete('calendar_event_add', 'temp');
					if ($result === false) {
						$results['invalid'] += $x;
					}
					else {
						$results['imported'] = $x;
					}
				unset($array);
			}

		return $results;
	}

	/**
	 * convert an ICS date or datetime value into a database datetime
	 *
	 * Supports the ICS formats: YYYYMMDD (date), YYYYMMDDTHHMMSS (floating
	 * local time), YYYYMMDDTHHMMSSZ (UTC) and with an optional TZID parameter.
	 *
	 * @param string $value the raw ICS value
	 * @param string $params the raw ICS parameters (e.g. "VALUE=DATE;TZID=America/New_York")
	 * @param string $timezone the domain timezone used as the fallback
	 * @return array|null ['datetime' => string, 'all_day' => bool] or null when invalid
	 */
	public function ics_parse_datetime($value, $params, $timezone) {
		$value = trim($value);
		if (empty($value)) {
			return null;
		}

		//determine the TZID parameter
			$tzid = '';
			foreach (explode(';', $params) as $param) {
				$param = trim($param);
				if (stripos($param, 'TZID=') === 0) {
					$tzid = trim(substr($param, 5), '"');
				}
			}

		//a date value (all day event)
			if (preg_match('/^\d{8}$/', $value)) {
				$date = DateTime::createFromFormat('!Ymd', $value, new DateTimeZone($timezone));
				if ($date === false) {
					return null;
				}
				return ['datetime' => $date->format('Y-m-d').' 00:00:00', 'all_day' => true];
			}

		//a UTC datetime
			if (preg_match('/^\d{8}T\d{6}Z$/', $value)) {
				$date = DateTime::createFromFormat('!Ymd\THis\Z', $value, new DateTimeZone('UTC'));
				if ($date === false) {
					return null;
				}
				$date->setTimezone(new DateTimeZone($timezone));
				return ['datetime' => $date->format('Y-m-d H:i:s'), 'all_day' => false];
			}

		//a datetime with an optional timezone (floating times use the domain timezone)
			if (preg_match('/^\d{8}T\d{6}$/', $value)) {
				$source_timezone = (!empty($tzid) && in_array($tzid, timezone_identifiers_list(), true)) ? $tzid : $timezone;
				$date = DateTime::createFromFormat('!Ymd\THis', $value, new DateTimeZone($source_timezone));
				if ($date === false) {
					return null;
				}
				$date->setTimezone(new DateTimeZone($timezone));
				return ['datetime' => $date->format('Y-m-d H:i:s'), 'all_day' => false];
			}

		return null;
	}

}


if (!function_exists('unescape_ics')) {
	/**
	 * unescape a value from an ICS file (RFC 5545 section 3.3.11)
	 *
	 * @param string $value
	 * @return string
	 */
	function unescape_ics($value) {
		//replace the escaped sequences in a single pass
			$map = ['\\\\' => '\\', '\\;' => ';', '\\,' => ',', '\\n' => "\n", '\\N' => "\n"];
			$value = preg_replace_callback('/\\\\[\\\\;,nN]/', function ($matches) use ($map) {
				return isset($map[$matches[0]]) ? $map[$matches[0]] : $matches[0];
			}, $value);
		return trim($value);
	}
}

if (!function_exists('escape_ics')) {
	/**
	 * escape a value for use in an ICS file (RFC 5545)
	 *
	 * @param string $value
	 * @return string
	 */
	function escape_ics($value) {
		$value = str_replace('\\', '\\\\', $value);
		$value = str_replace(';', '\\;', $value);
		$value = str_replace(',', '\\,', $value);
		$value = str_replace("\r\n", '\\n', $value);
		$value = str_replace("\n", '\\n', $value);
		$value = str_replace("\r", '\\n', $value);
		return $value;
	}
}
