(() => {
    const navigation = document.getElementById('admin-navigation');
    if (!navigation) return;
    const groups = [...navigation.querySelectorAll(':scope > details[data-menu]')];
    if (!groups.length) return;

    // Keep native expandable menus as the fallback when JavaScript is unavailable.
    const viewport = document.createElement('div');
    viewport.className = 'nav-menu-viewport';
    viewport.dataset.view = 'main';
    const track = document.createElement('div');
    track.className = 'nav-menu-track';
    const root = document.createElement('div');
    root.className = 'nav-menu-root';
    const section = document.createElement('div');
    section.className = 'nav-menu-section';
    section.id = 'admin-menu-section';
    section.inert = true;
    section.setAttribute('aria-hidden', 'true');
    const back = document.createElement('button');
    back.type = 'button';
    back.className = 'nav-menu-back';
    back.textContent = '← Back to main menu';
    const heading = document.createElement('h2');
    heading.className = 'nav-menu-heading';
    heading.id = 'admin-menu-heading';
    section.setAttribute('aria-labelledby', heading.id);
    section.append(back, heading);
    track.append(root, section);
    viewport.append(track);
    navigation.insertBefore(viewport, groups[0]);

    const entries = groups.map(group => {
        const summary = group.querySelector('summary');
        const submenu = group.querySelector('.nav-submenu');
        const button = document.createElement('button');
        button.type = 'button';
        button.className = `nav-menu-button${group.classList.contains('active') ? ' active' : ''}`;
        button.dataset.menu = group.dataset.menu;
        button.setAttribute('aria-controls', section.id);
        button.setAttribute('aria-expanded', 'false');
        button.append(...[...summary.childNodes].map(node => node.cloneNode(true)));
        // Badge counts are not part of the section title.
        const label = summary.cloneNode(true);
        label.querySelectorAll('.nav-notification').forEach(badge => badge.remove());
        submenu.hidden = true;
        section.append(submenu);
        root.append(button);
        group.remove();
        return {button, submenu, title: label.textContent.trim(), active: button.classList.contains('active')};
    });

    const storageKey = 'dancepro.admin.menu';
    const remember = value => {
        try {
            if (value) sessionStorage.setItem(storageKey, value);
            else sessionStorage.removeItem(storageKey);
        } catch { /* Navigation still works when storage is unavailable. */ }
    };
    let selected = null;
    const open = (entry, focus = true) => {
        selected = entry;
        entries.forEach(item => {
            item.submenu.hidden = item !== entry;
            item.button.setAttribute('aria-expanded', String(item === entry));
        });
        heading.textContent = entry.title;
        root.inert = true;
        root.setAttribute('aria-hidden', 'true');
        section.inert = false;
        section.removeAttribute('aria-hidden');
        viewport.dataset.view = 'section';
        remember(entry.button.dataset.menu);
        if (focus) back.focus({preventScroll: true});
        navigation.scrollTop = 0;
    };
    const showMain = () => {
        const previous = selected;
        selected = null;
        root.inert = false;
        root.removeAttribute('aria-hidden');
        section.inert = true;
        section.setAttribute('aria-hidden', 'true');
        entries.forEach(entry => {
            entry.button.setAttribute('aria-expanded', 'false');
            entry.submenu.hidden = true;
        });
        viewport.dataset.view = 'main';
        remember(null);
        previous?.button.focus({preventScroll: true});
        navigation.scrollTop = 0;
    };
    entries.forEach(entry => entry.button.addEventListener('click', () => open(entry)));
    back.addEventListener('click', showMain);
    navigation.addEventListener('keydown', event => {
        if (event.key === 'Escape' && selected) {
            event.preventDefault();
            event.stopPropagation();
            showMain();
        }
    });
    try {
        const saved = entries.find(entry => entry.active && entry.button.dataset.menu === sessionStorage.getItem(storageKey));
        if (saved) open(saved, false);
    } catch { /* Start at the main menu when storage is unavailable. */ }
})();
