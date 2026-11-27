// Match the designers' default, hover, focus and selected-category icon states.
document.querySelectorAll('.entry-menu').forEach(menu => {
    const image = menu.querySelector('.entry-pictogram');
    let hoveredLink = null;
    const render = () => {
        const focusedLink = menu.contains(document.activeElement)
            ? document.activeElement.closest('[data-icon]') : null;
        const name = (hoveredLink || focusedLink)?.dataset.icon || menu.dataset.defaultIcon;
        image.src = `/variance-design/${name}.svg`;
    };
    menu.querySelectorAll('[data-icon]').forEach(link => {
        link.addEventListener('mouseenter', () => { hoveredLink = link; render(); });
        link.addEventListener('mouseleave', () => { hoveredLink = null; render(); });
        link.addEventListener('focus', render);
        link.addEventListener('blur', () => {
            // Wait for focus to reach its next target before choosing the icon.
            queueMicrotask(render);
        });
    });
    window.addEventListener('pageshow', () => { hoveredLink = null; render(); });
});
// Keep one author/work selected per level, including browsers without details[name].
document.querySelectorAll('.catalogue-tree details').forEach(item => {
    item.addEventListener('toggle', () => {
        if (!item.open) return;
        document.querySelectorAll('details[name]').forEach(other => {
            if (other !== item && other.getAttribute('name') === item.getAttribute('name')) other.open = false;
        });
    });
});

// Move the existing public work information rather than duplicating its markup.
// Without JavaScript, and on narrow screens, it remains next to its comparisons.
const workPreview = document.querySelector('.catalogue-work-preview');
if (workPreview) {
    const wideCatalogue = window.matchMedia('(min-width: 900px)');
    const artwork = document.querySelector('.entry-menu .entry-pictogram');
    const previewContent = workPreview.querySelector('[data-work-preview-content]');
    const previewTitle = workPreview.querySelector('h2');
    const information = new Map();
    let selectedWork = null;
    document.querySelectorAll('.catalogue-work').forEach(work => {
        const details = work.querySelector('.work-information');
        if (details) {
            const position = document.createComment('work information position');
            details.before(position);
            information.set(work, { details, position });
        }
        const show = () => {
            if (!wideCatalogue.matches || work === selectedWork) return;
            clearPreview();
            const item = information.get(work);
            if (!item) return;
            selectedWork = work;
            previewTitle.textContent = work.querySelector('summary').textContent;
            previewContent.append(item.details);
            previewContent.scrollTop = 0;
            artwork.hidden = true;
            workPreview.hidden = false;
        };
        work.addEventListener('mouseenter', show);
        work.addEventListener('focusin', show);
        work.querySelector('summary').addEventListener('click', show);
    });
    function clearPreview() {
        if (selectedWork) {
            const item = information.get(selectedWork);
            item.position.after(item.details);
        }
        selectedWork = null;
        workPreview.hidden = true;
        artwork.hidden = false;
    }
    workPreview.querySelector('[data-work-preview-close]').addEventListener('click', () => {
        clearPreview();
        document.querySelector('.entry-menu a[href="/catalogue"]').focus({ preventScroll: true });
    });
    document.querySelectorAll('.catalogue-author').forEach(author => {
        author.addEventListener('toggle', () => {
            if (!author.open && selectedWork && author.contains(selectedWork)) clearPreview();
        });
    });
    wideCatalogue.addEventListener('change', clearPreview);
    document.body.classList.add('catalogue-preview-ready');
}
