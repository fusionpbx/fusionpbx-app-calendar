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

//show feedback when run manually from an interactive terminal or with the debug argument:
//  php calendar_cron.php debug
//runs from cron (no terminal attached) stay quiet so they don't produce output every minute
	$debug = !empty($_SERVER['argv'][1]) && $_SERVER['argv'][1] === 'debug';
	$feedback = $debug || (function_exists('stream_isatty') && @stream_isatty(STDOUT));

//cannot run more than 55 seconds, cron runs once a minute
	set_time_limit(55);

//reminders enabled
	if ($settings->get('calendar', 'reminder_enabled', 'true') != 'true') {
		if ($feedback) { echo "calendar reminders are disabled\n"; }
		return;
	}

//set the timezone from the settings (php cli defaults to utc)
	$timezone = $settings->get('domain', 'time_zone', '');
	if (!empty($timezone) && in_array($timezone, timezone_identifiers_list(), true)) {
		date_default_timezone_set($timezone);
	}

//set the current time
	$start_time = microtime(true);
	$current_timestamp = time();
	if ($feedback) { echo "calendar reminder cron started at ".date('Y-m-d H:i:s')."\n"; }

//get the events that need a reminder
	//reminder enabled, not yet sent, not cancelled, and starting in the future
	$sql = "select e.*, d.domain_name ";
	$sql .= "from v_calendar_events as e ";
	$sql .= "join v_domains as d on d.domain_uuid = e.domain_uuid ";
	$sql .= "where lower(cast(e.calendar_event_reminder_enabled as text)) in ('true', 't', '1', 'yes', 'on') ";
	$sql .= "and (e.calendar_event_reminder_sent is null or lower(cast(e.calendar_event_reminder_sent as text)) not in ('true', 't', '1', 'yes', 'on')) ";
	$sql .= "and (e.calendar_event_status is null or e.calendar_event_status != 'cancelled') ";
	$sql .= "and (d.domain_enabled is null or lower(cast(d.domain_enabled as text)) not in ('false', 'f', '0', 'no', 'off')) ";
	//compare against the database server time to avoid timezone mismatches between php and the database
	$sql .= "and e.calendar_event_start > now() ";
	$events = $database->select($sql, null, 'all');
	unset($sql);

//nothing to do
	if (empty($events)) {
		if ($feedback) { echo "no reminders due\n"; }
		return;
	}

//set the calendar object
	$calendar = new calendar;

//process each event
	$checked_count = count($events);
	$queued_count = 0;
	$skipped_count = 0;
	$failed_count = 0;

	//helper that reads the database save result, returns 'OK' when the last save succeeded
	$save_result = function() use ($database) {
		$message = $database->message;
		if (!is_array($message)) { return ''; }
		if (isset($message['message'])) { return (string) $message['message']; }
		if (isset($message[0]['message'])) { return (string) $message[0]['message']; }
		return '';
	};

	foreach ($events as $event) {

		//determine the reminder time
		$reminder_minutes = (int)$event['calendar_event_reminder_minutes'];
		if ($reminder_minutes <= 0) { $reminder_minutes = (int)$settings->get('calendar', 'reminder_default_minutes', 15); }
		//keep the event array in sync so the email template shows the effective reminder offset
		$event['calendar_event_reminder_minutes'] = $reminder_minutes;
		$start_timestamp = strtotime($event['calendar_event_start']);
		$reminder_timestamp = $start_timestamp - ($reminder_minutes * 60);

		//skip events whose reminder time has not arrived yet
		if ($current_timestamp < $reminder_timestamp) {
			if ($feedback) { echo "reminder not due yet for: ".$event['calendar_event_title']."\n"; }
			$skipped_count++;
			continue;
		}

		//skip events that have already started (too late to remind)
		if ($current_timestamp >= $start_timestamp) {
			if ($feedback) { echo "event already started, skipping: ".$event['calendar_event_title']."\n"; }
			//mark as sent so we don't keep checking
			$array['calendar_events'][0]['calendar_event_uuid'] = $event['calendar_event_uuid'];
			$array['calendar_events'][0]['calendar_event_reminder_sent'] = 'true';
			$database->save($array);
			unset($array);
			if ($save_result() !== 'OK' && $feedback) { echo "warning: failed to mark reminder as sent for: ".$event['calendar_event_title']."\n"; }
			$skipped_count++;
			continue;
		}

		//determine the recipients
		$recipients = trim($event['calendar_event_reminder_email'] ?? '');
		if (empty($recipients)) {
			if ($feedback) { echo "no recipients for: ".$event['calendar_event_title']."\n"; }
			$skipped_count++;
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
			if ($feedback) { echo "no valid recipients for: ".$event['calendar_event_title']."\n"; }
			$skipped_count++;
			continue;
		}

		//build the email content (scoped to the event's domain for the template lookup)
		$calendar->domain_uuid = $event['domain_uuid'];
		$email_content = $calendar->build_reminder_email($event, $event['domain_name'] ?? '');
		$subject = $email_content['subject'];
		$body = $email_content['body'];
		unset($email_content);

		//determine the from address
		$from_email = $settings->get('calendar', 'reminder_from_email', $settings->get('email', 'smtp_from', ''));
		$from_name = $settings->get('calendar', 'reminder_from_name', $settings->get('email', 'smtp_from_name', $from_email));
		if (empty($from_email)) {
			if ($feedback) { echo "no from address configured, skipping\n"; }
			$skipped_count++;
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

		//the event is left unmarked when the queue save fails so the next run can retry it
		$save = $save_result();
		if ($save !== 'OK') {
			$failed_count++;
			if ($feedback) { echo "failed to queue reminder for: ".$event['calendar_event_title']." (".$save.")\n"; }
			continue;
		}

		//mark the event reminder as sent
		$array['calendar_events'][0]['calendar_event_uuid'] = $event['calendar_event_uuid'];
		$array['calendar_events'][0]['calendar_event_reminder_sent'] = 'true';
		$database->save($array);
		unset($array);
		if ($save_result() !== 'OK' && $feedback) { echo "warning: failed to mark reminder as sent for: ".$event['calendar_event_title']."\n"; }

		$queued_count++;
		if ($feedback) { echo "queued reminder for: ".$event['calendar_event_title']."\n"; }
	}

//show the result
	if ($feedback) {
		echo "reminders checked: ".$checked_count.", queued: ".$queued_count.", skipped: ".$skipped_count.", failed: ".$failed_count."\n";
		echo "completed in ".round(microtime(true) - $start_time, 2)." seconds\n";
	}

?>
