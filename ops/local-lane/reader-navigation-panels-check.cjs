const fs=require('fs'),path=require('path'),assert=require('assert/strict'),{execFileSync}=require('child_process'),pw=require(process.env.PLAYWRIGHT_MODULE);
const engine=process.env.ENGINE||'firefox',root=process.env.READER_NAVIGATION_CHECK_OUTPUT,base='http://127.0.0.1:18182';assert(root);fs.mkdirSync(root,{recursive:true});
const profile=path.join(root,engine+'-profile'),r={checks:[],errors:[],external:[]},check=(s,v)=>{assert(v,s);r.checks.push(s)};
(async()=>{let c,plain;try{
c=await pw[engine].launchPersistentContext(profile,{headless:true,executablePath:process.env.BROWSER_BIN,viewport:{width:1440,height:1000}});
await c.route('**/*',q=>{if(new URL(q.request().url()).origin!==base){r.external.push(q.request().url());return q.abort();}return q.continue()});
const p=c.pages()[0];p.on('pageerror',e=>r.errors.push(e.message));const url=base+'/reader-preview/honore_de_balzac/le_chef_doeuvre_inconnu/comparaison/3coi-4coi-run1';
await p.goto(url,{waitUntil:'networkidle'});await p.locator('[data-context-toggle]').click();
const catalogue=p.locator('[data-reader-navigation-panel=catalogue]'),tutorial=p.locator('[data-reader-navigation-panel=tutorial]'),drawer=p.locator('[data-transformation-drawer]'),content=p.locator('[data-drawer-content]'),search=p.locator('[data-reader-catalogue-search]');
await p.locator('[data-reader-text]').evaluateAll(es=>es.forEach((e,i)=>e.scrollTop=110+i*70));
await p.locator('[data-reader-media=source] [data-image-zoom]').click();
const reading=()=>p.locator('[data-reader-text]').evaluateAll(es=>es.map(e=>({text:e.textContent,scroll:e.scrollTop,image:e.closest('.reader-pane').querySelector('[data-facsimile-image]').src,zoom:e.closest('.reader-pane').querySelector('[data-image-zoom]').getAttribute('aria-pressed')})));
const before=await reading();await p.locator('[data-reader-navigation=catalogue]').focus();await p.keyboard.press('Enter');
check('Catalogue opens in drawer with heading focus',await catalogue.isVisible()&&await p.locator('#reader-drawer-title').evaluate(e=>document.activeElement===e));
check('Catalogue includes more than the first page',await catalogue.locator('[data-reader-catalogue-work]').count()>40);
check('Catalogue retains both publication groups',await catalogue.locator('[data-reader-catalogue-group]').count()===2);
check('Current comparison correctly identified',await catalogue.locator('a[aria-current=page]').count()===1&&(await catalogue.locator('a[aria-current=page]').getAttribute('href'))===new URL(url).pathname);
check('Every comparison uses the preview route',await catalogue.locator('[data-reader-catalogue-item] a').evaluateAll(es=>es.every(e=>/^\/reader-preview\/[A-Za-z0-9_-]+\/[A-Za-z0-9_-]+\/comparaison\/[A-Za-z0-9_-]+$/.test(e.getAttribute('href')))));
await search.fill('balzac');check('Search finds five real comparisons',await catalogue.locator('[data-reader-catalogue-item]:visible').count()===5);
await search.fill('balzac cousine');check('Search combines author and work',await catalogue.locator('[data-reader-catalogue-item]:visible').count()===2);
await search.fill('siècle');const accented=await catalogue.locator('[data-reader-catalogue-item]:visible').count();await search.fill('siecle');check('Search ignores accents in version labels',accented>0&&await catalogue.locator('[data-reader-catalogue-item]:visible').count()===accented);
await search.fill('no-such-comparison-xyz');check('Empty results announced',(await p.locator('[data-reader-catalogue-status]').textContent()).includes('Aucune'));
await search.fill('');const author=catalogue.locator('[data-reader-catalogue-author]').first();await author.locator(':scope > summary').click();
await search.fill('balzac');await search.fill('');check('Clearing search restores disclosure state',await author.getAttribute('open')!==null);
await search.fill('a');await content.evaluate(e=>e.scrollTop=160);const savedCatalogue=await content.evaluate(e=>e.scrollTop);check('Catalogue persistence uses a nonzero scroll position',savedCatalogue>0);
await p.locator('[data-reader-navigation-tab=tutorial]').click();for(const index of [0,1,2])await tutorial.locator('summary').nth(index).click();await content.evaluate(e=>e.scrollTop=120);const savedTutorial=await content.evaluate(e=>e.scrollTop);check('Tutorial persistence uses a nonzero scroll position',savedTutorial>0);
await p.locator('[data-transformation=r]').click();check('Transformation replaces tutorial',await tutorial.isHidden()&&await p.locator('[data-reader-inventory=r]').isVisible());
await p.locator('[data-reader-navigation-tab=tutorial]').click();check('Tutorial keeps section and scroll',await tutorial.locator('details').nth(2).getAttribute('open')!==null&&Math.abs(await content.evaluate(e=>e.scrollTop)-savedTutorial)<2);
await p.locator('[data-reader-navigation-tab=catalogue]').click();check('Catalogue keeps query and scroll',await search.inputValue()==='a'&&Math.abs(await content.evaluate(e=>e.scrollTop)-savedCatalogue)<2);
await p.keyboard.press('Escape');check('Close restores original catalogue link focus',await drawer.isHidden()&&await p.locator('[data-reader-navigation=catalogue]').evaluate(e=>document.activeElement===e));
await p.locator('[data-reader-navigation=catalogue]').click();check('Reopening retains catalogue state',await search.inputValue()==='a'&&Math.abs(await content.evaluate(e=>e.scrollTop)-savedCatalogue)<2);
check('Browsing keeps texts positions images and zoom unchanged',JSON.stringify(before)===JSON.stringify(await reading())&&p.url()===url);await search.fill('balzac');
for(const size of [{width:1440,height:1000},{width:1024,height:600},{width:390,height:844}]){
 await p.setViewportSize(size);await p.locator('[data-reader-navigation-tab=catalogue]').click();await drawer.evaluate(e=>Promise.all(e.getAnimations().map(a=>a.finished)));
 check('Drawer and report footer do not overlap '+size.width,await drawer.evaluate(e=>e.getBoundingClientRect().bottom<=document.querySelector('.reader-sidebar-reports').getBoundingClientRect().top+1));
 check('Drawer content fits horizontally '+size.width,await content.evaluate(e=>e.scrollWidth<=e.clientWidth+1)&&await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
 check('Six reader controls remain available '+size.width,await p.locator('[data-transformation],.reader-utility-buttons button').evaluateAll(es=>es.length===6&&es.every(e=>e.getBoundingClientRect().height>=44)));
 if(engine==='firefox'&&size.width===1440){await content.evaluate(e=>e.scrollTop=0);await p.locator('.reader-sidebar').screenshot({path:path.join(root,'catalogue.png')});}
}
await p.setViewportSize({width:1440,height:1000});await p.locator('[data-reader-navigation-tab=tutorial]').click();if(engine==='firefox'){await content.evaluate(e=>e.scrollTop=0);await p.locator('.reader-sidebar').screenshot({path:path.join(root,'tutorial.png')});}
await p.locator('[data-reader-navigation-tab=catalogue]').click();await search.fill('cousine');const dest=catalogue.locator('[data-reader-catalogue-item] a:visible').first(),href=await dest.getAttribute('href');
await Promise.all([p.waitForURL(u=>u.pathname===href),dest.click()]);await p.locator('[data-reader-text=target]').waitFor();
check('Choosing another work navigates through existing reader route',p.url()===base+href&&(await p.locator('title').textContent()).includes('Cousine'));
await p.goBack({waitUntil:'networkidle'});check('Browser Back returns to original comparison',p.url()===url);
check('Other menu entries stay full-page links',await p.locator('.reader-menu a:not([data-reader-navigation])').evaluateAll(es=>['/','/a-propos','/contact','/admin/'].every(h=>es.some(e=>e.getAttribute('href')===h))));
plain=await c.browser().newContext({javaScriptEnabled:false});const q=await plain.newPage();await q.goto(url,{waitUntil:'networkidle'});check('No-script catalogue keeps normal link',(await q.locator('[data-reader-navigation=catalogue]').getAttribute('href'))==='/catalogue');await q.locator('[data-reader-navigation=catalogue]').click();check('No-script catalogue opens full page',new URL(q.url()).pathname==='/catalogue');await q.goto(url,{waitUntil:'networkidle'});await q.locator('[data-reader-navigation=tutorial]').click();check('No-script tutorial opens full page',new URL(q.url()).pathname==='/tutoriel');
check('No errors or external requests',r.errors.length===0&&r.external.length===0);r.passed=true;
}finally{if(plain)await plain.close();if(c)await c.close();r.browserClosed=!execFileSync('ps',['-axo','command='],{encoding:'utf8'}).split('\n').some(l=>l.includes(profile));fs.writeFileSync(path.join(root,engine+'.json'),JSON.stringify(r,null,2));console.log(JSON.stringify({engine,checks:r.checks.length,passed:r.passed,browserClosed:r.browserClosed}));}})().catch(e=>{console.error(e);process.exitCode=1});
