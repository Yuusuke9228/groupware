const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const base=process.env.STUDIO_BASE||'http://127.0.0.1:18941';
const local=base==='http://127.0.0.1:18941';
assert(['http://127.0.0.1:18941','http://192.168.1.5/groupware','https://groupware.yuus-program.com'].includes(base));
(async()=>{
    const b=await chromium.launch({channel:'chrome',headless:false});
    const p=await b.newPage({viewport:{width:1440,height:900}});
    const errors=[];
    p.on('pageerror',e=>errors.push(e.message));
    p.setDefaultTimeout(30000);
    try {
        await p.goto(base+'/login',{waitUntil:'domcontentloaded'});
        await p.fill('#username','admin');await p.fill('#password',process.env.STUDIO_TEST_PASSWORD);
        await p.click('button[type=submit]');
        await p.waitForURL(base+'/',{waitUntil:'domcontentloaded'});
        const card=p.locator('[data-widget=today]');
        const drag=async(selector,x,y)=>{
            const h=card.locator(selector);
            await h.scrollIntoViewIfNeeded();
            const r=await h.boundingBox();
            const a=r.x+r.width/2,c=r.y+r.height/2;
            await p.mouse.move(a,c);await p.mouse.down();await p.mouse.move(a+x,c+y,{steps:10});await p.mouse.up();
        };
        await p.evaluate(()=>document.fonts.ready);
        await p.locator('#canvas-edit').waitFor();
        const original=await card.boundingBox();
        await p.click('#canvas-edit');
        const start=await card.boundingBox();
        await drag('.move-box',30,42);
        const moved=await card.boundingBox();
        assert(Math.abs(moved.x-start.x-30)<2 && Math.abs(moved.y-start.y-42)<2);
        await drag('.resize-box',-70,60);
        const resized=await card.boundingBox();
        assert(Math.abs(resized.width-moved.width+70)<2 && resized.height===moved.height+60);
        await p.click('#canvas-undo');
        assert.deepEqual(await card.boundingBox(),moved);
        await p.click('#canvas-cancel');
        assert.equal((await card.boundingBox()).width,original.width);
        if(local){
            const config=JSON.parse(await p.locator('#canvas-settings').textContent());
            const post=async data=>(await p.request.post(config.url.startsWith('/')?base+config.url:config.url,{data})).status();
            assert.equal(await post({}),403);
            assert.equal(await post({...config,boxes:{today:[0,0,9900,500],week:[0,20,400,200]}}),422);
            const save=async()=>{
                const wait=p.waitForResponse(r=>r.url()===base+'/preferences/dashboard');
                await p.click('#canvas-save');
                assert.equal((await wait).status(),200);
                await p.waitForSelector('#canvas-tools',{state:'hidden'});
            };
            await p.click('#canvas-edit');
            await drag('.resize-box',-50,77);
            await drag('.move-box',20,40);
            const target=await card.boundingBox();
            await save();
            assert.equal(await post(config),409);
            await p.reload({waitUntil:'domcontentloaded'});
            const current=await card.boundingBox();
            assert.equal(current.height,target.height);
            assert(Math.abs(current.x-target.x)<2);
            await p.route('**/preferences/dashboard',r=>r.fulfill({status:503}));
            p.once('dialog',d=>d.accept());
            await p.click('#canvas-edit');
            await drag('.resize-box',25,33);
            await p.click('#canvas-save');await p.waitForSelector('#canvas-tools',{state:'hidden'});
            assert.equal((await card.boundingBox()).height,current.height);
            await p.unroute('**/preferences/dashboard');
            await p.setViewportSize({width:390,height:840});
            await p.waitForFunction(()=>!document.querySelector('.free-layout'));
            assert(await p.locator('#canvas-edit').isHidden());
            await p.setViewportSize({width:1440,height:900});
            await p.click('#canvas-edit');await p.click('#canvas-reset');await save();
            assert.equal(await p.locator('.free-layout').count(),0);
        }
        assert.deepEqual(errors,[]);
        console.log(base,'drag, resize, undo, cancel OK',local?'save, reload, conflict, rollback, mobile, reset OK':'');
    }finally{await b.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
