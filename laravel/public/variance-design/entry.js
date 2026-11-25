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
