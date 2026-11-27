(() => {
    'use strict';
    const panes = [...document.querySelectorAll('[data-reader-text]')];
    const contextBar = document.querySelector('[data-context-bar]');
    const contextToggle = document.querySelector('[data-context-toggle]');
    if (contextBar && contextToggle) {
        let timer;
        let automatic = true;
        let hovered = false;
        const showContext = visible => {
            clearTimeout(timer);
            contextBar.hidden = !visible;
            contextToggle.setAttribute('aria-expanded', String(visible));
            const label = visible ? 'Masquer les informations de la comparaison' : 'Afficher les informations de la comparaison';
            contextToggle.setAttribute('aria-label', label);
            contextToggle.title = label;
        };
        const scheduleHide = () => {
            clearTimeout(timer);
            if (!automatic || contextBar.hidden) return;
            timer = setTimeout(() => {
                if (!contextBar.contains(document.activeElement) && document.activeElement !== contextToggle && !hovered && !contextBar.querySelector('details[open]')) showContext(false);
            }, 5000);
        };
        contextToggle.hidden = false;
        contextToggle.addEventListener('click', () => {automatic = false;showContext(contextBar.hidden);});
        contextBar.addEventListener('pointerenter', () => {hovered = true;clearTimeout(timer);});
        contextBar.addEventListener('pointerleave', () => {hovered = false;scheduleHide();});
        contextBar.addEventListener('focusin', () => clearTimeout(timer));
        contextBar.addEventListener('focusout', scheduleHide);
        contextToggle.addEventListener('focusin', () => clearTimeout(timer));
        contextToggle.addEventListener('focusout', scheduleHide);
        document.addEventListener('focusin', event => {
            // Safari may focus the main ancestor when a banner link is clicked.
            // Only focus outside the banner and its ancestors resumes reading.
            if (!contextBar.hidden && event.target !== contextToggle && !contextBar.contains(event.target) && !event.target.contains(contextBar)) showContext(false);
        });
        contextBar.addEventListener('keydown', event => {
            if (event.key !== 'Escape' || event.defaultPrevented) return;
            event.preventDefault();automatic = false;
            contextToggle.focus({preventScroll:true});showContext(false);
        });
        for (const menu of contextBar.querySelectorAll('details')) {
            menu.addEventListener('toggle', scheduleHide);
            menu.addEventListener('keydown', event => {
                if (event.key !== 'Escape' || !menu.open) return;
                event.preventDefault();event.stopPropagation();menu.open = false;
                menu.querySelector('summary').focus({preventScroll:true});
            });
        }
        scheduleHide();
    }

    for (const link of document.querySelectorAll('[data-reader-report]')) {
        link.addEventListener('click', () => {
            const pane = panes.find(p => p.dataset.readerText === link.dataset.readerReport);
            const bounds = pane.getBoundingClientRect();
            const marker = [...pane.querySelectorAll('.page-marker')].find(m => {
                const r = m.getBoundingClientRect();
                return r.bottom > Math.max(0, bounds.top) && r.top < Math.min(innerHeight, bounds.bottom);
            });
            const url = new URL(link.href);
            const page = marker?.querySelector('.page-number')?.textContent.trim();
            if (page) url.searchParams.set('page', page.slice(0, 120));
            else url.searchParams.delete('page');
            link.href = url.href;
        });
    }
    const inventories = [...document.querySelectorAll('[data-reader-inventory]')];
    const variationStatus = document.querySelector('[data-variation-status]');
    const drawer = document.querySelector('[data-transformation-drawer]');
    if (drawer) {
        const base = document.querySelector('[data-sidebar-base]');
        const buttons = document.querySelector('[data-transformation-buttons]');
        const title = drawer.querySelector('h2');
        const content = drawer.querySelector('[data-drawer-content]');
        const choices = new Map();
        let active = null;
        let activeKind = null;
        const navigationTabs = [...drawer.querySelectorAll('[data-reader-navigation-tab]')];
        const savePosition = () => {
            const item = choices.get(activeKind);
            if (!drawer.hidden && item?.remember) item.scrollTop = content.scrollTop;
        };
        const selectPanel = kind => {
            savePosition();
            const selected = choices.get(kind);
            const changed = activeKind !== kind;
            activeKind = kind;active = selected.button;
            for (const [key, item] of choices) {
                item.section.hidden = key !== kind;
                item.button.setAttribute('aria-expanded', String(key === kind));
                if (item.button.tagName === 'BUTTON') item.button.setAttribute('aria-pressed', String(key === kind));
            }
            for (const tab of navigationTabs) tab.setAttribute('aria-pressed', String(tab.dataset.readerNavigationTab === kind));
            title.textContent = selected.label;
            drawer.hidden = false;base.inert = true;
            content.scrollTop = selected.remember ? (selected.scrollTop || 0) : (changed ? 0 : content.scrollTop);
            title.focus({preventScroll:true});
        };
        const closeDrawer = () => {
            if (drawer.hidden) return;
            savePosition();
            drawer.hidden = true;
            base.inert = false;
            for (const {button} of choices.values()) {
                button.setAttribute('aria-expanded', 'false');
                if (button.tagName === 'BUTTON') button.setAttribute('aria-pressed', 'false');
            }
            for (const tab of navigationTabs) tab.setAttribute('aria-pressed', 'false');
            active?.focus({preventScroll:true});
        };
        const register = (section, kind, destination, utility = false) => {
            const summary = section.querySelector('summary');
            const label = summary.textContent.trim();
            const button = document.createElement('button');
            button.type = 'button';
            if (utility) button.dataset.readerTool = kind;
            else button.dataset.transformation = kind;
            button.setAttribute('aria-controls', 'reader-transformation-drawer');
            button.setAttribute('aria-expanded', 'false');
            button.setAttribute('aria-pressed', 'false');
            // Move original controls/content once; preserve IDs, values and listeners.
            button.append(...summary.childNodes);destination.append(button);
            if (utility) section.classList.add('reader-tool-panel');
            section.hidden = true;section.open = true;content.append(section);
            section.querySelector('ol')?.setAttribute('aria-labelledby', title.id);
            choices.set(kind, {button, section, label});
            button.addEventListener('click', () => selectPanel(kind));
        };
        for (const section of document.querySelectorAll('.reader-inventory')) {
            register(section, section.querySelector('summary').id.replace('reader-inventory-', ''), buttons);
        }
        const utilities = document.querySelector('[data-reader-tool-buttons]');
        for (const [kind, selector] of [['chapters', '.reader-chapters'], ['settings', '.reader-display']]) {
            const section = document.querySelector('.reader-sidebar-tools '+selector);
            if (section) register(section, kind, utilities, true);
            else if (kind === 'chapters') {
                const placeholder = document.querySelector('.reader-chapters-placeholder');
                if (placeholder) utilities.append(placeholder);
            }
        }
        for (const link of document.querySelectorAll('[data-reader-navigation]')) {
            const kind = link.dataset.readerNavigation;
            const section = drawer.querySelector(`[data-reader-navigation-panel="${kind}"]`);
            if (!section) continue;
            choices.set(kind, {button:link, section, label:link.textContent.trim(), remember:true, scrollTop:0});
            link.setAttribute('aria-controls', 'reader-transformation-drawer');
            link.setAttribute('aria-expanded', 'false');
            link.addEventListener('click', event => {
                // Preserve open-in-new-tab/window and the no-script full-page links.
                if (event.button !== 0 || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
                event.preventDefault();selectPanel(kind);
            });
        }
        for (const tab of navigationTabs) {
            tab.setAttribute('aria-controls', 'reader-transformation-drawer');
            tab.setAttribute('aria-pressed', 'false');
            tab.addEventListener('click', () => selectPanel(tab.dataset.readerNavigationTab));
        }
        drawer.querySelector('.reader-drawer-navigation').hidden = false;
        const search = drawer.querySelector('[data-reader-catalogue-search]');
        const catalogueStatus = drawer.querySelector('[data-reader-catalogue-status]');
        const normalize = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('fr');
        let originalDisclosures = null;
        const filterCatalogue = () => {
            const terms = normalize(search.value).trim().split(/\s+/).filter(Boolean);
            const sections = [...drawer.querySelectorAll('[data-reader-catalogue-author], [data-reader-catalogue-work]')];
            if (terms.length && originalDisclosures === null) originalDisclosures = new Map(sections.map(e => [e, e.open]));
            let count = 0;
            for (const group of drawer.querySelectorAll('[data-reader-catalogue-group]')) {
                let groupCount = 0;
                for (const author of group.querySelectorAll('[data-reader-catalogue-author]')) {
                    let authorCount = 0;
                    const authorName = author.querySelector(':scope > summary').textContent;
                    for (const work of author.querySelectorAll('[data-reader-catalogue-work]')) {
                        let workCount = 0;
                        const workTitle = work.querySelector(':scope > summary').textContent;
                        for (const item of work.querySelectorAll('[data-reader-catalogue-item]')) {
                            const text = normalize(authorName+' '+workTitle+' '+item.textContent);
                            item.hidden = !terms.every(term => text.includes(term));
                            if (!item.hidden) workCount++;
                        }
                        work.hidden = workCount === 0;
                        if (terms.length) work.open = workCount > 0;
                        authorCount += workCount;
                    }
                    author.hidden = authorCount === 0;
                    if (terms.length) author.open = authorCount > 0;
                    groupCount += authorCount;
                }
                group.hidden = groupCount === 0;count += groupCount;
            }
            if (!terms.length && originalDisclosures !== null) {
                for (const [section, open] of originalDisclosures) section.open = open;
                originalDisclosures = null;
            }
            catalogueStatus.textContent = count ? `${count} comparaison${count > 1 ? 's' : ''} disponible${count > 1 ? 's' : ''}.` : 'Aucune comparaison ne correspond à votre recherche.';
        };
        search.addEventListener('input', filterCatalogue);filterCatalogue();
        utilities.hidden = false;
        drawer.id = 'reader-transformation-drawer';
        buttons.hidden = false;
        document.body.classList.add('reader-enhanced');
        drawer.querySelector('[data-drawer-close]').addEventListener('click', closeDrawer);
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && !drawer.hidden && !event.defaultPrevented
                && !event.altKey && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
                event.preventDefault();closeDrawer();
            }
        });
    }
    const media = new Map();
    for (const box of document.querySelectorAll('[data-reader-media]')) {
        const count = Number(box.dataset.imageCount);
        const img = box.querySelector('[data-facsimile-image]');
        const previous = box.querySelector('[data-image-prev]');
        const next = box.querySelector('[data-image-next]');
        const status = box.querySelector('[data-image-status]');
        const viewport = box.querySelector('[data-image-viewport]');
        const zoom = box.querySelector('[data-image-zoom]');
        const zoomHelp = box.querySelector('[data-image-zoom-help]');
        const role = box.dataset.readerMedia;
        const panel = box.querySelector('[data-image-panel]');
        const visibility = box.querySelector('[data-image-toggle]');
        const text = panes.find(pane => pane.dataset.readerText === role);
        let current = 1;
        let drag = null;
        let imagePosition = {left:0, top:0};
        const stopDrag = () => {drag = null;viewport.classList.remove('reader-image-dragging');};
        const updateLayout = change => {
            stopDrag();
            const textTop = text.scrollTop;
            if (!panel.hidden) imagePosition = {left:viewport.scrollLeft, top:viewport.scrollTop};
            change();
            text.scrollTop = textTop;
            if (!panel.hidden) {
                viewport.scrollLeft = imagePosition.left;
                viewport.scrollTop = imagePosition.top;
            }
        };
        let hintTimer = null;
        let hintFrame = null;
        let hintedMarker = null;
        const hint = document.createElement('div');
        hint.className = 'reader-facsimile-hint';hint.hidden = true;
        hint.setAttribute('role', 'status');hint.setAttribute('data-reader-ui', '');
        const finger = document.createElement('span');
        finger.className = 'reader-hint-finger';finger.textContent = '☟';finger.setAttribute('aria-hidden', 'true');
        const hintLabel = document.createElement('span');
        hintLabel.className = 'visually-hidden';
        hintLabel.textContent = 'Cliquez sur un numéro de page pour afficher le fac-similé.';
        hint.append(hintLabel, finger);document.body.append(hint);
        const clearHint = () => {
            clearTimeout(hintTimer);cancelAnimationFrame(hintFrame);
            hintedMarker?.classList.remove('reader-hinted-page');hintedMarker = null;
            hint.hidden = true;
        };
        const showHint = () => {
            clearHint();
            // Wait for the closed panel's new text geometry. Never scroll the
            // reader merely to display a hint or point at an unusable marker.
            hintFrame = requestAnimationFrame(() => {
                if (!panel.hidden) return;
                const bounds = text.getBoundingClientRect();
                const top = Math.max(0, bounds.top), bottom = Math.min(innerHeight, bounds.bottom);
                const left = Math.max(0, bounds.left), right = Math.min(innerWidth, bounds.right);
                hintedMarker = [...text.querySelectorAll('.page-marker[role=button]')].find(marker => {
                    const rect = marker.getBoundingClientRect();
                    return rect.height > 0 && rect.top >= top && rect.bottom <= bottom && rect.left >= left && rect.right <= right;
                });
                if (!hintedMarker) return;
                hintedMarker.classList.add('reader-hinted-page');
                hint.hidden = false;
                const rect = hintedMarker.getBoundingClientRect();
                hint.style.left = Math.max(8, Math.min(rect.left, innerWidth - hint.offsetWidth - 8))+'px';
                hint.style.top = Math.max(8, rect.top - hint.offsetHeight - 8)+'px';
                hintTimer = setTimeout(clearHint, 5000);
            });
        };
        // Geometry changes dismiss the cue instead of leaving a detached pointer.
        document.addEventListener('scroll', clearHint, true);
        window.addEventListener('resize', clearHint);
        document.addEventListener('keydown', event => {if (event.key === 'Escape') clearHint();});
        const setVisible = visible => {
            clearHint();
            updateLayout(() => {
                // Keep keyboard focus outside the subtree being hidden.
                if (!visible && (panel.contains(document.activeElement) || document.activeElement === visibility)) text.focus({preventScroll:true});
                panel.hidden = !visible;
                visibility.setAttribute('aria-expanded', String(visible));
                const label = visible ? 'Masquer le fac-similé' : 'Afficher le fac-similé';
                visibility.querySelector('[data-control-label]').textContent = label+' ';
                visibility.title = label;
                visibility.hidden = !visible;
                visibility.dataset.imageHidden = String(!visible);
            });
        };
        visibility.addEventListener('click', () => {
            const opening = panel.hidden;
            setVisible(opening);
            if (!opening) showHint();
        });
        box.querySelector('[data-image-layout-controls]').hidden = false;
        const setZoom = enlarged => {
            stopDrag();
            viewport.dataset.imageZoomed = String(enlarged);
            zoom.setAttribute('aria-pressed', String(enlarged));
            zoomHelp.hidden = !enlarged;
            if (enlarged) viewport.setAttribute('aria-describedby', zoomHelp.id);
            else viewport.removeAttribute('aria-describedby');
            viewport.scrollLeft = enlarged ? (viewport.scrollWidth - viewport.clientWidth) / 2 : 0;
            viewport.scrollTop = enlarged ? (viewport.scrollHeight - viewport.clientHeight) / 2 : 0;
        };
        const toggleZoom = () => {if (!zoom.disabled) setZoom(zoom.getAttribute('aria-pressed') !== 'true');};
        zoom.addEventListener('click', toggleZoom);
        viewport.addEventListener('dblclick', toggleZoom);
        viewport.addEventListener('keydown', event => {
            if (event.target !== viewport || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey || zoom.getAttribute('aria-pressed') !== 'true') return;
            const step = {ArrowLeft:[-40, 0], ArrowRight:[40, 0], ArrowUp:[0, -40], ArrowDown:[0, 40]}[event.key];
            if (!step) return;
            event.preventDefault();viewport.scrollLeft += step[0];viewport.scrollTop += step[1];
        });
        img.addEventListener('dragstart', event => event.preventDefault());
        viewport.addEventListener('pointerdown', event => {
            // Touch keeps native scrolling/pinch zoom; only mouse dragging is added.
            if (event.pointerType !== 'mouse' || event.button !== 0 || zoom.getAttribute('aria-pressed') !== 'true') return;
            if (event.target !== img && event.target !== img.parentElement) return;
            viewport.focus({preventScroll:true});
            drag = {id:event.pointerId, x:event.clientX, y:event.clientY, left:viewport.scrollLeft, top:viewport.scrollTop};
            viewport.setPointerCapture(event.pointerId);viewport.classList.add('reader-image-dragging');
            event.preventDefault();
        });
        viewport.addEventListener('pointermove', event => {
            if (!drag || event.pointerId !== drag.id) return;
            viewport.scrollLeft = drag.left + drag.x - event.clientX;
            viewport.scrollTop = drag.top + drag.y - event.clientY;
        });
        for (const event of ['pointerup', 'pointercancel', 'lostpointercapture']) viewport.addEventListener(event, stopDrag);
        const unavailable = () => {setZoom(false);zoom.disabled = true;img.hidden = true;status.textContent = 'Image indisponible. Le texte reste accessible.';};
        img.addEventListener('error', unavailable);
        img.addEventListener('load', () => {img.hidden = false;zoom.disabled = false;status.textContent = '';});
        const show = value => {
            const index = Number(value);
            if (!Number.isInteger(index) || index < 1 || index > count) return;
            current = index;
            previous.disabled = index === 1;
            next.disabled = index === count;
            const url = box.dataset.imageBase + index;
            img.alt = `Fac-similé ${role === 'source' ? 'source' : 'cible'}, image ${index} sur ${count}`;
            if (img.getAttribute('src') !== url) {setZoom(false);zoom.disabled = true;status.textContent = 'Chargement…';img.hidden = true;img.src = url;}
        };
        previous.addEventListener('click', () => show(current - 1));
        next.addEventListener('click', () => show(current + 1));
        show(1);
        setZoom(false);
        if (img.complete) {if (img.naturalWidth) zoom.disabled = false;else unavailable();}
        media.set(role, {count, show, reveal:() => {
            const wasHidden = panel.hidden;
            setVisible(true);
            return wasHidden;
        }});
    }
    const imageIndex = (marker, role) => {
        const value = marker?.dataset.imageName || '';
        const index = /^[0-9]{1,6}$/.test(value) ? Number(value) : 0;
        return index > 0 && index <= (media.get(role)?.count || 0) ? index : null;
    };
    const openMarker = (marker, role) => {
        const index = imageIndex(marker, role);
        if (index !== null) {
            const reopened = media.get(role).reveal();
            media.get(role).show(index);
            if (reopened) marker.scrollIntoView({block:'nearest', inline:'nearest', behavior:'instant'});
        }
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
        // Without a valid page marker there is no way to reopen this pane.
        // Keep its facsimile visible rather than offering a one-way close.
        const close = document.querySelector(`[data-reader-media="${role}"] [data-image-toggle]`);
        if (close && !pane.querySelector('.page-marker[role=button]')) close.hidden = true;
        for (const element of pane.querySelectorAll('[id]')) {
            if (!markers.has(element.id)) markers.set(element.id, []);
            markers.get(element.id).push(element);
        }
    }
    const paneFor = element => panes.find(pane => pane.contains(element));
    // HTML5 formatting repair can split one validated anchor into identical-ID
    // fragments (published Flaubert does this). Accept that logical marker only
    // within one pane and with identical original tags/attributes. Cross-pane or
    // conflicting IDs remain ambiguous. Keep every fragment's text unchanged.
    const markerHeads = new Map();
    const signature = element => JSON.stringify([element.tagName,
        [...element.attributes].map(attribute => [attribute.name, attribute.value]).sort(([a], [b]) => a.localeCompare(b))]);
    for (const [id, elements] of markers) {
        const first = elements[0];
        if (elements.length === 1 || elements.every(element => paneFor(element) === paneFor(first) && signature(element) === signature(first))) {
            markerHeads.set(id, first);
        }
    }
    const uniqueMarker = id => markerHeads.get(id) || null;
    const highlight = (element, className) => {
        const fragments = markerHeads.has(element.id) ? markers.get(element.id) : [element];
        for (const fragment of fragments) fragment.classList.add(className);
    };
    const referencesFor = link => {
        // Legacy generations use either href or a separate corresp marker.
        const correspondence = link.getAttribute('corresp');
        const explicit = (link.getAttribute('href') || '').split(',').map(value => value.slice(1));
        let references = explicit.length > 1 ? explicit : correspondence ? [correspondence] : explicit;
        // Older replacement/displacement inventories name only one pane in
        // href. Their strict paired-marker convention supplies the other.
        // Prefer explicit paired hrefs; never guess a neighbouring passage.
        const paired = /^l[ab]([rd]_[0-9]+)$/.exec(link.id);
        if (link.closest('[data-reader-inventory]') && link.classList.contains('sync-twice')
            && paired && references.length === 1 && ['a'+paired[1], 'b'+paired[1]].includes(references[0])) {
            references = ['a'+paired[1], 'b'+paired[1]];
        }
        return [...new Set(references)];
    };
    const noDestination = element => {
        const references = referencesFor(element);
        return references.every(id => !id || id === element.id);
    };
    // An inventory can provide a missing/self-link's explicit pair. Require a
    // unique one-to-one pair across the two panes; conflicting proposals stay inert.
    const proposals = new Map();
    for (const list of inventories.filter(list => ['r', 'd'].includes(list.dataset.readerInventory))) {
        for (const link of list.querySelectorAll('a[href], span[href]')) {
            const references = referencesFor(link);
            if (references.length !== 2) continue;
            const [a, b] = references.map(uniqueMarker);
            if (!a || !b || paneFor(a) === paneFor(b)) continue;
            for (const [from, to] of [[a, b], [b, a]]) {
                if (!proposals.has(from)) proposals.set(from, new Set());
                proposals.get(from).add(to);
            }
        }
    }
    const inferredPartner = element => {
        const choices = proposals.get(element);
        if (!choices || choices.size !== 1) return null;
        const partner = [...choices][0];
        if (proposals.get(partner)?.size !== 1) return null;
        const reverse = referencesFor(partner).filter(id => id !== partner.id);
        return noDestination(partner) || (reverse.length === 1 && reverse[0] === element.id) ? partner : null;
    };
    const targetsFor = link => {
        const references = referencesFor(link);
        if (paneFor(link) && noDestination(link)) {
            const partner = inferredPartner(link);
            return {targets:partner ? [partner] : [], missing:partner ? 0 : 1};
        }
        return {targets:[...new Set(references.map(uniqueMarker).filter(Boolean))],
            missing:references.filter(id => !uniqueMarker(id)).length};
    };
    const oneSided = element => noDestination(element) && uniqueMarker(element.id) === element
        && ((paneFor(element)?.dataset.readerText === 'source' && element.classList.contains('span_s'))
            || (paneFor(element)?.dataset.readerText === 'target' && element.classList.contains('span_i')));
    // Use an actual neighbouring common passage with a unique explicit partner.
    // No ordinal common-text pairing, fabricated marker, or end-of-text fallback.
    const contexts = new Map();
    for (const pane of panes) {
        const ordered = [...pane.querySelectorAll('[id]')];
        const common = element => {
            if (!element.classList.contains('span_c') || uniqueMarker(element.id) !== element) return null;
            const {targets, missing} = targetsFor(element);
            if (missing || targets.length !== 1 || paneFor(targets[0]) === pane || !targets[0].classList.contains('span_c')) return null;
            const reverse = targetsFor(targets[0]);
            return !reverse.missing && reverse.targets.length === 1 && reverse.targets[0] === element ? targets[0] : null;
        };
        const before = new Map();let previous = null;
        for (const element of ordered) {
            if (oneSided(element) && previous && !previous.element.contains(element)) before.set(element, previous.partner);
            const partner = common(element);
            if (partner) previous = {element, partner};
        }
        let next = null;
        for (const element of [...ordered].reverse()) {
            if (oneSided(element)) contexts.set(element, before.get(element) || (next && !element.contains(next.element) ? next.partner : null));
            const partner = common(element);
            if (partner) next = {element, partner};
        }
    }
    const reveal = element => element.scrollIntoView({block:'center', inline:'nearest', behavior:'instant'});
    const focusMarker = element => {
        if (!element.matches('a[href], [tabindex]')) element.setAttribute('tabindex', '-1');
        element.focus({preventScroll:true});
    };

    const follow = link => {
        const result = oneSided(link) ? {targets:[link], missing:0} : targetsFor(link);
        const {targets, missing} = result;
        for (const pane of panes) {
            for (const marker of pane.querySelectorAll('.reader-marker-active, .reader-context-marker')) {
                marker.classList.remove('reader-marker-active', 'reader-context-marker');
            }
        }
        if (!targets.length) {
            if (variationStatus) variationStatus.textContent = 'Correspondance indisponible dans cet aperçu.';
            return;
        }
        if (!missing && targets.length === 1 && oneSided(targets[0])) {
            const selected = targets[0], context = contexts.get(selected);
            highlight(selected, 'reader-marker-active');reveal(selected);
            if (context) {highlight(context, 'reader-context-marker');reveal(context);}
            const kind = selected.classList.contains('span_s') ? 'supprimé' : 'ajouté';
            if (variationStatus) variationStatus.textContent = context
                ? `Passage ${kind} ; l’autre texte est positionné sur le contexte voisin.`
                : `Passage ${kind}, sans correspondant dans l’autre texte. Aucun contexte voisin disponible.`;
            focusMarker(selected);return;
        }
        if (paneFor(link)) highlight(link, 'reader-marker-active');
        for (const target of targets) {highlight(target, 'reader-marker-active');reveal(target);}
        if (variationStatus) variationStatus.textContent = missing
            ? 'Correspondance partielle : un repère manque dans les textes.' : 'Passage correspondant affiché.';
        focusMarker(targets[targets.length - 1]);
    };
    for (const pane of [...panes, ...inventories]) {
        const links = pane.matches('[data-reader-text]')
            ? pane.querySelectorAll('a[href], span[href], a[corresp], span[corresp], .span_c[id], .span_r[id], .span_d[id], .span_s[id], .span_i[id]')
            : pane.querySelectorAll('a[href], span[href]');
        for (const link of links) {
            const {targets, missing} = targetsFor(link);
            link.dataset.readerLink = '';
            if (pane.hasAttribute('data-reader-inventory') && !link.textContent.trim()) {
                link.classList.add('reader-empty-marker');link.setAttribute('aria-label', 'Repère sans texte');
            }
            if (oneSided(link)) {
                link.setAttribute('role', 'button');link.setAttribute('tabindex', '0');
                link.title = link.classList.contains('span_s') ? 'Situer ce passage supprimé' : 'Situer ce passage ajouté';
            } else if (!targets.length) {
                link.setAttribute('aria-disabled', 'true');link.setAttribute('tabindex', '-1');
                link.title = 'Correspondance indisponible dans cet aperçu';
            } else {
                if (missing) link.title = 'Correspondance partielle : un repère manque dans les textes';
                if (!link.matches('a[href]')) {link.setAttribute('role', 'link');link.setAttribute('tabindex', '0');}
            }
        }
        const role = pane.dataset.readerText;
        pane.addEventListener('click', event => {
            const pageMarker = event.target.closest('.page-marker');
            if (pageMarker && pane.contains(pageMarker) && imageIndex(pageMarker, role) !== null && event.button === 0) {
                event.preventDefault();openMarker(pageMarker, role);return;
            }
            const link = event.target.closest('[data-reader-link]');
            if (!link || !pane.contains(link) || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();follow(link);
        });
        pane.addEventListener('keydown', event => {
            const pageMarker = event.target.closest('.page-marker[role=button]');
            if (['Enter', ' '].includes(event.key) && pageMarker && pane.contains(pageMarker)) {
                event.preventDefault();openMarker(pageMarker, role);return;
            }
            const link = event.target.closest('[data-reader-link]');
            if (!link || !pane.contains(link) || !['Enter', ' '].includes(event.key)) return;
            if (link.matches('[role=button]') || (event.key === 'Enter' && link.matches('[role=link]'))) {
                event.preventDefault();follow(link);
            }
        });
    }
    for (const count of document.querySelectorAll('[data-inventory-count]')) {
        const inventory = inventories.find(list => list.dataset.readerInventory === count.dataset.inventoryCount);
        count.textContent = ` (${inventory?.querySelectorAll('li').length || 0})`;
    }
    const tagged = [...panes, ...inventories].flatMap(root => [...root.querySelectorAll('[data-tags]')])
        .map(element => ({element, tags:element.dataset.tags.split(',').map(tag => tag.trim()).filter(Boolean)}))
        .filter(item => item.tags.length);
    const filters = [...document.querySelectorAll('[data-variation-filter]')];
    const applyFilters = () => {
        const active = new Set(filters.filter(input => input.checked).map(input => input.dataset.variationFilter));
        // A mixed spelling/punctuation variant remains highlighted while either
        // category is enabled. Preserve every corpus byte and navigation target.
        for (const {element, tags} of tagged) element.classList.toggle('reader-variation-muted', tags.every(tag => !active.has(tag)));
    };
    for (const input of filters) {
        if (!tagged.some(item => item.tags.includes(input.dataset.variationFilter))) continue;
        input.closest('label').hidden = false;
        input.closest('[data-variation-filters]').hidden = false;
        input.addEventListener('change', applyFilters);
    }
    applyFilters();
    const settings = {
        size:{attribute:'readerSize', values:['small', 'medium', 'big']},
        leading:{attribute:'readerLeading', values:['small', 'medium', 'big']},
        font:{attribute:'readerFont', values:['serif', 'sans']},
        contrast:{attribute:'readerContrast', values:['light', 'dark']},
    };
    for (const input of document.querySelectorAll('[data-reader-setting]')) {
        const key = input.dataset.readerSetting;
        if (!Object.hasOwn(settings, key) || !settings[key].values.includes(input.value)) continue;
        const apply = () => {if (input.checked) document.body.dataset[settings[key].attribute] = input.value;};
        input.disabled = false;input.addEventListener('change', apply);apply();
    }
    const reset = document.querySelector('[data-reader-reset]');
    if (reset) {
        reset.disabled = false;
        reset.addEventListener('click', () => {
            for (const input of document.querySelectorAll('[data-reader-setting]')) {
                input.checked = input.defaultChecked;
                if (input.checked) input.dispatchEvent(new Event('change'));
            }
            for (const input of filters) input.checked = input.defaultChecked;
            applyFilters();
            document.querySelector('[data-reader-reset-status]').textContent = 'Affichage réinitialisé : taille et interligne standard, Citadel, contraste clair, variantes mises en évidence.';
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
                    // Reopening an image changes the text viewport's geometry.
                    // Position the chapter only after that layout has settled.
                    openMarker(page.closest('.page-marker'), role);
                    page.scrollIntoView({block:'center',inline:'nearest',behavior:'instant'});
                    page.setAttribute('tabindex','-1');page.focus({preventScroll:true});
                }
                const missing = destinations.filter(d => !d.page).map(d => d.role === 'source' ? 'source' : 'cible');
                document.querySelector('.reader-chapter-status').textContent = missing.length
                    ? `Page ${missing.join(' et ')} introuvable dans cet aperçu.` : 'Pages du chapitre affichées.';
            });
        }
    }
})();
