const fs=require('fs'),path=require('path'),assert=require('assert/strict');
const {execFileSync}=require('child_process');
const pw=require(process.env.PLAYWRIGHT_MODULE),engine=process.env.ENGINE||'firefox';
assert.ok(process.env.READER_CHECK_OUTPUT, 'Set READER_CHECK_OUTPUT to a private evidence directory');
const root=path.resolve(process.env.READER_CHECK_OUTPUT);fs.mkdirSync(root,{recursive:true});
const profile=path.join(root,engine+'-profile'),out={checks:[],errors:[],csp:[],external:[]};
const check=(name,ok)=>{assert.ok(ok,name);out.checks.push(name);};
const owned=()=>execFileSync('ps',['-axo','pid=,ppid=,command='],{encoding:'utf8'}).split('\n').filter(l=>l.includes(profile));
(async()=>{let context;try{
check('No pre-existing task browser',owned().length===0);
context=await pw[engine].launchPersistentContext(profile,{headless:true,executablePath:process.env.BROWSER_BIN,viewport:{width:1440,height:1000}});
out.browser=context.browser().version();
await context.route('**/*',r=>{if(new URL(r.request().url()).origin!=='http://127.0.0.1:18182'){out.external.push(r.request().url());return r.abort();}return r.continue();});
await context.addInitScript(()=>document.addEventListener('securitypolicyviolation',e=>console.warn('CSP:'+e.violatedDirective)));
const page=context.pages()[0];page.on('pageerror',e=>out.errors.push(e.message));page.on('console',m=>{if(m.text().startsWith('CSP:'))out.csp.push(m.text());});
const url='http://127.0.0.1:18182/reader-preview/lane_fixture/reader_fixture/comparaison/v1-v2-preview';
await page.goto(url,{waitUntil:'networkidle'});await page.locator('[data-context-toggle]').click();
check('Reader responds with both texts',await page.locator('[data-reader-text]').count()===2);
const source=page.locator('[data-reader-text=source]'),toggle=page.locator('[data-reader-media=source] [data-image-toggle]');
const baseline=await source.innerHTML();
// Event-level clipboard contracts exercise the actual loaded handler, including
// partial ancestor selections, rich/plain payloads and native-copy compatibility.
await source.evaluate(p=>{const fixture=document.createElement('div');fixture.id='copy-fixture';fixture.innerHTML='<p id="copy-p">Avant <em id="copy-em">italique <span id="copy-r" class="span_r">remplacement</span></em> après<span class="page-marker"><span class="page-number">99</span><img src="/variance-design/Navigation-02.svg" alt="page"></span>.</p><p id="copy-second"><strong>Deuxième</strong><br>ligne &amp; fin <span class="span_i reader-variation-muted">atténuée</span><span class="span_d reader-marker-active">active</span><sup>2</sup></p>';p.append(fixture);});
const original=await source.innerHTML();
async function copy(spec){return page.evaluate(spec=>{
const s=window.getSelection();s.removeAllRanges();const r=document.createRange();
const start=document.querySelector(spec.start),end=spec.end?document.querySelector(spec.end):start;
if(spec.partial){r.setStart(start.firstChild,spec.a);r.setEnd(end.firstChild,spec.b);}else if(spec.end){r.setStartBefore(start);r.setEndAfter(end);}else r.selectNodeContents(start);
s.addRange(r);const data=new DataTransfer();const e=new ClipboardEvent('copy',{bubbles:true,cancelable:true,clipboardData:data});let payload={html:'',plain:''};document.addEventListener('copy',ev=>{payload={html:ev.clipboardData.getData('text/html'),plain:ev.clipboardData.getData('text/plain')};},{once:true});document.dispatchEvent(e);
const h=payload.html,doc=new DOMParser().parseFromString(h,'text/html');return {prevented:e.defaultPrevented,html:h,plain:payload.plain,text:doc.body.textContent,em:doc.querySelector('em')?.textContent,marks:[...doc.querySelectorAll('[style]')].map(n=>({text:n.textContent,style:n.getAttribute('style')}))};},spec);}
let c=await copy({start:'#copy-fixture'});
check('Clipboard event handled within one text',c.prevented);
check('Page icon and page number absent',!c.plain.includes('99')&&!c.html.includes('<img')&&!c.html.includes('page-marker'));
check('Paragraph and line boundaries retained',c.plain.includes('.\nDeuxième\nligne & fin'));
check('Original text/emphasis retained',c.html.includes('<em>')&&c.html.includes('<strong>')&&c.html.includes('<sup>2</sup>'));
check('Highlights preserved without outer grey background',c.marks.some(x=>x.text==='remplacement'&&x.style.includes('background-color'))&&c.html.startsWith('<div style="color: rgb(0, 0, 0);">'));
check('Active transformation keeps legible highlight',c.marks.some(x=>x.text==='active'&&x.style.includes('color: rgb(255, 255, 255)')));
check('Muted transformation has no copied highlight',!c.marks.some(x=>x.text==='atténuée'&&x.style.includes('background')));
check('Clipboard excludes links/IDs/UI attributes',!/<a[ >]|\bid=|\bclass=|\bhref=|\brole=|\bdata-|\baria-/.test(c.html));
c=await copy({start:'#copy-r',partial:true,a:2,b:8});
check('Partial selection contains only selected letters',c.plain==='mplace');
check('Partial selection retains ancestral emphasis and highlight',c.em==='mplace'&&c.marks.some(x=>x.text==='mplace'&&x.style.includes('background')));
const light=c.html;await page.evaluate(()=>document.body.dataset.readerContrast='dark');c=await copy({start:'#copy-r',partial:true,a:2,b:8});
check('Dark theme produces same readable document colours',c.html===light);
await page.evaluate(()=>delete document.body.dataset.readerContrast);
c=await copy({start:'.reader-context h1'});check('Selections outside text retain native copy',!c.prevented);
c=await copy({start:'.reader-context h1',end:'#copy-p'});check('Mixed UI/text selection retains native copy',!c.prevented);
check('Copy never changes corpus DOM',await source.innerHTML()===original);
// Native keyboard action: observe values during the trusted copy event.
await copy({start:'#copy-r',partial:true,a:2,b:8});
await page.evaluate(()=>{window.nativeCopy=null;document.addEventListener('copy',e=>{if(e.isTrusted)window.nativeCopy={plain:e.clipboardData.getData('text/plain'),html:e.clipboardData.getData('text/html'),prevented:e.defaultPrevented};});});
await page.keyboard.press('Meta+c');await page.waitForTimeout(250);
const native=await page.evaluate(()=>window.nativeCopy);check('Native Command-C uses cleaned clipboard',native?.plain==='mplace'&&native.prevented&&native.html.includes('background-color'));
await page.evaluate(()=>{document.querySelector('#copy-fixture').remove();window.getSelection().removeAllRanges();});check('Synthetic copy fixture removed',await source.innerHTML()===baseline);
await source.evaluate(p=>p.scrollTop=0);await toggle.click();
await page.waitForTimeout(200);
let hint=page.locator('.reader-facsimile-hint:not([hidden])');
check('Closing image shows one temporary hint',await hint.count()===1);
check('Closed panel has visible labelled reopen control',await toggle.locator('[data-control-label]').isVisible()&&(await toggle.innerText()).includes('Afficher le fac-similé'));
check('Hint points at first visible usable source marker',await source.locator('.reader-hinted-page').count()===1&&await source.locator('.page-marker[role=button]').first().evaluate(n=>n.classList.contains('reader-hinted-page')));
check('Hint remains outside copied text',await source.locator('.reader-facsimile-hint').count()===0);
check('Hint does not capture pointer or keyboard',await hint.evaluate(n=>getComputedStyle(n).pointerEvents==='none'&&!n.querySelector('button,a,input')));
check('Finger animates with normal motion preference',await hint.locator('.reader-hint-finger').evaluate(n=>getComputedStyle(n).animationName==='reader-hint-point'));
if(engine==='firefox')await page.screenshot({path:path.join(root,'hint-desktop.png')});
await source.locator('.reader-hinted-page').click();check('Clicking suggested page reopens image and dismisses hint',await page.locator('#reader-image-panel-source').isVisible()&&await hint.count()===0);
await toggle.click();await page.waitForTimeout(150);await page.keyboard.press('Escape');check('Escape dismisses hint without reopening image',await hint.count()===0&&await page.locator('#reader-image-panel-source').isHidden());
await toggle.click();// The hint must remain readable without motion.
await page.emulateMedia({reducedMotion:'reduce'});await toggle.click();await page.waitForTimeout(150);
check('Reduced motion keeps finger still',await hint.locator('.reader-hint-finger').evaluate(n=>getComputedStyle(n).animationName==='none'));
await page.waitForTimeout(5100);check('Hint expires after five seconds',await hint.count()===0&&await source.locator('.reader-hinted-page').count()===0);
await toggle.click();await toggle.click();await page.waitForTimeout(150);await source.evaluate(p=>p.dispatchEvent(new Event('scroll')));check('Scrolling dismisses stale pointer',await hint.count()===0);
await toggle.click();await source.evaluate(p=>p.querySelectorAll('.page-marker').forEach(n=>n.setAttribute('role','presentation')));await toggle.click();await page.waitForTimeout(150);check('No hint when visible markers cannot open images',await hint.count()===0);
await page.goto(url,{waitUntil:'networkidle'});await page.locator('[data-context-toggle]').click();await page.setViewportSize({width:390,height:844});await toggle.scrollIntoViewIfNeeded();await toggle.click();await page.waitForTimeout(150);check('Phone layout has no horizontal overflow',await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
check('Phone retains explicit reopen control',await toggle.locator('[data-control-label]').isVisible());
check('No JavaScript errors',out.errors.length===0);check('No CSP violations',out.csp.length===0);check('No external requests',out.external.length===0);out.passed=true;
}finally{if(context)await context.close();check('Owned browser exited',owned().length===0);fs.writeFileSync(path.join(root,engine+'.json'),JSON.stringify(out,null,2));console.log(JSON.stringify({engine,checks:out.checks.length,errors:out.errors,csp:out.csp}));}})().catch(e=>{console.error(e);process.exitCode=1;});
