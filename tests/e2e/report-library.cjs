const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const {execFileSync}=require('node:child_process');
const base=process.env.STUDIO_BASE||'http://127.0.0.1:18941';
assert(['http://127.0.0.1:18941','http://192.168.1.5/groupware','https://groupware.yuus-program.com'].includes(base));
const dir=process.env.STUDIO_OUTPUT;
fs.mkdirSync(dir,{recursive:true});
(async()=>{
    const browser=await chromium.launch({channel:'chrome',headless:false});
    try {
        const p=await browser.newPage();
        p.setDefaultTimeout(12000);
        const errors=[];
        p.on('pageerror',e=>errors.push(e.message));
        await p.goto(base+'/login',{waitUntil:'domcontentloaded'});
        await p.fill('#username','admin');
        await p.fill('#password',process.env.STUDIO_TEST_PASSWORD);
        await p.click('button[type=submit]');
        await p.waitForURL(base+'/',{waitUntil:'commit'});
        const url=base+'/webdatabase/studio';
        await p.goto(url+'?lang=ja',{waitUntil:'domcontentloaded'});
        const {visible,token}=await p.locator('#studio-data').evaluate(n=>JSON.parse(n.textContent));
        const post=(action,id,extra={})=>p.request.post(url,{data:{action,id:+id,token,...extra}});
        const apps=Object.values(visible).filter(v=>v.name.startsWith('[帳票見本] DEMO-')).sort((a,b)=>a.name.localeCompare(b.name));
        assert.equal(apps.length,20);
        const click=name=>p.getByRole('button',{name,exact:true}).click();
        const download=async(kind,file)=>{
            const result=p.waitForEvent('download');
            await click('保存版・全件 '+kind);
            await (await result).saveAs(file);
        };
        for(const [i,app] of apps.entries()){
            const {report}=JSON.parse(app.definition);
            await p.goto(url+'?lang=ja&app='+app.id,{waitUntil:'domcontentloaded'});
            await p.locator('#layout-panel summary').last().click();
            const sheets=p.locator('.studio-sheet');
            await sheets.first().waitFor();
            assert.equal(await sheets.count(),1);
            const text=await sheets.first().innerText();
            assert.ok(text.includes(report.title),text);
            assert.equal(await p.locator('#layout-panel .text-danger').last().innerText(),'');
            const file=dir+'/'+app.name.slice(7)+'.pdf';
            await download('PDF',file);
            const pdf=execFileSync('pdftotext',['-layout',file,'-']).toString().replace(/\s/g,'');
            assert.ok(pdf.includes(report.title),pdf);
            if(i===0)assert.ok(pdf.includes('267,500'),pdf);
            if(i===11||i===19)assert.ok(pdf.includes('青空部品'),pdf);
            if(i===16)assert.ok(pdf.includes('1.5'),pdf);
            console.log(app.id,report.title,'OK');
        }
        const sales=Object.values(visible).find(v=>v.name.startsWith('[Studio] 得意先別'));
        await p.goto(url+'?lang=ja&app='+sales.id,{waitUntil:'domcontentloaded'});
        const zip=dir+'/invoices.zip';
        await download('ZIP',zip);
        assert.equal(execFileSync('unzip',['-Z1',zip]).toString().trim().split('\n').length,2);
        assert.match(execFileSync('unzip',['-p',zip,'report-002.pdf']).toString('ascii',0,5),/^%PDF-/);
        const baseSheet=apps[0];
        const canvas=Object.values(visible).find(v=>v.name.startsWith('[Studio] 自由配置'));
        await p.goto(url+'?lang=ja&app='+canvas.id,{waitUntil:'domcontentloaded'});
        await download('PDF',dir+'/canvas.pdf');
        await p.getByText('既存PDFに差し込み',{exact:true}).click();
        await p.getByLabel('背景PDF',{exact:true}).setInputFiles(dir+'/'+baseSheet.name.slice(7)+'.pdf');
        const merged=p.waitForEvent('download');
        await click('差し込みPDF作成');
        await (await merged).saveAs(dir+'/merged.pdf');
        const mergedText=execFileSync('pdftotext',['-layout',dir+'/merged.pdf','-']).toString();
        assert.match(mergedText,/TS-002/);
        assert.match(mergedText,/267,500/);
        const definition=JSON.parse(canvas.definition);
        const temporary=[];
        try{
            let child=+sales.id;
            for(let i=0;i<2;i++){
                const d=structuredClone(definition);
                const sub=d.report.blocks.find(b=>b.kind==='sub');
                sub.app=child;sub.nested=true;
                const base={font:9,w:50,h:17,align:'center',y:155,x:5};
                const lines=d.report.blocks.find(b=>b.kind==='table').columns;
                const chart={...base,kind:'chart',key:lines[1].key,group:lines[0].key,detail:lines[2].key,h:110,y:64};
                d.report.blocks=d.report.blocks.filter(b=>b.kind!=='table');
                d.report.blocks.push(chart,{...chart,kind:'pivot',x:62},{...base,kind:'stamp',label:'承認',x:136,y:80,w:24,h:24},
                    {...base,x:95,y:180,kind:'formula',expr:'CONCAT("QA",GROUPCOUNT())',label:'Group '+i+' '});
                const created=await post('save',0,{name:'QA nested '+Date.now(),definition:d});
                assert.equal(created.status(),200);
                child=+(await created.json()).id;
                temporary.push(child);
                if(i===1){
                    await p.goto(url+'?lang=ja&app='+child,{waitUntil:'domcontentloaded'});
                    await p.locator('#layout-panel summary').last().click();
                    await p.locator('.studio-sheet').first().waitFor({timeout:3000}).catch(async e=>{throw Error((await p.locator('#layout-panel .text-danger').allTextContents()).join(' ')+e.message);});
                    await download('PDF',dir+'/nested.pdf');
                    const text=execFileSync('pdftotext',['-layout',dir+'/nested.pdf','-']).toString();
                    for(const term of ['Group 1','Group 0','承認','78,000'])assert.ok(text.includes(term),term);
                    sub.app=child;
                    const recursive=await post('save',child,{revision:1,name:'QA cycle',definition:d});
                    if(recursive.ok())assert.equal((await post('pdf',child,{revision:2})).status(),422);
                    else assert.equal(recursive.status(),422);
                }
            }
        }finally{
            for(const tmp of temporary.reverse()){
                const r=await post('delete',tmp,{revision:1});
                if(r.status()===409)assert.equal((await post('delete',tmp,{revision:2})).status(),200);
            }
        }
        console.log('Overlay, recursive child, chart, pivot, stamp, cycle OK');
        const first=await post('save',0,{definition,name:'QA history '+Date.now()});
        assert.equal(first.status(),200);
        const {id}=await first.json();
        let revision=1;
        try{
            assert.equal((await post('save',id,{revision,definition,name:'QA changed'})).status(),200);
            revision++;
            assert.equal((await post('restore',id,{revision:1,target:1})).status(),409);
            assert.equal((await post('pdf',id,{revision:1})).status(),409);
            await p.goto(url+'?lang=ja&app='+id,{waitUntil:'domcontentloaded'});
            await click('版履歴');
            p.once('dialog',d=>d.accept());
            await Promise.all([p.waitForEvent('framenavigated'),click('復元')]);
            await p.locator('#studio-data').waitFor({state:'attached'});
            const item=await p.locator('#studio-data').evaluate((n,id)=>JSON.parse(n.textContent).visible[id],id);
            revision=+item.revision;
            assert.equal(revision,3);
            assert.match(item.name,/^QA history/);
            p.on('console',msg=>{if(msg.type()==='error')console.log(msg.text().slice(0,150));});
            const local=base.includes('127.0.0.1');
            let attachment;
            const start=new Date(Date.now()+9*3600000).toISOString().slice(0,16);
            await p.getByText('予約出力',{exact:true}).click();
            await p.getByLabel('開始日時',{exact:true}).fill(start);
            await p.getByLabel('予約背景PDF',{exact:true}).setInputFiles(dir+'/'+baseSheet.name.slice(7)+'.pdf');
            await p.getByLabel('署名方式').selectOption('demo');
            if(local)await p.getByLabel('管理者本人の登録メールにPDFを添付').check();
            const queued=p.waitForResponse(r=>r.request().postData()?.includes('"action":"schedule"'));
            await click('予約登録');
            assert.equal((await queued).status(),200);
            if(base.includes('127.0.0.1')||process.env.STUDIO_WAIT_CRON){
                if(!base.includes('127.0.0.1')){
                    for(let n=0;n<22;n++){
                        const status=await (await post('jobStatus',id,{revision})).json();
                        if(status.job?.state==='ready') break;
                        assert.notEqual(status.job?.state,'failed');
                        await p.waitForTimeout(5000);
                    }
                }else
                attachment=await require('./mail-worker.cjs')();
                const scheduled=await post('fetchJob',id,{revision});
                assert.equal(scheduled.status(),200);
                const signed=dir+'/signed.pdf';
                require('fs').writeFileSync(signed,await scheduled.body());
                assert.match(execFileSync('pdfsig',['-nocert',signed]).toString(),/Signature is Valid/);
                assert.match(execFileSync('pdfimages',['-list',signed]).toString(),/1800/);
                if(local)assert.deepEqual(attachment,await scheduled.body());
                assert.equal((await scheduled.body()).toString('ascii',0,5),'%PDF-');
                assert.equal((await post('cancelJob',id,{revision})).status(),200);
                assert.equal((await post('fetchJob',id,{revision})).status(),404);
            }
            assert.equal((await (await post('history',id)).json()).history.length,2);
        } finally {
            assert.equal((await post('delete',id,{revision})).status(),200);
        }
        assert.deepEqual(errors,[]);
        console.log(base,'20 PDF, ZIP, version restore and conflict OK');
    } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
