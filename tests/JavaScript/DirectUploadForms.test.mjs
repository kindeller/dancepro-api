import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const source = readFileSync(new URL('../../public/js/direct-upload-forms.js', import.meta.url), 'utf8');

function setup({ studio = false, customer = false, enabled = true, reject = false, array = false } = {}) {
    let listener;
    let reloads = 0;
    let stopped = 0;
    const calls = [];
    const status = { textContent: '', setAttribute() {} };
    const hidden = [];
    const inputs = [{ name: array ? 'files[]' : 'attachment', disabled: false, files: [{ name: 'safe.pdf' }, ...(array ? [{ name: 'second.pdf' }] : [])] }];
    const button = { disabled: false };
    class Form {
        constructor() {
            this.dataset = studio ? { studioEvent: 'event-1' } : customer ? { customerUpload: 'true' } : {};
            this.action = customer ? 'https://app.test/my/messages' : 'https://app.test/admin/documents';
            this.method = 'post';
            this.elements = { _token: { value: 'test-csrf' }, _method: customer ? undefined : { value: 'PATCH' }, kind: { value: array ? 'studio_video' : 'programme' } };
            this.classList = { contains: () => false };
        }
        querySelectorAll(query) { return query.startsWith('input[type="file"]') ? inputs : [button]; }
        querySelector(query) { return query === '.upload-status' ? status : query === 'progress' ? null : hidden.find(element => element.name === '_direct_uploads'); }
        append(element) { hidden.push(element); }
        dispatchEvent() {}
        requestSubmit(submitter) { this.submitted = submitter; }
    }
    const form = new Form();
    const context = vm.createContext({
        HTMLFormElement: Form, URL, CustomEvent: class {},
        location: { href: 'https://app.test/admin/documents', origin: 'https://app.test', reload() { reloads++; } },
        document: {
            getElementById: () => ({ textContent: JSON.stringify({ enabled, internal: !studio && !customer, csrf: 'test-csrf' }) }),
            createElement: () => ({}),
            addEventListener(type, callback, capture) { assert.equal(type, 'submit'); assert.equal(capture, true); listener = callback; },
        },
        window: { DanceProUploads: { async upload(file, purpose, csrf) {
            calls.push({ file, purpose, csrf });
            if (reject) throw new Error('Scanner destination unavailable');
            return { uuid: `upload-${calls.length}`, scan_status: 'pending' };
        } } },
        alert(message) { throw new Error(`Unexpected alert: ${message}`); },
    });
    vm.runInContext(source, context);
    return {
        form, calls, inputs, button, status, hidden,
        submit: async () => listener?.({ target: form, submitter: button, preventDefault() { stopped++; }, stopImmediatePropagation() { stopped++; } }),
        reloads: () => reloads, stopped: () => stopped,
    };
}

test('internal forms submit bound references and omit file bodies while preserving the submitter', async () => {
    const state = setup({ array: true });
    await state.submit();
    assert.equal(state.form.submitted, state.button);
    assert.equal(state.form.dataset.directReady, 'true');
    assert.equal(state.inputs[0].disabled, true);
    assert.deepEqual(JSON.parse(state.hidden[0].value), { 'files.0': 'upload-1', 'files.1': 'upload-2' });
    assert.equal(state.calls[0].purpose.target_method, 'PATCH');
    assert.equal(state.calls[0].purpose.target_path, '/admin/documents');
    assert.equal(state.calls[1].purpose.field, 'files.1');
    assert.equal(state.stopped(), 2);
});

test('studio completion reloads into tracked pending state without submitting a PHP file form', async () => {
    const state = setup({ studio: true });
    await state.submit();
    assert.equal(state.form.submitted, undefined);
    assert.equal(state.calls[0].purpose.event_uuid, 'event-1');
    assert.equal(state.calls[0].purpose.purpose, 'studio');
    assert.equal(state.reloads(), 1);
    assert.match(state.status.textContent, /scanning continues/);
});

test('customer attachments use the customer purpose and retain the normal message submission', async () => {
    const state = setup({ customer: true });
    await state.submit();
    assert.equal(state.form.submitted, state.button);
    assert.equal(state.calls[0].purpose.purpose, 'customer');
    assert.equal(state.calls[0].purpose.target_path, '/my/messages');
    assert.equal(state.calls[0].purpose.target_method, 'POST');
    assert.equal(state.calls[0].purpose.field, 'attachment');
    assert.equal(state.reloads(), 0);
});

test('upload failure keeps files selected and restores the submit controls', async () => {
    const state = setup({ reject: true });
    await state.submit();
    assert.equal(state.form.submitted, undefined);
    assert.equal(state.inputs[0].disabled, false);
    assert.equal(state.button.disabled, false);
    assert.equal(state.form.dataset.directBusy, 'false');
    assert.match(state.status.textContent, /unavailable/);
});

test('the deployment switch retains existing form behaviour until S3 is configured', async () => {
    const state = setup({ enabled: false });
    await state.submit();
    assert.equal(state.calls.length, 0);
    assert.equal(state.stopped(), 0);
    assert.equal(state.inputs[0].disabled, false);
});
