(() => {
    const config = JSON.parse(document.getElementById('direct-upload-config').textContent);
    if (!config.enabled) return;
    document.addEventListener('submit', async event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || form.dataset.directReady === 'true' || form.dataset.directUpload === 'off') return;
        const studio = form.dataset.studioEvent;
        const customer = form.dataset.customerUpload === 'true';
        if (!studio && !config.internal && !customer) return;
        const inputs = [...form.querySelectorAll('input[type="file"]')].filter(input => !input.disabled && input.files.length);
        if (!inputs.length) return;
        const action = new URL(form.action, location.href);
        if (action.origin !== location.origin) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if (form.dataset.directBusy === 'true') return;
        const files = inputs.flatMap(input => [...input.files]);
        const kind = form.elements.kind?.value || 'programme';
        if (files.length > 20 || (studio && kind === 'programme' && files.length !== 1)) {
            alert('Choose one programme or up to 20 video files.'); return;
        }
        form.dataset.directBusy = 'true';
        const submitter = event.submitter;
        const buttons = [...form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]')];
        buttons.forEach(button => button.disabled = true);
        let status = form.querySelector('.upload-status');
        if (!status) { status = document.createElement('p'); status.className = 'upload-status'; status.setAttribute('role', 'status'); form.append(status); }
        const indicator = form.querySelector('progress');
        if (indicator) indicator.hidden = false;
        const references = {};
        try {
            let index = 0;
            for (const input of inputs) {
                for (let number = 0; number < input.files.length; number++) {
                    const file = input.files[number];
                    const field = input.name.replace(/\[([^\]]*)\]/g, (_, key) => `.${key || number}`);
                    const context = studio
                        ? { purpose: 'studio', event_uuid: studio, kind, replace_uuid: form.elements.replace_uuid?.value || null }
                        : { purpose: customer ? 'customer' : 'internal', target_path: action.pathname, target_method: (form.elements._method?.value || form.method).toUpperCase(), field };
                    const result = await window.DanceProUploads.upload(file, context, form.elements._token?.value || config.csrf, (loaded, total, phase) => {
                        const percent = Math.round(loaded / total * 100);
                        status.textContent = `${index + 1}/${files.length} · ${file.name} · ${phase} ${percent}%`;
                        if (indicator) indicator.value = percent;
                    });
                    references[field] = result.uuid;
                    index++;
                }
            }
            if (studio) {
                status.textContent = 'Upload received. Security scanning continues in the background.';
                form.dispatchEvent(new CustomEvent('dancepro:before-reload', { bubbles: true, detail: { message: status.textContent } }));
                location.reload();
                return;
            }
            let hidden = form.querySelector('[name="_direct_uploads"]');
            if (!hidden) { hidden = document.createElement('input'); hidden.type = 'hidden'; hidden.name = '_direct_uploads'; form.append(hidden); }
            hidden.value = JSON.stringify(references);
            inputs.forEach(input => input.disabled = true);
            buttons.forEach(button => button.disabled = false);
            form.dataset.directReady = 'true';
            form.requestSubmit(submitter || undefined);
        } catch (error) {
            status.textContent = error.message;
            // Hidden quick-upload forms need visible error feedback too.
            if (form.classList.contains('programme-upload-form')) alert(error.message);
            buttons.forEach(button => button.disabled = false);
        } finally {
            form.dataset.directBusy = 'false';
        }
    }, true);
})();
