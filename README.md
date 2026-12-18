# fusionpbx-app-calendar

## Install
```
cd /var/www/fusionpbx/app
git clone https://github.com/fusionpbx/fusionpbx-app-calendar calendar
cd /var/www/fusionpbx
php core/upgrade/upgrade.php --permissions
php core/upgrade/upgrade.php --defaults
```

## Email Reminders

Event reminders are sent by a cron job that places them in the FusionPBX email queue for delivery. Add the following to the crontab (run as the web server user, for example www-data):

```
* * * * * php /var/www/fusionpbx/app/calendar/calendar_cron.php >/dev/null 2>&1
```

The job stays quiet when there is nothing to do. Run it with the debug argument from an interactive terminal to see what it is doing:

```
php /var/www/fusionpbx/app/calendar/calendar_cron.php debug
```

Each event controls its own reminder: enable it on the event, choose how many minutes before the start to send it, and list one or more comma separated recipient addresses. A reminder is sent once per event; editing the event resets it so the reminder can be sent again.

### Settings

| Setting | Default | Description |
|---|---|---|
| calendar.reminder_enabled | true | Enable or disable calendar event email reminders. |
| calendar.reminder_default_minutes | 15 | Default number of minutes before an event to send a reminder. |
| calendar.reminder_from_email | email.smtp_from | From address used for the reminder emails. |
| calendar.reminder_from_name | email.smtp_from_name | From name used for the reminder emails. |