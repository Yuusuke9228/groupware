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
            if(report.free) await p.pdf({path:file,preferCSSPageSize:true});
            else await download('PDF',file);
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
        const definition=JSON.parse(sales.definition);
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
            const start=new Date(Date.now()+9*3600000).toISOString().slice(0,16);
            assert.equal((await post('schedule',id,{revision,start,cadence:'once'})).status(),200);
            if(base.includes('127.0.0.1')||process.env.STUDIO_WAIT_CRON){
                if(!base.includes('127.0.0.1')){
                    for(let n=0;n<22;n++){
                        const status=await (await post('jobStatus',id,{revision})).json();
                        if(status.job?.state==='ready') break;
                        assert.notEqual(status.job?.state,'failed');
                        await p.waitForTimeout(5000);
                    }
                }else
                execFileSync('php',['-d','pdo_mysql.default_socket=/tmp/gw-evolve-db/mysql.sock','scripts/process_studio_reports.php']);
                const scheduled=await post('fetchJob',id,{revision});
                assert.equal(scheduled.status(),200);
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
