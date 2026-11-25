(() => {
    'use strict';
    const panes = [...document.querySelectorAll('[data-reader-text]')];
    const markers = new Map();
    for (const pane of panes) {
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
        pane.addEventListener('click', event => {
            const link = event.target.closest('a[href], span[href]');
            if (!link || !pane.contains(link) || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            follow(link);
        });
        pane.addEventListener('keydown', event => {
            if (event.key !== 'Enter' || !event.target.matches('span[role=link]')) return;
            event.preventDefault();
            follow(event.target);
        });
    }
})();
