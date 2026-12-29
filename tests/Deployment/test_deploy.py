"""Exercise the real updater with isolated Git, PHP and origin/service doubles.

Real Unix permission/identity checks live in permissions.sh and run inside Sail.
"""
import fcntl
import grp
import json
import os
from pathlib import Path
import subprocess
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
MOCK = r'''#!/usr/bin/python3
import io, json, os, pathlib, sys, tarfile
from urllib.parse import urlsplit
name = pathlib.Path(sys.argv[0]).name
args = sys.argv[1:]
root = pathlib.Path(os.environ['FAKE_APP'])
scenario = os.environ.get('SCENARIO', '')
with (root / 'calls').open('a') as out:
    out.write(json.dumps([name, *args]) + '\n')
state_path = root / 'state.json'
state = json.loads(state_path.read_text())
workers = ['dancepro-queue.service', 'dancepro-programmes.service', 'dancepro-guardduty-results.service']
def save(): state_path.write_text(json.dumps(state))
def emit(value): print(value)
if name == 'id':
    if args == ['-un']: emit('fixture-deployer')
    elif args == ['-u']: emit(os.getuid())
    elif args == ['-nG']: emit(os.environ['DANCEPRO_APP_GROUP'])
elif name == 'node':
    if args == ['--version']: emit('v24.0.0')
    elif scenario == 'invalid-build': sys.exit(1)
    elif args[-1:] == ['--player']: emit('assets/player.js')
elif name == 'npm':
    if args == ['--version']: emit('11.0.0')
    elif args[:2] == ['run', 'build']:
        assert not state.get('activated')
        assert not (root / 'storage/framework/down').exists()
        if scenario == 'build': sys.exit(1)
        build = pathlib.Path.cwd() / 'public/build'
        (build / 'assets').mkdir(parents=True, exist_ok=True)
        (build / 'assets/player.js').write_text('player asset')
        (build / 'manifest.json').write_text('{}')
elif name == 'git':
    if args[:2] == ['branch', '--show-current']: emit('master' if scenario == 'wrong-branch' else 'management-hub-mobile-api')
    elif args[:2] == ['remote', 'get-url']: emit(os.environ.get('MOCK_REMOTE', 'https://github.com/kindeller/dancepro-api.git'))
    elif args[:1] == ['rev-parse']: emit('b' * 40 if state.get('activated') or scenario == 'first' else 'a' * 40)
    elif args[:1] == ['archive']:
        with tarfile.open(fileobj=sys.stdout.buffer, mode='w|') as archive:
            for filename in ['scripts/validate-vite-build.mjs', 'scripts/check-production-runtime.php']:
                content = b'placeholder'
                entry = tarfile.TarInfo(filename)
                entry.size = len(content)
                archive.addfile(entry, io.BytesIO(content))
    elif args[:1] == ['merge-base']:
        if (scenario == 'off-branch' and args[-1] == 'origin/management-hub-mobile-api') or scenario == 'diverged': sys.exit(1)
    elif args[:1] == ['status'] and scenario == 'status-error': sys.exit(128)
    elif args[:1] == ['merge']:
        assert (root / 'storage/framework/down').exists()
        assert not any(state.get(worker) for worker in workers)
        state['activated'] = True
        save()
        if scenario == 'update-script': (root / 'scripts/dancepro-deploy.sh').write_text('exit 99\n')
elif name == 'php':
    if args and args[0] == str(root / 'artisan'):
        assert os.environ.get('MOCK_RUNTIME') == '1', 'Artisan must run as runtime user'
        command = args[1]
        if command == 'production:healthcheck-url': emit('https://dancepro.example/up')
        elif command == 'production:validate' and scenario == 'mode-mismatch': sys.exit(1)
        elif command == 'down':
            if scenario == 'broken-bootstrap' and state.get('activated'): sys.exit(1)
            (root / 'storage/framework/down').touch()
        elif command == 'up': (root / 'storage/framework/down').unlink(missing_ok=True)
        elif command == 'migrate': raise AssertionError('Runtime must not run migrations')
        elif command == 'migrate:status' and '--pending=1' in args and scenario == 'pending': sys.exit(1)
        elif command == 'production:check-dependencies' and scenario == 'dependencies': sys.exit(1)
        elif command == 'database:backup': raise AssertionError('RDS owns recovery')
    elif args and args[0] == str(root / 'scripts/check-deployment.php'):
        assert os.environ.get('MOCK_RUNTIME') == '1', 'CLI route checks must run as runtime user'
        if scenario == 'cli-check': sys.exit(1)
    elif args[:1] == ['-r']:
        if 'parse_url' in args[1]: emit('dancepro.example')
        else:
            data = json.loads(pathlib.Path(args[-1]).read_text())
            valid = data.get('status') == 'up' if args[-2] == '/up' else data.get('success') is True and isinstance(data.get('data'), list)
            sys.exit(0 if valid else 1)
elif name == 'migration':
    assert not os.environ.get('MOCK_RUNTIME')
    if args == ['check']:
        if scenario == 'migration-profile': sys.exit(1)
    else:
        assert args == ['apply'] and state.get('activated')
        assert not any(state.get(worker) for worker in workers)
        if scenario == 'migration': sys.exit(1)
elif name == 'composer':
    if args[:1] == ['install']:
        assert '--no-scripts' in args
        if scenario == 'first':
            pathlib.Path('vendor').mkdir()
            pathlib.Path('vendor/autoload.php').touch()
    if args[:1] == ['install'] and scenario in ['composer', 'broken-bootstrap']: sys.exit(1)
elif name == 'sudo':
    if '-l' in args: sys.exit(0)
    if args[:2] == ['-n', '-u']:
        assert args[2] == 'fixture-runtime'
        os.environ['MOCK_RUNTIME'] = '1'
        command = args[4:]
    else: command = args[1:]
    os.execv(command[0], command)
elif name == 'systemctl':
    if args[:1] == ['show']:
        if '--property=LoadState' in args:
            emit('not-found' if scenario == 'missing-consumer' and args[1] == 'dancepro-guardduty-results.service' else 'loaded')
        elif '--property=ActiveState' in args: emit('active' if state.get(args[1]) else 'inactive')
        elif '--property=Result' in args: emit('timeout' if scenario == 'stop-timeout' else 'success')
    elif args[:1] == ['stop']:
        assert args[1:] == workers
        for worker in workers: state[worker] = False
        save()
    elif args[:1] == ['start']:
        assert not (root / 'storage/framework/down').exists()
        assert state.get('activated')
        if scenario == 'worker-start': sys.exit(1)
        assert args[1:] == workers
        for worker in workers: state[worker] = True
        save()
    elif args[:1] == ['is-active'] and args[-1] in workers: sys.exit(0 if state.get(args[-1]) else 1)
elif name == 'curl':
    assert '--resolve' in args and '--noproxy' in args
    assert args[args.index('--resolve') + 1] == 'dancepro.example:443:127.0.0.1'
    path = urlsplit(args[-1]).path
    closed = (root / 'storage/framework/down').exists()
    status, mime = 200, 'text/html'
    body = {'/': '<html>DancePro</html>', '/login': '<input name="email"><input name="password">', '/up': '{"status":"up"}', '/api/studios': '{"success":true,"data":[]}'}.get(path, '')
    if path in ['/up', '/api/studios']: mime = 'application/json'
    if closed and path == '/': status, body = 503, 'DancePro deployment maintenance.'
    if path.startswith('/build/'):
        mime = 'application/javascript'
        body = 'wrong release' if scenario == 'asset' else 'player asset'
    if path == '/up' and state.get('activated') and scenario == 'health': status = 503
    if path == '/login' and not closed and state.get('activated') and scenario == 'http-login': body = 'generic HTTP 200'
    if path == '/api/studios' and not closed and scenario == 'http-json': body = '{"success":false,"data":[]}'
    pathlib.Path(args[args.index('--output') + 1]).write_text(body)
    emit(f'{status}\n{mime}')
'''


class HostConfigurationTest(unittest.TestCase):
    def test_amazon_linux_templates_agree(self):
        deploy = ROOT / 'deploy/production'
        pool = (deploy / 'dancepro-fpm.conf').read_text()
        socket = next(line.split(' = ')[1] for line in pool.splitlines() if line.startswith('listen = '))
        self.assertIn('fastcgi_pass unix:' + socket + ';', (deploy / 'nginx.conf').read_text())
        self.assertIn('listen.owner = nginx', pool)
        sudoers = (deploy / 'dancepro.sudoers').read_text()
        self.assertIn('systemctl reload php-fpm.service', sudoers)
        self.assertIn('/usr/bin/php /var/www/dancepro-api/artisan', sudoers)
        for unit in (deploy / 'systemd').glob('*.service'):
            self.assertIn('User=dancepro\n', unit.read_text())
            self.assertIn('/usr/bin/php artisan ', unit.read_text())
        consumer = (deploy / 'systemd/dancepro-guardduty-results.service').read_text()
        self.assertIn('ExecStart=/usr/bin/php artisan uploads:guardduty-results\n', consumer)
        self.assertIn('ConditionPathExists=!/var/www/dancepro-api/storage/framework/down', consumer)
        for action in ['stop', 'start']:
            self.assertIn(f'systemctl {action} dancepro-queue.service dancepro-programmes.service dancepro-guardduty-results.service\n', sudoers)
        scheduler = (deploy / 'systemd/dancepro-scheduler.service').read_text()
        self.assertIn('--shared --nonblock', scheduler)
        self.assertIn('/var/lock/dancepro-deploy.lock', scheduler)
        self.assertIn('storage/framework/scheduler.lock', scheduler)

    def test_bootstrap_host_validation_without_installing_services(self):
        script = str(ROOT / 'scripts/dancepro-bootstrap.sh')
        for host in ['dancepro.test.example.com', '8.8.8.8']:
            subprocess.run(['bash', script, 'check-host', host], check=True)
        for host in ['127.0.0.1', '10.1.2.3', '169.254.169.254', '224.0.0.1',
                     '300.1.1.1', '8.8.8.8:443', 'a..example.com', 'host.example/foo']:
            result = subprocess.run(['bash', script, 'check-host', host], capture_output=True)
            self.assertNotEqual(result.returncode, 0, host)

    def test_bootstrap_rejects_invalid_inputs_before_installation(self):
        for args in [[], ['prepare', 'extra'], ['configure'], ['configure', 'example.invalid'],
                     ['configure', 'https://example.com'], ['configure', 'host.example;foo']]:
            result = subprocess.run(['bash', str(ROOT / 'scripts/dancepro-bootstrap.sh'), *args],
                                    capture_output=True, text=True)
            self.assertNotEqual(result.returncode, 0)
            self.assertNotIn('administrator', result.stderr)


class DeploymentLifecycleTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix='dancepro-deploy-test-')
        self.addCleanup(self.temp.cleanup)
        self.app = Path(self.temp.name)
        for directory in ['bin', 'scripts', 'staging', 'storage/framework/views', 'storage/app/public', 'bootstrap/cache', 'public', 'vendor/laravel/framework/src/Illuminate/Pagination/resources/views']:
            (self.app / directory).mkdir(parents=True, exist_ok=True)
        self.app.chmod(0o2751)
        (self.app / 'staging').chmod(0o700)
        (self.app / 'public/storage').symlink_to(self.app / 'storage/app/public')
        for filename in ['artisan', '.env', 'vendor/autoload.php']:
            (self.app / filename).touch()
        for name in ['migration', 'id', 'git', 'php', 'node', 'npm', 'composer', 'sudo', 'systemctl', 'curl', 'sleep']:
            path = self.app / 'bin' / name
            path.write_text(MOCK)
            path.chmod(0o755)
        (self.app / 'scripts/dancepro-migrate.sh').write_text('exec migration "$@"\n')
        script = (ROOT / 'scripts/dancepro-deploy.sh').read_text()
        script = script.replace('/usr/bin/systemctl', str(self.app / 'bin/systemctl'))
        script = script.replace('export PATH="/usr/local/sbin:', f'export PATH="{self.app}/bin:/usr/local/sbin:')
        self.script = self.app / 'scripts/dancepro-deploy.sh'
        self.script.write_text(script)
        self.workers = ['dancepro-queue.service', 'dancepro-programmes.service', 'dancepro-guardduty-results.service']
        (self.app / 'state.json').write_text(json.dumps(dict.fromkeys(self.workers, True)))
        self.env = {**os.environ, 'FAKE_APP': str(self.app), 'DANCEPRO_APP_DIR': str(self.app),
                    'DANCEPRO_DEPLOY_USER': 'fixture-deployer', 'DANCEPRO_RUNTIME_USER': 'fixture-runtime',
                    'DANCEPRO_APP_GROUP': grp.getgrgid(os.getgid()).gr_name,
                    'DANCEPRO_PHP_BIN': str(self.app / 'bin/php'), 'DANCEPRO_STAGING_PARENT': str(self.app / 'staging'),
                    'DANCEPRO_DEPLOY_LOCK_FILE': str(self.app / 'lock'), 'DANCEPRO_DEPLOY_LOG_DIR': str(self.app / 'logs')}

    def run_deploy(self, scenario='', arguments=()):
        result = subprocess.run(['bash', str(self.script), *arguments, 'b' * 40], input='', text=True,
                                capture_output=True, env={**self.env, 'SCENARIO': scenario}, timeout=20)
        self.calls = [json.loads(line) for line in (self.app / 'calls').read_text().splitlines()]
        return result

    def test_ssh_origin_and_explicit_override(self):
        self.env['MOCK_REMOTE'] = 'git@github.com:kindeller/dancepro-api.git'
        result = self.run_deploy(arguments=['--dry-run'])
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.env['DANCEPRO_EXPECTED_REMOTE_URL'] = 'https://github.com/kindeller/dancepro-api.git'
        self.assertNotEqual(self.run_deploy(arguments=['--dry-run']).returncode, 0)

    def test_unexpected_remote_rejected_before_fetch(self):
        self.env['MOCK_REMOTE'] = 'git@github.com:someone/dancepro-api.git'
        self.assertNotEqual(self.run_deploy().returncode, 0)
        self.assertFalse(any(c[:2] == ['git', 'fetch'] for c in self.calls))

    def test_first_build_requires_fresh_checkout_and_exact_sha(self):
        args = ['--prepare-first']
        self.assertNotEqual(self.run_deploy('first', args).returncode, 0)
        (self.app / '.env').unlink()
        (self.app / 'vendor').rename(self.app / 'fixture-vendor')
        (self.app / 'public/storage').unlink()
        self.assertNotEqual(self.run_deploy(arguments=args).returncode, 0)
        result = self.run_deploy('first', args)
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertTrue((self.app / 'vendor/autoload.php').exists())
        self.assertTrue((self.app / 'public/build/manifest.json').exists())
        self.assertEqual((self.app / 'public/storage').resolve(), self.app / 'storage/app/public')
        self.assertFalse(any(c[0] in ['sudo', 'systemctl', 'curl'] for c in self.calls))

    def test_success_drains_before_activation_and_starts_after_origin_checks(self):
        result = self.run_deploy()
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        build = next(i for i, c in enumerate(self.calls) if c[:3] == ['npm', 'run', 'build'])
        stop = next(i for i, c in enumerate(self.calls) if c[:2] == ['systemctl', 'stop'])
        activate = next(i for i, c in enumerate(self.calls) if c[:2] == ['git', 'merge'])
        start = next(i for i, c in enumerate(self.calls) if c[:2] == ['systemctl', 'start'])
        self.assertEqual([c for c in self.calls if c[0] == 'migration'], [['migration', 'check'], ['migration', 'apply']])
        self.assertLess(build, stop)
        self.assertLess(stop, activate)
        self.assertLess(max(i for i, c in enumerate(self.calls) if c[0] == 'curl'), start)
        self.assertIn(['git', 'merge', '--ff-only', 'b' * 40], self.calls)
        self.assertFalse(any('database:backup' in c for c in self.calls))
        self.assertFalse((self.app / 'storage/framework/down').exists())

    def test_failures_verify_maintenance_and_stop_workers(self):
        for scenario in ['composer', 'broken-bootstrap', 'asset', 'migration', 'dependencies', 'health', 'worker-start', 'stop-timeout', 'pending', 'http-login', 'http-json', 'cli-check']:
            with self.subTest(scenario=scenario):
                for path in ['storage/framework/down', 'storage/framework/maintenance.php', 'calls']:
                    (self.app / path).unlink(missing_ok=True)
                (self.app / 'state.json').write_text(json.dumps(dict.fromkeys(self.workers, True)))
                result = self.run_deploy(scenario)
                self.assertNotEqual(result.returncode, 0, result.stdout + result.stderr)
                self.assertIn('maintenance HTTP 503 verified', result.stdout + result.stderr)
                self.assertTrue((self.app / 'storage/framework/down').exists())
                state = json.loads((self.app / 'state.json').read_text())
                self.assertFalse(any(state[worker] for worker in self.workers))
                if scenario == 'broken-bootstrap':
                    self.assertIn('http_response_code(503)', (self.app / 'storage/framework/maintenance.php').read_text())

    def validation_calls(self):
        return [call[2:] for call in self.calls if call[0] == 'php' and
                call[2:3] in (['production:validate'], ['production:check-dependencies'])]

    def test_private_test_checks_both_releases_and_dependencies(self):
        result = self.run_deploy(arguments=['--non-interactive', '--private-test'])
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertEqual(self.validation_calls(), [
            ['production:validate', '--private-test'],
            ['production:validate', '--private-test'],
            ['production:check-dependencies', '--private-test'],
        ])

    def test_private_dry_run_validates_only_the_installed_configuration(self):
        result = self.run_deploy(arguments=['--private-test', '--dry-run'])
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertEqual(self.validation_calls(), [['production:validate', '--private-test']])
        self.assertNotIn(['migration', 'apply'], self.calls)
        self.assertFalse(any('down' in call for call in self.calls))

    def test_mismatched_private_configuration_fails_before_maintenance(self):
        result = self.run_deploy('mode-mismatch', ['--private-test'])
        self.assertNotEqual(result.returncode, 0)
        self.assertEqual(self.validation_calls(), [['production:validate', '--private-test']])
        self.assertFalse(any('down' in call or call[0] == 'migration' for call in self.calls))
        self.assertFalse(any(call[:2] in (['systemctl', 'stop'], ['git', 'merge']) for call in self.calls))

    def test_noninteractive_deployment_runs_without_input(self):
        result = self.run_deploy(arguments=['--non-interactive'])
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertEqual(self.validation_calls(), [
            ['production:validate'], ['production:validate'], ['production:check-dependencies'],
        ])

    def test_git_update_cannot_replace_the_running_script(self):
        result = self.run_deploy('update-script')
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertEqual(self.script.read_text(), 'exit 99\n')

    def test_rejected_targets_and_builds_leave_old_release_online(self):
        for scenario in ['missing-consumer', 'migration-profile', 'status-error', 'wrong-branch', 'off-branch', 'diverged', 'build', 'invalid-build']:
            with self.subTest(scenario=scenario):
                (self.app / 'calls').unlink(missing_ok=True)
                result = self.run_deploy(scenario)
                self.assertNotEqual(result.returncode, 0, result.stdout + result.stderr)
                self.assertFalse((self.app / 'storage/framework/down').exists())
                self.assertTrue(all(json.loads((self.app / 'state.json').read_text()).values()))

    def test_dry_run_leaves_workers_and_application_untouched(self):
        result = self.run_deploy(arguments=['--dry-run'])
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertFalse((self.app / 'storage/framework/down').exists())
        self.assertEqual([c for c in self.calls if c[0] == 'migration'], [['migration', 'check']])
        for call in self.calls:
            self.assertNotIn(call[:2], [['systemctl', 'stop'], ['systemctl', 'start'], ['git', 'merge']])
            self.assertFalse(call[0] == 'php' and '/dev/stdin' in call)

    def test_running_scheduler_lock_is_refused_without_mutation(self):
        with (self.app / 'lock').open('w') as lock:
            fcntl.flock(lock, fcntl.LOCK_SH)
            result = self.run_deploy()
            self.assertNotEqual(result.returncode, 0)
            self.assertIn('holds the lock', result.stdout + result.stderr)
            self.assertFalse((self.app / 'storage/framework/down').exists())


if __name__ == '__main__':
    unittest.main()
