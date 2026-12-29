// Disposable fixture only. Uses the isolated MariaDB socket; never point at a shared server.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const sql=q=>execFileSync('mariadb',['--no-defaults','-S','/tmp/gw-evolve-db/mysql.sock','-BNr','g_session','-e',q],{encoding:'utf8'}).trim();
const base='http://127.0.0.1:18941';
const types='text textarea number date datetime select radio checkbox file user organization relation lookup calc url email phone currency percent auto_number'.split(' ');
(async()=>{
    const browser=await chromium.launch({channel:'chrome',headless:false});
    const stamp=Date.now();
    const users=[];
    const login=async name=>{
        const p=await browser.newPage();
        p.setDefaultTimeout(8000);
        await p.goto(base+'/login',{waitUntil:'domcontentloaded'});
        await p.fill('#username',name);
        await p.fill('#password',process.env.STUDIO_TEST_PASSWORD);
        await p.click('button[type=submit]');
        await p.waitForURL(base+'/',{waitUntil:'commit'});
        return p;
    };
    const api=async(p,method,path,data,code=200)=>{
        const res=await p.request.fetch(base+'/api/webdatabase'+path,{method,data,headers:{Accept:'application/json'}});
        assert.equal(res.status(),code,method+' '+path+' got '+res.status()+' '+(await res.text()).slice(0,160));
        if(code!==200)return;
        const result=await res.json();
        assert.ok(result.success,result.error);return result.data;
    };
    const facility=Number(sql("INSERT INTO facilities(name,created_at) VALUES ('QA"+stamp+"',NOW()); SELECT LAST_INSERT_ID();"));
    let template;
    async function exercise(page,role,uid) {
        const request=async(method,path,data,deny=false)=>{
            const response=await page.request.fetch(base+'/api/'+path,{method,data,headers:{Accept:'application/json'}});
            const obj=await response.json();
            if(deny) {assert.equal(response.status(),403,path);return;}
            assert.equal(obj.success,true,role+' '+method+' '+path+' '+JSON.stringify(obj.error||obj.validation));
            return obj.data;
        };
        const name='QA'+stamp+role;
        const empty=await page.request.post(base+'/api/daily-report/template',{data:{title:name},headers:{Accept:'application/json'}});
        assert.equal(empty.status(),400);
        const templateData={title:name,content:'QA',sections:[{title:'Overview'}]};
        const tid=Number((await request('POST','daily-report/template',templateData)).id);
        await request('POST','daily-report/template/'+tid,{...templateData,title:name+' updated'});
        assert.equal(sql('SELECT title FROM daily_report_templates WHERE id='+tid),name+' updated');
        await request('DELETE','daily-report/template/'+tid);
        assert.equal(sql('SELECT COUNT(*) FROM daily_report_templates WHERE id='+tid),'0');
        const goal={target_month:'2088-05',target_amount:1200,memo:name};
        await request('POST','daily-report/targets',goal);
        await request('POST','daily-report/targets',{...goal,target_amount:3200});
        const gid=Number(sql("SELECT id FROM daily_report_monthly_targets WHERE user_id="+uid+" AND memo='"+name+"' AND target_amount=3200"));
        assert(gid);
        await request('DELETE','daily-report/targets/'+gid);
        assert.equal(sql('SELECT COUNT(*) FROM daily_report_monthly_targets WHERE id='+gid),'0');
        const master='daily-report/master/industry';
        if(role==='admin'){
            const mid=Number((await request('POST',master,{name})).id);
            await request('POST',master,{id:mid,name:name+' updated'});
            assert.equal(sql('SELECT name FROM daily_report_industries WHERE id='+mid),name+' updated');
            await request('DELETE',master+'/'+mid);
            assert.equal(sql('SELECT COUNT(*) FROM daily_report_industries WHERE id='+mid),'0');
        }else await request('POST',master,{name},true);
        const unique=await request('GET','organizations/check-code?code='+name);
        assert.equal(unique.unique,true);
        for(const path of ['schedule/day','schedule/week','schedule/month','schedule/organization-week','schedule/organization-day','schedule/organization-month','notifications/unread','home/unread-counts','messages/unread-count','chat/unread-count','active-users','organizations/tree']){
            const response=await page.request.get(base+'/api/'+path,{headers:{Accept:'application/json'}});
            assert.equal(response.status(),200,path);
            assert.ok(await response.json(),path);
        }
        for(const [path,body] of [
            ['organizations',{name,code:name}],
            ['users',{username:name,email:name+'@example.invalid',first_name:'QA',last_name:'Test',display_name:name,password:'Qa!0'+require('node:crypto').randomUUID()}]
        ]) {
            if(role!=='admin'){
                await request('POST',path,body,true);
                await request('POST',path+'/1',{name},true);
                await request('DELETE',path+'/1',undefined,true);
                continue;
            }
            const id=Number((await request('POST',path,body)).id);
            await request('GET',path+'/'+id);
            await request('POST',path+'/'+id,path==='users'?{display_name:'QA revised'}:{name:'QA revised',code:name});
            await request('DELETE',path+'/'+id);
        }
        if(role!=='admin')await request('POST','settings/process-email-queue',{},true);
        else{
            const payload={title:name,url:'https://example.invalid/'};
            const link=await request('POST','settings/portal-links',payload);
            await request('POST','settings/portal-links/'+link.id,{...payload,title:name+' revised'});
            await request('DELETE','settings/portal-links/'+link.id);
        }
        if(role!=='admin')await request('POST','task/boards',{name,owner_type:'user',owner_id:1},true);
        for(const [path,body] of [
            ['task/boards',{name,owner_type:'user',owner_id:uid}],
            ['schedule',{title:name,start_time:'2031-01-07 08:00:00',end_time:'2031-01-07 09:00:00'}],
            ['daily-report',{title:name,content:'QA',status:'draft',report_date:'2031-01-07'}]
        ]){
            const id=Number((await request('POST',path,body)).id);
            assert.ok(id);
            if(path==='task/boards'){
                const list=await request('POST','task/lists',{board_id:id,name});
                const lp='task/lists/'+list.id;
                await request('GET',lp);
                await request('POST',lp,{name:name+' revised'});
                await request('POST',lp+'/order',{position:1});
                const card=await request('POST','task/cards',{list_id:list.id,title:name});
                const cp='task/cards/'+card.id;
                await request('GET',cp);
                await request('POST',cp,{title:name+' revised'});
                await request('POST',cp+'/order',{list_id:list.id,position:1});
                await request('POST',cp+'/comments',{comment:name});
                const check=await request('POST',cp+'/checklists',{title:name});
                const path='task/checklists/'+check.id;
                const updated=await request('POST',path+'/items',{content:name});
                const item='task/checklist-items/'+updated.items[0].id;
                await request('POST',item,{is_checked:true});
                await request('DELETE',item);
                await request('DELETE',path);
                await request('DELETE',cp);
                await request('DELETE',lp);
            }
            if(path==='daily-report')await request('POST',path+'/'+id+'/comment',{comment:name});
            if(path==='daily-report')assert.equal((await page.request.get(base+'/daily-report/view/'+id)).status(),200);
            else await request('GET',path+'/'+id+(path==='task/boards'?'/summary':''));
            await request('POST',path+'/'+id,{...body,[path==='task/boards'?'name':'title']:name+' revised'});
            await request('DELETE',path+'/'+id);
        }
        if(role==='admin') template=(await request('POST','workflow/templates',{name,status:'active',description:'QA'})).id;
        else await request('POST','workflow/templates',{name},true);
        for(const [child,table,col,payload] of [
            ['form-fields','workflow_form_definitions','label',{field_id:'demo',field_type:'text',label:'Test'}],
            ['route-steps','workflow_route_definitions','step_name',{step_number:1,step_name:'Test',approver_type:'user',approver_id:1}]
        ]) {
            const prefix='workflow/templates/'+template+'/'+child;
            if(role!=='admin'){await request('POST',prefix,payload,true);continue;}
            const cid=Number((await request('POST',prefix,payload)).id);
            await request('POST',prefix+'/'+cid,{...payload,[col]:'Updated'});
            assert.equal(sql('SELECT '+col+' FROM '+table+' WHERE id='+cid),'Updated');
            const bad=await page.request.delete(base+'/api/workflow/templates/99999999/'+child+'/'+cid);
            assert.equal(bad.status(),404);
            await request('DELETE',prefix+'/'+cid);
            assert.equal(sql('SELECT COUNT(*) FROM '+table+' WHERE id='+cid),'0');
        }
        const wf={title:name,template_id:template,status:'draft',form_data:{}};
        const req=await request('POST','workflow/requests',wf);
        await request('GET','workflow/requests/'+req.id);
        await request('POST','workflow/requests/'+req.id,{...wf,title:name+' updated'});
        await request('DELETE','workflow/requests/'+req.id);
        assert.equal(sql('SELECT status FROM workflow_requests WHERE id='+Number(req.id)),'cancelled');
        const approval=Number((await request('POST','workflow/requests',wf)).id);
        sql("UPDATE workflow_requests SET status='pending',current_step=1 WHERE id="+approval+
            ";INSERT INTO workflow_approvals(request_id,step_number,approver_id) VALUES("+approval+",1,"+uid+")");
        const approved=await page.request.post(base+'/api/workflow/requests/'+approval+'/approve',{headers:{Accept:'application/json'},data:{action:'approved',comment:'QA'}});
        assert.equal((await approved.json()).success,true);
        const stored=Number(sql('SELECT OCTET_LENGTH(content) FROM workflow_final_pdfs WHERE request_id='+approval));
        assert.ok(stored>1000,'missing snapshot');
        const final=await page.request.get(base+'/api/workflow/requests/'+approval+'/export/pdf');
        assert.equal((await final.body()).length,stored);
        const msg=await request('POST','messages/send',{subject:name,body:'本文',recipients:[uid]});
        await request('POST','messages/'+msg.id+'/read',{});
        await request('POST','messages/'+msg.id+'/star',{});
        await request('DELETE','messages/'+msg.id);
        const post=async(source,path,form)=>{
            await page.goto(base+source,{waitUntil:'domcontentloaded'});
            const csrf_token=await page.locator('[name=csrf_token]').first().inputValue();
            const response=await page.request.post(base+path,{form:{...form,csrf_token},maxRedirects:0});
            assert.equal(response.status(),302,path);
        };
        const peer=uid===1?Number(sql("SELECT id FROM users WHERE status='active' AND id<>1 LIMIT 1")):1;
        await post('/chat','/chat/rooms/create',{room_name:name,member_user_ids:peer});
        const room=Number(sql("SELECT id FROM chat_rooms WHERE name='"+name+"'"));
        assert.ok(room,'chat create');
        try{
            await post('/chat?room_id='+room,'/chat/rooms/'+room+'/update',{room_name:name+'new',member_user_ids:peer});
            assert.equal(sql('SELECT name FROM chat_rooms WHERE id='+room),name+'new');
            await post('/chat?room_id='+room,'/chat/rooms/'+room+'/message',{message_text:name});
            assert.equal(sql('SELECT message_text FROM chat_messages WHERE room_id='+room+' ORDER BY id DESC LIMIT 1'),name);
            assert.equal((await page.request.get(base+'/api/chat/rooms/'+room+'/messages')).status(),200);
        }finally{sql('DELETE FROM chat_rooms WHERE id='+room);}
        const cal='/integrations/calendar-subscriptions';
        const sub={name,source_url:'https://example.invalid/qa.ics',is_enabled:'0'};
        await post('/integrations',cal,sub);
        const sid=Number(sql("SELECT id FROM calendar_import_subscriptions WHERE name='"+name+"' AND user_id="+uid));
        assert.ok(sid,'subscription create');
        await post('/integrations',cal+'/'+sid+'/update',{...sub,name:name+'new'});
        assert.equal(sql('SELECT name FROM calendar_import_subscriptions WHERE id='+sid),name+'new');
        await post('/integrations',cal+'/'+sid+'/delete',{});
        assert.equal(sql('SELECT COUNT(*) FROM calendar_import_subscriptions WHERE id='+sid),'0');
        await page.goto(base+'/file-share/upload',{waitUntil:'domcontentloaded'});
        const csrf_token=await page.locator('[name=csrf_token]').first().inputValue();
        const upload=await page.request.post(base+'/file-share/upload',{multipart:{
            csrf_token,title:name,create_public_link:'0',file:{name:'qa.txt',mimeType:'text/plain',buffer:Buffer.from(name)}
        },maxRedirects:0});
        assert.equal(upload.status(),302);
        const did=Number(sql("SELECT id FROM drive_items WHERE title='"+name+"' AND created_by="+uid));
        assert.ok(did,'drive upload');
        assert.equal(await (await page.request.get(base+'/file-share/download/'+did)).text(),name);
        await post('/file-share/upload','/file-share/file/'+did+'/delete',{});
        assert.equal(sql('SELECT COUNT(*) FROM drive_items WHERE deleted_at IS NULL AND id='+did),'0');
        console.log(role,'final approval PDF, chat, calendar feed and drive OK');
        await post('/bulletin/create','/bulletin',{title:name,body:'QA',category_id:''});
        const bid=Number(sql("SELECT id FROM bulletin_posts WHERE title='"+name+"'"));
        assert.ok(bid);
        await post('/bulletin/'+bid+'/edit','/bulletin/'+bid+'/update',{title:name+'new',body:'QA',category_id:''});
        assert.equal(sql('SELECT title FROM bulletin_posts WHERE id='+bid),name+'new');
        assert.equal((await page.request.post(base+'/bulletin/'+bid+'/delete',{form:{}})).status(),403);
        await post('/bulletin/'+bid,'/bulletin/'+bid+'/comment',{body:'comment'});
        assert.equal(sql('SELECT count(*) FROM bulletin_comments WHERE post_id='+bid),'1');
        await post('/bulletin/'+bid,'/bulletin/'+bid+'/delete',{});
        assert.equal(sql('SELECT count(*) FROM bulletin_posts WHERE id='+bid),'0');
        await post('/files/folder/create','/files/folder',{name});
        const folder=Number(sql("SELECT id FROM file_folders WHERE name='"+name+"'"));
        assert.ok(folder);
        await post('/files/folder/create','/files/folder/'+folder+'/update',{name:name+'new'});
        assert.equal(sql('SELECT name FROM file_folders WHERE id='+folder),name+'new');
        await post('/files/folder/create','/files/folder/'+folder+'/delete',{});
        assert.equal(sql('SELECT count(*) FROM file_folders WHERE id='+folder),'0');
        await post('/address-book/create','/address-book/store',{name});
        const contact=Number(sql("SELECT id FROM address_book WHERE name='"+name+"'"));
        assert.ok(contact);
        await post('/address-book/edit/'+contact,'/address-book/update/'+contact,{name:name+'new'});
        assert.equal(sql('SELECT name FROM address_book WHERE id='+contact),name+'new');
        await post('/address-book','/address-book/delete/'+contact,{});
        assert.equal(sql('SELECT count(*) FROM address_book WHERE id='+contact),'0');
        await post('/facility/create','/facility/store',{facility_id:facility,title:name,start_time:'2031-01-05T10:00',end_time:'2031-01-05T11:00'});
        const booking=Number(sql("SELECT id FROM facility_reservations WHERE title='"+name+"'"));
        assert.ok(booking);
        await post('/facility/create','/facility/delete/'+booking,{});
        assert.equal(sql('SELECT count(*) FROM facility_reservations WHERE id='+booking),'0');
        console.log(role,'contacts and facilities OK');
        console.log(role,'workflow messages bulletin folders OK');
        console.log(role,'users organizations schedule task daily-report OK');
    }
    let db;
    try {
        const p=await login('admin');
        await exercise(p,'admin',1);
        db=Number((await api(p,'POST','',{name:'E2E '+stamp,is_public:0})).id);
        const ids={};
        for(const type of types) {
            const data={database_id:db,name:type,type};
            if(['select','radio','checkbox'].includes(type))data.options=JSON.stringify([{label:'Alpha',value:'A'},{label:'Beta',value:'B'}]);
            if(type==='relation')Object.assign(data,{relation_database_id:1,relation_field_id:1,relation_type:'one_to_one'});
            if(type==='lookup')Object.assign(data,{lookup_relation_field_id:ids.relation,lookup_target_field_id:1});
            if(type==='calc')data.calc_formula='{number}*{currency}';
            ids[type]=Number((await api(p,'POST','/'+db+'/fields',data)).id);
        }
        await p.goto(base+'/webdatabase/studio?lang=ja',{waitUntil:'domcontentloaded'});
        await p.getByLabel('データベース',{exact:true}).selectOption(String(db));
        const click=name=>p.getByRole('button',{name,exact:true}).click();
        await click('実行');
        await p.locator('#layout-panel summary').first().click();
        for(const type of types)await click('＋ '+type);
        const field=k=>p.locator('#studio-'+ids[k]);
        for(const [k,v] of Object.entries({text:'sample',textarea:'本文',number:'3',date:'2026-01-01',datetime:'2026-01-01T10:00',url:'https://example.org',email:'qa@example.org',phone:'0123',currency:'100',percent:'5'}))await field(k).fill(v);
        for(const k of ['select','user','organization','relation'])await field(k).selectOption(k==='select'?'A':'1');
        for(const k of ['radio','checkbox'])await p.locator('#layout-panel input[type='+k+'][value=A]').check();
        const file=async name=>field('file').setInputFiles({name,mimeType:'text/plain',buffer:Buffer.from('demo attachment')});
        const save=()=>Promise.all([p.waitForResponse(r=>r.url().endsWith('/studio')&&r.request().method()==='POST'),click('新規登録')]).then(a=>a[0]);
        await file('bad.php');assert.equal((await save()).status(),422);
        await file('demo.txt');
        const saved=await (await save()).json();
        assert.ok(saved.success,JSON.stringify(saved));
        const rid=Number(saved.data.id);
        const cells=Object.fromEntries(sql('SELECT field_id,value FROM web_database_record_data WHERE record_id='+rid).split('\n').map(s=>s.split('\t')));
        assert.equal(Object.keys(cells).length,20);
        assert.equal(cells[ids.lookup],'青空商事');
        assert.equal(cells[ids.calc],'300');
        assert.match(cells[ids.auto_number],/^R\d+$/);
        const info=JSON.parse(sql('SELECT file_info FROM web_database_record_data WHERE record_id='+rid+' AND field_id='+ids.file));
        const read=await p.request.get(base+'/'+info.path);
        assert.equal(await read.text(),'demo attachment');
        console.log('20 fields, lookup, calculation, upload and download OK');
        const definition={nodes:[{db,columns:[ids.text,ids.number]}],report:{title:'QA',group:'0-'+db+'-0',columns:[
            {key:'0-'+db+'-'+ids.text,label:'Text',format:'text',band:'line'},
            {key:'0-'+db+'-'+ids.number,label:'Count',format:'number',band:'line',sum:true}
        ]}};
        async function reportClient(page) {
            const token=await page.locator('#studio-data').evaluate(n=>JSON.parse(n.textContent).token);
            return async(action,id,code=200,params={})=>{
                const res=await page.request.post(base+'/webdatabase/studio',{data:{action,id,token,definition,revision:1,name:'Report QA '+stamp,...params}});
                assert.equal(res.status(),code,action+' '+id+' '+res.status());
                return res;
            };
        }
        const root=await reportClient(p);
        const foreign=(await (await root('save',0,200,{shared:true})).json()).id;
        try {
        for(const role of ['manager','user']) {
            const name='qa'+stamp+role;
            const uid=Number(sql("INSERT INTO users(username,password,email,first_name,last_name,display_name,role,status) SELECT '"+name+"',password,'"+name+"@example.org','demo','qa','qa','"+role+"','active' FROM users WHERE id=1;SELECT LAST_INSERT_ID();"));
            users.push(uid);
            const actor=await login(name);
            await exercise(actor,role,uid);
            const task=async(path,data,method='POST')=>{
                const r=await p.request.fetch(base+'/api/task/'+path,{method,data,headers:{Accept:'application/json'}});
                assert.equal(r.status(),200,path);
                return (await r.json()).data;
            };
            const board=await task('boards',{name,owner_type:'user',owner_id:1});
            try{
                const list=await task('lists',{board_id:board.id,name});
                const card=await task('cards',{list_id:list.id,title:name});
                const check=await task('cards/'+card.id+'/checklists',{title:name});
                const updated=await task('checklists/'+check.id+'/items',{content:name});
                const item=Number(updated.items[0].id);
                const r=await actor.request.post(base+'/api/task/checklist-items/'+item,{data:{is_checked:true},headers:{Accept:'application/json'}});
                assert.equal(r.status(),403);
                assert.equal(sql('SELECT is_checked FROM task_checklist_items WHERE id='+item),'0');
            }finally{await task('boards/'+board.id,undefined,'DELETE');}
            await actor.goto(base+'/webdatabase/studio',{waitUntil:'domcontentloaded'});
            const token=await actor.locator('#studio-data').evaluate(n=>JSON.parse(n.textContent).token);
            assert.equal((await actor.request.post(base+'/webdatabase/studio',{data:{action:'plugins',token,approved:{}}})).status(),403);
            const report=await reportClient(actor);
            const path='/record/'+db;
            const fields={[ids.text]:'ok',[ids.number]:'2',[ids.currency]:'5'};
            for(const grant of ['none','view','edit','admin']) {
                if(grant!=='none')sql("REPLACE INTO web_database_permissions(database_id,target_type,target_id,permission_level) VALUES("+db+",'user',"+uid+",'"+grant+"')");
                await report('pdf',foreign,403,{signature:'demo'});
                for(const action of ['delete','save','history','restore','jobStatus','schedule','cancelJob','fetchJob']) await report(action,foreign,403);
                await report('pdf',foreign,grant==='none'?403:200);
                await report('zip',foreign,grant==='none'?403:200);
                if(grant==='none')await report('save',0,422);
                else{
                    const own=(await (await report('save',0)).json()).id;
                    await report('save',own,200,{name:'Revised'});
                    await report('restore',own,200,{revision:2,target:1});
                    await report('pdf',own,200,{revision:3});
                    await report('delete',own,200,{revision:3});
                    await report('history',own,403);
                }
                const denied=grant==='none'?404:403;
                await api(actor,'GET','/'+db+'/records',undefined,grant==='none'?404:200);
                assert.equal((await actor.request.get(base+'/'+info.path)).status(),grant==='none'?404:200);
                const allowed=['edit','admin'].includes(grant);
                const id=allowed?(await api(actor,'POST',path,{fields})).id:rid;
                if(!allowed)await api(actor,'POST',path,{fields},denied);
                await api(actor,'POST',path+'/'+id,{fields},allowed?200:denied);
                await api(actor,'DELETE',path+'/'+id,undefined,allowed?200:denied);
                await api(actor,'POST','/'+db,{name:'QA '+stamp},grant==='admin'?200:denied);
                console.log(role,grant,'CRUD OK');
            }
        }
        } finally {await root('delete',foreign);}
    } finally {
        sql('DELETE FROM facilities WHERE id='+facility);
        if(db)sql('DELETE FROM web_databases WHERE id='+db);
        if(template)sql('DELETE FROM workflow_requests WHERE template_id='+Number(template)+'; DELETE FROM workflow_templates WHERE id='+Number(template));
        sql("DELETE FROM messages WHERE subject LIKE 'QA"+stamp+"%'");
        if(users.length)sql('DELETE FROM users WHERE id IN ('+users.join(',')+')');
        await browser.close();
    }
})().catch(e=>{console.error(e);process.exitCode=1;});
