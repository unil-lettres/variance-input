const fs=require('fs'),path=require('path'),assert=require('assert/strict'),{execFileSync}=require('child_process'),pw=require(process.env.PLAYWRIGHT_MODULE);
const engine=process.env.ENGINE||'firefox',root=process.env.READER_TOOLS_CHECK_OUTPUT||require('os').tmpdir()+'/variance-reader-tools-check',profile=path.join(root,engine+'-profile'),receipt={checks:[],errors:[]};
fs.mkdirSync(root,{recursive:true});
const check=(s,v)=>{assert.ok(v,s);receipt.checks.push(s)};
(async()=>{let ctx;try{ctx=await pw[engine].launchPersistentContext(profile,{headless:true,executablePath:process.env.BROWSER_BIN,viewport:{width:1440,height:1000}});await ctx.route('**/*',r=>new URL(r.request().url()).origin==='http://127.0.0.1:18182'?r.continue():r.abort());const p=ctx.pages()[0];p.on('pageerror',e=>receipt.errors.push(e.message));await p.goto('http://127.0.0.1:18182/reader-preview/lane_fixture/reader_fixture/comparaison/v1-v2-preview',{waitUntil:'networkidle'});await p.locator('[data-context-toggle]').click();
const settings=p.locator('.reader-display'),chapters=p.locator('.reader-chapters'),summary=settings.locator('summary');const baseline=await p.locator('[data-reader-text]').allTextContents();
await summary.focus();await p.keyboard.press('Enter');check('Enter opens settings',await settings.getAttribute('open')!==null);
await p.locator('[data-reader-setting=size][value=big]').check();await p.locator('[data-reader-setting=leading][value=big]').check();await p.locator('[data-reader-setting=font][value=sans]').check();await p.locator('[data-reader-setting=contrast][value=dark]').check();
check('Four settings applied',await p.evaluate(()=>['big','big','sans','dark'].join() === [document.body.dataset.readerSize,document.body.dataset.readerLeading,document.body.dataset.readerFont,document.body.dataset.readerContrast].join()));
await p.locator('[data-reader-reset]').focus();await p.keyboard.press('Space');check('Reset restores all display defaults',await p.evaluate(()=>['medium','medium','serif','light'].join() === [document.body.dataset.readerSize,document.body.dataset.readerLeading,document.body.dataset.readerFont,document.body.dataset.readerContrast].join()));
check('Reset announces result',(await p.locator('[data-reader-reset-status]').textContent()).includes('réinitialisé'));
check('Exactly four selected radio controls',await p.locator('[data-reader-setting]:checked').count()===4);
await p.keyboard.press('Escape');check('Escape closes tool',await settings.getAttribute('open')===null);check('Escape restores summary focus',await summary.evaluate(e=>document.activeElement===e));
await summary.click();await chapters.locator('summary').click();await p.waitForTimeout(100);check('Opening chapters closes settings',await settings.getAttribute('open')===null&&await chapters.getAttribute('open')!==null);
await chapters.locator('[data-chapter-link]').first().focus();await p.keyboard.press('Escape');check('Chapter Escape restores trigger',await chapters.getAttribute('open')===null&&await chapters.locator('summary').evaluate(e=>e===document.activeElement));
for(const size of [{width:1440,height:1000},{width:1024,height:600},{width:390,height:844}]){
await p.setViewportSize(size);await settings.evaluate(d=>d.open=true);await p.locator('[data-reader-reset]').scrollIntoViewIfNeeded();
check('Reset reachable '+size.width,await p.locator('[data-reader-reset]').isVisible());check('Tool content has no horizontal clipping '+size.width,await settings.locator('.reader-tool-content').evaluate(e=>e.scrollWidth<=e.clientWidth+1));
check('Contents stay inside tool band '+size.width,await settings.locator('.reader-tool-content').evaluate(e=>{const a=e.getBoundingClientRect(),b=e.closest('.reader-sidebar-tools').getBoundingClientRect();return a.left>=b.left&&a.right<=b.right;}));
check('Page fits width '+size.width,await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
check('Choices have usable target height '+size.width,await settings.locator('label').evaluateAll(es=>es.filter(e=>!e.hidden).every(e=>e.getBoundingClientRect().height>=44)));
}
await p.setViewportSize({width:1440,height:1000});await settings.locator('.reader-tool-content').evaluate(e=>e.scrollTop=0);if(engine==='firefox')await p.screenshot({path:path.join(root,'settings.png')});
check('Original text unchanged',JSON.stringify(baseline)===JSON.stringify(await p.locator('[data-reader-text]').allTextContents()));check('No JS errors',receipt.errors.length===0);receipt.passed=true;
}finally{if(ctx)await ctx.close();receipt.browserClosed=!execFileSync('ps',['-axo','command='],{encoding:'utf8'}).split('\n').some(l=>l.includes(profile));fs.writeFileSync(path.join(root,engine+'.json'),JSON.stringify(receipt,null,2));console.log(JSON.stringify({engine,checks:receipt.checks.length,passed:receipt.passed,browserClosed:receipt.browserClosed}));}})().catch(e=>{console.error(e);process.exitCode=1});
