const fs=require('fs'),path=require('path'),assert=require('assert/strict'),{execFileSync}=require('child_process'),pw=require(process.env.PLAYWRIGHT_MODULE);
const engine=process.env.ENGINE||'firefox',root=process.env.READER_CONTROLS_CHECK_OUTPUT||require('os').tmpdir()+'/variance-reader-controls-check',profile=path.join(root,engine+'-profile'),r={checks:[],errors:[],csp:[]};fs.mkdirSync(root,{recursive:true});const check=(s,v)=>{assert.ok(v,s);r.checks.push(s)};
(async()=>{let ctx;try{ctx=await pw[engine].launchPersistentContext(profile,{headless:true,executablePath:process.env.BROWSER_BIN,viewport:{width:1440,height:1000}});await ctx.route('**/*',q=>new URL(q.request().url()).origin==='http://127.0.0.1:18182'?q.continue():q.abort());const p=ctx.pages()[0];p.on('pageerror',e=>r.errors.push(e.message));await p.addInitScript(()=>document.addEventListener('securitypolicyviolation',e=>console.warn('CSP:'+e.violatedDirective)));p.on('console',m=>{if(m.text().startsWith('CSP:'))r.csp.push(m.text())});
await p.goto('http://127.0.0.1:18182/reader-preview/lane_fixture/reader_fixture/comparaison/v1-v2-preview',{waitUntil:'networkidle'});await p.locator('[data-context-toggle]').click();
const box=p.locator('[data-reader-media=source]');
for(const size of [{width:1440,height:1000},{width:1024,height:600},{width:390,height:844}]){
await p.setViewportSize(size);
const g=await box.evaluate(b=>{const rect=s=>{const a=b.querySelector(s).getBoundingClientRect();return {x:a.x,y:a.y,right:a.right,bottom:a.bottom,w:a.width,h:a.height}};return {prev:rect('[data-image-prev]'),next:rect('[data-image-next]'),zoom:rect('[data-image-zoom]'),close:rect('[data-image-toggle]'),view:rect('[data-image-viewport]'),width:b.getBoundingClientRect().width}});
check('Previous at image top '+size.width,size.width>=1000?Math.abs(g.prev.y-g.view.y)<2:g.prev.bottom<=g.view.y+1);
check('Next at image bottom '+size.width,size.width>=1000?Math.abs(g.next.bottom-g.view.bottom)<2:g.next.y>=g.view.bottom-1);
check('Navigation centred '+size.width,Math.abs((g.prev.x+g.prev.w/2)-(g.view.x+g.view.w/2))<2&&Math.abs((g.next.x+g.next.w/2)-(g.view.x+g.view.w/2))<2);
check('Close top right; zoom bottom left '+size.width,g.close.x>g.prev.right&&g.zoom.right<g.next.x&&(size.width>=1000?Math.abs(g.zoom.bottom-g.view.bottom)<2:g.zoom.y>=g.view.bottom-1));
check('44px control targets '+size.width,[g.prev,g.next,g.zoom,g.close].every(a=>a.w>=44&&a.h>=44));
check('No horizontal overflow '+size.width,await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
}
await box.locator('[data-image-next]').focus();await p.keyboard.press('Enter');check('Keyboard next changes image',await box.locator('[data-image-index]').inputValue()==='2');
await box.locator('[data-image-prev]').focus();await p.keyboard.press('Space');check('Keyboard previous changes image',await box.locator('[data-image-index]').inputValue()==='1');
await box.locator('[data-image-toggle]').click();check('Closed panel retains labelled reopen',await box.locator('[data-control-label]').first().isVisible()&&(await box.locator('[data-image-toggle]').innerText()).includes('Afficher'));
await box.locator('[data-image-toggle]').click();check('Reopen restores image and navigation',await box.locator('[data-image-viewport]').isVisible()&&await box.locator('[data-image-next]').isVisible());
await p.setViewportSize({width:1440,height:1000});if(engine==='firefox')await p.screenshot({path:path.join(root,'controls-desktop.png')});
const plain=await ctx.browser().newContext({javaScriptEnabled:false});try{const q=await plain.newPage();await q.goto(p.url(),{waitUntil:'networkidle'});check('No-JavaScript hides close and expansion',await q.locator('[data-image-expand]').evaluateAll(es=>es.length===2&&es.every(e=>e.hidden))&&await q.locator('[data-image-layout-controls]').evaluateAll(es=>es.every(e=>e.hidden)));check('No-JavaScript retains readable first images',await q.locator('[data-facsimile-image]').evaluateAll(es=>es.length===2&&es.every(e=>e.complete&&e.naturalWidth>0)));}finally{await plain.close();}
check('No JS errors',r.errors.length===0);check('No CSP violations',r.csp.length===0);r.passed=true;
}finally{if(ctx)await ctx.close();r.browserClosed=!execFileSync('ps',['-axo','command='],{encoding:'utf8'}).split('\n').some(l=>l.includes(profile));fs.writeFileSync(path.join(root,engine+'.json'),JSON.stringify(r,null,2));console.log(JSON.stringify({engine,checks:r.checks.length,passed:r.passed,browserClosed:r.browserClosed}));}})().catch(e=>{console.error(e);process.exitCode=1});
