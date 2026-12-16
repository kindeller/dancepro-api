# ADR 0061. Amazon Linux 2023 runtime and scheduler

16 December 2026. Selected for V3 host preparation, pending live acceptance.

The provisioned x86_64 server uses Amazon Linux 2023, PHP 8.5 at /usr/bin/php,
php-fpm.service and Nginx. Its installed services omit cron. The V3 templates
target that host. Use a minute systemd timer with the existing shared deployment
lock and exclusive scheduler lock. A busy lock skips the tick. Missed minutes
are not replayed after boot. The scheduler logs to journald. Never install both
the earlier cron example and the timer.

A fresh checkout has no healthy origin. A separate preparation mode builds a
pinned checkout without migrations, worker changes or exposing HTTP. First
commissioning stays under administrator control. Routine updates keep origin
checks, maintenance and worker draining. Root configuration comes from a
separately reviewed administrator copy. The updater cannot install service files.

The [runbook](../handbook/Amazon-Linux-2023.md) records remaining resource,
OCR, provider, recovery and service acceptance checks.
