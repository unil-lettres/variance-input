// Full-window layout acceptance against the local synthetic lane and optional public replay.
const fs=require('fs'), path=require('path'), assert=require('assert/strict'), {execFileSync}=require('child_process');
const pw=require(process.env.PLAYWRIGHT_MODULE), engine=process.env.ENGINE||'firefox';
const root=process.env.READER_SPACE_CHECK_OUTPUT||path.join(require('os').tmpdir(),'variance-reader-space-check');
const profile=path.join(root,engine+'-profile'), live='http://127.0.0.1:18182';
const url=live+'/reader-preview/lane_fixture/reader_fixture/comparaison/v1-v2-preview';
const receipt={checks:[],errors:[],csp:[],geometry:[],corpus:[]};
fs.mkdirSync(root,{recursive:true});
const check=(name,value)=>{assert.ok(value,name);receipt.checks.push(name);};
const flowGeometry=p=>p.evaluate(()=>{const rect=e=>{const r=e.getBoundingClientRect();return {x:r.x,y:r.y,w:r.width,h:r.height,b:r.bottom};};return {bar:rect(document.querySelector('[data-context-bar]')),main:rect(document.querySelector('.reader-main')),sidebar:rect(document.querySelector('.reader-sidebar')),panes:[...document.querySelectorAll('.reader-pane')].map(rect),texts:[...document.querySelectorAll('[data-reader-text]')].map(rect),docHeight:document.documentElement.scrollHeight};});
async function closeInfo(p){if(await p.locator('[data-context-bar]').isVisible())await p.locator('[data-context-toggle]').click();}
(async()=>{let ctx,plain;try{
 ctx=await pw[engine].launchPersistentContext(profile,{headless:true,executablePath:process.env.BROWSER_BIN,viewport:{width:1440,height:1000}});
 await ctx.route('**/*',r=>[live,'http://127.0.0.1:18183'].includes(new URL(r.request().url()).origin)?r.continue():r.abort());
 await ctx.addInitScript(()=>document.addEventListener('securitypolicyviolation',e=>console.warn('CSP:'+e.violatedDirective)));
 const p=ctx.pages()[0];p.on('pageerror',e=>receipt.errors.push(e.message));p.on('console',m=>{if(m.text().startsWith('CSP:'))receipt.csp.push(m.text());});
 await p.goto(url,{waitUntil:'networkidle'});
 const bar=p.locator('[data-context-bar]'),info=p.locator('[data-context-toggle]');
 check('Information bar initially contains author, work and comparison',await bar.isVisible()&&(await bar.textContent()).includes('Lane fixture')&&(await bar.textContent()).includes('2.'));
 const initialFlow=await flowGeometry(p);
 await p.waitForTimeout(5200);check('Initial information bar hides after five seconds',await bar.isHidden());
 const hiddenFlow=await flowGeometry(p);check('Timed hide moves both reading panes up',initialFlow.panes.every((r,i)=>r.y>hiddenFlow.panes[i].y&&hiddenFlow.panes[i].y===0));check('Timed hide leaves sidebar in place',initialFlow.sidebar.y===hiddenFlow.sidebar.y&&initialFlow.sidebar.h===hiddenFlow.sidebar.h);
 await info.click();await p.mouse.move(900,800);await info.evaluate(e=>e.blur());await p.waitForTimeout(5200);
 check('Explicit reopening remains visible for reading',await bar.isVisible()&&await info.getAttribute('aria-expanded')==='true');
 await bar.locator('[data-reader-report=source]').focus();await p.keyboard.press('Escape');
 check('Escape closes information and returns focus',await bar.isHidden()&&await info.evaluate(e=>document.activeElement===e));
 await p.goto(url,{waitUntil:'networkidle'});await bar.locator('[data-reader-report=source]').focus();await p.waitForTimeout(5200);
 check('Automatic hiding never removes focused information',await bar.isVisible());
 await p.locator('[data-reader-media=source] [data-image-next]').focus();check('Resuming keyboard reading restores space without stealing focus',await bar.isHidden()&&await p.locator('[data-reader-media=source] [data-image-next]').evaluate(e=>document.activeElement===e));
 check('Text regions keep accessible names while metadata is hidden',await p.getByRole('region',{name:'Texte source v1',exact:true}).count()===1&&await p.getByRole('region',{name:'Texte cible v2',exact:true}).count()===1);
 const before=await p.locator('[data-reader-text]').allTextContents();
 for(const size of [{width:1914,height:1080},{width:1440,height:1000},{width:1024,height:600}]){
  await p.setViewportSize(size);
  const g=await p.evaluate(()=>{const rect=e=>{const r=e.getBoundingClientRect();return {x:r.x,y:r.y,w:r.width,h:r.height,right:r.right,bottom:r.bottom};};return {shell:rect(document.querySelector('.reader-shell')),panels:[...document.querySelectorAll('[data-reader-media]')].map(b=>({box:rect(b),view:rect(b.querySelector('[data-image-viewport]'))})),text:[...document.querySelectorAll('[data-reader-text]')].map(rect),doc:{w:document.documentElement.scrollWidth,h:document.documentElement.scrollHeight}};});
  receipt.geometry.push({size,...g});
  check('Full viewport without page overflow '+size.width,g.shell.x===0&&g.shell.y===0&&Math.abs(g.shell.w-size.width)<2&&Math.abs(g.shell.h-size.height)<2&&g.doc.w<=size.width&&g.doc.h<=size.height);
  check('Image uses entire panel '+size.width,g.panels.every(a=>Math.abs(a.box.h-a.view.h)<2&&Math.abs(a.box.w-a.view.w)<2));
  check('Both text regions retain usable height '+size.width,g.text.every(a=>a.h>=219));
  check('Page number is inside icon in left gutter '+size.width,await p.locator('[data-reader-text] .page-marker').evaluateAll(ms=>ms.every(m=>{const r=m.getBoundingClientRect(),t=m.closest('[data-reader-text]'),b=t.getBoundingClientRect(),n=m.querySelector('.page-number').getBoundingClientRect();return r.left>=b.left&&r.right<=b.left+parseFloat(getComputedStyle(t).paddingLeft)&&n.left>=r.left&&n.right<=r.right&&n.top>=r.top&&n.bottom<=r.bottom;})));
 }
 const source=p.locator('[data-reader-media=source]'),options=source.locator('.reader-image-options-menu');
 await options.locator('summary').click();await source.locator('[data-image-index]').fill('2');await source.locator('[data-image-index]').press('Enter');
 check('Options retain original page-number navigation',await source.locator('[data-image-index]').inputValue()==='2');
 await p.keyboard.press('Escape');check('Options Escape closes and restores summary focus',await options.getAttribute('open')===null&&await options.locator('summary').evaluate(e=>e===document.activeElement));
 await source.locator('[data-image-prev]').click();await p.waitForFunction(()=>!document.querySelector('[data-reader-media=source] [data-image-zoom]').disabled);
 await source.locator('[data-image-zoom]').click();check('Overlay zoom still enlarges canvas',await source.locator('[data-image-viewport]').getAttribute('data-image-zoomed')==='true');await source.locator('[data-image-zoom]').click();
 await p.setViewportSize({width:1440,height:1000});const initial=await source.locator('[data-image-viewport]').evaluate(e=>e.clientHeight);
 await options.locator('summary').click();await source.locator('[data-image-expand]').click();check('Expansion gives the selected image extra height',await source.locator('[data-image-viewport]').evaluate(e=>e.clientHeight)>initial+100);
 await source.locator('[data-image-expand]').click();await p.keyboard.press('Escape');
 await source.locator('[data-image-toggle]').click();check('Closing facsimile releases space to its text',await p.locator('[data-reader-text=source]').evaluate(e=>e.clientHeight)>900);
 await p.locator('[data-reader-text=source] .page-marker[role=button]').first().click();check('Gutter icon reopens facsimile',await source.locator('[data-image-panel]').isVisible());
 await p.locator('[data-transformation=r]').click();check('Drawer remains bounded to upper-left zone',await p.locator('[data-transformation-drawer]').evaluate(d=>{const a=d.getBoundingClientRect(),b=document.querySelector('.reader-sidebar-upper').getBoundingClientRect();return Math.abs(a.height-b.height)<2&&Math.abs(a.width-b.width)<2;}));
 check('Four transformation selectors stay visible',await p.locator('[data-transformation]').evaluateAll(bs=>bs.length===4&&bs.every(b=>b.getBoundingClientRect().bottom<=innerHeight)));
 await p.keyboard.press('Escape');
 for(const size of [{width:390,height:844},{width:320,height:700}]){await p.setViewportSize(size);check('Narrow layout has no horizontal overflow '+size.width,await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));await info.click();check('Narrow information remains readable '+size.width,await bar.evaluate(e=>e.scrollWidth<=e.clientWidth));await info.click();}
 check('Original corpus text unchanged',JSON.stringify(before)===JSON.stringify(await p.locator('[data-reader-text]').allTextContents()));
 if(process.env.CORPUS_CAPTURE){const meta=JSON.parse(fs.readFileSync(path.join(process.env.CORPUS_CAPTURE,'public-metadata.json')));await p.setViewportSize({width:1914,height:1080});for(const model of meta.comparisons.filter(m=>!m.group.startsWith('honore_de_balzac/'))){await p.goto('http://127.0.0.1:18183/reader-preview'+model.href,{waitUntil:'networkidle'});await closeInfo(p);const result=await p.locator('[data-reader-text]').evaluateAll(ps=>ps.map(t=>{const r=t.getBoundingClientRect();return {side:t.dataset.readerText,markers:t.querySelectorAll('.page-marker').length,inGutter:[...t.querySelectorAll('.page-marker')].every(m=>{const b=m.getBoundingClientRect();return b.left>=r.left&&b.right<=r.left+parseFloat(getComputedStyle(t).paddingLeft);})};}));receipt.corpus.push({group:model.group,result});check('Public corpus markers stay in gutter '+model.group,result.length===2&&result.every(x=>x.inGutter));if(engine==='firefox'&&model.group.startsWith('charles_perrault/'))await p.screenshot({path:path.join(root,'perrault-desktop.png')});}}
 const demo=path.join(__dirname,'../../.lane/public-demo/receipt.json');
 if(fs.existsSync(demo)){
  const views=JSON.parse(fs.readFileSync(demo)).database.views;
  await p.setViewportSize({width:1440,height:1000});await p.goto(live+views[3].href,{waitUntil:'networkidle'});
  check('Banner labels match legacy structure',JSON.stringify(await p.locator('.reader-banner-label').allTextContents())===JSON.stringify(['Auteur','Œuvre','Comparaisons','Notice']));
  check('Comparison selector fills its column',await p.locator('.reader-context-bar .reader-comparisons').evaluate(e=>Math.abs(e.clientWidth-e.querySelector('summary').getBoundingClientRect().width)<2));
  check('Current comparison combines preserved number and both versions',(await p.locator('#reader-comparison-current').innerText()).startsWith('4. ')&&(await p.locator('#reader-comparison-current').innerText()).includes('→'));
  check('Four compact columns on desktop',await bar.evaluate(b=>{const fields=[...b.querySelectorAll(':scope > .reader-banner-field')].map(e=>e.getBoundingClientRect());return fields.length===4&&fields.every(r=>Math.abs(r.top-fields[0].top)<2)&&b.getBoundingClientRect().height<180;}));
  check('Unavailable notice has no misleading link',await p.locator('.reader-banner-notice .reader-notice-unavailable').count()===1&&await p.locator('.reader-banner-notice a').count()===0);
  for(const size of [{width:1914,height:1080},{width:1440,height:1000},{width:1024,height:600}]){
   await p.setViewportSize(size);if(await bar.isHidden())await info.click();
   const shown=await flowGeometry(p);
   check('Wider sidebar '+size.width,Math.abs(shown.sidebar.w-Math.min(560,Math.max(280,size.width*.3)))<2);
   check('Banner spans only reading columns '+size.width,Math.abs(shown.bar.x-shown.main.x)<1&&Math.abs(shown.bar.w-shown.main.w)<1&&shown.bar.x>=shown.sidebar.w);
   check('Banner pushes both panes below it '+size.width,shown.panes.every(r=>Math.abs(r.y-shown.bar.b)<1));
   check('Banner leaves sidebar and six controls in place '+size.width,shown.sidebar.y===0&&shown.sidebar.h===size.height&&await p.locator('[data-transformation],.reader-utility-buttons button').evaluateAll(es=>es.length===6&&es.every(e=>e.getBoundingClientRect().bottom<=innerHeight)));
   check('Visible banner keeps text usable without page overflow '+size.width,shown.texts.every(r=>r.h>=159&&r.b<=size.height+1)&&shown.docHeight<=size.height);
   if(engine==='firefox'&&size.width===1440)await p.screenshot({path:path.join(root,'legacy-style-banner.png')});
   await info.click();const hidden=await flowGeometry(p);
   check('Closing banner restores full pane height '+size.width,hidden.panes.every(r=>r.y===0&&r.h===size.height));
   check('Closing banner moves texts up '+size.width,hidden.texts.every((r,i)=>r.y<shown.texts[i].y));
   check('Closing banner preserves sidebar geometry '+size.width,JSON.stringify(shown.sidebar)===JSON.stringify(hidden.sidebar));
  }
  await p.setViewportSize({width:1440,height:1000});await info.click();
  const menu=p.locator('.reader-context-bar .reader-comparisons');await menu.locator('summary').focus();await p.keyboard.press('Enter');
  check('Comparison menu opens with keyboard',await menu.getAttribute('open')!==null);
  await p.mouse.move(900,800);await menu.locator('summary').evaluate(e=>e.blur());await p.waitForTimeout(5200);
  check('Open comparison menu prevents timed dismissal',await bar.isVisible()&&await menu.getAttribute('open')!==null);
  await menu.locator('summary').focus();await p.keyboard.press('Escape');
  check('First Escape closes only comparison menu',await menu.getAttribute('open')===null&&await bar.isVisible()&&await menu.locator('summary').evaluate(e=>e===document.activeElement));
  await p.keyboard.press('Enter');const alternative=menu.locator('a:not([aria-current=page])').first(),destination=await alternative.getAttribute('href');await Promise.all([p.waitForURL(u=>u.pathname===destination),alternative.click()]);await p.locator('[data-reader-text=target]').waitFor();
  check('Banner comparison link uses existing reader route',new URL(p.url()).pathname===destination&&await p.locator('[data-reader-text]').count()===2);
  await p.goto(live+views[3].href,{waitUntil:'networkidle'});await closeInfo(p);
  for(const kind of ['s','i','d','r']){
   await p.locator('[data-transformation='+kind+']').click();const list=p.locator('[data-reader-inventory='+kind+']');
   check('Native decimal numbering for '+kind,await list.evaluate(e=>e.tagName==='OL'&&e.start===1&&getComputedStyle(e).listStyleType==='decimal'&&[...e.children].every(li=>li.tagName==='LI'&&getComputedStyle(li).display==='list-item'&&!li.hasAttribute('value'))));
   const link=list.locator('[data-reader-link]:not([aria-disabled=true])').first();await link.click();check('Numbered '+kind+' inventory retains navigation',await p.locator('.reader-text .reader-marker-active').count()>0);
  }
  await p.locator('[data-transformation=s]').click();check('Drawer title clears information toggle',await p.locator('#reader-drawer-title').evaluate(e=>e.getBoundingClientRect().left>=document.querySelector('[data-context-toggle]').getBoundingClientRect().right));if(engine==='firefox')await p.screenshot({path:path.join(root,'numbered-transformations.png')});
  await p.keyboard.press('Escape');
  for(const size of [{width:390,height:844},{width:320,height:700}]){await p.setViewportSize(size);await info.click();check('Real long banner fits '+size.width,await bar.evaluate(e=>e.scrollWidth<=e.clientWidth)&&await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));await info.click();}
 }
 plain=await ctx.browser().newContext({javaScriptEnabled:false,viewport:{width:1440,height:1000}});const q=await plain.newPage();await q.goto(url,{waitUntil:'networkidle'});
 check('Without JavaScript information remains available',await q.locator('[data-context-bar]').isVisible()&&await q.locator('[data-context-toggle]').isHidden());
 check('No-JavaScript inventories use ordered lists',await q.locator('[data-reader-inventory]').evaluateAll(es=>es.length>0&&es.every(e=>e.tagName==='OL')));
 check('Without JavaScript original images and text remain readable',await q.locator('[data-facsimile-image]').evaluateAll(es=>es.length===2&&es.every(e=>e.complete&&e.naturalWidth>0))&&await q.locator('[data-reader-text]').count()===2);
 check('No script errors',receipt.errors.length===0);check('No CSP violations',receipt.csp.length===0);receipt.passed=true;
}finally{if(plain)await plain.close();if(ctx)await ctx.close();receipt.browserClosed=!execFileSync('ps',['-axo','command='],{encoding:'utf8'}).split('\n').some(l=>l.includes(profile));fs.writeFileSync(path.join(root,engine+'.json'),JSON.stringify(receipt,null,2));console.log(JSON.stringify({engine,checks:receipt.checks.length,passed:receipt.passed,browserClosed:receipt.browserClosed}));}})().catch(e=>{console.error(e);process.exitCode=1;});
