const {chromium}=require('playwright');
const assert=require('node:assert/strict');
(async()=>{
    const browser=await chromium.launch({channel:'chrome',headless:false});
    try {
        for(const [env,base] of Object.entries({lan:'http://192.168.1.5/groupware',cloud:'https://groupware.yuus-program.com'})){
            const page=await browser.newPage();
            page.setDefaultTimeout(15000);
            const errors=[];
            page.on('pageerror',e=>errors.push(e.message));
            await page.goto(base+'/login',{waitUntil:'domcontentloaded'});
            await page.fill('#username','admin');
            await page.fill('#password',process.env.STUDIO_TEST_PASSWORD);
            await page.click('button[type=submit]');
            await page.waitForURL(base+'/',{waitUntil:'commit'});
            for(const lang of ['ja','en']) {
                await page.goto(base+'/webdatabase/studio?app=1&lang='+lang,{waitUntil:'domcontentloaded'});
                await page.locator('#layout-panel summary').last().click();
                assert.ok(await page.evaluate(()=>!!window.webdbPlugins?.summary),"Approved plugin did not load");
                const sheets=page.locator('.studio-sheet');
                assert.equal(await sheets.count(),3);
                assert.match(await sheets.first().innerText(),/青空商事[\s\S]*3,000/);
                assert.match(await sheets.last().innerText(),/みなと製作所[\s\S]*78,000/);
                assert.match(await sheets.last().innerText(),lang==='ja'?/合計/:/Total/);
                assert.equal(await page.locator('#results tbody tr').count(),14);
                if(lang==='ja'&&process.env.STUDIO_OUTPUT) {
                    await page.pdf({path:process.env.STUDIO_OUTPUT+'/'+env+'.pdf',preferCSSPageSize:true});
                    await sheets.first().screenshot({path:process.env.STUDIO_OUTPUT+'/'+env+'.png'});
                }
                console.log(env,lang,'14 rows 3 sheets OK');
            }
            for(const type of ['pdf','csv']) {
                const response=await page.request.get(base+'/api/workflow/requests/1/export/'+type);
                const bytes=await response.body();
                assert.equal(response.status(),200,env+' '+type+' '+response.status());
                assert.ok(response.headers()['content-disposition']?.includes('attachment'),env+' '+type);
                assert.ok(type==='pdf'?bytes.toString('ascii',0,5)==='%PDF-':bytes.toString().includes('申請番号'));
                console.log(env,type,bytes.length);
            }
            assert.deepEqual(errors,[]);
            await page.close();
        }
    } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
