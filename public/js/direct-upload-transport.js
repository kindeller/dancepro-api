/* Shared checksummed multipart transport for managed media and application files. */
(() => {
    const mask = (1n << 64n) - 1n;
    const polynomial = 0x9a6c9329ac4bc9b5n;
    const table = Array.from({ length: 256 }, (_, index) => {
        let value = BigInt(index);
        for (let bit = 0; bit < 8; bit++) value = value & 1n ? (value >> 1n) ^ polynomial : value >> 1n;
        return value;
    });
    function updateCrc(crc, bytes) {
        for (const byte of bytes) crc = table[Number((crc ^ BigInt(byte)) & 255n)] ^ (crc >> 8n);
        return crc;
    }
    function encodeCrc(crc) {
        const bytes = new Uint8Array(8);
        let value = crc ^ mask;
        for (let i = 7; i >= 0; i--) { bytes[i] = Number(value & 255n); value >>= 8n; }
        return btoa(String.fromCharCode(...bytes));
    }
    function putPart(signed, blob, onProgress) {
        return new Promise((resolve, reject) => {
            const request = new XMLHttpRequest();
            request.open('PUT', signed.url);
            for (const [name, value] of Object.entries(signed.headers || {})) request.setRequestHeader(name, value);
            request.upload.onprogress = event => { if (event.lengthComputable) onProgress(event.loaded); };
            request.onerror = () => reject(new Error('Upload interrupted. Check the connection and retry with the same file.'));
            request.onload = () => {
                if (request.status < 200 || request.status >= 300) { reject(new Error(`Storage rejected an upload part (${request.status}).`)); return; }
                const etag = request.getResponseHeader('ETag');
                if (!etag) { reject(new Error('Storage did not expose the upload receipt. Check the S3 ETag CORS setting.')); return; }
                resolve(etag);
            };
            request.send(blob);
        });
    }
    async function upload(file, context, csrf, progress = () => {}) {
        if (!file.size || file.size > 2147483648) throw new Error('Choose a non-empty file no larger than 2 GiB.');
        const config = JSON.parse(document.getElementById('direct-upload-config').textContent);
        const api = async (path, body) => {
            const response = await fetch(`${config.base}${path}`, {
                method: body === undefined ? 'GET' : 'POST', credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                ...(body === undefined ? {} : { body: JSON.stringify(body) }),
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(Object.values(result.errors || {}).flat().join(' ') || result.message || 'The upload request failed.');
            return result.data;
        };
        // Session storage resumes this user's current tab without sharing upload references across accounts.
        const storageKey = `direct-upload:${config.user}:${JSON.stringify(context)}:${file.name}:${file.size}:${file.lastModified}`;
        let saved;
        try { saved = JSON.parse(sessionStorage.getItem(storageKey)); } catch { saved = null; }
        if (saved?.uuid) {
            try {
                const state = await api(`/${saved.uuid}`);
                if (state.status === 'complete') return state;
                if (Date.parse(state.expires_at) <= Date.now()) saved = null;
            } catch { saved = null; }
        }
        if (!saved) {
            let crc = mask;
            for (let offset = 0; offset < file.size; offset += 8 * 1024 * 1024) {
                const chunk = file.slice(offset, offset + 8 * 1024 * 1024);
                crc = updateCrc(crc, new Uint8Array(await chunk.arrayBuffer()));
                progress(Math.min(offset + chunk.size, file.size), file.size, 'Checking file');
                await new Promise(resolve => setTimeout(resolve, 0));
            }
            const started = await api('', { ...context, original_name: file.name, content_type: file.type || 'application/octet-stream', size_bytes: file.size, checksum: encodeCrc(crc) });
            saved = { uuid: started.uuid, partSize: started.part_size_bytes, parts: [] };
            sessionStorage.setItem(storageKey, JSON.stringify(saved));
        }
        const count = Math.ceil(file.size / saved.partSize);
        for (let number = 1; number <= count; number++) {
            const offset = (number - 1) * saved.partSize;
            const blob = file.slice(offset, number * saved.partSize);
            if (!saved.parts[number - 1]) {
                const checksum = encodeCrc(updateCrc(mask, new Uint8Array(await blob.arrayBuffer())));
                const signed = await api(`/${saved.uuid}/parts`, { parts: [{ part_number: number, checksum_crc64nvme: checksum }] });
                const etag = await putPart(signed.parts[0], blob, loaded => progress(offset + loaded, file.size, 'Uploading'));
                saved.parts[number - 1] = { part_number: number, etag, checksum_crc64nvme: checksum };
                sessionStorage.setItem(storageKey, JSON.stringify(saved));
            }
            progress(offset + blob.size, file.size, 'Uploading');
        }
        progress(file.size, file.size, 'Verifying upload');
        return api(`/${saved.uuid}/complete`, { parts: saved.parts });
    }
    window.DanceProUploads = { mask, updateCrc, encodeCrc, putPart, upload };
})();
