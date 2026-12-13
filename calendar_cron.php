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
	Portions created by the Initial Developer are Copyright (C) 2026
	the Initial Developer. All Rights Reserved.
*/

//restrict to command line only
	if (php_sapi_name() !== 'cli') {
		die('access denied');
	}

//includes files
	$document_root = dirname(__DIR__, 2);
	set_include_path($document_root);
	$_SERVER["DOCUMENT_ROOT"] = $document_root;
	require_once "resources/require.php";

//show debug, run with: php calendar_cron.php debug
	$debug = !empty($_SERVER['argv'][1]) && $_SERVER['argv'][1] === 'debug';

//cannot run more than 55 seconds, cron runs once a minute
	set_time_limit(55);

//reminders enabled
	if ($settings->get('calendar', 'reminder_enabled', 'true') != 'true') {
		if ($debug) { echo "calendar reminders are disabled\n"; }
		return;
	}

//set the current time
	$current_timestamp = time();

//get the events that need a reminder
	//reminder enabled, not yet sent, not cancelled, and starting in the future
	$sql = "select e.*, d.domain_name ";
	$sql .= "from v_calendar_events as e ";
	$sql .= "join v_domains as d on d.domain_uuid = e.domain_uuid ";
	$sql .= "where lower(cast(e.calendar_event_reminder_enabled as text)) in ('true', 't', '1', 'yes', 'on') ";
	$sql .= "and (e.calendar_event_reminder_sent is null or lower(cast(e.calendar_event_reminder_sent as text)) not in ('true', 't', '1', 'yes', 'on')) ";
	$sql .= "and (e.calendar_event_status is null or e.calendar_event_status != 'cancelled') ";
	$sql .= "and e.calendar_event_start > :current_time ";
	$sql .= "and (d.domain_enabled is null or lower(cast(d.domain_enabled as text)) not in ('false', 'f', '0', 'no', 'off')) ";
	$parameters['current_time'] = date('Y-m-d H:i:s', $current_timestamp);
	$events = $database->select($sql, $parameters, 'all');
	unset($sql, $parameters);

//nothing to do
	if (empty($events)) {
		if ($debug) { echo "no reminders due\n"; }
		return;
	}

//set the calendar object
	$calendar = new calendar;

//process each event
	$queued_count = 0;
	foreach ($events as $event) {

		//determine the reminder time
		$reminder_minutes = (int)$event['calendar_event_reminder_minutes'];
		if ($reminder_minutes <= 0) { $reminder_minutes = (int)$settings->get('calendar', 'reminder_default_minutes', 15); }
		$start_timestamp = strtotime($event['calendar_event_start']);
		$reminder_timestamp = $start_timestamp - ($reminder_minutes * 60);

		//skip events whose reminder time has not arrived yet
		if ($current_timestamp < $reminder_timestamp) {
			if ($debug) { echo "reminder not due yet for: ".$event['calendar_event_title']."\n"; }
			continue;
		}

		//skip events that have already started (too late to remind)
		if ($current_timestamp >= $start_timestamp) {
			if ($debug) { echo "event already started, skipping: ".$event['calendar_event_title']."\n"; }
			//mark as sent so we don't keep checking
			$array['calendar_events'][0]['calendar_event_uuid'] = $event['calendar_event_uuid'];
			$array['calendar_events'][0]['calendar_event_reminder_sent'] = 'true';
			$database->save($array);
			unset($array);
			continue;
		}

		//determine the recipients
		$recipients = trim($event['calendar_event_reminder_email'] ?? '');
		if (empty($recipients)) {
			if ($debug) { echo "no recipients for: ".$event['calendar_event_title']."\n"; }
			continue;
		}

		//validate each recipient email
		$valid_recipients = [];
		$recipient_list = preg_split('/[;,]/', $recipients);
		foreach ($recipient_list as $recipient) {
			$recipient = trim($recipient);
			if (!empty($recipient) && valid_email($recipient)) {
				$valid_recipients[] = $recipient;
			}
		}
		if (empty($valid_recipients)) {
			if ($debug) { echo "no valid recipients for: ".$event['calendar_event_title']."\n"; }
			continue;
		}

		//build the email content
		$subject = $calendar->build_reminder_subject($event, $reminder_minutes);
		$body = $calendar->build_reminder_body($event, $reminder_minutes, $event['domain_name'] ?? '');

		//determine the from address
		$from_email = $settings->get('calendar', 'reminder_from_email', $settings->get('email', 'smtp_from', ''));
		$from_name = $settings->get('calendar', 'reminder_from_name', $settings->get('email', 'smtp_from_name', $from_email));
		if (empty($from_email)) {
			if ($debug) { echo "no from address configured, skipping\n"; }
			continue;
		}

		//build the email queue row
		$queue_uuid = uuid();
		$email_queue['email_queue'][0]['email_queue_uuid'] = $queue_uuid;
		$email_queue['email_queue'][0]['domain_uuid'] = $event['domain_uuid'];
		$email_queue['email_queue'][0]['hostname'] = gethostname();
		$email_queue['email_queue'][0]['email_date'] = 'now()';
		$email_queue['email_queue'][0]['email_from'] = !empty($from_name) ? $from_name.' <'.$from_email.'>' : $from_email;
		$email_queue['email_queue'][0]['email_to'] = implode(',', $valid_recipients);
		$email_queue['email_queue'][0]['email_subject'] = $subject;
		$email_queue['email_queue'][0]['email_body'] = $body;
		$email_queue['email_queue'][0]['email_status'] = 'waiting';
		$email_queue['email_queue'][0]['email_retry_count'] = 0;

		//save the email to the queue (grant temporary permission since we run from cli)
		$p = permissions::new();
		$p->add('email_queue_add', 'temp');
		$database->save($email_queue);
		$p->delete('email_queue_add', 'temp');
		unset($email_queue);

		//mark the event reminder as sent
		$array['calendar_events'][0]['calendar_event_uuid'] = $event['calendar_event_uuid'];
		$array['calendar_events'][0]['calendar_event_reminder_sent'] = 'true';
		$database->save($array);
		unset($array);

		$queued_count++;
		if ($debug) { echo "queued reminder for: ".$event['calendar_event_title']."\n"; }
	}

//show the result
	if ($debug) {
		echo "reminders queued: ".$queued_count."\n";
	}

?>
