// Local synthetic reader only. No report submission or editorial data changes.
const fs = require('fs'), path = require('path'), assert = require('assert/strict');
const {execFileSync} = require('child_process');
const pw = require(process.env.PLAYWRIGHT_MODULE);
const engine = process.env.ENGINE || 'firefox';
const root = process.env.READER_KEYBOARD_CHECK_OUTPUT || path.join(require('os').tmpdir(), 'variance-reader-keyboard-check');
const profile = path.join(root, engine + '-profile');
// This local macOS WebKit build skips links on Tab; Option-Tab includes them.
const linkTab = engine === 'webkit' ? 'Alt+Tab' : 'Tab';
const receipt = {checks: [], errors: [], csp: [], linkTraversalKey: linkTab};
const url = 'http://127.0.0.1:18182/reader-preview/lane_fixture/reader_fixture/comparaison/v1-v2-preview';
fs.mkdirSync(root, {recursive: true});
const check = (name, value) => { assert.ok(value, name); receipt.checks.push(name); };
async function configure(context) {
    await context.route('**/*', r => new URL(r.request().url()).origin === new URL(url).origin ? r.continue() : r.abort());
}
async function textShortcuts(page, label) {
    await page.goto(url, {waitUntil: 'networkidle'});
    await page.keyboard.press(linkTab);
    check(label + ': first link traversal offers source skip', await page.locator('.skip-link').first().evaluate(e => document.activeElement === e));
    await page.keyboard.press(linkTab);
    check(label + ': second link traversal offers target skip', await page.locator('.skip-link').nth(1).evaluate(e => document.activeElement === e));
    const baseline = await page.locator('[data-reader-text]').allTextContents();
    for (const viewport of [{width:1440,height:1000}, {width:1024,height:600}, {width:390,height:844}]) {
        await page.setViewportSize(viewport);
        for (const side of ['source', 'target']) {
            for (const group of ['.skip-link', '.reader-pane-links a']) {
                const link = page.locator(group + '[href="#reader-' + side + '-text"]');
                await link.focus();
                await page.keyboard.press('Enter');
                const state = await page.locator('[data-reader-text=' + side + ']').evaluate(e => {
                    const r = e.getBoundingClientRect(), css = getComputedStyle(e);
                    return {focused: document.activeElement === e, visible: r.bottom > 0 && r.top < innerHeight && r.left >= 0 && r.left < innerWidth,
                        outline: css.outlineStyle !== 'none' && parseFloat(css.outlineWidth) >= 2 && parseFloat(css.outlineOffset) < 0};
                });
                check(`${label}: ${group} focuses visible ${side} text at ${viewport.width}`, state.focused && state.visible && state.outline);
                check(`${label}: ${side} region has explicit role label at ${viewport.width} via ${group}`,
                    (await page.locator('[data-reader-text=' + side + ']').getAttribute('aria-labelledby')).includes('reader-' + side + '-role'));
            }
        }
        check(label + ': no horizontal overflow at ' + viewport.width, await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    }
    check(label + ': original texts unchanged', JSON.stringify(baseline) === JSON.stringify(await page.locator('[data-reader-text]').allTextContents()));
}
(async () => {
    let context, plain;
    try {
        context = await pw[engine].launchPersistentContext(profile, {headless:true, executablePath:process.env.BROWSER_BIN, viewport:{width:1440,height:1000}});
        await configure(context);
        const page = context.pages()[0];
        page.on('pageerror', e => receipt.errors.push(e.message));
        await page.addInitScript(() => document.addEventListener('securitypolicyviolation', e => console.warn('CSP:' + e.violatedDirective)));
        page.on('console', m => {if (m.text().startsWith('CSP:')) receipt.csp.push(m.text());});
        await textShortcuts(page, 'Enhanced');
        await page.setViewportSize({width:1440,height:1000});
        const button = page.locator('[data-transformation=s]');
        await button.focus(); await page.keyboard.press('Enter');
        check('Drawer opens with keyboard and focuses heading', await page.locator('#reader-drawer-title').evaluate(e => e === document.activeElement));
        check('Covered menu is inert', await page.locator('[data-sidebar-base]').evaluate(e => e.inert));
        await page.locator('.skip-link[href="#reader-target-text"]').focus(); await page.keyboard.press('Enter');
        check('Text shortcut works while drawer stays open', await page.locator('[data-reader-text=target]').evaluate(e => e === document.activeElement) && await page.locator('[data-transformation-drawer]').isVisible());
        await page.keyboard.press('Escape');
        check('Escape closes drawer and restores selector focus', await page.locator('[data-transformation-drawer]').isHidden() && await button.evaluate(e => e === document.activeElement));
        check('Menu becomes available again', await page.locator('[data-sidebar-base]').evaluate(e => !e.inert));
        plain = await context.browser().newContext({javaScriptEnabled:false, viewport:{width:1440,height:1000}});
        await configure(plain);
        await textShortcuts(await plain.newPage(), 'No JavaScript');
        check('No JavaScript errors', receipt.errors.length === 0);
        check('No CSP violations', receipt.csp.length === 0);
        receipt.passed = true;
    } finally {
        if (plain) await plain.close();
        if (context) await context.close();
        receipt.browserClosed = !execFileSync('ps', ['-axo','command='], {encoding:'utf8'}).split('\n').some(l => l.includes(profile));
        fs.writeFileSync(path.join(root,engine + '.json'), JSON.stringify(receipt,null,2) + '\n');
        console.log(JSON.stringify({engine, checks:receipt.checks.length, passed:receipt.passed, browserClosed:receipt.browserClosed}));
    }
})().catch(error => {console.error(error); process.exitCode = 1;});
