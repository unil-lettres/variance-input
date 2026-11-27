// Hold deferred reader JS to inspect the actual CSS-only frame, then release it.
const fs=require('fs'),path=require('path'),assert=require('assert/strict'),{execFileSync}=require('child_process'),pw=require(process.env.PLAYWRIGHT_MODULE);
const engine=process.env.ENGINE||'firefox',root=process.env.READER_FIRST_RENDER_OUTPUT;assert(root,'Set private READER_FIRST_RENDER_OUTPUT');fs.mkdirSync(root,{recursive:true});
const profile=path.join(root,engine+'-profile'),base='http://127.0.0.1:18182',url=base+'/reader-preview/honore_de_balzac/la_cousine_bette/comparaison/3lcb-4lcb-run1';
const result={checks:[],geometry:[],errors:[],external:[]};const check=(s,v)=>{assert.ok(v,s);result.checks.push(s);};
const geometry=p=>p.evaluate(()=>({enhanced:document.body.classList.contains('reader-enhanced'),viewport:innerWidth,overflow:document.documentElement.scrollWidth>innerWidth,boxes:[...document.querySelectorAll('.reader-shell,.reader-sidebar,.reader-columns,.reader-pane')].map(e=>{const r=e.getBoundingClientRect();return {kind:e.className,x:r.x,width:r.width};}),images:[...document.querySelectorAll('.reader-facsimile-zone,[data-image-viewport],[data-facsimile-image],[data-reader-text]')].map(e=>{const r=e.getBoundingClientRect();return {x:r.x,y:r.y,width:r.width,height:r.height};})}));
(async()=>{let context,plain,release,releaseImages;try{
context=await pw[engine].launchPersistentContext(profile,{headless:true,executablePath:process.env.BROWSER_BIN});
await context.route('**/*',route=>{if(new URL(route.request().url()).origin!==base){result.external.push(route.request().url());return route.abort();}return route.continue();});
const p=context.pages()[0];p.on('pageerror',e=>result.errors.push(e.message));
for(const size of [{width:1914,height:1080},{width:1440,height:1000},{width:1024,height:600},{width:390,height:844}]){
 await p.setViewportSize(size);const gate=new Promise(resolve=>release=resolve);
 await p.route('**/variance-design/reader.js?*',async route=>{await gate;await route.continue();});
 const imageGate=new Promise(resolve=>releaseImages=resolve);await p.route('**/facsimiles/**',async route=>{await imageGate;await route.continue();});
 await p.goto(url,{waitUntil:'commit'});
 await p.waitForFunction(()=>document.readyState==='interactive'&&document.querySelector('[data-reader-text=target]')&&[...document.styleSheets].some(s=>s.href?.includes('/reader.css?')));
 await p.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
 const before=await geometry(p);check('Deferred JS is still held at '+size.width,!before.enhanced);
 if(size.width>=1000)check('CSS-only first frame fills viewport '+size.width,before.boxes[0].x===0&&Math.abs(before.boxes[0].width-size.width)<2);
 check('First frame has no horizontal overflow '+size.width,!before.overflow);
 check('Initial highlights use white text '+size.width,await p.locator('.reader-text .span_s,.reader-text .span_i,.reader-text .span_r,.reader-text .span_d').evaluateAll(es=>es.length>0&&es.every(e=>getComputedStyle(e).color==='rgb(255, 255, 255)')));
 releaseImages();await p.waitForFunction(()=>[...document.querySelectorAll('[data-facsimile-image]')].every(i=>i.complete&&i.naturalWidth>0));await p.unroute('**/facsimiles/**');
 const loaded=await geometry(p);
 check('Image download does not resize its reserved area '+size.width,before.images.every((b,i)=>Math.abs(b.width-loaded.images[i].width)<1&&Math.abs(b.height-loaded.images[i].height)<1));
 release();await p.waitForFunction(()=>document.body.classList.contains('reader-enhanced'));await p.waitForLoadState('networkidle');await p.unroute('**/variance-design/reader.js?*');
 const after=await geometry(p);result.geometry.push({size,before,loaded,after});check('Reader enhanced after release '+size.width,after.enhanced);
 check('Shell and columns do not widen or shift horizontally '+size.width,before.boxes.length===after.boxes.length&&before.boxes.every((b,i)=>Math.abs(b.x-after.boxes[i].x)<1&&Math.abs(b.width-after.boxes[i].width)<1));
 check('Enhanced frame has no horizontal overflow '+size.width,!after.overflow);
 check('Script initialization does not enlarge images '+size.width,before.images.every((b,i)=>Math.abs(b.width-after.images[i].width)<1&&Math.abs(b.height-after.images[i].height)<1));
 if(size.width>=1000)check('Image/text positions stay fixed during initialization '+size.width,before.images.every((b,i)=>Math.abs(b.x-after.images[i].x)<1&&Math.abs(b.y-after.images[i].y)<1));
 if(engine==='firefox'&&size.width===1914)await p.screenshot({path:path.join(root,'after-reader-script.png')});
}
plain=await context.browser().newContext({javaScriptEnabled:false,viewport:{width:1914,height:1080}});const q=await plain.newPage();await q.goto(url,{waitUntil:'networkidle'});
const fallback=await geometry(q);check('No-JavaScript reader remains full-width',!fallback.enhanced&&fallback.boxes[0].x===0&&Math.abs(fallback.boxes[0].width-1914)<2);
check('No-JavaScript text and information remain accessible',await q.locator('[data-reader-text]').count()===2&&await q.locator('[data-context-bar]').isVisible());
check('No script errors',result.errors.length===0);check('No external requests',result.external.length===0);result.passed=true;
}finally{release?.();releaseImages?.();if(plain)await plain.close();if(context)await context.close();result.browserClosed=!execFileSync('ps',['-axo','command='],{encoding:'utf8'}).split('\n').some(l=>l.includes(profile));fs.writeFileSync(path.join(root,engine+'.json'),JSON.stringify(result,null,2));console.log(JSON.stringify({engine,checks:result.checks.length,passed:result.passed,browserClosed:result.browserClosed}));}})().catch(e=>{console.error(e);process.exitCode=1;});
