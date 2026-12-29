const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const base = process.env.STUDIO_BASE || 'http://127.0.0.1:18941';
const local = base === 'http://127.0.0.1:18941';
assert(local || ['http://192.168.1.5/groupware','https://groupware.yuus-program.com'].includes(base));
const open = async (p,path) => {
    const r = await p.goto(base+path,{waitUntil:'domcontentloaded'});
    assert.equal(r.status(),200,path);
    assert.equal(p.url(),base+path);
    assert(!/Fatal error|Warning: |Uncaught PDO/.test(await p.innerText('body')));
};
const sql = q => {
    assert(local);
    return execFileSync('mariadb',['--no-defaults','-S','/tmp/gw-evolve-db/menu.sock','-BNr','ts_nav_test','-e',q],{encoding:'utf8'}).trim();
};
(async()=>{
    const b = await chromium.launch({channel:'chrome',headless:false});
    const errors=[];
    const login=async username=>{
        const p=await b.newPage();
        p.setDefaultTimeout(9000);
        p.on('pageerror',e=>errors.push(e.message));
        p.on('response',r=>{if(r.url().startsWith(base)&&r.status()>=400)errors.push([r.status(),r.url().split('?')[0]])});
        await open(p,'/login');
        await p.fill('#username',username);
        await p.fill('#password',process.env.STUDIO_TEST_PASSWORD);
        await p.click('button[type=submit]');
        await p.waitForURL(base+'/',{waitUntil:'commit'});
        return p;
    };
    try {
        const a=await login('admin');
        for(const path of ['/','/settings/menu','/preferences/menu','/webdatabase','/webdatabase/insights','/webdatabase/studio','/schedule/month','/workflow/requests']){
            await open(a,path);
            if(path.includes('/menu'))assert(await a.locator('#menu-order li').count()>8);
            if(path.endsWith('insights'))assert(await a.locator('#insight-filter').isVisible());
            if(path==='/')assert((await a.innerText('.gw-footer')).includes('1.8.0'));
        }
        if(local){
            await open(a,'/settings/menu?scope=org_1');
            await a.check('[name="pinned[]"][value=task]');
            await a.click('details.card summary >> nth=0');
            await a.fill('[name="width[today]"]','8');
            await a.fill('[name="height[today]"]','320');
            await a.click('details.card summary >> nth=1');
            await a.locator('[name^="folders["]').first().fill('Sales/Quotes');
            await a.click('button[value=save]');
            await a.waitForSelector('.alert-success');
            sql('REPLACE INTO user_organizations(user_id,organization_id,is_primary) VALUES(1,1,1)');
            await open(a,'/');
            assert.equal(await a.locator('#moduleList a').nth(1).getAttribute('href'),'/task');
            assert.equal(await a.locator('[data-widget=today]').evaluate(el=>getComputedStyle(el).height),'320px');
            assert(await a.locator('details summary').filter({hasText:'Quotes'}).count());
            await open(a,'/settings/menu?scope=org_1');
            a.once('dialog',d=>d.accept());
            await a.click('button[value=reset]');
            await a.waitForSelector('.alert-success');
            const u=await login(process.env.TEST_USER);
            for(const [p,uid] of [[a,1],[u,11],[await login(process.env.TEST_MANAGER),10]]){
                const api=async(method,path,data)=>{
                    const r=await p.request.fetch(base+'/api/visual-boards/'+path,{method,data,headers:{Accept:'application/json'}});
                    const j=await r.json();assert(j.success,JSON.stringify(j).slice(0,120));return j.data;
                };
                const {id}=await api('POST','boards',{owner_type:'user',owner_id:uid,name:'Portal QA',template_key:'blank'});
                await api('POST',id+'/sync',{nodes:[{title:'Changed'}]});
                assert.equal((await api('GET',id+'/data')).nodes[0].title,'Changed');
                await api('DELETE','boards/'+id);
                await open(p,'/webdatabase/insights');
                if(uid===1){
                    await p.selectOption('[name=source]','3');
                    await p.selectOption('[name=metric]','5');
                    await p.click('#insight-filter button');
                    await p.waitForURL(/metric=5/);
                    assert.equal(Number(await p.innerText('output')),20000);
                }
                await p.click('#insight-filter summary');
                await p.selectOption('[name=interval]','60');
                await p.fill('#save-insight [name=name]','View '+uid);
                await p.click('#save-insight button');
                await p.waitForURL(/insights\?id=\d+$/);
                const vid=Number(new URL(p.url()).searchParams.get('id'));
                assert.equal((await (p===a?u:a).request.get(p.url())).status(),404);
                await p.fill('#save-insight [name=name]','Edited '+uid);
                await p.click('#save-insight button');
                await p.waitForSelector('#insights aside a:text("Edited '+uid+'")');
                if(uid===1){
                    const savedURL=p.url();
                    assert.equal((await u.request.get(savedURL+'&summary=1')).status(),404);
                    await open(p,'/preferences/menu');
                    await p.check('#insight-options input[value="'+vid+'"]');
                    await p.click('button[value=save]');
                    await p.waitForSelector('.alert-success');
                    await open(p,'/');
                    await p.locator('[data-widget="insight-'+vid+'"] output').filter({hasText:'20000'}).waitFor();
                    await open(p,'/webdatabase/insights?id='+vid);
                }
                assert.equal(sql('SELECT revision FROM teamspace_insights WHERE id='+vid),'2');
                execFileSync('php',['-d','pdo_mysql.default_socket=/tmp/gw-evolve-db/menu.sock','-r',
                    'require "tests/bootstrap.php";exit(Services\\InsightWorker::process(Core\\Database::getInstance()));'],{cwd:'/tmp/ts-menu-check'});
                assert(['notify','skip'].includes(sql('SELECT state FROM teamspace_insights WHERE id='+vid)));
                p.once('dialog',d=>d.accept());
                await p.click('aside button[value=delete]');
                await p.waitForURL(base+'/webdatabase/insights');
                assert.equal(sql('SELECT COUNT(*) FROM teamspace_insights WHERE id='+vid),'0');
            }
        }
        assert.deepEqual(errors,[]);
        console.log(base,local?'Portal, 3-role visual boards and insights CRUD, worker OK':'8 live screens OK');
    } finally {await b.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
