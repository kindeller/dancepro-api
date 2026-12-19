(() => {
    const config = JSON.parse(document.querySelector('#concert-media-management-config').textContent);
    const root = document.querySelector('#concert-media-management');
    const message = document.querySelector('#concert-media-message');

    async function update(path, data) {
        const response = await fetch(`${config.base}/${path}`, {
            method: 'PATCH', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': config.csrf },
            body: JSON.stringify(data),
        });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(Object.values(result.errors || {}).flat().join(' ') || result.message || `Request failed (${response.status}).`);
        location.reload();
    }

    function showError(error) {
        message.hidden = false;
        message.textContent = error.message;
    }

    root.querySelectorAll('.video-order').forEach(form => {
        const list = form.nextElementSibling;
        const mode = form.elements.mode;
        const save = form.querySelector('button');
        const hint = form.querySelector('[data-order-hint]');
        const originalMode = mode.value;
        const originalRows = Array.from(list.children);
        let dragging = null;

        function refresh() {
            const manual = mode.value === 'manual';
            const moved = originalRows.some((row, index) => list.children[index] !== row);
            save.disabled = mode.value === originalMode && (!manual || !moved);
            hint.textContent = manual
                ? 'Drag or use the arrows, then save. New uploads appear last.'
                : 'Videos are sorted by title when saved.';
            for (const row of list.children) {
                row.querySelector('[data-order-controls]').hidden = !manual;
                row.querySelector('[data-move="up"]').disabled = !row.previousElementSibling;
                row.querySelector('[data-move="down"]').disabled = !row.nextElementSibling;
            }
        }

        mode.addEventListener('change', () => {
            if (mode.value === 'alphabetical') list.append(...originalRows);
            refresh();
        });

        list.addEventListener('click', event => {
            const button = event.target.closest('[data-move]');
            if (!button) return;
            const row = button.closest('[data-asset]');
            if (button.dataset.move === 'up') row.previousElementSibling?.before(row);
            else row.nextElementSibling?.after(row);
            refresh();
            (button.disabled ? row.querySelector('[data-move]:enabled') : button)?.focus();
        });

        list.addEventListener('dragstart', event => {
            if (!event.target.matches('[data-drag]')) return;
            dragging = event.target.closest('[data-asset]');
            dragging.classList.add('dragging');
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', dragging.dataset.asset);
        });

        function clearTarget() {
            list.querySelector('.drop-before, .drop-after')?.classList.remove('drop-before', 'drop-after');
        }

        list.addEventListener('dragover', event => {
            if (!dragging) return;
            clearTarget();
            const row = event.target.closest('[data-asset]');
            if (!row || row === dragging) return;
            event.preventDefault();
            const box = row.getBoundingClientRect();
            row.classList.add(event.clientY < box.top + box.height / 2 ? 'drop-before' : 'drop-after');
        });

        list.addEventListener('drop', event => {
            if (!dragging) return;
            event.preventDefault();
            const row = event.target.closest('[data-asset]');
            if (row?.matches('.drop-before')) row.before(dragging);
            if (row?.matches('.drop-after')) row.after(dragging);
            refresh();
        });

        list.addEventListener('dragend', () => {
            clearTarget();
            dragging?.classList.remove('dragging');
            dragging = null;
        });

        refresh();
    });

    root.addEventListener('click', async event => {
        const button = event.target.closest('button');
        if (!button || !root.contains(button)) return;
        const collection = button.closest('[data-collection]');
        const asset = button.closest('[data-asset]');
        const path = asset ? `assets/${asset.dataset.asset}` : `collections/${collection.dataset.collection}`;

        if (button.matches('[data-edit-collection], [data-edit-asset]')) {
            const current = button.matches('[data-edit-collection]')
                ? collection.querySelector(':scope > .concert-media-line .concert-media-name strong').textContent
                : asset.querySelector('.concert-media-name span').textContent;
            const name = prompt(button.matches('[data-edit-collection]') ? 'Collection name' : 'Video title', current);
            if (name === null || name.trim() === current) return;
            if (!name.trim() || name.length > 255) { showError(new Error('Enter a name of 1–255 characters.')); return; }
            button.disabled = true;
            try { await update(path, button.matches('[data-edit-collection]') ? { name: name.trim() } : { display_name: name.trim() }); }
            catch (error) { showError(error); button.disabled = false; }
            return;
        }

        if (button.dataset.collectionStatus || button.dataset.assetVisible) {
            if (button.dataset.publishWarning && !confirm(button.dataset.publishWarning)) return;
            const data = button.dataset.collectionStatus
                ? { status: button.dataset.collectionStatus }
                : { is_visible: button.dataset.assetVisible === '1' };
            if (button.dataset.showAllVerified === '1') data.show_all_verified = true;
            button.disabled = true;
            try { await update(path, data); }
            catch (error) { showError(error); button.disabled = false; }
        }
    });
})();
