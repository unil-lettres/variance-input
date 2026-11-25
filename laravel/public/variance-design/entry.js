// Match the designers' default, hover, focus and selected-category icon states.
document.querySelectorAll('.entry-menu').forEach(menu => {
    const image = menu.querySelector('.entry-pictogram');
    const show = name => { image.src = `/variance-design/${name}.svg`; };
    const restore = () => show(menu.dataset.defaultIcon);
    menu.querySelectorAll('[data-icon]').forEach(link => {
        link.addEventListener('mouseenter', () => show(link.dataset.icon));
        link.addEventListener('mouseleave', restore);
        link.addEventListener('focus', () => show(link.dataset.icon));
        link.addEventListener('blur', restore);
    });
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
