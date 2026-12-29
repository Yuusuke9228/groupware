const {chromium}=require('playwright');
const {MultiFormatReader,BinaryBitmap,HybridBinarizer,RGBLuminanceSource}=require('@zxing/library');
const assert=require('node:assert/strict');
(async()=>{
    const browser=await chromium.launch({channel:'chrome',headless:false});
    const base=process.env.STUDIO_BASE||'http://127.0.0.1:18941';
    if(!['http://127.0.0.1:18941','http://192.168.1.5/groupware','https://groupware.yuus-program.com'].includes(base))throw Error('Unknown environment');
    const local=base.includes('127.0.0.1');
    const page=await browser.newPage({viewport:{width:1480,height:1060}});
    page.setDefaultTimeout(9000);
    const errors=[];
    page.on('pageerror',e=>errors.push(e.message));
    try {
        await page.goto(base+'/login',{waitUntil:'domcontentloaded'});
        await page.fill('#username','admin');
        await page.fill('#password',process.env.STUDIO_TEST_PASSWORD);
        await page.click('button[type=submit]');
        await page.waitForURL(base+'/',{waitUntil:'commit'});
        await page.goto(base+'/webdatabase/studio?lang=ja',{waitUntil:'domcontentloaded'});
        const label=s=>page.getByLabel(s,{exact:true}).last();
        const click=s=>page.getByRole('button',{name:s,exact:true}).last().click();
        const select=(s,v)=>label(s).selectOption(v);
        const app=await page.locator('#apps option').filter({hasText:'[Studio] 得意先別'}).first().getAttribute('value');
        await select('保存済み',app);
        const open=()=>page.locator('#layout-panel summary').last().click();
        await open();
        await label('自由配置モード').check();
        await click('表形式から生成');
        const board=page.locator('#studio-board');
        const move=async(target,x,y)=>{
            await target.scrollIntoViewIfNeeded();
            const q=await target.boundingBox();
            const start=[q.x+q.width/2,q.y+q.height/2];
            await page.mouse.move(...start);await page.mouse.down();
            await page.mouse.move(start[0]+x,start[1]+y,{steps:8});await page.mouse.up();
        };
        const title=board.locator('> div').first();
        await move(title,12,8);
        assert.equal(await label('x').inputValue(),'7');
        await move(title.locator('span'),-38,0);
        assert.equal(await label('w').inputValue(),'135');
        const before=await board.locator('> div').count();
        await click('複製');
        assert.equal(await board.locator('> div').count(),before+1);
        await click('元に戻す');
        assert.equal(await board.locator('> div').count(),before);
        await click('やり直す');
        assert.equal(await board.locator('> div').count(),before+1);
        await click('元に戻す');
        await title.click();
        await board.locator('> div').nth(1).click({modifiers:['Shift']});
        await click('左揃え');
        const left=await board.locator('> div').evaluateAll(nodes=>nodes.slice(0,2).map(n=>n.style.left));
        assert.equal(left[0],left[1]);
        await click('元に戻す');
        const opt=await label('伝票キー').locator('option').filter({hasText:'伝票番号'}).first().getAttribute('value');
        async function place(kind,x,y,w,h) {
            await select('部品',kind);await click('＋ 配置');
            for (const [axis,n] of Object.entries({w,h,x,y})) {
                const f=label(axis);await f.fill(String(n));await f.press('Tab');
            }
        }
        await place('qr',151,2,29,29);await select('印刷列',opt);
        await place('code',100,32,77,17);await select('印刷列',opt);
        await select('選択部品','4');await label('h').fill('120');await label('h').press('Tab');await place('formula',5,180,80,10);
        await label('文字・見出し').fill('税込例 ');
        await label('計算式').fill('IF(1,ROUND(100*1.1,0),0)');
        await place('sub',5,191,175,65);
        const loaded=page.waitForResponse(res=>res.url().endsWith("/webdatabase/studio")&&res.request().method()==="POST");
        await select("子アプリ",app);
        await (await loaded).finished();
        await page.waitForFunction(()=>!document.body.innerText.includes("子アプリ読込中"));
        const detail=await label('明細キー').locator('option').filter({hasText:'明細 / ID'}).first().getAttribute('value');
        const parent=await label('伝票キー').inputValue();
        await label('子の列').locator('option').filter({hasText:'明細 / ID'}).first().waitFor({state:'attached'});
        await select("親の列",parent);
        await select('子の列',parent);
        await select('表の明細ID',detail);
        await click('＋ 明細列');
        const child=await label('明細列').locator('option').filter({hasText:'品名'}).first().getAttribute('value');
        await select('明細列',child);
        await label('列名').fill('出荷品');
        const sheets=page.locator('.studio-sheet');
        assert.ok(await sheets.count()>=3);
        const rects=await sheets.first().locator(':scope > div').evaluateAll(nodes=>nodes.map(n=>n.getBoundingClientRect().toJSON()));
        assert.ok(rects.at(-2).bottom<=rects.at(-1).top);
        assert.match(await sheets.first().innerText(),/税込例 110/);
        assert.match(await sheets.first().innerText(),/出荷品[\s\S]*部材 01/);
        for(const canvas of await sheets.first().locator('canvas').all()) {
            const [w,h,bytes]=await canvas.evaluate(c=>[c.width,c.height,Array.from(c.getContext('2d').getImageData(0,0,c.width,c.height).data.filter((v,i)=>i%4===0))]);
            const img=new BinaryBitmap(new HybridBinarizer(new RGBLuminanceSource(Uint8ClampedArray.from(bytes),w,h)));
            assert.equal(new MultiFormatReader().decode(img,new Map([[require('@zxing/library').DecodeHintType.POSSIBLE_FORMATS,[w===h?require('@zxing/library').BarcodeFormat.QR_CODE:require('@zxing/library').BarcodeFormat.CODE_128]]])).getText(),'TS-001');
        }
        assert.equal(await sheets.first().locator('canvas').count(),2);
        await label('アプリ名').fill('[Studio] 自由配置・出荷明細');
        await click('複製保存');
        await page.waitForURL(/app=\d+$/);
        await open();
        assert.equal(await label('自由配置モード').isChecked(),true);
        await sheets.first().locator('canvas').first().waitFor({state:'attached'});
        assert.equal(await sheets.first().locator('canvas').count(),2);
        assert.doesNotMatch(await sheets.first().innerText(),/部材 03/);
        assert.match(await sheets.last().innerText(),/部材 12/);
        console.log(base,page.url(),await sheets.count(),'sheets',errors);
        if(process.env.STUDIO_OUTPUT) {
            await page.pdf({path:process.env.STUDIO_OUTPUT+'.pdf',preferCSSPageSize:true});
            const info=require('node:child_process').execFileSync('pdfinfo',[process.env.STUDIO_OUTPUT+'.pdf']).toString();
            assert.equal(Number(info.match(/Pages:\s+(\d+)/)[1]),await sheets.count());
            await page.emulateMedia({media:'print'});
            await sheets.first().screenshot({path:process.env.STUDIO_OUTPUT+'.png'});
            await page.emulateMedia({media:'screen'});
        }
        if(local||!process.env.STUDIO_KEEP) {
            page.once('dialog',d=>d.accept());await click('削除');await page.waitForURL(/app=0/);
        }
        assert.deepEqual(errors,[]);
    } catch(e) {
        console.error((await page.locator('#studio-error,#layout-panel .text-danger').allTextContents()).join(' '));
        throw e;
    } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
