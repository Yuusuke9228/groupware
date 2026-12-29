(() => {
    const byId = id => document.getElementById(id);
    const {catalog, installed, visible, uid, admin, create, token, en} = JSON.parse(byId('studio-data').textContent);
    const t = (ja, english) => en ? english : ja;
    const plugins = window.webdbPlugins || {};
    const apps = byId('apps'), commands = byId('commands'), tools = byId('tools');
    const output = byId('results'), error = byId('studio-error');
    const databases = Object.entries(catalog).map(([id,d]) => [+id,d.name]);
    const fields = db => Object.entries(catalog[db].fields).map(([id,f]) => [+id,f.name]);
    const element = (parent, tag, text='', className='') => {
        const el = document.createElement(tag);
        el.textContent = text;
        el.className = className;
        parent.append(el);
        return el;
    };
    const button = (parent,label,click,style='outline-primary') => {
        const el = element(parent,'button',label,'btn btn-sm btn-'+style);
        el.onclick = click;
        return el;
    };
    function select(parent,label,options,value,change) {
        const el = element(parent,'select','','form-select form-select-sm w-auto mw-100');
        el.setAttribute('aria-label',label);
        el.title = label;
        options.forEach(([id,name]) => el.add(new Option(name,id,false,String(id)===String(value))));
        el.onchange = () => change(el.value);
        return el;
    }
    function input(parent,label,value='') {
        const el = element(parent,'input','','form-control form-control-sm w-auto mw-100');
        el.placeholder = label;
        el.setAttribute('aria-label',label);
        el.value = value;
        return el;
    }
    function checkbox(parent,label,checked) {
        const wrap = element(parent,'label','','me-2');
        const el = element(wrap,'input','','form-check-input me-1');
        el.type = 'checkbox';
        el.checked = checked;
        wrap.append(label);
        return el;
    }
    async function renderBackground(file){
        if(!file)return [];
        if(file.size>10000000)throw Error(t('背景PDFは10MBまで','Maximum background PDF: 10 MB'));
        const lib=await import(BASE_PATH+'/js/vendor/studio-pdf.js');
        lib.GlobalWorkerOptions.workerSrc=BASE_PATH+'/js/vendor/studio-worker.js';
        const task=lib.getDocument({data:new Uint8Array(await file.arrayBuffer()),isEvalSupported:false,useWasm:false});
        try{
            const doc=await task.promise, images=[];
            if(doc.numPages>10)throw Error(t('背景は10ページまで','Maximum 10 background pages'));
            for(let i=1;i<=doc.numPages;i++){
                const page=await doc.getPage(i);
                const {width,height}=page.getViewport({scale:1});
                const viewport=page.getViewport({scale:1800/Math.max(width,height)});
                const canvas=document.createElement('canvas');
                canvas.width=Math.round(viewport.width);
                canvas.height=Math.round(viewport.height);
                await page.render({canvas,viewport}).promise;
                images.push(canvas.toDataURL('image/jpeg',0.89).split(',')[1]);
                canvas.width=0;
            }
            return images;
        }finally{await task.destroy();}
    }
    const designer = window.webdbLayout({element,button,input,select,checkbox,t,byId,admin,installed,token,create,visible});
    if (!databases.length) {
        error.textContent = t('先にデータベースを作成してください。','Create a database first.');
        return;
    }
    const fresh = () => ({db:databases[0][0],columns:fields(databases[0][0]).slice(1,4).map(f=>f[0])});
    let current, nodes, name, share, mode, group, metric, data, page, search, version=0;
    function invalidate() {
        ++version;
        data=null;
        designer.clear();
        tools.replaceChildren();
        output.replaceChildren();
        error.textContent='';
    }
    function load(id) {
        current=Object.hasOwn(visible,id) ? visible[id] : null;
        const def=current ? JSON.parse(current.definition) : {nodes:[fresh()]};
        nodes=def.nodes;
        designer.load(def);
        mode=def.mode || 'table';
        group=def.group || 0;
        metric=def.metric || 0;
        apps.replaceChildren();
        commands.replaceChildren();
        select(apps,t('保存済み','Saved apps'),[[0,t('新しいアプリ','New app')],...Object.values(visible).map(a=>[a.id,a.name])],id,load);
        name=input(apps,t('アプリ名','App name'),current?.name);
        name.maxLength=100;
        share=admin ? checkbox(apps,t('全体公開','Share with everyone'),+current?.shared===1) : null;
        button(commands,t('＋ 結合','+ Join'),()=>{
            if (nodes.length>=12) return;
            nodes.push({...fresh(),parent:nodes.length-1,kind:'key',left:0,right:0});
            design();
        });
        button(commands,t('実行','Run'),()=>request('run'),'primary');
        const own=+current?.owner_id===uid;
        if (create && (!current || own)) button(commands,t('保存','Save'),()=>request('save'));
        if (create && current) button(commands,t('複製保存','Save a copy'),()=>request('save',true));
        if(current) {
            const app=current;
            const post=(action,extra={})=>fetch(BASE_PATH+'/webdatabase/studio',{
                method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},
                body:JSON.stringify({action,token,id:+app.id,revision:+app.revision,...extra})
            });
            async function perform(fn){
                error.textContent='';
                try{await fn();}catch(e){error.textContent=e.message;}
            }
            const saved=JSON.parse(app.definition).report;
            if(saved?.free?saved.blocks?.length:saved?.columns?.length){
                const overlay=element(commands,'details');
                element(overlay,'summary',t('既存PDFに差し込み','Overlay onto PDF'));
                element(overlay,'small',t('同じ用紙サイズの1ページまたは同じページ数の原本を指定。端末内で合成します。','Use one matching page or a matching set. Processed locally.'));
                const file=input(overlay,t('背景PDF','Background PDF'));
                file.type='file';file.accept='application/pdf';
                button(overlay,t('差し込みPDF作成','Create merged PDF'),()=>perform(async()=>{
                    const original=file.files[0];
                    if(!original||original.size>10000000)throw Error(t('10MB以下のPDFを選択してください','Select a PDF up to 10 MB'));
                    const {PDFDocument}=window.PDFLib;
                    const bg=await PDFDocument.load(await original.arrayBuffer());
                    const res=await post('pdf');
                    if(!res.ok)throw Error((await res.json()).error);
                    const report=await PDFDocument.load(await res.arrayBuffer());
                    const merged=await PDFDocument.create();
                    if(bg.getPageCount()!==1&&bg.getPageCount()!==report.getPageCount())throw Error(t('ページ数が一致しません','Page count mismatch'));
                    for(const [i,page] of report.getPages().entries()){
                        const base=bg.getPage(bg.getPageCount()===1?0:i);
                        const {width,height}=page.getSize();
                        if(base.getRotation().angle||Math.abs(width-base.getWidth())>2||Math.abs(height-base.getHeight())>2)throw Error(t('用紙サイズまたは向きが違います','Page size or orientation mismatch'));
                        const out=merged.addPage([width,height]);
                        out.drawPage(await merged.embedPage(base),{width,height});
                        out.drawPage(await merged.embedPage(page),{width,height});
                    }
                    const a=document.createElement('a');
                    a.href=URL.createObjectURL(new Blob([await merged.save()],{type:'application/pdf'}));
                    a.download='merged-'+app.id+'.pdf';a.click();setTimeout(()=>URL.revokeObjectURL(a.href),30000);
                }));
                if(own&&create){
                    const area=element(commands,'details');
                    element(area,'summary',t('予約出力','Scheduled PDF'));
                    const help=t('日本時間・毎月は28日まで。保存し直すと予約は解除されます。結果は7日間保持。','Tokyo time. Monthly: days 1–28. Saving cancels the job. Results expire in seven days.');
                    element(area,'small',help);
                    const form=element(area,'div','','d-flex flex-wrap gap-2');
                    element(area,'small',t('予約背景PDFは画像化して保存。用紙比率を合わせ、毎回選び直してください（1ページ反復または出力と同じ枚数、最大10ページ）。','Background saved as images. Reselect when scheduling. Match aspect ratio; one repeating page or exact page count, up to 10.'));
                    const bg=input(form,t('予約背景PDF','Scheduled background PDF'));
                    bg.type='file';bg.accept='application/pdf';
                    const signature=admin?select(form,t('署名方式','Signature'),[['',t('署名なし','Unsigned')],['demo',t('デモ自己署名','Demo self-signed')],['certificate',t('設定済み証明書','Configured certificate')]],'',()=>{}):null;
                    if(admin)button(form,t('今すぐPDF出力（背景なし）','Export now without background'),()=>perform(async()=>{
                        const res=await post('pdf',{signature:signature.value});
                        if(!res.ok)throw Error((await res.json()).error);
                        const a=document.createElement('a');
                        a.download='report-'+app.id+'.pdf';
                        a.href=URL.createObjectURL(await res.blob());a.click();setTimeout(()=>URL.revokeObjectURL(a.href),30000);
                    }));
                    const start=input(form,t('開始日時','Start'));start.type='datetime-local';
                    const cadence=select(form,t('頻度','Frequency'),[['once',t('1回','Once')],['day',t('毎日','Daily')],['week',t('毎週','Weekly')],['month',t('毎月','Monthly')]],'once',()=>{});
                    const mail=admin?checkbox(form,t('管理者本人の登録メールにPDFを添付','Attach PDF to my administrator email'),false):null;
                    const status=element(area,'div');
                    const update=action=>perform(async()=>{
                        const res=await post(action,{start:start.value,cadence:cadence.value,mail:!!mail?.checked,signature:action==='schedule'?signature?.value:'',background:action==='schedule'?await renderBackground(bg.files[0]):[]});
                        const data=await res.json();
                        if(!res.ok)throw Error(data.error);
                        status.replaceChildren();
                        const j=data.job;
                        if(!j){status.textContent=t('予約なし','No schedule');return;}
                        if(mail)mail.checked=!!+j.mail_owner;
                        const state={mail_error:t('メール送信失敗','Mail failed'),ready:t('生成済','Generated'),pending:t('待機中','Waiting'),failed:t('失敗・再登録してください','Failed. Reschedule.')};
                        status.textContent=[state[j.state],j.signature_mode?signature?.querySelector('option[value="'+j.signature_mode+'"]')?.textContent:'',+j.background_pages?t('背景あり','Background set'):'',j.generated_at,j.next_run.startsWith('9999')?'':t('次回 ','Next ')+j.next_run].filter(Boolean).join(' / ');
                        if(+j.available)button(status,t('予約PDF取得','Download scheduled PDF'),()=>perform(async()=>{
                            const res=await post('fetchJob');
                            if(!res.ok||!res.headers.get('Content-Type')?.includes('application/pdf'))throw Error(t('取得失敗','Download failed'));
                            const a=document.createElement('a');a.download='scheduled-'+app.id+'.pdf';
                            a.href=URL.createObjectURL(await res.blob());a.click();setTimeout(()=>URL.revokeObjectURL(a.href),30000);
                        }));
                    });
                    button(form,t('予約登録','Schedule'),()=>update('schedule'));
                    button(form,t('状況更新','Refresh status'),()=>update('jobStatus'));
                    button(form,t('予約解除','Cancel schedule'),()=>{if(confirm(t('予約と結果を削除しますか？','Remove schedule and output?')))update('cancelJob');});
                    area.ontoggle=()=>{if(area.open)update('jobStatus');};
                }
                for(const kind of ['pdf','zip']){
                    button(commands,t('保存版・全件 ','All saved rows: ')+kind.toUpperCase(),()=>perform(async()=>{
                        const res=await post(kind);
                        if(!res.ok) throw Error((await res.json()).error);
                        if(!res.headers.get('Content-Type')?.includes('application/'+kind))throw Error(t('再ログインしてください','Sign in again'));
                        const link=document.createElement('a');
                        link.download='report-'+app.id+'.'+kind;
                        link.href=URL.createObjectURL(await res.blob());
                        link.click();
                        setTimeout(()=>URL.revokeObjectURL(link.href),30000);
                    }));
                }
            }
            if(own&&create){
                const history=element(commands,'div','','d-flex gap-2');
                button(commands,t('版履歴','History'),()=>perform(async()=>{
                    const res=await post('history'),payload=await res.json();
                    if(!res.ok)throw Error(payload.error);
                    history.replaceChildren();
                    if(!payload.history.length){history.textContent=t('履歴なし','No previous versions');return;}
                    const target=select(history,t('以前の版','Previous revision'),payload.history.map(h=>[h.revision,'v'+h.revision+' '+h.archived_at+' '+h.name]),0,()=>{});
                    button(history,t('復元','Restore'),()=>perform(async()=>{
                        if(!confirm(t('未保存の変更を破棄し、以前の版を復元しますか？','Discard unsaved changes and restore this version?')))return;
                        const res=await post('restore',{target:+target.value});
                        if(!res.ok)throw Error((await res.json()).error);
                        location.assign(BASE_PATH+'/webdatabase/studio?app='+app.id);
                    }));
                }));
            }
        }
        if (own) button(commands,t('削除','Delete'),()=>{
            if (confirm(t('アプリを削除しますか？','Delete this app?'))) request('delete');
        },'outline-danger');
        design();
        if (current) request('run');
    }
    function design() {
        invalidate();
        const box=byId('nodes');
        box.replaceChildren();
        nodes.forEach((n,i)=>{
            const row=element(box,'div','','border-top mt-3 pt-3');
            const bar=element(row,'div','','d-flex flex-wrap gap-2 align-items-center mb-2');
            element(bar,'strong','#'+(i+1));
            if (i) {
                select(bar,t('親','Parent'),nodes.slice(0,i).map((p,k)=>[k,'#'+(k+1)+' '+catalog[p.db].name]),n.parent,v=>{
                    n.parent=+v; n.left=0; design();
                });
            }
            select(bar,t('データベース','Database'),databases,n.db,v=>{
                n.db=+v; delete n.filter; n.columns=[]; n.right=0;
                nodes.filter(child=>child.parent===i).forEach(child=>child.left=0);
                design();
            });
            if (i) {
                select(bar,t('結合方法','Join type'),[['key',t('値が一致','Matching keys')],['forward',t('関連先','Forward')],['reverse',t('逆参照','Reverse')]],n.kind,v=>{
                    n.kind=v; n.left=n.right=0; design();
                });
                const parent=nodes[n.parent].db;
                for (const [side,db,other] of [['left',parent,n.db],['right',n.db,parent]]) {
                    if ((side==='left' && n.kind==='reverse') || (side==='right' && n.kind==='forward')) continue;
                    const options=fields(db).filter(([k])=>n.kind==='key'||+catalog[db].fields[k].target===other);
                    if (!options.some(([k])=>k===n[side])) n[side]=options[0]?.[0] ?? null;
                    if (!options.length) element(bar,'span',t('対応する関連フィールドがありません','No matching relation'),'text-danger');
                    else select(bar,catalog[db].name,options.map(([k,label])=>[k,(side==='left'?'#'+(n.parent+1):'#'+(i+1))+' '+label]),n[side],v=>{n[side]=+v;invalidate();});
                }
                checkbox(bar,t('一致必須','Require match'),n.required).onchange=e=>{n.required=e.target.checked;invalidate();};
                if (i===nodes.length-1) button(bar,t('段を外す','Remove step'),()=>{nodes.pop();design();},'outline-secondary');
            }
            const filter=element(row,'div','','d-flex gap-2 flex-wrap mb-2');
            select(filter,t('条件','Filter'),[['',t('条件なし','No filter')],...fields(n.db)],n.filter?.field??'',v=>{
                n.filter=v===''?null:{field:+v,op:'=',value:''};
                design();
            });
            if (n.filter) {
                select(filter,t('比較','Operator'),[['=','='],['<>','≠'],['contains',t('含む','Contains')],['>=','≥'],['<=','≤']],n.filter.op,v=>{n.filter.op=v;invalidate();});
                input(filter,t('比較する値','Value'),n.filter.value).oninput=e=>{n.filter.value=e.target.value;invalidate();};
            }
            element(row,'span',t('表示列  ID ＋ ','Columns  ID + '),'small text-muted');
            fields(n.db).slice(1).forEach(([id,label])=>{
                checkbox(row,label,n.columns.includes(id)).onchange=e=>{
                    n.columns=e.target.checked ? [...n.columns,id] : n.columns.filter(c=>c!==id);
                    invalidate();
                };
            });
        });
    }
    async function request(action,copy=false) {
        const seq=++version;
        error.textContent='';
        const buttons=Array.from(commands.querySelectorAll('button'));
        buttons.forEach(b=>b.disabled=true);
        try {
            const response=await fetch(BASE_PATH+'/webdatabase/studio',{
                method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},
                body:JSON.stringify({action,token,name:name.value,shared:!!share?.checked,
                    id:copy?0:Number(current?.id||0),revision:current?.revision,definition:{nodes,mode,group,metric,...designer.save()}})
            });
            const result=await response.json();
            if (!response.ok) throw Error(result.error);
            if (action!=='run') {
                location.assign(BASE_PATH+'/webdatabase/studio?app='+result.id);
                return;
            }
            if (seq!==version) return;
            data=result; page=0;
            tools.replaceChildren();
            const choices=[['table',t('一覧','Table')],['tree',t('階層','Hierarchy')],...Object.entries(plugins).map(([k,p])=>[k,p.label(en)])];
            if (!choices.some(([k])=>k===mode)) mode='table';
            select(tools,t('表示','View'),choices,mode,v=>{mode=v;page=0;render();});
            search=input(tools,t('結果を検索','Search results'));
            search.oninput=()=>{page=0;render();designer.preview();};
            const columns=data.labels.map((s,i)=>[i,s]);
            if (!columns[group]) group=0;
            if (!columns[metric]) metric=0;
            select(tools,t('分類','Group by'),columns,group,v=>{group=+v;page=0;render();});
            select(tools,t('集計対象','Measure'),columns,metric,v=>{metric=+v;render();});
            button(tools,'CSV',download);
            designer.open({nodes,catalog,data,filtered,refresh:()=>request('run')});
            render();
        } catch (e) {
            if (seq===version) error.textContent=e.message;
        } finally {
            buttons.forEach(b=>b.disabled=false);
        }
    }
    function filtered() {
        const q=search.value.toLowerCase();
        return data.rows.filter(row=>row.some(v=>String(v??'').toLowerCase().includes(q)));
    }
    function download() {
        const quote=v=>'"'+String(v??'').replace(/^(?=\s*[=+@-])/,"'").replaceAll('"','""')+'"';
        const csv=[data.labels,...filtered()].map(row=>row.map(quote).join(',')).join('\r\n');
        const a=document.createElement('a');
        a.href=URL.createObjectURL(new Blob(['\ufeff',csv],{type:'text/csv'}));
        a.download='webdb.csv'; a.click();
        setTimeout(()=>URL.revokeObjectURL(a.href),1000);
    }
    function render() {
        output.replaceChildren();
        let rows=filtered(), labels=data.labels;
        if (Object.hasOwn(plugins,mode)) {
            ({rows,labels}=plugins[mode].run({rows,labels,group,metric,en}));
        }
        const nav=element(output,'div','','d-flex gap-2 align-items-center mb-2');
        button(nav,'‹',()=>{page--;render();}).disabled=!page;
        element(nav,'span',(rows.length?page*50+1:0)+'–'+Math.min(rows.length,page*50+50)+' / '+rows.length);
        button(nav,'›',()=>{page++;render();}).disabled=(page+1)*50>=rows.length;
        const slice=rows.slice(page*50,page*50+50);
        if (mode==='tree') {
            const branches=new Map();
            for (const row of slice) {
                let offset=0;
                const paths=[];
                nodes.forEach((n,i)=>{
                    const values=row.slice(offset,offset+1+n.columns.length);
                    offset+=values.length;
                    if (values[0]==null) return;
                    const key=(i?paths[n.parent].key:'')+'/'+i+':'+values[0];
                    if (!branches.has(key)) {
                        const el=element(i?paths[n.parent].el:output,'details','','ms-3 border-start ps-2 py-1');
                        el.open=true;
                        const summary=element(el,'summary',catalog[n.db].name+' · '+values.slice(1).join(' / '));
                        element(summary,'a','#'+values[0],'ms-2').href=BASE_PATH+'/webdatabase/view/'+n.db+'/'+values[0];
                        branches.set(key,{key,el});
                    }
                    paths[i]=branches.get(key);
                });
            }
            return;
        }
        const table=element(output,'table','','table table-hover text-nowrap');
        const head=element(element(table,'thead','','table-light sticky-top'),'tr');
        labels.forEach(l=>element(head,'th',l));
        const body=element(table,'tbody');
        slice.forEach(row=>{
            const tr=element(body,'tr');
            row.forEach(v=>element(tr,'td',v??''));
        });
    }
    load(new URLSearchParams(location.search).get('app')||0);
})();
