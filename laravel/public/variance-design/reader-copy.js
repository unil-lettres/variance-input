(() => {
    'use strict';
    const panes = [...document.querySelectorAll('[data-reader-text]')];
    const emphasis = new Set(['EM', 'I', 'STRONG', 'B', 'SUP', 'SUB', 'U', 'S']);
    const blocks = new Set(['P', 'DIV', 'SECTION', 'BLOCKQUOTE', 'H1', 'H2', 'H3', 'H4']);
    // Build a separate clipboard tree from the selected source nodes. Starting at
    // the pane preserves formatting inherited from a partially selected ancestor.
    // No source attributes, links, page controls or reader surface styling are exported.
    const excerpt = (node, range, output) => {
        if (!range.intersectsNode(node)) return '';
        if (node.nodeType === Node.TEXT_NODE) {
            const start = node === range.startContainer ? range.startOffset : 0;
            const end = node === range.endContainer ? range.endOffset : node.length;
            const value = node.data.slice(start, end);
            output.append(document.createTextNode(value));
            return value;
        }
        if (node.nodeType !== Node.ELEMENT_NODE || node.matches('.page-marker, .page-number, img, button, script, style, [data-reader-ui]')) return '';
        if (node.tagName === 'BR') {output.append(document.createElement('br'));return '\n';}
        const tag = emphasis.has(node.tagName) ? node.tagName.toLowerCase() : blocks.has(node.tagName) ? (['DIV', 'SECTION'].includes(node.tagName) ? 'div' : 'p') : 'span';
        const copy = document.createElement(tag);
        if (node.matches('.span_s, .span_i, .span_d, .span_r')
            && (!node.classList.contains('reader-variation-muted') || node.classList.contains('reader-marker-active'))) {
            const style = getComputedStyle(node);
            copy.style.backgroundColor = style.getPropertyValue('--reader-variant').trim();
            copy.style.color = style.getPropertyValue('--reader-variant-text').trim();
        }
        let plain = '';
        for (const child of node.childNodes) plain += excerpt(child, range, copy);
        if (copy.childNodes.length) output.append(copy);
        return plain + (blocks.has(node.tagName) && plain && !plain.endsWith('\n') ? '\n' : '');
    };
    document.addEventListener('copy', event => {
        if (event.defaultPrevented || !event.clipboardData) return;
        if (document.activeElement?.matches('input, textarea, [contenteditable=true]')) return;
        const selection = window.getSelection();
        if (!selection || selection.isCollapsed || !selection.rangeCount) return;
        const ranges = Array.from({length:selection.rangeCount}, (_, index) => selection.getRangeAt(index));
        // Leave mixed UI/text selections and editing fields to the browser.
        const owners = ranges.map(range => panes.find(pane => pane.contains(range.startContainer) && pane.contains(range.endContainer)));
        if (owners.some(pane => !pane)) return;
        const html = document.createElement('div');
        html.style.color = '#000000';
        const plain = ranges.map((range, index) => {
            const part = document.createElement('div');
            let value = '';
            for (const child of owners[index].childNodes) value += excerpt(child, range, part);
            html.append(part);
            return value.replace(/\n$/, '');
        }).join('\n');
        event.clipboardData.setData('text/plain', plain);
        event.clipboardData.setData('text/html', html.outerHTML);
        event.preventDefault();
    });
})();
