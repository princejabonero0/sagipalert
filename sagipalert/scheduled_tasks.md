# Windows Scheduled Tasks

Run these PHP scripts periodically using:

```text
C:\xampp\php\php.exe
```

## Assignment timeout

Every 1 minute:

```text
C:\xampp\htdocs\sagipalert\sagipalert\assignment_timeout.php
```

## Retention cleanup

Every day at 02:00:

```text
C:\xampp\htdocs\sagipalert\sagipalert\retention_cleanup.php
```

Configure retention values in `retention_settings` or the master safety page.

## SMS retry

When a production SMS queue is enabled, process failed or queued rows from `sms_logs` every 5 minutes.
