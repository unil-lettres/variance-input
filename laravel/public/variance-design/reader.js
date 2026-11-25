(() => {
    'use strict';
    const panes = [...document.querySelectorAll('[data-reader-text]')];
    const media = new Map();
    for (const box of document.querySelectorAll('[data-reader-media]')) {
        const count = Number(box.dataset.imageCount);
        const input = box.querySelector('[data-image-index]');
        const img = box.querySelector('[data-facsimile-image]');
        const previous = box.querySelector('[data-image-prev]');
        const next = box.querySelector('[data-image-next]');
        const status = box.querySelector('[data-image-status]');
        const open = box.querySelector('[data-image-open]');
        const role = box.dataset.readerMedia;
        let current = 1;
        const unavailable = () => {img.hidden = true;status.textContent = 'Image indisponible. Le texte reste accessible.';};
        img.addEventListener('error', unavailable);
        img.addEventListener('load', () => {img.hidden = false;status.textContent = '';});
        const show = value => {
            const index = Number(value);
            if (!Number.isInteger(index) || index < 1 || index > count) {input.value = current;return;}
            current = index;
            input.value = index;
            previous.disabled = index === 1;
            next.disabled = index === count;
            const url = box.dataset.imageBase + index;
            open.href = url;
            img.alt = `Fac-similé ${role === 'source' ? 'source' : 'cible'}, image ${index} sur ${count}`;
            if (img.getAttribute('src') !== url) {status.textContent = 'Chargement…';img.hidden = true;img.src = url;}
        };
        input.disabled = false;
        previous.addEventListener('click', () => show(current - 1));
        next.addEventListener('click', () => show(current + 1));
        input.addEventListener('change', () => show(input.value));
        input.addEventListener('keydown', event => {if(event.key === 'Enter') {event.preventDefault();show(input.value);}});
        show(1);
        if (img.complete && !img.naturalWidth) unavailable();
        media.set(role, {count, show});
    }
    const imageIndex = (marker, role) => {
        const value = marker?.dataset.imageName || '';
        const index = /^[0-9]{1,6}$/.test(value) ? Number(value) : 0;
        return index > 0 && index <= (media.get(role)?.count || 0) ? index : null;
    };
    const openMarker = (marker, role) => {
        const index = imageIndex(marker, role);
        if (index !== null) media.get(role).show(index);
    };
    const markers = new Map();
    for (const pane of panes) {
        const role = pane.dataset.readerText;
        for (const marker of pane.querySelectorAll('.page-marker')) {
            const index = imageIndex(marker, role);
            if (index !== null) {
                marker.setAttribute('role', 'button');marker.setAttribute('tabindex', '0');
                marker.setAttribute('aria-label', `Afficher le fac-similé ${role === 'source' ? 'source' : 'cible'}, image ${index}`);
            }
        }
        for (const element of pane.querySelectorAll('[id]')) {
            if (!markers.has(element.id)) markers.set(element.id, []);
            markers.get(element.id).push(element);
        }
    }
    const targetsFor = link => {
        // Legacy generations use either href or a separate corresp marker.
        const correspondence = link.getAttribute('corresp');
        const references = correspondence ? [correspondence] : (link.getAttribute('href') || '').split(',').map(value => value.slice(1));
        return references.flatMap(id => markers.get(id) || []);
    };
    const follow = link => {
        const targets = targetsFor(link);
        if (!targets.length) return;
        for (const pane of panes) {
            for (const marker of pane.querySelectorAll('.reader-marker-active')) marker.classList.remove('reader-marker-active');
        }
        for (const target of targets) {
            target.classList.add('reader-marker-active');
            target.scrollIntoView({block:'center', inline:'nearest', behavior:'instant'});
        }
        const last = targets[targets.length - 1];
        if (!last.matches('a[href], [tabindex]')) last.setAttribute('tabindex', '-1');
        last.focus({preventScroll:true});
    };
    for (const pane of panes) {
        for (const link of pane.querySelectorAll('a[href], span[href]')) {
            if (!targetsFor(link).length) {
                link.setAttribute('aria-disabled', 'true');
                link.setAttribute('tabindex', '-1');
                link.setAttribute('title', 'Correspondance indisponible dans cet aperçu');
            } else if (link.tagName === 'SPAN') {
                link.setAttribute('role', 'link');
                link.setAttribute('tabindex', '0');
            }
        }
        const role = pane.dataset.readerText;
        pane.addEventListener('click', event => {
            const pageMarker = event.target.closest('.page-marker');
            if (pageMarker && pane.contains(pageMarker) && imageIndex(pageMarker, role) !== null && event.button === 0) {
                event.preventDefault();openMarker(pageMarker, role);return;
            }
            const link = event.target.closest('a[href], span[href]');
            if (!link || !pane.contains(link) || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            follow(link);
        });
        pane.addEventListener('keydown', event => {
            const pageMarker = event.target.closest('.page-marker[role=button]');
            if (['Enter', ' '].includes(event.key) && pageMarker && pane.contains(pageMarker)) {
                event.preventDefault();openMarker(pageMarker, role);return;
            }
            if (event.key !== 'Enter' || !event.target.matches('span[role=link]')) return;
            event.preventDefault();
            follow(event.target);
        });
    }
    const pageFor = (role, label, volume) => {
        const pane = panes.find(p => p.dataset.readerText === role);
        return [...(pane?.querySelectorAll('.page-number') || [])].filter(p => p.textContent === label)[Number(volume)];
    };
    for (const chapter of document.querySelectorAll('[data-reader-chapter]')) {
        const destinations = ['source','target'].map(role => ({role,
            page:pageFor(role, chapter.dataset[role+'Page'], chapter.dataset[role+'Volume'])}));
        for (const button of chapter.querySelectorAll('[data-chapter-link]')) {
            button.disabled = !destinations.some(d => d.page);
            if(button.disabled) button.title = 'Pages de ce chapitre indisponibles dans cet aperçu';
            button.addEventListener('click', () => {
                for (const {role,page} of destinations) {
                    if (!page) continue;
                    page.scrollIntoView({block:'center',inline:'nearest',behavior:'instant'});
                    page.setAttribute('tabindex','-1');page.focus({preventScroll:true});
                    openMarker(page.closest('.page-marker'), role);
                }
                const missing = destinations.filter(d => !d.page).map(d => d.role === 'source' ? 'source' : 'cible');
                document.querySelector('.reader-chapter-status').textContent = missing.length
                    ? `Page ${missing.join(' et ')} introuvable dans cet aperçu.` : 'Pages du chapitre affichées.';
            });
        }
    }
})();
