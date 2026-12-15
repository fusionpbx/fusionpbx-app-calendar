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
	require_once dirname(__DIR__, 4) . "/resources/require.php";

//send the header
	header('Content-type: text/css; charset: UTF-8');
	header('Cache-Control: must-revalidate');
	header('Expires: '.gmdate('D, d M Y H:i:s',time()+3600).' GMT');

//determine the theme colors used by the calendar (same defaults as themes/default/css.php)
	global $settings;
	$body_color = $settings->get('theme', 'body_color', '#ffffff');
	$body_text_color = $settings->get('theme', 'body_text_color', '#5f5f5f');
	$text_link_color = $settings->get('theme', 'text_link_color', '#004083');
	$table_row_background_color_light = $settings->get('theme', 'table_row_background_color_light', '#ffffff');
	$table_row_background_color_medium = $settings->get('theme', 'table_row_background_color_medium', '#f0f2f6');
	$body_text_font = $settings->get('theme', 'body_text_font', 'arial');
	$body_text_size = $settings->get('theme', 'body_text_size', '12px');

/*
	Calendar app color helpers
	the calendar cells use the theme's table row background colors (the calendar
	cells are table rows), and the overlays and highlights below are derived from
	the theme colors so the calendar looks correct with both light and dark themes.
*/

	if (!function_exists('calendar_css_rgb')) {
		//convert a css color (hex or rgb/rgba) to an array of r, g, b values; returns null when it can't be parsed
		function calendar_css_rgb($color) {
			$color = trim((string) $color);
			if (preg_match('/^#([0-9a-f]{3})$/i', $color, $matches)) {
				$hex = $matches[1];
				return array(
					hexdec(str_repeat($hex[0], 2)),
					hexdec(str_repeat($hex[1], 2)),
					hexdec(str_repeat($hex[2], 2)),
				);
			}
			if (preg_match('/^#([0-9a-f]{6})$/i', $color, $matches)) {
				$hex = $matches[1];
				return array(
					hexdec(substr($hex, 0, 2)),
					hexdec(substr($hex, 2, 2)),
					hexdec(substr($hex, 4, 2)),
				);
			}
			if (preg_match('/^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)/i', $color, $matches)) {
				return array((int) $matches[1], (int) $matches[2], (int) $matches[3]);
			}
			return null;
		}
	}

	if (!function_exists('calendar_css_rgba')) {
		//convert a css color to rgba() with the given alpha; returns the fallback when the color can't be parsed
		function calendar_css_rgba($color, $alpha, $fallback = null) {
			$rgb = calendar_css_rgb($color);
			if (empty($rgb)) {
				return !empty($fallback) ? $fallback : 'rgba(128, 128, 128, '.$alpha.')';
			}
			return 'rgba('.$rgb[0].', '.$rgb[1].', '.$rgb[2].', '.$alpha.')';
		}
	}

	if (!function_exists('calendar_css_is_dark')) {
		//determine if a css color is dark based on the perceived luminance
		function calendar_css_is_dark($color) {
			$rgb = calendar_css_rgb($color);
			if (empty($rgb)) {
				return false; //assume a light background when the color can't be parsed
			}
			$luminance = (0.299 * $rgb[0]) + (0.587 * $rgb[1]) + (0.114 * $rgb[2]);
			return $luminance < 128;
		}
	}

	if (!function_exists('calendar_css_overlay')) {
		//return a subtle overlay color that contrasts with the given background color
		function calendar_css_overlay($background_color, $alpha) {
			return calendar_css_is_dark($background_color) ? 'rgba(255, 255, 255, '.$alpha.')' : 'rgba(0, 0, 0, '.$alpha.')';
		}
	}

	if (!function_exists('calendar_css_contrast_text')) {
		//return a readable text color to place on top of the given background color
		function calendar_css_contrast_text($background_color) {
			return calendar_css_is_dark($background_color) ? '#ffffff' : '#000000';
		}
	}

	if (!function_exists('calendar_css_darken')) {
		//darken a css color by the given percentage
		function calendar_css_darken($color, $percent) {
			$rgb = calendar_css_rgb($color);
			if (empty($rgb)) {
				return $color;
			}
			$factor = 1 - ($percent / 100);
			return 'rgb('.(int) round($rgb[0] * $factor).', '.(int) round($rgb[1] * $factor).', '.(int) round($rgb[2] * $factor).')';
		}
	}

//determine the calendar colors from the theme settings
	$calendar_text_color = $body_text_color;
	$calendar_border_color = calendar_css_overlay($body_color, 0.18); //cell borders and separators, visible on any theme
	$calendar_cell_color = $table_row_background_color_light; //the calendar cells are table rows; use the theme's light row color (white on light themes, dark on dark themes)
	$calendar_other_month_color = $table_row_background_color_medium; //the medium row color for the days outside of the current month
	$calendar_accent_color = $text_link_color;
	$calendar_overlay = calendar_css_overlay($body_color, 0.05); //cell headers, badges, hovers
	$calendar_accent_soft = calendar_css_rgba($text_link_color, 0.12); //today highlight
	$calendar_accent_faint = calendar_css_rgba($text_link_color, 0.08); //event chips
	$calendar_accent_hover = calendar_css_rgba($text_link_color, 0.18); //event chip hover
	$calendar_event_text_color = calendar_css_contrast_text($text_link_color);
	$calendar_event_text_color_hover = calendar_css_contrast_text(calendar_css_darken($text_link_color, 20));

//the current day highlight uses the original calendar colors (a light blue cell with a blue border) on light themes;
//on dark themes the light blue cell would make the event chips unreadable, so a translucent accent tint is used instead
	if (calendar_css_is_dark($body_color)) {
		$calendar_today_color = $calendar_accent_soft;
		$calendar_today_accent = $calendar_accent_color;
	}
	else {
		$calendar_today_color = '#eaf2fd';
		$calendar_today_accent = '#3164ad';
	}

?>

/* ===========================================
   CALENDAR APP STYLES
   day / week / month / year views
   =========================================== */

/* controls ----------------------------------------------------------- */

.calendar_controls {
	display: flex;
	align-items: center;
	justify-content: space-between;
	flex-wrap: wrap;
	gap: 8px;
	margin-bottom: 12px;
}

.calendar_navigation,
.calendar_views {
	display: flex;
	flex-wrap: wrap;
	gap: 6px;
}

.calendar_title {
	display: flex;
	align-items: center;
	flex-wrap: wrap;
	gap: 12px;
	font-size: 20px;
	font-weight: 600;
	color: <?=$calendar_text_color?>;
	margin: 8px 0 12px 0;
}

.calendar_title_text {
	flex: 1 1 auto;
}

/* navigation (previous / today / next) right aligned on the title line */
.calendar_title .calendar_navigation {
	margin-left: auto;
}

/* subtle navigation buttons next to the title */
.calendar_title .calendar_navigation a,
.calendar_title .calendar_navigation button.btn.btn-link {
	color: <?=$calendar_text_color?>;
	opacity: 0.75;
	text-decoration: none;
	font-size: 14px;
	font-weight: 400;
	line-height: 1;
}

.calendar_title .calendar_navigation a:hover,
.calendar_title .calendar_navigation button.btn.btn-link:hover {
	color: <?=$calendar_text_color?>;
	opacity: 1;
	text-decoration: none;
}

/* view controls (day / week / month / year) select list right aligned on the title line */
.calendar_title .calendar_views {
	flex: 0 0 auto;
	align-items: center;
}

/* the select uses the project's standard formfld class; keep it compact on the title line */
.calendar_title .calendar_views select.formfld {
	font-size: 14px;
	line-height: 1;
	padding: 2px 6px;
	margin: 0;
}

.calendar_view {
	width: 100%;
}

.calendar_empty {
	color: <?=$calendar_text_color?>;
	opacity: 0.7;
	font-style: italic;
	font-size: 12px;
	padding: 6px 2px;
}

/* event chip --------------------------------------------------------- */

.calendar_event_chip {
	display: block;
	padding: 3px 6px;
	margin-bottom: 3px;
	border-left: 3px solid <?=$calendar_accent_color?>;
	border-radius: 3px;
	background: <?=$calendar_accent_faint?>;
	color: <?=$calendar_text_color?>;
	font-size: 11px;
	line-height: 1.4;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}

.calendar_event_chip:hover {
	background: <?=$calendar_accent_hover?>;
	color: <?=$calendar_text_color?>;
	text-decoration: none;
}

.calendar_event_time {
	font-weight: 700;
	margin-right: 4px;
}

.calendar_event_title {
	font-weight: 400;
}
/* day view ----------------------------------------------------------- */

.calendar_day_view {
	background: <?=$calendar_cell_color?>;
	border: 1px solid <?=$calendar_border_color?>;
	border-radius: 6px;
	padding: 12px;
}

.calendar_day_header {
	font-size: 18px;
	font-weight: 600;
	color: <?=$calendar_text_color?>;
	padding-bottom: 8px;
	margin-bottom: 8px;
	border-bottom: 1px solid <?=$calendar_border_color?>;
}

.calendar_day_header .calendar_day_number {
	opacity: 0.7;
	font-weight: 400;
	margin-left: 6px;
}

.calendar_day_allday {
	margin-top: 8px;
}

/* day view quarter hour time grid */

.calendar_day_grid {
	display: flex;
	flex-direction: column;
	margin-top: 8px;
	position: relative;
}

.calendar_day_slot {
	display: flex;
	align-items: center;
	flex-wrap: wrap;
	gap: 6px;
	min-height: 28px;
	padding: 2px 4px;
	border-bottom: 1px solid <?=$calendar_overlay?>;
}

.calendar_day_slot:nth-child(4n+1) {
	border-top: 1px solid <?=$calendar_border_color?>;
}

.calendar_day_slot_time {
	flex: 0 0 48px;
	font-size: 11px;
	color: <?=$calendar_text_color?>;
	opacity: 0.7;
	text-align: right;
	font-variant-numeric: tabular-nums;
}

.calendar_day_slot:nth-child(4n+1) .calendar_day_slot_time {
	font-weight: 600;
	opacity: 1;
	color: <?=$calendar_text_color?>;
}

.calendar_day_slot_add {
	flex: 1 1 auto;
	align-self: stretch;
	min-width: 32px;
	border-radius: 3px;
	position: relative;
}

.calendar_day_slot_add:hover {
	background: <?=$calendar_accent_soft?>;
}

.calendar_day_slot_add:hover::after {
	content: '+';
	position: absolute;
	left: 8px;
	top: 50%;
	transform: translateY(-50%);
	color: <?=$calendar_accent_color?>;
	font-weight: 700;
	font-size: 14px;
	line-height: 1;
}

/* drag selection across the quarter hour slots */

.calendar_day_slot_drag {
	background: <?=$calendar_accent_soft?>;
}

.calendar_day_drag_selection {
	position: absolute;
	left: 6%;
	right: 1%;
	background: <?=$calendar_accent_hover?>;
	border: 1px dashed <?=$calendar_accent_color?>;
	border-radius: 3px;
	pointer-events: none;
	z-index: 2;
}

/* events positioned over the day grid, spanning their full duration */

.calendar_day_event {
	position: absolute;
	margin-bottom: 0;
	overflow: hidden;
	z-index: 1;
}

.calendar_day_event .calendar_event_time {
	display: block;
}

.calendar_day_slot_now {
	background: <?=$calendar_accent_faint?>;
}

.calendar_day_slot_now .calendar_day_slot_time {
	color: <?=$calendar_accent_color?>;
	opacity: 1;
	font-weight: 700;
}

/* week view ---------------------------------------------------------- */

.calendar_week_grid {
	display: grid;
	grid-template-columns: repeat(7, 1fr);
	gap: 8px;
}

.calendar_week_day {
	background: <?=$calendar_cell_color?>;
	border: 1px solid <?=$calendar_border_color?>;
	border-radius: 6px;
	padding: 6px;
	min-height: 180px;
}

.calendar_week_day_header {
	display: flex;
	align-items: baseline;
	justify-content: space-between;
	padding: 2px 4px 6px 4px;
	margin-bottom: 6px;
	border-bottom: 1px solid <?=$calendar_border_color?>;
	text-decoration: none;
	color: inherit;
}

.calendar_week_day_header:hover {
	border-bottom-color: <?=$calendar_accent_color?>;
}

.calendar_week_day_name {
	font-size: 11px;
	font-weight: 700;
	text-transform: uppercase;
	color: <?=$calendar_text_color?>;
	opacity: 0.7;
}

.calendar_week_day_number {
	font-size: 13px;
	font-weight: 600;
	color: <?=$calendar_text_color?>;
}

.calendar_week_day.calendar_today {
	border-color: <?=$calendar_today_accent?>;
	box-shadow: inset 0 0 0 1px <?=$calendar_today_accent?>;
	background: <?=$calendar_today_color?>;
}

.calendar_week_day.calendar_today .calendar_week_day_number {
	color: <?=$calendar_today_accent?>;
}
/* month view --------------------------------------------------------- */

.calendar_month_grid {
	display: grid;
	grid-template-columns: repeat(7, 1fr);
	background: <?=$calendar_cell_color?>;
	border: 1px solid <?=$calendar_border_color?>;
	border-radius: 6px;
	overflow: hidden;
}

.calendar_month_day_name {
	padding: 8px 4px;
	text-align: center;
	font-size: 11px;
	font-weight: 700;
	text-transform: uppercase;
	color: <?=$calendar_text_color?>;
	opacity: 0.85;
	background: <?=$calendar_overlay?>;
	border-bottom: 1px solid <?=$calendar_border_color?>;
}

.calendar_month_cell {
	min-height: 96px;
	padding: 4px;
	border-right: 1px solid <?=$calendar_border_color?>;
	border-bottom: 1px solid <?=$calendar_border_color?>;
	background: <?=$calendar_cell_color?>;
	overflow: hidden;
}

.calendar_month_cell:nth-child(7n+1) {
	border-left: none;
}

.calendar_month_cell_number {
	display: block;
	font-size: 12px;
	font-weight: 600;
	color: <?=$calendar_text_color?>;
	margin-bottom: 4px;
	text-align: right;
	padding-right: 2px;
	text-decoration: none;
}

.calendar_month_cell_number:hover {
	color: <?=$calendar_accent_color?>;
	text-decoration: underline;
}

.calendar_month_cell.calendar_other_month {
	background: <?=$calendar_other_month_color?>;
}

.calendar_month_cell.calendar_other_month .calendar_month_cell_number {
	opacity: 0.45;
}

.calendar_month_cell.calendar_today {
	background: <?=$calendar_today_color?>;
	box-shadow: inset 0 0 0 2px <?=$calendar_today_accent?>;
}

.calendar_month_cell.calendar_today .calendar_month_cell_number {
	color: <?=$calendar_today_accent?>;
	opacity: 1;
}

.calendar_month_more {
	display: inline-block;
	font-size: 11px;
	color: <?=$calendar_accent_color?>;
	padding: 1px 6px;
	text-decoration: none;
}

.calendar_month_more:hover {
	text-decoration: underline;
}

/* year view ---------------------------------------------------------- */

.calendar_year_grid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
	gap: 12px;
}

.calendar_year_month {
	background: <?=$calendar_cell_color?>;
	border: 1px solid <?=$calendar_border_color?>;
	border-radius: 6px;
	padding: 10px;
}

.calendar_year_month_header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	margin-bottom: 8px;
}

.calendar_year_month_name {
	font-size: 13px;
	font-weight: 600;
	color: <?=$calendar_text_color?>;
}

.calendar_year_month_count {
	background: <?=$calendar_overlay?>;
	color: <?=$calendar_text_color?>;
	opacity: 0.85;
	border-radius: 10px;
	font-size: 11px;
	font-weight: 600;
	padding: 1px 8px;
}

.calendar_year_month_days {
	display: grid;
	grid-template-columns: repeat(7, 1fr);
	gap: 2px;
}

.calendar_year_day {
	display: block;
	text-align: center;
	font-size: 10px;
	color: <?=$calendar_text_color?>;
	opacity: 0.7;
	padding: 3px 0;
	border-radius: 3px;
	text-decoration: none;
}

.calendar_year_day:hover {
	background: <?=$calendar_overlay?>;
	color: <?=$calendar_text_color?>;
	opacity: 1;
}

.calendar_year_day_name {
	text-align: center;
	font-size: 9px;
	font-weight: 700;
	text-transform: uppercase;
	color: <?=$calendar_text_color?>;
	opacity: 0.55;
	padding: 2px 0 3px 0;
}

.calendar_year_day_empty {
	visibility: hidden;
}

.calendar_year_day.calendar_year_day_event {
	background: <?=$calendar_accent_color?>;
	color: <?=$calendar_event_text_color?>;
	opacity: 1;
	font-weight: 700;
}

.calendar_year_day.calendar_year_day_event:hover {
	background: <?=calendar_css_darken($text_link_color, 20)?>;
	color: <?=$calendar_event_text_color_hover?>;
}

/* event import popup ------------------------------------------------- */

.calendar_import_description {
	color: <?=$calendar_text_color?>;
	opacity: 0.8;
	font-size: 13px;
	margin-bottom: 12px;
}

/* the file input is hidden; the drop zone and the browse button open it instead */
.calendar_import_input {
	display: none;
}

.calendar_import_zone {
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	gap: 8px;
	padding: 32px 16px;
	margin-bottom: 12px;
	border: 2px dashed <?=$calendar_border_color?>;
	border-radius: 8px;
	background: <?=$calendar_overlay?>;
	color: <?=$calendar_text_color?>;
	text-align: center;
	cursor: pointer;
}

.calendar_import_zone:hover,
.calendar_import_zone_dragover {
	border-color: <?=$calendar_accent_color?>;
	background: <?=$calendar_accent_soft?>;
}

.calendar_import_zone_icon {
	font-size: 32px;
	color: <?=$calendar_accent_color?>;
	opacity: 0.8;
}

.calendar_import_zone_dragover .calendar_import_zone_icon {
	opacity: 1;
}

.calendar_import_zone_text {
	font-size: 14px;
	font-weight: 600;
}

.calendar_import_zone_or {
	font-size: 11px;
	text-transform: uppercase;
	opacity: 0.6;
}

.calendar_import_file {
	display: flex;
	align-items: center;
	gap: 10px;
	margin-bottom: 16px;
}

.calendar_import_file_name {
	font-size: 12px;
	color: <?=$calendar_text_color?>;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
	max-width: 360px;
}

.calendar_import_file_name_selected {
	font-weight: 600;
}

.calendar_import_actions {
	display: flex;
	justify-content: flex-end;
	gap: 8px;
}

/* event import pop over (shown on top of the calendar) ---------------- */

#calendar_import_container {
	z-index: 999999;
	position: fixed;
	left: 0;
	top: 0;
	right: 0;
	bottom: 0;
	background: rgba(0, 0, 0, 0.45);
}

#calendar_import_card {
	position: relative;
	width: 92%;
	max-width: 560px;
	background: <?=$calendar_cell_color?>;
	border: 1px solid <?=$calendar_border_color?>;
	border-radius: 8px;
	box-shadow: 0 2px 12px rgba(0, 0, 0, 0.35);
	overflow: hidden;
}

#calendar_import_frame {
	display: block;
	width: 100%;
	height: 480px;
	border: 0;
}

#calendar_import_close_button {
	position: absolute;
	top: 4px;
	right: 8px;
	z-index: 2;
	font-size: 24px;
	line-height: 1;
	color: <?=$calendar_text_color?>;
	opacity: 0.6;
	cursor: pointer;
}

#calendar_import_close_button:hover {
	opacity: 1;
}

/* the embedded import page (inside the pop over) */

body.calendar_import_embed {
	background: <?=$calendar_cell_color?>;
	color: <?=$calendar_text_color?>;
	font-family: <?=$body_text_font?>;
	font-size: <?=$body_text_size?>;
	position: static; /* override the theme's full page body layout */
	text-align: left; /* the theme centers the body text */
	margin: 0;
	padding: 16px;
}

/* the title shown at the top of the embedded import page */

.calendar_import_title {
	display: flex;
	align-items: center;
	gap: 8px;
	font-size: 16px;
	font-weight: 600;
	color: <?=$calendar_text_color?>;
	padding-bottom: 10px;
	margin-bottom: 12px;
	border-bottom: 1px solid <?=$calendar_border_color?>;
}

.calendar_import_title_icon {
	color: <?=$calendar_accent_color?>;
	font-size: 18px;
}

.calendar_import_error {
	background: rgba(217, 83, 79, 0.15);
	border: 1px solid rgba(217, 83, 79, 0.40);
	border-radius: 4px;
	color: #d9534f;
	font-size: 12px;
	padding: 8px 10px;
	margin-bottom: 12px;
}

/* responsive --------------------------------------------------------- */

@media (max-width: 992px) {
	.calendar_week_grid {
		grid-template-columns: repeat(4, 1fr);
	}
}

@media (max-width: 768px) {
	.calendar_controls {
		flex-direction: column;
		align-items: flex-start;
	}
	.calendar_week_grid {
		grid-template-columns: repeat(2, 1fr);
	}
	.calendar_week_day {
		min-height: 120px;
	}
	.calendar_month_cell {
		min-height: 64px;
	}
	.calendar_month_cell_events .calendar_event_chip {
		font-size: 10px;
		padding: 2px 4px;
	}
}