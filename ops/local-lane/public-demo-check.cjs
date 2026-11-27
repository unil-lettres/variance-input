const fs=require('fs'),path=require('path'),assert=require('assert/strict'),{execFileSync}=require('child_process'),pw=require(process.env.PLAYWRIGHT_MODULE);
const base='http://127.0.0.1:18182',root=process.env.PUBLIC_DEMO_CHECK_OUTPUT;
assert(root,'Set private PUBLIC_DEMO_CHECK_OUTPUT');fs.mkdirSync(root,{recursive:true});
const profile=path.join(root,'firefox-profile'),receipt=JSON.parse(fs.readFileSync(path.join(__dirname,'../../.lane/public-demo/receipt.json'))),r={checks:[],external:[],errors:[],failedResponses:[],comparisons:[]};
const check=(s,v)=>{assert.ok(v,s);r.checks.push(s)};
(async()=>{let ctx;try{
ctx=await pw.firefox.launchPersistentContext(profile,{headless:true,executablePath:process.env.BROWSER_BIN,viewport:{width:1600,height:1000}});
await ctx.route('**/*',q=>{if(new URL(q.request().url()).origin===base)return q.continue();r.external.push(q.request().url());return q.abort();});
const p=ctx.pages()[0];p.on('pageerror',e=>r.errors.push(e.message));p.on('response',v=>{if(v.status()>=400)r.failedResponses.push({url:v.url(),status:v.status()});});
await p.goto(base,{waitUntil:'networkidle'});await p.getByRole('link',{name:'Démonstrations du lecteur'}).click();
check('Landing links to demo index',p.url()===base+'/variance-design/local-demo.html');
check('Five direct reader links',await p.locator('a[href^="/reader-preview/"]').count()===5);
await p.screenshot({path:path.join(root,'demo-index.png'),fullPage:true});
for(let n=0;n<receipt.database.views.length;n++){
 const view=receipt.database.views[n];await p.goto(base+view.href,{waitUntil:'networkidle'});
 const toggle=p.locator('[data-context-toggle]');if(await toggle.getAttribute('aria-expanded')==='true')await toggle.click();
 const detail={href:view.href,textLengths:{},pages:view.pages};
 for(const role of ['source','target']){
  const text=p.locator('[data-reader-text='+role+']'),box=p.locator('[data-reader-media='+role+']'),img=box.locator('[data-facsimile-image]');
  const colours=await text.evaluate(e=>Object.fromEntries(['s','i','r','d'].map(k=>[k,[...e.querySelectorAll('.span_'+k)].find(n=>!n.classList.contains('reader-variation-muted'))]).filter(([,n])=>n).map(([k,n])=>[k,getComputedStyle(n).backgroundColor])));
  const expected={s:'rgb(205, 109, 105)',i:'rgb(110, 173, 110)',r:'rgb(98, 147, 178)',d:'rgb(178, 177, 98)'};
  check(n+' '+role+' real transformation colours',Object.entries(colours).length>0&&Object.entries(colours).every(([k,v])=>v===expected[k]));
  detail.textLengths[role]=(await text.innerText()).length;check(n+' '+role+' substantial text',detail.textLengths[role]>10000);
  check(n+' '+role+' first facsimile',await img.evaluate(i=>i.complete&&i.naturalWidth>0&&!i.hidden));
  const markers=text.locator('.page-marker[role=button]'),markerCount=await markers.count();
  for(const offset of [Math.floor(markerCount/2),markerCount-1]){
   const marker=markers.nth(offset),index=Number(await marker.getAttribute('data-image-name'));await marker.click();
   await p.waitForFunction(({role,index})=>{const b=document.querySelector('[data-reader-media='+role+']'),i=b.querySelector('[data-facsimile-image]');return i.src.endsWith('/'+index)&&i.complete&&i.naturalWidth>0&&!i.hidden;},{role,index});
   check(n+' '+role+' marker opens image '+index,true);
  }
  await box.locator('[data-image-toggle]').click();
  check(n+' '+role+' image closes without banner',!await box.locator('[data-image-panel]').isVisible()&&await box.isHidden());
  const marker=text.locator('.page-marker[role=button]').first();const index=await marker.getAttribute('data-image-name');await marker.click();
  await p.waitForFunction(role=>{const b=document.querySelector('[data-reader-media='+role+']'),i=b.querySelector('[data-facsimile-image]');return !b.querySelector('[data-image-panel]').hidden&&i.complete&&i.naturalWidth>0&&!i.hidden;},role);
  check(n+' '+role+' page marker restores matching image',(await img.getAttribute('src')).endsWith('/'+Number(index)));
  await box.locator('[data-image-zoom]').click();check(n+' '+role+' zoom',await box.locator('[data-image-zoom]').getAttribute('aria-pressed')==='true');await box.locator('[data-image-zoom]').click();
 }
 const choices=p.locator('[data-transformation-buttons] button');check(n+' four permanent transformation buttons',await choices.count()===4);await choices.first().click();
 const drawer=p.locator('[data-transformation-drawer]');check(n+' drawer opens',await drawer.isVisible());
 const link=drawer.locator('[data-reader-link]:not([aria-disabled=true])').first();await link.click();
 check(n+' transformation reaches highlighted text',await p.locator('[data-reader-text] .reader-marker-active').count()>0);
 await drawer.locator('[data-drawer-close]').click();
 if(n===0||n===3)await p.screenshot({path:path.join(root,n===0?'chef-doeuvre.png':'cousine-bette.png')});r.comparisons.push(detail);
}
await p.goto(base+'/catalogue',{waitUntil:'networkidle'});check('Real author in catalogue',(await p.locator('body').innerText()).includes('Balzac'));
check('No external request attempts',r.external.length===0);check('No JavaScript errors',r.errors.length===0);check('No failing resource responses',r.failedResponses.length===0);r.passed=true;
}finally{if(ctx)await ctx.close();r.browserClosed=!execFileSync('ps',['-axo','command='],{encoding:'utf8'}).split('\n').some(l=>l.includes(profile));fs.writeFileSync(path.join(root,'browser.json'),JSON.stringify(r,null,2));console.log(JSON.stringify({passed:r.passed,checks:r.checks.length,browserClosed:r.browserClosed,errors:r.errors,failedResponses:r.failedResponses}));}})().catch(e=>{console.error(e);process.exitCode=1});
