"""Exercise the real deploy script with isolated command/service doubles."""
import fcntl
import json
import os
from pathlib import Path
import subprocess
import tempfile
import time
import unittest

ROOT = Path(__file__).resolve().parents[2]
MOCK = r'''#!/usr/bin/python3
import json, os, pathlib, sys
name = pathlib.Path(sys.argv[0]).name
args = sys.argv[1:]
root = pathlib.Path(os.environ['FAKE_APP'])
scenario = os.environ.get('SCENARIO', '')
with (root / 'calls').open('a') as out:
    out.write(json.dumps([name, *args]) + '\n')
state_path = root / 'state.json'
state = json.loads(state_path.read_text())
workers = ['dancepro-queue.service', 'dancepro-programmes.service']
def save(): state_path.write_text(json.dumps(state))
def emit(value): print(value)
if name == 'id': emit('dancepro')
elif name == 'node': emit('v24.0.0')
elif name == 'npm':
    if args == ['--version']: emit('11.0.0')
    if args == ['run', 'build']:
        if scenario == 'build': sys.exit(1)
        (root / 'public/build').mkdir(parents=True, exist_ok=True)
        (root / 'public/build/manifest.json').write_text('{"resources/js/concert-player.js": {}}')
elif name == 'git':
    if args[:2] == ['branch', '--show-current']: emit('master')
    elif args[:2] == ['remote', 'get-url']: emit('https://github.com/kindeller/dancepro-api.git')
    elif args[:1] == ['rev-parse']:
        emit('true' if '--is-inside-work-tree' in args else ('new' if args[-1] != 'HEAD' else 'old'))
    elif args[:1] == ['log']: emit('test commit')
    elif args[:2] == ['diff', '--name-status']: emit('A\tdatabase/migrations/new.php')
    elif args[:1] == ['merge']:
        assert (root / 'storage/framework/down').exists()
        assert not any(state.get(worker) for worker in workers)
        state['activated'] = True
        save()
elif name == 'php':
    if args[:2] == ['artisan', 'env']: emit('INFO The application environment is [production].')
    elif args[:2] == ['artisan', 'production:healthcheck-url']: emit('https://dancepro.example/up')
    elif args[:2] == ['artisan', 'down']:
        (root / 'storage/framework/down').touch()
    elif args[:2] == ['artisan', 'up']:
        (root / 'storage/framework/down').unlink(missing_ok=True)
    elif args[:2] == ['artisan', 'migrate']:
        assert state.get('activated')
        assert not any(state.get(worker) for worker in workers)
        if scenario == 'migration': sys.exit(1)
    elif args[:2] == ['artisan', 'database:backup']:
        assert not state.get('activated'), 'backup must use the previous code'
        assert not any(state.get(worker) for worker in workers)
        if scenario == 'backup': sys.exit(1)
    elif args[:2] == ['artisan', 'migrate:status']:
        if '--pending=1' in args and scenario == 'pending': sys.exit(1)
    elif args[:2] == ['artisan', 'production:check-dependencies']:
        if scenario == 'dependencies': sys.exit(1)
    elif args[:1] == ['-r']: emit('8.5.0')
    elif args[:2] == ['artisan', '--version']: emit('Laravel Framework 13.19.0')
elif name == 'composer':
    if args[:1] == ['install'] and scenario == 'composer': sys.exit(1)
elif name == 'sudo':
    if '-l' in args: sys.exit(0)
    os.execv(str(pathlib.Path(sys.argv[0]).parent / 'systemctl'), ['systemctl', *args[2:]])
elif name == 'systemctl':
    if args[:1] == ['show']:
        prop = args[2]
        if prop == '--property=LoadState': emit('loaded')
        elif prop == '--property=ActiveState': emit('active' if state.get(args[1]) else 'inactive')
        elif prop == '--property=Result': emit('timeout' if scenario == 'stop-timeout' else 'success')
    elif args[:1] == ['stop']:
        for worker in workers: state[worker] = False
        save()
    elif args[:1] == ['start']:
        assert not (root / 'storage/framework/down').exists()
        assert state.get('activated')
        if scenario == 'worker-start': sys.exit(1)
        for worker in workers: state[worker] = True
        save()
    elif args[:1] == ['is-active']: sys.exit(0 if state.get(args[-1]) else 1)
elif name == 'curl':
    emit('unavailable\n503' if scenario == 'health' else '{"status":"up"}\n200')
'''


class DeploymentLifecycleTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix='dancepro-deploy-test-')
        self.addCleanup(self.temp.cleanup)
        self.app = Path(self.temp.name)
        for directory in ['bin', 'scripts', 'storage/framework', 'public', 'resources/views/errors']:
            (self.app / directory).mkdir(parents=True, exist_ok=True)
        for filename in ['artisan', '.env']:
            (self.app / filename).touch()
        for name in ['id', 'git', 'php', 'node', 'npm', 'composer', 'sudo', 'systemctl', 'curl', 'sleep']:
            path = self.app / 'bin' / name
            path.write_text(MOCK)
            path.chmod(0o755)
        script = (ROOT / 'scripts/dancepro-deploy.sh').read_text()
        script = script.replace('APP_DIR="/var/www/dancepro-api"', f'APP_DIR="{self.app}"')
        script = script.replace('PHP_BIN="/usr/bin/php8.5"', f'PHP_BIN="{self.app}/bin/php"')
        self.script = self.app / 'scripts/dancepro-deploy.sh'
        self.script.write_text(script)
        self.workers = ['dancepro-queue.service', 'dancepro-programmes.service']
        (self.app / 'state.json').write_text(json.dumps(dict.fromkeys(self.workers, True)))
        self.env = {**os.environ, 'FAKE_APP': str(self.app), 'PATH': f'{self.app}/bin:{os.environ["PATH"]}'}

    def run_deploy(self, scenario='', arguments=()):
        result = subprocess.run(['bash', str(self.script), *arguments], input='y\ny\n',
                                text=True, capture_output=True, env={**self.env, 'SCENARIO': scenario}, timeout=20)
        self.calls = [json.loads(line) for line in (self.app / 'calls').read_text().splitlines()]
        return result

    def test_success_drains_before_activation_and_starts_after_health(self):
        result = self.run_deploy()
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        stop = next(i for i, c in enumerate(self.calls) if c[:2] == ['systemctl', 'stop'])
        backup = next(i for i, c in enumerate(self.calls) if c[:3] == ['php', 'artisan', 'database:backup'])
        activation = next(i for i, c in enumerate(self.calls) if c[:2] == ['git', 'merge'])
        health = next(i for i, c in enumerate(self.calls) if c[0] == 'curl')
        start = next(i for i, c in enumerate(self.calls) if c[:2] == ['systemctl', 'start'])
        self.assertLess(stop, backup)
        self.assertLess(backup, activation)
        self.assertLess(health, start)
        self.assertFalse((self.app / 'storage/framework/down').exists())

    def test_failures_keep_maintenance_active_and_workers_stopped(self):
        for scenario in ['backup', 'composer', 'build', 'migration', 'dependencies', 'health', 'worker-start', 'stop-timeout', 'pending']:
            with self.subTest(scenario=scenario):
                (self.app / 'state.json').write_text(json.dumps(dict.fromkeys(self.workers, True)))
                (self.app / 'calls').unlink(missing_ok=True)
                result = self.run_deploy(scenario)
                self.assertNotEqual(result.returncode, 0, result.stdout + result.stderr)
                self.assertTrue((self.app / 'storage/framework/down').exists())
                state = json.loads((self.app / 'state.json').read_text())
                self.assertFalse(any(state[worker] for worker in self.workers))
                if scenario == 'stop-timeout':
                    self.assertNotIn(['git', 'merge', '--ff-only', 'new'], self.calls)

    def test_dry_run_leaves_workers_and_application_untouched(self):
        result = self.run_deploy(arguments=['--dry-run'])
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertFalse((self.app / 'storage/framework/down').exists())
        for call in self.calls:
            self.assertNotIn(call[:2], [['systemctl', 'stop'], ['systemctl', 'start'], ['git', 'merge']])
        self.assertTrue(all(json.loads((self.app / 'state.json').read_text()).values()))

    def test_live_deploy_waits_for_running_scheduler_lock(self):
        with (self.app / 'storage/framework/deployment.lock').open('w') as lock:
            fcntl.flock(lock, fcntl.LOCK_SH)
            process = subprocess.Popen(['bash', str(self.script)], stdin=subprocess.PIPE,
                                       stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, env=self.env)
            try:
                time.sleep(0.2)
                self.assertIsNone(process.poll())
                self.assertFalse((self.app / 'storage/framework/down').exists())
                fcntl.flock(lock, fcntl.LOCK_UN)
                process.communicate(input=b'y\ny\n', timeout=20)
                self.assertEqual(process.returncode, 0)
            finally:
                if process.poll() is None:
                    process.kill()
                    process.wait()


if __name__ == '__main__':
    unittest.main()
