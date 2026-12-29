window.studioCanvas=function({visible,token,box,r,cols,options,filtered,t,row,el,button,select,input,checkbox,preview}) {
    const doc=el(box,'div','','border rounded p-3 mb-2 bg-light');
    const enabled=checkbox(doc,t('自由配置モード','Free layout'),!!r.free);
    const area=el(doc,'div','','mt-3');
    const kinds={chart:t('棒グラフ','Bar chart'),pivot:t('クロス集計','Pivot'),stamp:t('電子印影（表示用）','Visual stamp'),label:t('文字','Text'),field:t('列','Column'),formula:t('計算式','Formula'),
        table:t('明細表','Detail table'),sub:t('サブレポート','Subreport'),code:'Code 128',qr:'QR',page:t('ページ番号','Page number'),line:t('罫線','Line'),box:t('四角形','Rectangle'),oval:t('楕円','Ellipse'),date:t('発行日','Issue date'),check:t('チェック','Checkbox')};
    r.blocks??=[];
    const blocks=r.blocks;
    let active=0;
    const paper=()=> {
        const [x,y]=({A3:[297,420],A4:[210,297],A5:[148,210],B4:[257,364],B5:[182,257],postcard:[100,148],receipt:[80,297]})[r.media]||[210,297];
        return r.paper==='landscape'?[y,x]:[x,y];
    };
    const size=()=>paper().map((v,i)=>v-(i?29:27));
    const sources=new Map();
    const ownKeys=new WeakMap();
    async function loadSource(id) {
        if(sources.has(id) && !sources.get(id).error) return;
        const state={};
        sources.set(id,state);
        try {
            if(!Object.hasOwn(visible,id)) throw Error(t('子アプリの権限を確認してください','Check child app access'));
            const {nodes}=JSON.parse(visible[id].definition);
            const res=await fetch(BASE_PATH+'/webdatabase/studio',{method:'POST',headers:{'Content-Type':'application/json'},
                body:JSON.stringify({token,action:'run',definition:{nodes}})});
            const data=await res.json();
            if(!res.ok) throw Error(data.error);
            const keys=nodes.flatMap((n,i)=>[0,...n.columns].map(k=>i+'-'+n.db+'-'+k));
            state.options=keys.map((k,i)=>[k,data.labels[i]]);
            state.rows=data.rows;
            state.rows.forEach(a=>ownKeys.set(a,keys));
        } catch(e){state.error=e.message;}
        if(box.isConnected){paint();preview();}
    }
    const col=(a,key)=>{
        const i=(ownKeys.get(a)||cols).indexOf(key);
        if(i<0) throw Error(t('列を再選択してください','Select a column again'));
        return a[i];
    };
    const num=x=>{
        if(!Number.isFinite(Number(x))) throw Error(t('数値ではありません','Non-numeric value'));
        return Number(x);
    };
    const fmt=(v,f)=>v==null?'':f==='date'?new Intl.DateTimeFormat(t('ja-JP','en-US')).format(new Date(String(v).replaceAll('-','/'))):f==='text'||!f?String(v??''):new Intl.NumberFormat(t('ja-JP','en-US'),
        f==='yen'?{style:'currency',currency:'JPY'}:{maximumFractionDigits:8}).format(num(v));
    const value=(b,a,ctx)=>b.expr?studioFormula(b.expr,k=>col(a,k),{...ctx,read:col}):col(a,b.key);
    const isTable=b=>['table','sub'].includes(b.kind);
    function bind(parent,label,o,k,redraw=false) {
        const field=input(parent,label,o[k]??'');
        field.maxLength=k==='expr'?400:150;
        field.oninput=()=>{o[k]=field.value;preview();};
        if(redraw) field.addEventListener('input',()=>{board.children[active].firstChild?.replaceWith(document.createTextNode((active+1)+' · '+kinds[o.kind]+' '+o[k]));});
        return field;
    }
    function expression(parent,b,fields=options) {
        const expr=bind(parent,t('計算式','Formula'),b,'expr');
        const choices=select(parent,t('式の列','Operand'),fields,b.key,()=>{});
        button(parent,t('列を挿入','Insert field'),()=>{
            expr.setRangeText('['+choices.value+']',expr.selectionStart,expr.selectionEnd,'end');
            expr.oninput();expr.focus();
        });
    }
    function style(node,b) {
        const [w,h]=size();
        Object.assign(node.style,{position:'absolute',left:b.x/w*100+'%',top:b.y/h*100+'%',width:b.w/w*100+'%',height:b.h/h*100+'%',
            color:b.ink||'#15283b',backgroundColor:b.fill||'',fontWeight:b.bold?'bold':'normal',
            fontStyle:b.italic?'italic':'normal',textDecoration:b.underline?'underline':'none',
            writingMode:b.vertical?'vertical-rl':'horizontal-tb',border:b.outline||['box','oval'].includes(b.kind)?'1px solid':'',
            borderRadius:b.kind==='oval'?'50%':'',fontSize:b.font+'pt',textAlign:b.align,overflow:'hidden',overflowWrap:'anywhere',whiteSpace:'pre-wrap',lineHeight:1.25});
    }
    function bounds(b) {
        const [w,h]=size();
        b.w=Math.min(w,Math.max(6,b.w)); b.h=Math.min(h,Math.max(2,b.h));
        b.x=Math.max(0,Math.min(w-b.w,b.x)); b.y=Math.max(0,Math.min(h-b.h,b.y));
    }
    const bar=row(area);
    const undo=[],redo=[],selected=new Set();
    function selection(){
        return blocks.filter((b,i)=>i===active||selected.has(b));
    }
    function translate(points,dx,dy){
        const [w,h]=size();
        const x=Math.max(-Math.min(...points.map(p=>p.x)),Math.min(dx,...points.map(p=>w-p.x-p.b.w)));
        const y=Math.max(-Math.min(...points.map(p=>p.y)),Math.min(dy,...points.map(p=>h-p.y-p.b.h)));
        points.forEach(p=>{p.b.x=p.x+x;p.b.y=p.y+y;});
    }
    const positions=()=>selection().filter(b=>!b.locked).map(b=>({b,x:b.x,y:b.y}));
    let previous=JSON.stringify(blocks),clipboard=null,snap=1;
    function checkpoint(){
        const next=JSON.stringify(blocks);
        if(next===previous) return;
        undo.push(previous);
        if(undo.length>60) undo.shift();
        previous=next;redo.length=0;
    }
    function restore(from,to){
        checkpoint();
        if(!from.length)return;
        to.push(previous);
        selected.clear();previous=from.pop();
        blocks.splice(0,blocks.length,...JSON.parse(previous));
        active=Math.max(0,Math.min(active,blocks.length-1));
        paint();preview();
    }
    function paste(){
        if(!clipboard||blocks.length>=40)return;
        const copies=JSON.parse(clipboard);
        if(blocks.length+copies.length>40)return;
        selected.clear();
        for(const b of copies){b.x+=3;b.y+=3;blocks.push(b);selected.add(b);}
        active=blocks.length-1;paint();preview();
    }
    function remove(){
        if(!blocks[active]||blocks[active].locked)return;
        for(const b of selection())if(!b.locked)blocks.splice(blocks.indexOf(b),1);
        selected.clear();active=Math.max(0,Math.min(active,blocks.length-1));paint();preview();
    }
    button(bar,t('元に戻す','Undo'),()=>restore(undo,redo));
    button(bar,t('やり直す','Redo'),()=>restore(redo,undo));
    button(bar,t('複製','Duplicate'),()=>{if(blocks[active]){clipboard=JSON.stringify(selection());paste();}});
    select(bar,t('吸着','Snap'),[1,2,5,10].map(n=>[n,n+' mm']),1,v=>snap=+v);
    select(bar,t('倍率','Zoom'),[50,75,100,125,150,200].map(n=>[n,n+'%']),100,v=>board.style.zoom=v+'%');
    const kind=select(bar,t('部品','Component'),Object.entries(kinds),'label',()=>{});
    button(bar,t('＋ 配置','+ Place'),()=>{
        if(blocks.length>=40) return;
        const type=kind.value;
        const b={kind:type,x:5,y:5+blocks.length*12%145,w:65,h:12,label:kinds[type],key:cols[0],align:'left',font:11};
        if(isTable(b)) Object.assign(b,{w:174,h:80,group:r.group||cols[0],detail:r.detail||cols[0],columns:[]});
        if(['chart','pivot'].includes(type))Object.assign(b,{group:cols[0],detail:cols[0],w:150,h:65});
        if(type==='stamp')Object.assign(b,{label:t('確認','OK'),w:23,h:23});
        if(type==='qr') b.w=b.h=30;
        if(type==='code') b.h=20;
        if(type==='line') b.h=2;
        if(type==='formula') b.expr='1+1';
        selected.clear();blocks.push(b);active=blocks.length-1;paint();preview();
    });
    button(bar,t('表形式から生成','Build from bands'),()=>{
        if(blocks.length&&!confirm(t('現在の配置を置き換えますか？','Replace current layout?'))) return;
        const base={font:11,align:'left',x:4,w:145,h:9};
        const heads=r.columns.filter(c=>c.band==='head').slice(0,5);
        const y=20+heads.length*10;
        blocks.splice(0,blocks.length,{...base,kind:'label',label:r.title,y:3,font:16,h:12},
            ...heads.map((c,i)=>({...base,kind:'field',key:c.key,label:c.label+'   ',y:18+i*10,format:c.format})),
            {...base,kind:'table',group:r.group,detail:r.detail,y,w:178,h:Math.min(size()[1]-y-14,150),font:10,
                columns:r.columns.filter(c=>c.band==='line').slice(0,12).map(c=>({...c,expr:c.factor?'['+c.key+']*['+c.factor+']':''}))},
            {...base,kind:'page',label:'',y:size()[1]-10,align:'right'});
        active=0;paint();preview();
    });
    el(area,'p',t('ドラッグで移動、右下でサイズ変更。位置・寸法はmm。式は列を挿入し IF、ROUND、SUM、MAX などで組み合わせます。','Drag to move, resize at bottom right. Dimensions in mm. Insert fields into IF, ROUND, SUM or MAX.'));
    const properties=el(area,'div');
    const scroll=el(area,'div','','overflow-auto');
    const board=el(scroll,'div','','position-relative border');
    board.id='studio-board';
    board.tabIndex=0;
    board.onkeydown=e=>{
        const b=blocks[active],k=e.key.toLowerCase();
        if(e.ctrlKey||e.metaKey){
            if(k==='z') e.shiftKey?restore(redo,undo):restore(undo,redo);
            else if(k==='c'&&b) clipboard=JSON.stringify(selection());
            else if(k==='v') paste();
            else if(k==='x'&&b&&!b.locked){clipboard=JSON.stringify(selection());remove();}
            else return;
        }else if(k==='delete'||k==='backspace')remove();
        else if(b&&!b.locked&&['arrowup','arrowdown','arrowleft','arrowright'].includes(k)){
            const n=e.shiftKey?5:1;
            translate(positions(),n*((k==='arrowright')-(k==='arrowleft')),n*((k==='arrowdown')-(k==='arrowup')));
            paint();preview();
        }else return;
        e.preventDefault();
    };
    button(bar,t('列をドラッグして配置','Drag fields onto page'),()=>palette.hidden=!palette.hidden);
    const palette=el(bar,'div');
    palette.hidden=true;
    let dragged;
    for(const [key,name] of options){
        const tag=el(palette,'span',name,'badge bg-secondary m-1');
        tag.draggable=true;
        tag.ondragstart=e=>{dragged=key;e.dataTransfer.setData('text/plain',name);};
        tag.ondragend=()=>dragged=null;
    }
    board.onpointerdown=e=>{
        if(e.target!==board)return;
        e.preventDefault();board.focus({preventScroll:true});
        const rect=board.getBoundingClientRect();
        const [w,h]=size();
        const mark=el(board,'aside');
        mark.style.cssText='position:absolute;border:1px dashed #1461a9;background:#1461a926;pointer-events:none';
        board.setPointerCapture(e.pointerId);
        const box=m=>[Math.min(e.clientX,m.clientX)-rect.left,Math.min(e.clientY,m.clientY)-rect.top,
            Math.abs(m.clientX-e.clientX),Math.abs(m.clientY-e.clientY)];
        board.onpointermove=m=>{
            const [x,y,a,b]=box(m);
            Object.assign(mark.style,{left:100*x/rect.width+'%',top:100*y/rect.height+'%',width:100*a/rect.width+'%',height:100*b/rect.height+'%'});
        };
        const finish=()=>{mark.remove();board.onpointermove=board.onpointerup=board.onpointercancel=null;};
        board.onpointercancel=finish;
        board.onpointerup=m=>{
            const [x,y,a,c]=box(m);
            finish();selected.clear();
            blocks.forEach((b,i)=>{
                if(b.x*rect.width/w>=x && b.y*rect.height/h>=y && (b.x+b.w)*rect.width/w<=x+a && (b.y+b.h)*rect.height/h<=y+c){
                    selected.add(b);active=i;
                }
            });
            paint();
        };
    };
    board.ondragover=e=>{if(dragged)e.preventDefault();};
    board.ondrop=e=>{
        e.preventDefault();
        if(!dragged||blocks.length>=40)return;
        const rect=board.getBoundingClientRect(),[w,h]=size();
        selected.clear();blocks.push({kind:'field',key:dragged,label:'',font:11,align:'left',w:60,h:10,
           x:Math.round((e.clientX-rect.left)*w/rect.width),y:Math.round((e.clientY-rect.top)*h/rect.height)});
        active=blocks.length-1;paint();preview();
    };
    const formatOptions=[['text',t('文字','Text')],['number',t('数値','Number')],['yen','JPY'],['date',t('日付','Date')]];
    area.addEventListener('change',()=>queueMicrotask(checkpoint));
    function paint() {
        area.hidden=!enabled.checked;
        if(area.hidden) return;
        const [w,h]=size();
        Object.assign(board.style,{width:w+'mm',height:h+'mm',background:'radial-gradient(#b7c5da 1px, transparent 1px) white',backgroundSize:'5mm 5mm'});
        board.replaceChildren();properties.replaceChildren();
        for(const b of selected)if(!blocks.includes(b))selected.delete(b);
        blocks.forEach((b,i)=>{
            bounds(b);
            const item=el(board,'div',(i+1)+' · '+kinds[b.kind]+' '+(b.label||''),'border');
            style(item,b);
            Object.assign(item.style,{background:(i===active||selected.has(b))?'#cae6ff':'#edf4fa',outline:(i===active||selected.has(b))?'2px solid #1461a9':'',touchAction:'none',cursor:'move',userSelect:'none'});
            const handle=el(item,'span','◢');
            Object.assign(handle.style,{position:'absolute',bottom:0,right:0,cursor:'nwse-resize',color:'#13599e',fontSize:'15px'});
            item.onpointerdown=e=>{
                e.preventDefault();
                if(e.shiftKey||e.metaKey||e.ctrlKey){
                    selected.add(blocks[active]);
                    if(selected.has(b)&&selected.size>1){selected.delete(b);active=blocks.indexOf([...selected][0]);}
                    else{selected.add(b);active=i;}
                    paint();return;
                }
                if(!selected.has(b))selected.clear();
                active=i;board.focus({preventScroll:true});
                if(b.locked){paint();return;}
                const initial={...b},resize=e.target===handle,points=positions();
                item.setPointerCapture(e.pointerId);
                item.onpointermove=m=>{
                    const rect=board.getBoundingClientRect();
                    const dx=snap*Math.round((m.clientX-e.clientX)*w/rect.width/snap),dy=snap*Math.round((m.clientY-e.clientY)*h/rect.height/snap);
                    if(resize){b.w=initial.w+dx;b.h=initial.h+dy;}else{
                        translate(points,dx,dy);
                        points.forEach(p=>style(board.children[blocks.indexOf(p.b)],p.b));
                    }
                    bounds(b);style(item,b);
                };
                item.onpointercancel=()=>{Object.assign(b,initial);translate(points,0,0);paint();preview();};
                item.onpointerup=()=>{item.onpointermove=null;paint();preview();};
            };
        });
        checkpoint();
        if(!blocks.length) return;
        const b=blocks[active],main=row(properties);
        select(main,t('選択部品','Selected block'),blocks.map((v,i)=>[i,(i+1)+' '+kinds[v.kind]]),active,v=>{selected.clear();active=+v;paint();});
        if(selection().length>1){
            const align=row(properties);
            el(align,'strong',selection().length+t(' 点を選択',' selected'));
            for(const [label,fn] of [
                [t('左揃え','Left edges'),v=>v.x=b.x],[t('右揃え','Right edges'),v=>v.x=b.x+b.w-v.w],
                [t('上揃え','Top edges'),v=>v.y=b.y],[t('下揃え','Bottom edges'),v=>v.y=b.y+b.h-v.h],
                [t('横中心','Center X'),v=>v.x=Math.round(b.x+(b.w-v.w)/2)],
                [t('縦中心','Center Y'),v=>v.y=Math.round(b.y+(b.h-v.h)/2)],
                [t('同一サイズ','Match size'),v=>{v.w=b.w;v.h=b.h;}]
            ])button(align,label,()=>{selection().filter(v=>!v.locked).forEach(fn);paint();preview();});
            for(const axis of ['x','y'])button(align,t('均等配置 ','Distribute ')+axis,()=>{
                const list=selection().sort((a,b)=>a[axis]-b[axis]);
                const step=(list.at(-1)[axis]-list[0][axis])/(list.length-1);
                list.forEach((v,i)=>{if(!v.locked)v[axis]=Math.round(list[0][axis]+step*i);});
                paint();preview();
            });
        }
        for(const k of ['x','y','w','h','font']) {
            const lab=el(main,'label',k==='font'?'pt':k.toUpperCase());
            const n=input(lab,k,b[k]);n.type='number';n.disabled=!!b.locked&&k!=='font';n.style.setProperty('width','75px','important');
            n.onchange=()=>{b[k]=Math.max(0,Math.min(300,Math.round(+n.value)));b.font=Math.max(6,Math.min(48,b.font));paint();preview();};
        }
        select(main,t('揃え','Align'),[['left','←'],['center','↔'],['right','→']],b.align,v=>{b.align=v;paint();preview();});
        button(main,t('部品削除','Remove block'),remove,'outline-danger');
        const opts=row(properties);
        for(const [key,name] of [['locked',t('位置固定','Lock position')],['bold',t('太字','Bold')],['italic',t('斜体','Italic')],['underline',t('下線','Underline')],['outline',t('枠線','Border')],['vertical',t('縦書き','Vertical')]]){
            checkbox(opts,name,b[key]).onchange=e=>{b[key]=e.target.checked;paint();preview();};
        }
        for(const [key,name,initial] of [['ink',t('文字色','Ink'),'#15283b'],['fill',t('背景色','Fill'),'#ffffff']]){
            const picker=input(opts,name);picker.type='color';picker.title=name;picker.value=b[key]||initial;
            picker.onchange=()=>{b[key]=picker.value;paint();preview();};
        }
        for(const [name,index] of [[t('最前面','Front'),blocks.length-1],[t('最背面','Back'),0]]){
            button(opts,name,()=>{blocks.splice(active,1);blocks.splice(index,0,b);active=index;paint();preview();});
        }
        select(opts,t('表示ページ','Show on'),[['all',t('全ページ','All')],['first',t('先頭','First')],['last',t('最終','Last')]],b.when||'all',v=>{b.when=v;preview();});
        if(b.kind==='code')select(opts,t('規格','Symbology'),['code128','code39','ean8','ean13','itf14','interleaved2of5','rationalizedCodabar','gs1-128','datamatrix','pdf417'].map(v=>[v,v]),b.sym||'code128',v=>{b.sym=v;preview();});
        if(isTable(b))checkbox(opts,t('ページ小計','Page subtotal'),b.subtotal).onchange=e=>{b.subtotal=e.target.checked;preview();};
        if(!['page','line'].includes(b.kind)) bind(opts,t('文字・見出し','Text / Caption'),b,'label',true);
        if(['field','qr','code','check'].includes(b.kind)) select(opts,t('印刷列','Print field'),options,b.key,v=>{b.key=v;preview();});
        if(['field','formula'].includes(b.kind)) select(opts,t('書式','Format'),formatOptions,b.format||'text',v=>{b.format=v;preview();});
        if(b.kind==='formula') expression(opts,b);
        if(['chart','pivot'].includes(b.kind)){
            for(const [key,name] of [['group',t('行見出し','Row label')],['detail',t('列見出し','Column label')],['key',t('集計値','Measure')]]){
                if(b.kind==='chart'&&key==='detail')continue;
                select(opts,name,options,b[key],v=>{b[key]=v;preview();});
            }
        }
        if(!isTable(b)) return;
        const fields=b.app?sources.get(b.app)?.options||[]:options;
        if(b.kind==='sub') {
            select(opts,t('子アプリ','Child app'),[[0,t('現在の結果','Current results')],...Object.values(visible).map(a=>[a.id,a.name])],b.app||0,async v=>{
                b.app=+v;b.columns=[];b.nested=false;
                const requested=b.app;
                paint();preview();
                if(requested) await loadSource(requested);
                if(b.app!==requested || !blocks.includes(b)) return;
                const first=b.app?sources.get(b.app)?.options?.[0]?.[0]:cols[0];
                b.link=first;b.detail=first;paint();preview();
            });
            if(b.app&&!fields.length) {
                el(opts,'span',sources.get(b.app)?.error||t('子アプリ読込中','Loading child app'));
                return;
            }
            el(opts,'span',t('親列 → 子の参照列','Parent → child reference'));
            if(b.app)checkbox(opts,t('子帳票の書式で改ページ出力（保存版PDF）','Append child layout in saved PDF'),b.nested).onchange=e=>{b.nested=e.target.checked;paint();preview();};
            select(opts,t('親の列','Parent field'),options,b.group,v=>{b.group=v;preview();});
            select(opts,t('子の列','Child field'),fields,b.link||b.group,v=>{b.link=v;preview();});
        }
        el(opts,'span',t('明細ID','Line ID'));
        select(opts,t('表の明細ID','Table line ID'),fields,b.detail,v=>{b.detail=v;preview();});
        button(opts,t('＋ 明細列','+ Detail column'),()=>{
            if(b.columns.length<12) b.columns.push({key:fields[0]?.[0],label:'ID',format:'text'});
            paint();preview();
        });
        b.columns.forEach((c,i)=>{
            const line=row(properties);
            select(line,t('明細列','Detail column'),fields,c.key,v=>{c.key=v;preview();});
            bind(line,t('列名','Heading'),c,'label');
            expression(line,c,fields);
            select(line,t('書式','Format'),formatOptions,c.format,v=>{c.format=v;preview();});
            checkbox(line,t('合計','Sum'),c.sum).onchange=e=>{c.sum=e.target.checked;preview();};
            button(line,'×',()=>{b.columns.splice(i,1);paint();preview();},'outline-danger');
        });
    }
    enabled.onchange=()=>{r.free=enabled.checked;paint();preview();};
    paint();
    function render(pages) {
        const [w,h]=size(), rows=filtered(), groups=new Map();
        if(!blocks.length) throw Error(t('部品を配置してください','Place a component'));
        const fail=()=>{throw Error(t('参照キー、重複、配置サイズを確認してください','Check keys, duplicates and block size'));};
        for(const a of rows) {
            const id=r.group?col(a,r.group):0;
            if(id==null||id==='') continue;
            if(!groups.has(id)) groups.set(id,[]);
            groups.get(id).push(a);
        }
        const indexes=new Map();
        for(const b of blocks.filter(b=>b.kind==='sub')) {
            const index=new Map();
            const src=sources.get(b.app);
            if(b.app&&!src?.rows) throw Error(src?.error||t('子アプリ読込中','Loading child app'));
            for(const a of b.app?src.rows:rows) {
                const id=col(a,b.link||b.group);
                if(id==null||id==='') continue;
                if(!index.has(String(id))) index.set(String(id),[]);
                index.get(String(id)).push(a);
            }
            indexes.set(b,index);
        }
        let groupIndex=0;
        for(const docRows of groups.values()) {
            groupIndex++;
            const first=docRows[0];
            const tables=new Map();
            let count=1;
            for(const b of blocks.filter(isTable)) {
                if(b.nested)continue;
                const items=new Map();
                const source=indexes.has(b)?indexes.get(b).get(String(col(first,b.group)))||[]:docRows;
                if(!b.columns.length||!b.detail) fail();
                for(const a of source) {
                    const id=col(a,b.detail);
                    if(id==null||id==='') continue;
                    if(items.has(id))for(const c of b.columns){
                        const refs=[c.key,...Array.from((c.expr||'').matchAll(/\[([0-9-]+)\]/g),m=>m[1])];
                        if(refs.some(key=>col(a,key)!==col(items.get(id),key)))fail();
                    }
                    items.set(id,a);
                }
                const distinct=[...items.values()];
                const cap=Math.min(r.limit||20,Math.floor(b.h/(b.font*0.48+1.2))-3-(b.subtotal?1:0));
                if(cap<1) fail();
                const n=Math.max(1,Math.ceil(distinct.length/cap));
                const lines=distinct.map((a,i)=>b.columns.map(c=>value(c,a,{groupIndex,rows:distinct,i,cap,page:Math.floor(i/cap)+1,pages:n})));
                tables.set(b,{lines,cap,n});count=Math.max(count,n);
            }
            if(pages.childElementCount+count>100) throw Error(t('100ページ以内に絞ってください','Limit output to 100 pages'));
            for(let p=0;p<count;p++) {
                const sheet=el(pages,'article','','studio-sheet position-relative');
                Object.assign(sheet.style,{width:w+'mm',height:h+'mm',padding:0,maxWidth:'none',breakInside:'avoid',overflow:'hidden'});
                for(const b of blocks) {
                    if((b.when==='first'&&p!==0)||(b.when==='last'&&p!==count-1))continue;
                    const node=el(sheet,'div');
                    style(node,b);
                    if(b.nested){node.textContent=t('保存版PDFで子帳票を別ページに出力','Child layout follows in saved PDF');continue;}
                    if(b.kind==='stamp'){
                        node.textContent=b.label;
                        Object.assign(node.style,{border:'2px solid #a51414',borderRadius:'50%',color:'#a51414',display:'grid',placeItems:'center'});
                    }else if(['chart','pivot'].includes(b.kind)){
                        const map=new Map(),keys=new Set();
                        for(const a of docRows){
                            const key=col(a,b.group),dim=b.kind==='chart'?'':col(a,b.detail);
                            if(!map.has(key))map.set(key,new Map());
                            const set=map.get(key);
                            set.set(dim,(set.get(dim)||0)+num(col(a,b.key)));keys.add(dim);
                        }
                        if(b.kind==='pivot'){
                            if(keys.size*map.size>1000)fail();
                            const table=el(node,'table','','w-100'),head=el(table,'tr');
                            el(head,'th');keys.forEach(k=>el(head,'th',k));
                            for(const [k,set] of map){
                                const line=el(table,'tr');el(line,'th',k);
                                keys.forEach(v=>el(line,'td',set.get(v)||0));
                            }
                        }else{
                            const max=Math.max(1,...[...map.values()].map(v=>Math.abs(v.get(''))));
                            for(const [k,set] of map){
                                const line=el(node,'div',k+' '+set.get(''));
                                line.style.background='linear-gradient(to right,#a4d6ef '+Math.abs(set.get(''))/max*100+'%,transparent 0)';
                            }
                        }
                    }else if(b.kind==='line') node.style.borderTop='1px solid';
                    else if(b.kind==='date')node.textContent=new Intl.DateTimeFormat(t('ja-JP','en-US')).format(new Date());
                    else if(b.kind==='check')node.textContent=['1','true','yes','on'].includes(String(col(first,b.key)).toLowerCase())?'☑':'☐';
                    else if(b.kind==='box'||b.kind==='oval')node.textContent='';
                    else if(b.kind==='label') node.textContent=b.label;
                    else if(b.kind==='page') node.textContent=(p+1)+' / '+count;
                    else if(isTable(b)) {
                        const {lines,cap,n}=tables.get(b);
                        if(p>=n) continue;
                        if(b.label) el(node,'strong',b.label);
                        const table=el(node,'table','','w-100');
                        table.style.tableLayout='fixed';
                        const tr=el(el(table,'thead'),'tr');
                        b.columns.forEach(c=>el(tr,'th',c.label));
                        const body=el(table,'tbody');
                        const append=(values,tag='td')=>{
                            const line=el(body,'tr');
                            values.forEach((v,i)=>el(line,tag,fmt(v,b.columns[i].format),b.columns[i].format==='text'?'':'text-end'));
                        };
                        const chunk=lines.slice(p*cap,(p+1)*cap);
                        chunk.forEach(a=>append(a));
                        if(b.subtotal&&b.columns.some(c=>c.sum))append(b.columns.map((c,i)=>c.sum?
                            Number(chunk.reduce((s,a)=>s+num(a[i]),0).toFixed(8)):i===0?t('小計','Subtotal'):null),'th');
                        if(p===n-1&&b.columns.some(c=>c.sum)) append(b.columns.map((c,i)=>c.sum?
                            Number(lines.reduce((total,a)=>total+num(a[i]),0).toFixed(8)):i===0?t('合計','Total'):null),'th');
                        table.querySelectorAll('td,th').forEach(c=>c.style.padding='0.4mm');
                    } else {
                        const ctx={groupIndex,rows:docRows,page:p+1,pages:count,cap:r.limit||20};
                        const v=value(b,first,ctx);
                        if(!b.expr&&docRows.some(a=>value(b,a,ctx)!==v)) fail();
                        if(['code','qr'].includes(b.kind)) {
                            if(v==null||!String(v)||String(v).length>256) fail();
                            const canvas=el(node,'canvas');
                            window.bwipjs.toCanvas(canvas,{bcid:b.kind==='qr'?'qrcode':(b.sym||'code128'),text:String(v),scale:4,padding:12,backgroundcolor:'FFFFFF'});
                            Object.assign(canvas.style,{width:'100%',height:'100%',objectFit:'contain',display:'block'});
                        } else node.textContent=(b.label||'')+fmt(v,b.format);
                    }
                    if(node.clientHeight&&(node.scrollHeight>node.clientHeight+1||node.scrollWidth>node.clientWidth+1)) throw Error(t('部品の幅または高さを広げてください: ','Increase component width or height: ')+(blocks.indexOf(b)+1)+' '+kinds[b.kind]);
                }
            }
        }
    }
    for(const b of blocks) if(b.app) loadSource(b.app);
    return {paint,render,paper};
};
