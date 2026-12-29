(() => {
    'use strict';
    const byId = id => document.getElementById('canvas-'+id);
    const config = JSON.parse(byId('settings').textContent);
    const portal = document.querySelector('.gw-portal');
    const tools = byId('tools');
    const cards = new Map([...portal.querySelectorAll('[data-widget]')].map(el=>[el.dataset.widget,el]));
    const small = matchMedia('(max-width:760px)');
    const clamp = (n,min,max) => Math.max(min,Math.min(n,max));
    const clone = obj => JSON.parse(JSON.stringify(obj));
    const history = [];
    let editing=false, saving=false, gesture=null, draft={}, reset=false;
    portal.before(tools);
    if (!cards.size) byId('edit').hidden=true;

    // Horizontal coordinates use 1/100 of a percent. Vertical units are CSS pixels.
    function resolve(boxes, active) {
        const result={};
        const keys=Object.keys(boxes).sort((a,b)=>boxes[a][1]-boxes[b][1]);
        if (active) keys.unshift(...keys.splice(keys.indexOf(active),1));
        for (const key of keys) {
            const [x,y,w,h]=boxes[key];
            let top=y;
            for (const [a,b,c,d] of Object.values(result).sort((l,r)=>l[1]-r[1])) {
                if (a+c>x && x+w>a && top+h+10>b && b+d+10>top) top=b+d+10;
            }
            if (top>20000) return null;
            result[key]=[x,top,w,h];
        }
        return result;
    }

    function clear() {
        portal.classList.remove('free-layout','editing');
        portal.style.height='';
        for (const card of cards.values()) {
            for (const prop of ['left','top','height','width']) card.style.removeProperty(prop);
        }
    }

    function initial(saved) {
        clear();
        const origin=portal.getBoundingClientRect();
        const start=portal.querySelector('.gw-portal-date').getBoundingClientRect().bottom+16;
        const boxes={};
        for (const [key,card] of cards) {
            const r=card.getBoundingClientRect();
            const w=clamp(Math.floor(r.width/origin.width*10000),100,10000);
            boxes[key]=saved[key] || [clamp(Math.round((r.left-origin.left)/origin.width*10000),0,10000-w),
                clamp(Math.round(r.top-start),0,16000),w,clamp(Math.ceil(r.height)+32,160,1800)];
        }
        return resolve(boxes) || {};
    }

    function draw(boxes) {
        if(small.matches || !Object.keys(boxes).length) return clear();
        portal.classList.add('free-layout');
        portal.classList.toggle('editing',editing && !saving);
        const start=portal.querySelector('.gw-portal-date').offsetHeight+16;
        let bottom=start;
        for(const [key,[x,y,w,h]] of Object.entries(boxes)){
            const card=cards.get(key);
            Object.assign(card.style,{left:x/100+'%',top:(start+y)+'px',width:w/100+'%',height:h+'px'});
            bottom=Math.max(bottom,start+y+h+16);
        }
        portal.style.height=bottom+'px';
        byId('undo').disabled=!history.length || saving;
    }

    function snapshot(){
        history.push({draft:clone(draft),reset});
        if(history.length>40)history.shift();
    }

    function change(key,op,dx,dy,before){
        const boxes=clone(before);
        let [x,y,w,h]=boxes[key];
        const delta=Math.round(dx*10000/portal.clientWidth);
        if(op==='move'){
            x=clamp(x+delta,0,10000-w);
            y=clamp(y+Math.round(dy),0,18000);
        }else{
            w=clamp(w+delta,Math.ceil(2200000/portal.clientWidth),10000-x);
            h=clamp(h+Math.round(dy),140,2000);
        }
        boxes[key]=[x,y,w,h];
        const next=resolve(boxes,key);
        if (next) {draft=next;reset=false;draw(draft);}
    }
    for (const [key,card] of cards) {
        if(key.startsWith('insight-')){
            const link=card.querySelector('a');
            const output=card.querySelector('output');
            fetch(link.href+'&summary=1',{headers:{Accept:'application/json'},cache:'no-store'})
                .then(r=>{if(!r.ok)throw Error();return r.json();})
                .then(result=>{
                    if(result.n==null || result.amount==null)throw Error();
                    output.textContent=String(result.amount).replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '');
                    card.querySelector('.gw-widget-body span').textContent=config.records+': '+result.n;
                }).catch(()=>{output.textContent=config.unavailable;});
        }
        const handles=document.createElement('div');
        handles.className='box-handles';
        for (const op of ['move','size']) {
            const btn=document.createElement('button');
            btn.type='button';
            btn.className=op==='move'?'move-box':'resize-box';
            btn.textContent=(op==='move'?'✥ ':'↘ ')+config[op];
            btn.setAttribute('aria-label',config[op]+' '+card.querySelector('.gw-widget-title').innerText.trim());
            handles.append(btn);
            btn.onpointerdown=e=>{
                if(!editing || saving || gesture || e.button!==0)return;
                btn.setPointerCapture(e.pointerId);
                gesture={id:e.pointerId,x:e.pageX,y:e.pageY,boxes:clone(draft),reset};
                snapshot();
            };
            btn.onpointermove=e=>{
                if(gesture?.id!==e.pointerId)return;
                change(key,op,e.pageX-gesture.x,e.pageY-gesture.y,gesture.boxes);
            };
            btn.onpointerup=e=>{
                if(gesture?.id!==e.pointerId)return;
                // Pointer moves may be coalesced when the browser is busy.
                change(key,op,e.pageX-gesture.x,e.pageY-gesture.y,gesture.boxes);
                gesture=null;
            };
            btn.onpointercancel=e=>{
                if(gesture?.id===e.pointerId){
                    draft=gesture.boxes;reset=gesture.reset;history.pop();gesture=null;draw(draft);
                }
            };
            btn.onlostpointercapture=()=>{gesture=null;};
            btn.onkeydown=e=>{
                const d={ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]}[e.key];
                if(!d || saving || gesture)return;
                e.preventDefault();
                snapshot();
                const step=e.shiftKey?1:10;
                change(key,op,d[0]*step,d[1]*step,draft);
            };
        }
        card.prepend(handles);
    }

    function finish(){
        editing=false;gesture=null;history.length=0;reset=false;
        tools.hidden=true;
        byId('edit').disabled=false;
        clear();
        if(!small.matches && Object.keys(config.boxes).length) draw(initial(config.boxes));
    }
    byId('edit').onclick=()=>{
        editing=true;tools.hidden=false;byId('edit').disabled=true;
        draft=initial(config.boxes);draw(draft);
    };
    byId('cancel').onclick=finish;
    byId('undo').onclick=()=>{
        if(history.length){({draft,reset}=history.pop());draw(draft);}
    };
    byId('reset').onclick=()=>{
        snapshot();reset=true;draft=initial({});draw(draft);
    };
    byId('save').onclick=async()=>{
        if(saving||gesture)return;
        saving=true;
        tools.querySelectorAll('button').forEach(b=>b.disabled=true);
        const boxes=reset?{}:draft;
        draw(draft);
        try {
            const response=await fetch(config.url,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},
                body:JSON.stringify({boxes,token:config.token,version:config.version})});
            if(!response.ok) throw Error();
            const result=await response.json();
            if(!result.success) throw Error();
            config.boxes=boxes;
            config.version=result.version;
        } catch { window.alert(config.error); }
        finally {
            saving=false;
            tools.querySelectorAll('button').forEach(b=>b.disabled=false);
            finish();
        }
    };
    small.addEventListener('change',()=>{if(!saving)finish();});
    finish();
})();
