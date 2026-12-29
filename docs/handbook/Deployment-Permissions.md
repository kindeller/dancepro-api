# Deployment identities and file access

Owner clarification, 31 October 2026: the supplied newer live
`dancepro-deploy.sh` is the operational baseline when its process differs from
this repository's older updater. In particular, preserve its separate identities,
scoped permission repair, private staging/logs and direct-origin verification.
The earlier same-user adaptation is superseded.

## Identities

| Responsibility | V3 Amazon Linux 2023 defaults | Supplied live-server equivalent |
| --- | --- | --- |
| Git, Composer, builds and source ownership | `dancepro-deploy` | `ec2-user` |
| FPM, Artisan, workers and scheduler | `dancepro` | `apache` |
| Private source/runtime shared group | `dancepro` | `apache` |
| Nginx static-file reader | `nginx`, outside the private group | `nginx`, outside the Apache group |

The names adapt the supplied process to the prepared Amazon Linux 2023/PHP 8.5 host; they
do not describe an already installed server. The runtime account must not own
or write source or vendor. The deployment account runs all Artisan commands and
the CLI application checker through narrowly scoped `sudo` **as the runtime
user**. It never runs application PHP as root. No recursive root chmod/chown,
world-writable repository or global FPM mask change is used by the updater.

Nginx's access to the FPM socket remains through the socket's `nginx` group.
That does not require Nginx to join the application's `dancepro` private group.

## Ownership and modes

| Area | Intended owner/group and access |
| --- | --- |
| Application root | `dancepro-deploy:dancepro`, `2751`; deploy writes, runtime reads/traverses, Nginx traverses |
| Tracked non-public code and vendor | Deployment-owned, group `dancepro`; directories `2750`, files `0640`, existing executable bits preserved as `0750` |
| Tracked public assets | Deployment-owned; directories `2755`, files `0644`, public executables retain execute bits |
| `bootstrap/cache`, `storage/framework`, compiled views | Shared group `dancepro`, directories `2770`; runtime creates its own generated files |
| `.env`, private keys, uploads and other storage | Separately provisioned, untouched by permission repair; `.env` is runtime-owned `0600` |
| Git metadata | Deployment-owned and separately protected, untouched by permission repair |
| `/var/www/dancepro-staging` | Deployment-owned `0700`, same filesystem as public assets, outside runtime storage |
| `/var/log/dancepro-deploy` | Deployment-only `0700`; deployment files created under `077` |
| `/var/lock/dancepro-deploy.lock` | Deployment-owned, shared runtime group, `0660`; same file used by the systemd scheduler and updater |
| `public/storage` | Provisioned link resolving exactly to `storage/app/public`; updater checks it and does not replace it |

Do not put runtime-owned files in the source/vendor permission scope. A runtime
ownership mismatch there stops deployment rather than being silently changed.
Old local/private storage needs its own migration and access review.

## Scoped repairs from the supplied script

The updater uses the supplied `permissions()` function. For **code**, it walks
Git's tracked paths and vendor, skipping `storage/`, `bootstrap/cache/`, all
`.env` variants and `.git`. It verifies ownership and the filesystem boundary,
refuses symlinks and hard links, validates the complete scope, then sets the
shared group and modes. It preserves executable bits.

For **generated leftovers**, it considers only `bootstrap/cache`, compiled views,
and the exact maintenance files `storage/framework/down` and `maintenance.php`.
Only deployment-owned leftovers are changed to shared writable modes. Runtime-
owned files retain their owner/mode. The runtime account creates fresh caches,
views, logs and maintenance files itself, so restrictive sudo/runtime masks do
not leave those files owned by the wrong identity.

Code repair runs before maintenance and after Git and Composer; generated repair
runs before maintenance and after Composer. This handles restrictive package
archive output as well as newly replaced source. No custom installed helper or
support bundle is required. First-install loading of that same function is
documented in [the runtime guide](Amazon-Linux-2023.md#first-checkout).

Install [the scoped sudoers example](../../deploy/production/dancepro.sudoers)
only after `visudo -cf` validation. It permits runtime-user Artisan and the exact
CLI checker invocation, plus root stop/start of the three named worker services and
reload of the named FPM service. It grants no arbitrary root shell/PHP or chmod.

## Host overrides and checks

The updater keeps the supplied `DANCEPRO_*` override pattern:

| Setting | Default |
| --- | --- |
| `DANCEPRO_DEPLOY_USER` / `DANCEPRO_RUNTIME_USER` / `DANCEPRO_APP_GROUP` | `dancepro-deploy` / `dancepro` / `dancepro` |
| `DANCEPRO_APP_DIR` | `/var/www/dancepro-api` |
| `DANCEPRO_STAGING_PARENT` | `/var/www/dancepro-staging` |
| `DANCEPRO_PHP_BIN` / `DANCEPRO_PHP_FPM_SERVICE` | `/usr/bin/php` / `php-fpm.service` |
| `DANCEPRO_EXPECTED_REMOTE_URL` | HTTPS or SSH for `kindeller/dancepro-api.git`. Explicit override pins one exact URL. |
| `DANCEPRO_DEPLOY_LOCK_FILE` | `/var/lock/dancepro-deploy.lock` |
| `DANCEPRO_DEPLOY_LOG_DIR` | `/var/log/dancepro-deploy` |
| `DANCEPRO_ORIGIN_HOST` | Derived through runtime-user Artisan from the configured health-check URL; override for a deliberate origin vhost |
| `DANCEPRO_ORIGIN_SCHEME` / `DANCEPRO_ORIGIN_PORT` | `https` / `443`; use `http` / `80` only for the intended local listener |

The current lockfile/build is tested with PHP 8.5 and Node 24. Service names for
the Laravel workers and GuardDuty consumer are fixed in the updater and unit/sudoers examples. On a host
with other identities, paths or services, configure/translate the matching FPM,
the systemd scheduler, units, sudoers and SSM document together; changing an environment override
alone does not update those files. The deployment branch is deliberately fixed.

Curl bypasses proxies and resolves the configured origin hostname to loopback,
retaining Host/SNI and TLS verification. It checks HTTP status, content type and
route content for `/up`, home, login and the public studios API; the served player
must match the deployed bytes. It proves maintenance returns 503 before checkout
changes and during pre-open checks. Failure closure uses the supplied atomic
maintenance fallback and rechecks HTTP 503 even if Laravel cannot boot.

V3 additionally stops all three workers before activation and starts them only after
the origin/application checks pass. RDS replaces the supplied script's logical
backup section. Neither change relaxes its permission boundaries.

## Verification

`sail exec -T -u root laravel.test bash tests/Deployment/permissions.sh` tests the
actual updater functions in temporary files, using a nonroot deploy identity and
separate runtime/Nginx identities through `setpriv`. It verifies code/vendor
repair, setgid inheritance, runtime-only generated files, public/private access,
unchanged protected files and refusal of symlinks, hard links and foreign owners.
It does not alter host users, permissions, production files or AWS resources.

These checks also run in the GitHub workflow. Real host sudo, FPM/Nginx access,
service supervision and HTTP/TLS still need the first server acceptance run.
