window.webdbLayout = ({element:el,button,input,select,checkbox,t,byId,admin,installed,token,create,visible}) => {
    const panel=byId('layout-panel');
    const row=p=>el(p,'div','','d-flex flex-wrap gap-2 align-items-center mb-2');
    function section(parent,title,open=false) {
        const box=el(parent,'details','','card p-3 mb-3');
        box.open=open;
        el(box,'summary',title,'fw-bold text-primary');
        return el(box,'div','','mt-3');
    }
    if (admin) {
        const box=section(byId('plugin-panel'),t('プラグイン管理','Plugin manager'));
        el(box,'p',t('承認したコードは画面と同じ権限で実行されます。更新時は再承認が必要です。','Approved scripts run with page privileges. Review updates before enabling.'));
        const checks=Object.entries(installed).map(([file,{hash,enabled}])=>{
            const line=row(box);
            const check=checkbox(line,file,enabled);
            el(line,'code',hash,'text-break');
            return {file,hash,check};
        });
        const status=el(box,'p','','text-danger');
        button(box,t('適用','Apply'),async()=>{
            try {
                const approved=Object.fromEntries(checks.filter(c=>c.check.checked).map(c=>[c.file,c.hash]));
                const res=await fetch(BASE_PATH+'/webdatabase/studio',{method:'POST',headers:{'Content-Type':'application/json'},
                    body:JSON.stringify({action:'plugins',token,approved})});
                if (!(await res.json()).success) throw Error(t('設定失敗','Update failed'));
                location.reload();
            } catch(e) {status.textContent=e.message;}
        });
    }
    let layout,report,preview=()=>{};
    function editable(p,label,obj,k,change) {
        const field=input(p,label,obj[k]??'');
        field.maxLength=150;
        field.oninput=()=>{obj[k]=field.value;change();};
        return field;
    }
    function reorder(parent,list,index,redraw) {
        for (const dir of [-1,1]) {
            const to=index+dir;
            button(parent,dir<0?'↑':'↓',()=>{
                list.splice(to,0,list.splice(index,1)[0]);
                redraw();
            },'outline-secondary').disabled=to<0||to>=list.length;
        }
        parent.draggable=true;
        parent.ondragstart=e=>e.dataTransfer.setData('application/x-studio',String(index));
        parent.ondragover=e=>e.preventDefault();
        parent.ondrop=e=>{
            e.preventDefault();
            const n=e.dataTransfer.getData('application/x-studio');
            if (/^\d+$/.test(n)&&+n<list.length) {
                list.splice(index,0,list.splice(+n,1)[0]);
                redraw();
            }
        };
    }
    function formBuilder(db,fields,refresh) {
        const box=section(panel,t('フォームビルダー','Form builder'));
        if (layout.db!==db) layout={db,items:[]};
        const available=Object.entries(fields).filter(([,f])=>f.type);
        const cache=new Map();
        async function choices(field,f) {
            const url=f.type==='user'?'/active-users':f.type==='organization'?'/organizations?limit=1000':'/webdatabase/relation-targets/'+f.target;
            if(f.type==='relation'&&!f.target) throw Error(t('関連先を確認してください','Check relation access'));
            if(!cache.has(url)) cache.set(url,fetch(BASE_PATH+'/api'+url).then(r=>r.json()));
            const res=await cache.get(url);
            if(!res.success) throw Error(res.error||url);
            for(const a of res.data.organizations||res.data) field.add(new Option(a.title||a.display_name||a.name||String(a.id),a.id));
        }
        const items=layout.items=layout.items.filter(x=>x.heading||available.some(([id])=>id===x.id));
        const editor=el(box,'div');
        const form=el(box,'form','','row g-3 border-top mt-3');
        const status=el(box,'p','','mt-2');
        const values=new Map();
        function draw() {
            form.replaceChildren();
            for(const item of items) {
                if(item.heading) {el(form,'h5',item.label,'col-12');continue;}
                const f=fields[item.id],type=f.type;
                const cell=el(form,'div','','col-md-'+item.width);
                const required=item.required||f.required;
                const caption=el(cell,'label',(item.label||f.name)+(required?' *':''),'form-label');
                caption.htmlFor='studio-'+item.id;
                const key='fields['+item.id+']';
                const options=Array.isArray(f.options)?f.options.map(o=>typeof o==='object'?o:{value:o,label:o}):[];
                if(['auto_number','lookup','calc'].includes(type)) {
                    el(cell,'output',t('登録時に自動設定','Assigned on save'),'form-control bg-light');continue;
                }
                if(['checkbox','radio'].includes(type)) {
                    const controls=options.map(o=>{
                        const wrap=el(cell,'label','','me-3');
                        const c=el(wrap,'input','','form-check-input me-1');
                        c.type=type;c.name=key+(type==='checkbox'?'[]':'');c.value=o.value;
                        wrap.append(String(o.label??o.value));return c;
                    });
                    const check=()=>controls.forEach((c,i)=>c.required=required&&i===0&&!controls.some(v=>v.checked));
                    controls.forEach(c=>c.onchange=check);check();continue;
                }
                const list=['select','user','organization','relation'].includes(type);
                const field=el(cell,list?'select':type==='textarea'?'textarea':'input','','form-control mt-1');
                field.id=caption.htmlFor;field.name=key;field.required=required;
                if(list) {
                    field.multiple=type==='relation'&&!!f.multiple;
                    if(field.multiple) field.name+='[]';
                    else field.add(new Option('',''));
                    if(type==='select') options.forEach(o=>field.add(new Option(o.label??o.value,o.value)));
                    else choices(field,f).catch(e=>status.textContent=e.message);
                    continue;
                }
                if(type!=='textarea') field.type=({currency:'number',percent:'number',phone:'tel',datetime:'datetime-local'})[type]||type;
                if(type==='file'){field.name=item.id;continue;}
                if(field.type==='number') field.step='any';
                field.value=values.get(item.id)||'';
                field.oninput=()=>values.set(item.id,field.value);
            }
            if(create&&items.some(x=>x.id)) el(el(form,'div'),'button',t('新規登録','Create record'),'btn btn-primary').type='submit';
        }
        form.onsubmit=async e=>{
            e.preventDefault();
            const submit=form.querySelector('button');
            submit.disabled=true;
            try {
                const body=new FormData(form);
                body.set('token',token);body.set('action','record');body.set('db',db);
                const res=await fetch(BASE_PATH+'/webdatabase/studio',{method:'POST',headers:{'Accept':'application/json'},body});
                const result=await res.json();
                if(!result.success) throw Error([result.error,...Object.values(result.validation||{})].join(' '));
                values.clear();
                await refresh();
                byId('studio-error').textContent=t('登録しました #','Created #')+result.data.id;
            } catch(e) {status.textContent=e.message;} finally {submit.disabled=false;}
        };
        function edit() {
            editor.replaceChildren();
            el(editor,'p',t('起点のDBに登録します。DBの必須設定は解除できません。配置はアプリの保存で確定します。','Creates records in the root database. Database requirements still apply. Save the app to keep the layout.'));
            const bar=row(editor);
            for(const [id,f] of available) {
                button(bar,'＋ '+f.name,()=>{items.push({id,label:f.name,width:6});edit();}).disabled=items.some(x=>x.id===id);
            }
            button(bar,t('＋ 見出し','+ Section'),()=>{items.push({heading:true,label:t('見出し','Section')});edit();});
            el(bar,'a',t('項目設定','Field settings')).href=BASE_PATH+'/webdatabase/fields/'+db;
            items.forEach((item,i)=>{
                const line=row(editor);
                reorder(line,items,i,edit);
                if(item.id) el(line,'span',fields[item.id].name);
                editable(line,t('表示名','Caption'),item,'label',draw);
                if(item.id) {
                    select(line,t('幅','Width'),[[12,'100%'],[6,'50%'],[4,'33%'],[3,'25%']],item.width,v=>{item.width=+v;draw();});
                    checkbox(line,t('必須','Required'),item.required).onchange=e=>{item.required=e.target.checked;draw();};
                }
                button(line,'×',()=>{items.splice(i,1);edit();},'outline-danger');
            });
            draw();
        }
        edit();
    }
    function reportBuilder({nodes,data,filtered}) {
        const box=section(panel,t('帳票デザイナー','Report designer'));
        const cols=nodes.flatMap((n,i)=>[0,...n.columns].map(id=>i+'-'+n.db+'-'+id));
        const options=cols.map((id,i)=>[id,data.labels[i]]);
        const blank=['',t('指定なし','None')];
        const choices=[blank,...options];
        const r=report;
        r.columns??=[];
        if (!r.title) r.title=t('売上明細書','Sales statement');
        if (r.group===undefined) r.group=cols[0];
        if (r.detail===undefined) r.detail=(options.filter(([k])=>k.endsWith('-0')).at(-1)||[])[0];
        for(const [k,label] of [['group',t('伝票キー','Document key')],['detail',t('明細キー','Detail key')]]) {
            const line=row(box);
            el(line,'strong',label);
            select(line,label,choices,r[k],v=>{r[k]=v;preview();});
        }
        const bar=row(box);
        editable(bar,t('表題','Title'),r,'title',()=>preview());
        editable(bar,t('発行者','Issuer'),r,'issuer',()=>preview());
        editable(bar,t('備考','Notes'),r,'notes',()=>preview());
        select(bar,t('用紙サイズ','Sheet size'),['A3','A4','A5','B4','B5','postcard','receipt'].map(m=>[m,m==='postcard'?t('はがき','Postcard'):m==='receipt'?t('レシート','Receipt'):m]),r.media||'A4',v=>{r.media=v;canvas.paint();preview();});
        select(bar,t('用紙','Paper'),[['portrait',t('縦','portrait')],['landscape',t('横','landscape')]],r.paper,v=>{r.paper=v;canvas.paint();preview();});
        select(bar,t('明細数 / ページ','Rows per page'),[10,15,20,30].map(n=>[n,n+' '+t('行','rows')]),r.limit||20,v=>{r.limit=+v;preview();});
        const canvas=window.studioCanvas({visible,token,box,r,cols,options,filtered,t,row,el,button,select,input,checkbox,preview:()=>preview()});
        const editor=el(box,'div');
        const actions=row(box);
        const print=button(actions,t('印刷・PDF保存','Print / Save PDF'),()=>window.print(),'primary');
        const notice=el(box,'div','','text-danger');
        const pages=el(box,'div','','bg-light p-2 overflow-auto');
        const style=el(box,'style');
        const missing=t('列の指定・重複・数値を確認してください。','Check column references, duplicate keys and numbers.');
        function draw() {
            editor.replaceChildren();
            const add=row(editor);
            const source=select(add,t('帳票の列','Report column'),options,cols[0],()=>{});
            button(add,t('＋ 列を配置','+ Add column'),()=>{
                r.columns.push({key:source.value,label:data.labels[cols.indexOf(source.value)].split(' / ').at(-1),band:'line',format:'text'});
                draw();
            });
            r.columns.forEach((c,i)=>{
                const line=row(editor);
                reorder(line,r.columns,i,draw);
                select(line,t('参照列','Source'),choices,c.key,v=>{c.key=v;preview();});
                editable(line,t('印字名','Print label'),c,'label',()=>preview());
                select(line,t('配置','Band'),[['head',t('ヘッダー','Header')],['line',t('明細','Detail')],['foot',t('フッター','Footer')]],c.band,v=>{c.band=v;preview();});
                select(line,t('書式','Format'),[['text',t('文字','Text')],['number',t('数値','Number')],['yen','JPY'],['date',t('日付','Date')]],c.format,v=>{c.format=v;preview();});
                if(c.band==='line') {
                    el(line,'span','×');
                    select(line,t('乗算する列','Multiply by'),choices,c.factor||'',v=>{c.factor=v;preview();});
                    checkbox(line,t('合計','Total'),c.sum).onchange=e=>{c.sum=e.target.checked;preview();};
                }
                button(line,'×',()=>{r.columns.splice(i,1);draw();},'outline-danger');
            });
            preview();
        }
        preview=()=>{
            pages.replaceChildren();
            print.disabled=true;
            notice.textContent='';
            const wide=r.paper==='landscape';
            style.textContent='.studio-sheet{background:white;color:#15283b;margin:12px auto;padding:24px;max-width:'+(wide?1050:740)+'px;overflow-wrap:anywhere}.studio-sheet td,.studio-sheet th{padding:6px;border-bottom:1px solid #abc}.studio-sheet tr{break-inside:avoid}';
            editor.hidden=!!r.free;
            if(!r.free&&!r.columns.length) return;
            const lines=r.columns.filter(c=>c.band==='line');
            const bands=r.columns.filter(c=>c.band!=='line');
            const fail=()=>{throw Error(missing);};
            const value=(a,key)=>cols.includes(key)?a[cols.indexOf(key)]:fail();
            const number=v=>v==null||v===''?0:Number.isFinite(Number(v))?Number(v):fail();
            const read=(a,c)=>c.band==='line'&&c.factor?number(value(a,c.key))*number(value(a,c.factor)):value(a,c.key);
            const format=(v,c)=>{
                if(v==null||v==='') return '';
                if(c.format==='text') return String(v);
                if(c.format==='date') return new Intl.DateTimeFormat(t('ja-JP','en-US')).format(new Date(String(v).replace(/-/g,'/')));
                return new Intl.NumberFormat(t('ja-JP','en-US'),c.format==='yen'?{style:'currency',currency:'JPY'}:{maximumFractionDigits:8}).format(number(v));
            };
            try {
                if(r.free) canvas.render(pages);
                const docs=new Map();
                for(const a of r.free?[]:filtered()) {
                    const key=r.group?value(a,r.group):0;
                    if(key==null||key==='') continue;
                    if(!docs.has(key)) docs.set(key,{first:a,items:new Map()});
                    const {first,items}=docs.get(key);
                    if(bands.some(c=>read(a,c)!==read(first,c))) fail();
                    const id=r.detail?value(a,r.detail):items.size;
                    if(id==null||id==='') continue;
                    if(items.has(id)&&lines.some(c=>read(a,c)!==read(items.get(id),c))) fail();
                    items.set(id,a);
                }
                const limit=[10,15,20,30].includes(r.limit)?r.limit:20;
                for(const [key,{first,items}] of docs) {
                    const list=[...items.values()];
                    const count=Math.max(1,Math.ceil(list.length/limit));
                    for(let p=0;p<count;p++) {
                        const sheet=el(pages,'article','','studio-sheet');
                        el(sheet,'div', [r.issuer,r.group?'#'+key:'',(p+1)+' / '+count].filter(Boolean).join('    ·    '),'text-end');
                        el(sheet,'h2',r.title,'text-center my-3');
                        const band=b=>bands.filter(c=>c.band===b).forEach(c=>el(sheet,'p',c.label+'  '+format(read(first,c),c)));
                        band('head');
                        const part=list.slice(p*limit,(p+1)*limit);
                        const table=el(sheet,'table','','w-100 my-3');
                        const head=el(el(table,'thead'),'tr');
                        el(head,'th','#');
                        lines.forEach(c=>el(head,'th',c.label));
                        const body=el(table,'tbody');
                        part.forEach((a,i)=>{
                            const tr=el(body,'tr');
                            el(tr,'td',p*limit+i+1);
                            lines.forEach(c=>el(tr,'td',format(read(a,c),c),c.format==='text'?'':'text-end'));
                        });
                        function total(label,rows) {
                            const tr=el(body,'tr','','fw-bold');
                            el(tr,'td',label);
                            lines.forEach(c=>{
                                const sum=()=>Number(rows.reduce((s,a)=>s+number(read(a,c)),0).toFixed(8));
                                el(tr,'td',c.sum?format(sum(),c):'','text-end');
                            });
                        }
                        if(lines.some(c=>c.sum)) {
                            if(count>1) total(t('小計','Subtotal'),part);
                            if(p===count-1) total(t('合計','Total'),list);
                        }
                        if(p===count-1) {band('foot');el(sheet,'p',r.notes||'');}
                    }
                }
                print.disabled=!pages.childElementCount;
                style.textContent+='@media print{@page{size:'+canvas.paper().join('mm ')+'mm;margin:12mm}body:has(.studio-sheet) *:not(:has(.studio-sheet)):not(.studio-sheet):not(.studio-sheet *){display:none!important}html:has(#studio .studio-sheet),body:has(#studio .studio-sheet),body *:has(#studio .studio-sheet),body #studio:has(.studio-sheet),body #studio *:has(.studio-sheet){margin:0!important;padding:0!important;max-width:none!important;width:100%!important;overflow:visible!important;display:block!important}.studio-sheet{margin:0!important;padding:0;max-width:none}.studio-sheet+.studio-sheet{break-before:page}}';
            } catch(e) {pages.replaceChildren();notice.textContent=e.message;}
        };
        box.parentElement.ontoggle=()=>{if(box.parentElement.open) preview();};
        draw();
    }
    return {
        load(def){layout=def.layout||{};report=def.report||{};},
        save(){return {layout,report};},
        clear(){panel.replaceChildren();preview=()=>{};},
        preview(){preview();},
        open(ctx){
            panel.replaceChildren();
            const db=ctx.nodes[0].db;
            formBuilder(db,ctx.catalog[db].fields,ctx.refresh);
            reportBuilder(ctx);
        }
    };
};
