import { test } from 'node:test';
import assert from 'node:assert/strict';
import { mkdtempSync, mkdirSync, writeFileSync, rmSync, symlinkSync, unlinkSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { validateBuild, requiredEntries } from '../../scripts/validate-vite-build.mjs';

function fixture(t) {
    const directory = mkdtempSync(join(tmpdir(), 'dancepro-build-'));
    t.after(() => rmSync(directory, { recursive: true, force: true }));
    mkdirSync(join(directory, 'assets'));
    const manifest = Object.fromEntries(requiredEntries.map((key, index) => {
        const file = `assets/entry-${index}.${key.endsWith('.css') ? 'css' : 'js'}`;
        writeFileSync(join(directory, file), 'built asset');
        return [key, { file, isEntry: true }];
    }));
    const save = () => writeFileSync(join(directory, 'manifest.json'), JSON.stringify(manifest));
    save();
    return { directory, manifest, save };
}

test('validates all current entrypoints and returns the concert player', t => {
    const { directory, manifest } = fixture(t);
    assert.equal(validateBuild(directory), manifest['resources/js/concert-player.js'].file);
});

test('rejects a partial deployment missing a current entrypoint', t => {
    const { directory, manifest, save } = fixture(t);
    delete manifest['resources/js/programme-editor.js'];
    save();
    assert.throws(() => validateBuild(directory), /Missing Vite entry/);
});

test('rejects missing imported chunks', t => {
    const { directory, manifest, save } = fixture(t);
    manifest['resources/js/concert-player.js'].imports = ['missing-chunk'];
    save();
    assert.throws(() => validateBuild(directory), /Missing imported chunk/);
});

test('rejects symlinks and empty player assets', t => {
    const { directory, manifest } = fixture(t);
    const player = join(directory, manifest['resources/js/concert-player.js'].file);
    writeFileSync(player, '');
    assert.throws(() => validateBuild(directory), /Empty asset/);
    unlinkSync(player);
    symlinkSync('/etc/hosts', player);
    assert.throws(() => validateBuild(directory), /Unsafe asset/);
});

test('rejects traversal references and absent CSS dependencies', t => {
    const { directory, manifest, save } = fixture(t);
    const player = manifest['resources/js/concert-player.js'];
    player.css = ['../manifest.json'];
    save();
    assert.throws(() => validateBuild(directory));
    player.css = ['assets/missing.css'];
    save();
    assert.throws(() => validateBuild(directory));
});
