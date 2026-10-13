import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import { File } from 'node:buffer';

const source = readFileSync(new URL('../../public/js/direct-upload-transport.js', import.meta.url), 'utf8');

function transport({ interrupt = false, exposeEtag = true } = {}) {
    const storage = new Map();
    const sent = [];
    const apiCalls = [];
    let interrupted = false;
    let completed = false;
    const context = vm.createContext({
        window: {}, BigInt, Uint8Array, setTimeout,
        btoa: value => Buffer.from(value, 'binary').toString('base64'),
        document: { getElementById: () => ({ textContent: JSON.stringify({ base: 'https://app.test/direct-uploads', user: 'owner' }) }) },
        sessionStorage: { getItem: key => storage.get(key), setItem: (key, value) => storage.set(key, value) },
        fetch: async (url, options) => {
            assert.ok(url.startsWith('https://app.test/direct-uploads'));
            assert.equal(options.headers['X-CSRF-TOKEN'], 'test-csrf');
            const body = options.body === undefined ? null : JSON.parse(options.body);
            apiCalls.push({ url, body });
            let data;
            if (url.endsWith('/parts')) {
                const number = body.parts[0].part_number;
                data = { parts: [{ url: `https://storage.test/part-${number}`, headers: { 'x-amz-checksum-crc64nvme': body.parts[0].checksum_crc64nvme } }] };
            } else if (url.endsWith('/complete')) {
                assert.equal(body.parts.length, 3);
                assert.deepEqual(body.parts.map(part => part.part_number), [1, 2, 3]);
                completed = true;
                data = { uuid: 'upload-1', status: 'complete', scan_status: 'pending' };
            } else if (options.method === 'GET') {
                data = { uuid: 'upload-1', status: completed ? 'complete' : 'uploading', expires_at: '2099-01-01T00:00:00Z' };
            } else {
                assert.equal(body.size_bytes, 9);
                assert.equal(body.checksum, 'rosUhgp5mIg=');
                assert.equal(body.event_uuid, 'event-1');
                assert.equal(body.purpose, 'studio');
                data = { uuid: 'upload-1', part_size_bytes: 4 };
            }
            return { ok: true, json: async () => ({ data }) };
        },
        XMLHttpRequest: class {
            constructor() { this.upload = {}; this.headers = {}; }
            open(method, url) { assert.equal(method, 'PUT'); this.url = url; }
            setRequestHeader(name, value) { this.headers[name] = value; }
            getResponseHeader(name) { assert.equal(name, 'ETag'); return exposeEtag ? `"receipt-${this.url.at(-1)}"` : null; }
            async send(blob) {
                assert.equal(this.headers.Authorization, undefined);
                const bytes = Buffer.from(await blob.arrayBuffer());
                if (interrupt && !interrupted && this.url.endsWith('2')) {
                    interrupted = true;
                    this.onerror();
                    return;
                }
                sent.push({ url: this.url, bytes });
                this.upload.onprogress?.({ lengthComputable: true, loaded: bytes.length });
                this.status = 200;
                this.onload();
            }
        },
    });
    vm.runInContext(source, context);
    return { client: context.window.DanceProUploads, sent, apiCalls };
}

test('checksummed multipart bytes go only to storage and completion leaves a pending scan', async () => {
    const { client, sent, apiCalls } = transport();
    const file = new File(['123456789'], 'programme.txt', { lastModified: 123 });
    const result = await client.upload(file, { purpose: 'studio', event_uuid: 'event-1' }, 'test-csrf');
    assert.equal(result.scan_status, 'pending');
    assert.equal(Buffer.concat(sent.map(part => part.bytes)).toString(), '123456789');
    assert.ok(sent.every(part => part.url.startsWith('https://storage.test/')));
    assert.ok(apiCalls.every(call => call.body === null || !(call.body instanceof Blob)));
});

test('a retry resumes completed parts and an already-complete receipt sends no bytes again', async () => {
    const { client, sent, apiCalls } = transport({ interrupt: true });
    const file = new File(['123456789'], 'programme.txt', { lastModified: 123 });
    const purpose = { purpose: 'studio', event_uuid: 'event-1' };
    await assert.rejects(client.upload(file, purpose, 'test-csrf'), /interrupted/);
    await client.upload(file, purpose, 'test-csrf');
    assert.deepEqual(sent.map(part => part.url.at(-1)), ['1', '2', '3']);
    assert.equal(apiCalls.filter(call => call.url === 'https://app.test/direct-uploads').length, 1);
    await client.upload(file, purpose, 'test-csrf');
    assert.equal(sent.length, 3);
});

test('missing exposed ETag blocks completion and invalid sizes never start a session', async () => {
    const { client, apiCalls } = transport({ exposeEtag: false });
    await assert.rejects(client.upload(new File(['123456789'], 'file.txt'), { purpose: 'studio', event_uuid: 'event-1' }, 'test-csrf'), /receipt/);
    assert.equal(apiCalls.filter(call => call.url.endsWith('/complete')).length, 0);
    const before = apiCalls.length;
    await assert.rejects(client.upload({ size: 2147483649 }, {}, 'test-csrf'), /2 GiB/);
    await assert.rejects(client.upload({ size: 0 }, {}, 'test-csrf'), /non-empty/);
    assert.equal(apiCalls.length, before);
});
