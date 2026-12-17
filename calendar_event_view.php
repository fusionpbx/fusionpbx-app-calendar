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

//get the time format (12h or 24h)
	$time_format = $settings->get('domain', 'time_format', '24h');
	$time_display_format = ($time_format == '12h') ? 'Y-m-d g:i a' : 'Y-m-d H:i';

//get the id from the request
	$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : null;
	if (empty($id) || !is_uuid($id)) {
		echo "access denied";
		exit;
	}

//get the event
	$sql = "select * from v_calendar_events ";
	$sql .= "where calendar_event_uuid = :calendar_event_uuid ";
	$sql .= "and (domain_uuid = :domain_uuid or domain_uuid is null) ";
	$parameters['calendar_event_uuid'] = $id;
	$parameters['domain_uuid'] = $_SESSION['domain_uuid'];
	$row = $database->select($sql, $parameters, 'row');
	unset($sql, $parameters);

//stop when the event is not found
	if (empty($row)) {
		echo "access denied";
		exit;
	}

//determine if the event is global and whether the current user is allowed to manage it
	$event_is_global = empty($row['domain_uuid']);
	$event_can_manage = !$event_is_global || permission_exists('calendar_event_domain');

//process the delete action
	if (!empty($_POST) && $_POST['action'] === 'delete') {
		if (!permission_exists('calendar_event_delete')) {
			echo "access denied";
			exit;
		}
		//global events can only be deleted by users with the domain permission
		if ($event_is_global && !permission_exists('calendar_event_domain')) {
			echo "access denied";
			exit;
		}
		$token = new token;
		if (!$token->validate($_SERVER['PHP_SELF'])) {
			message::add($text['message-invalid_token'],'negative');
			header('Location: calendar.php');
			exit;
		}
		$array['calendar_events'][0]['calendar_event_uuid'] = $id;
		$array['calendar_events'][0]['checked'] = 'true';
		$database->app_name = 'calendar';
		$database->app_uuid = '7002fade-467b-a5a6-0324-08dd14d143b7';
		$database->delete($array);
		message::add($text['message-event_deleted']);
		header('Location: calendar.php');
		exit;
	}

//create token
	$object = new token;
	$token = $object->create($_SERVER['PHP_SELF']);

//show the header
	$document['title'] = $text['title-calendar_event_view'];
	require_once "resources/header.php";

//show the content
	echo "<form method='post' name='frm' id='frm'>\n";

	echo "<div class='action_bar' id='action_bar'>\n";
	echo "	<div class='heading'><b>".$text['title-calendar_event_view']."</b></div>\n";
	echo "	<div class='actions'>\n";
	echo button::create(['type'=>'button','label'=>$text['button-back'],'icon'=>$settings->get('theme', 'button_icon_back'),'id'=>'btn_back','style'=>'margin-right: 15px;','link'=>'calendar.php']);
	if (permission_exists('calendar_event_edit') && $event_can_manage) {
		echo button::create(['type'=>'button','label'=>$text['button-edit'],'icon'=>$settings->get('theme', 'button_icon_edit'),'id'=>'btn_edit','style'=>'margin-right: 15px;','link'=>'calendar_event_edit.php?id='.urlencode($row['calendar_event_uuid'])]);
	}
	if (permission_exists('calendar_event_delete') && $event_can_manage) {
		echo button::create(['type'=>'button','label'=>$text['button-delete'],'icon'=>$settings->get('theme', 'button_icon_delete'),'id'=>'btn_delete','name'=>'btn_delete','style'=>'margin-right: 15px;','onclick'=>"modal_open('modal-delete','btn_delete');"]);
	}
	echo "	</div>\n";
	echo "	<div style='clear: both;'></div>\n";
	echo "</div>\n";

	if (permission_exists('calendar_event_delete') && $event_can_manage) {
		echo modal::create(['id'=>'modal-delete','type'=>'delete','actions'=>button::create(['type'=>'submit','label'=>$text['button-continue'],'icon'=>'check','id'=>'btn_delete_confirm','style'=>'float: right; margin-left: 15px;','collapse'=>'never','name'=>'action','value'=>'delete','onclick'=>"modal_close();"])]);
	}

	echo $text['title_description-calendar_event_view']."\n";
	echo "<br /><br />\n";

	echo "<div class='card'>\n";
	echo "<table width='100%' border='0' cellpadding='0' cellspacing='0'>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_title']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	".escape($row['calendar_event_title'])."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_description']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	".nl2br(escape($row['calendar_event_description']))."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_location']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	".escape($row['calendar_event_location'])."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_timezone']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	".escape(!empty($row['calendar_event_timezone']) ? $row['calendar_event_timezone'] : $settings->get('domain', 'time_zone', date_default_timezone_get()))."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_start']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	".escape(date($time_display_format, strtotime($row['calendar_event_start'])))."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_end']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	".escape(date($time_display_format, strtotime($row['calendar_event_end'])))."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_all_day']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	".($row['calendar_event_all_day'] == 'true' ? $text['option-true'] : $text['option-false'])."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_recurrence_rule']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	".escape($row['calendar_event_recurrence_rule'])."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_type']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	//use the translated type label when available, otherwise show the raw value
	$type_label = !empty($text['option-type_'.$row['calendar_event_type']]) ? $text['option-type_'.$row['calendar_event_type']] : $row['calendar_event_type'];
	echo "	".escape($type_label)."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_status']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	".escape($row['calendar_event_status'])."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_transparency']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	".escape($row['calendar_event_transparency'])."\n";
	echo "</td>\n";
	echo "</tr>\n";

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_reminder_enabled']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	echo "	".(($row['calendar_event_reminder_enabled'] ?? 'false') == 'true' ? $text['option-true'] : $text['option-false'])."\n";
	echo "</td>\n";
	echo "</tr>\n";

	if (($row['calendar_event_reminder_enabled'] ?? 'false') == 'true') {
		echo "<tr>\n";
		echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
		echo "	".$text['label-calendar_event_reminder_minutes']."\n";
		echo "</td>\n";
		echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
		echo "	".escape($row['calendar_event_reminder_minutes'] ?? '15')." ".$text['label-minutes']."\n";
		echo "</td>\n";
		echo "</tr>\n";

		echo "<tr>\n";
		echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
		echo "	".$text['label-calendar_event_reminder_email']."\n";
		echo "</td>\n";
		echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
		echo "	".escape($row['calendar_event_reminder_email'] ?? '')."\n";
		echo "</td>\n";
		echo "</tr>\n";
	}

	echo "<tr>\n";
	echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
	echo "	".$text['label-calendar_event_url']."\n";
	echo "</td>\n";
	echo "<td width='70%' class='vtable' style='position: relative;' align='left'>\n";
	if (!empty($row['calendar_event_url'])) {
		echo "	<a href='".escape($row['calendar_event_url'])."' target='_blank'>".escape($row['calendar_event_url'])."</a>\n";
	}
	echo "</td>\n";
	echo "</tr>\n";

	if (permission_exists('calendar_event_domain')) {
		echo "<tr>\n";
		echo "<td width='30%' class='vncell' valign='top' align='left' nowrap='nowrap'>\n";
		echo "	".$text['label-domain']."\n";
		echo "</td>\n";
		echo "<td width='70%' class='vtable' align='left'>\n";
		if (empty($row['domain_uuid'])) {
			echo "	".$text['select-global']."\n";
		}
		else {
			//look up the name of the domain that owns the event
			$sql = "select domain_name from v_domains ";
			$sql .= "where domain_uuid = :domain_uuid ";
			$parameters['domain_uuid'] = $row['domain_uuid'];
			$domain_row = $database->select($sql, $parameters, 'row');
			unset($sql, $parameters);
			echo "	".escape(!empty($domain_row['domain_name']) ? $domain_row['domain_name'] : $row['domain_uuid'])."\n";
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
