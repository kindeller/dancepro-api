# Production workers and scheduler during deployment

Status: accepted for the single-host runtime preparation, 1 October 2026.

DancePro has a default queue (including 900-second customer ZIP jobs), a dedicated
database-backed programmes queue (180-second jobs), and minute scheduled tasks.
The updater changes code and dependencies in place and can run schema migrations.
An asynchronous restart signal alone allows old jobs to run during those changes.

Use two systemd services as `dancepro`, and a cron scheduler sharing a filesystem
deployment lock. Live deployment holds that lock exclusively, enters file-based
maintenance and drains/stops both services before backup, activation or schema
changes. Only validated code/schema/assets with a healthy HTTPS endpoint may
start fresh workers. Failures leave maintenance and processing stopped. Queue
reservation intervals exceed the respective job timeouts (960 and 210 seconds).

This retains Laravel's database queue and existing job behavior without new AWS
services. Runtime configuration is in `deploy/production`; installation and
recovery are in the EC2 runtime handbook. Logs go to journald/Laravel. Maintenance
guards keep failed deployments stopped after reboot.

The local lock covers one host, not a distributed deployment. Future multi-host
or atomic releases require explicit coordination and an expanded deployment
protocol. HTTP ingress draining and real systemd/RDS/reboot rehearsals remain host
installation checks; local mocked deployment tests do not establish them.
