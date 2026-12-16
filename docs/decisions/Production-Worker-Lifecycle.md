# Production workers and scheduler during deployment

Status: accepted for the single-host runtime preparation, 1 October 2026.

The backup step was superseded on 31 October by
[ADR-0060](ADR-0060-Branch-Deployment-and-RDS-Recovery.md): RDS manages recovery;
deployment no longer runs a database dump. Worker/scheduler coordination remains. The updater now follows the supplied
newer script's separate deploy/runtime identities and scoped permissions; see
[deployment permissions](../handbook/Deployment-Permissions.md).

DancePro has a default queue (including 900-second customer ZIP jobs), a dedicated
database-backed programmes queue (180-second jobs), and minute scheduled tasks.
The updater changes code and dependencies in place and can run schema migrations.
An asynchronous restart signal alone allows old jobs to run during those changes.

Use two systemd services as `dancepro`, and a systemd timer ([ADR-0061](ADR-0061-Amazon-Linux-Runtime.md)) sharing a filesystem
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
