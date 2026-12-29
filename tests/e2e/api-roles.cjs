// Requires the disposable fixture server. Never point this test at a deployment.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const base = 'http://127.0.0.1:18943';
const routes = new Set();
for (const file of ['public/index.php','Core/Router.php']) {
    for (const [,method,custom,path] of fs.readFileSync(file,'utf8').matchAll(/\$(?:router|this)->api(?:(Get|Post|Delete)\(|\('([A-Z]+)',\s*)'([^']+)'/g)) {
        routes.add((method||custom).toUpperCase()+' '+path);
    }
}
const sink = require('node:net').createServer(socket=>{
    socket.write('220 localhost ESMTP\r\n');
    let lines='',data=false;
    socket.on('data',chunk=>{
        lines+=chunk;
        while(lines.includes('\r\n')){
            const n=lines.indexOf('\r\n'),line=lines.slice(0,n);
            lines=lines.slice(n+2);
            if(data && line!=='.')continue;
            data=line==='DATA';
            if(line==='QUIT')socket.end('221 bye\r\n');
            else socket.write(data?'354 go\r\n':'250 OK\r\n');
        }
    });
});
const report = {};
const errors = [];
async function exercise(role,username) {
    const probe=await fetch(base+'/login');
    assert.equal(probe.headers.get('X-TeamSpace-Fixture'),'isolated-api-roles');
    const login = await fetch(base+'/login',{method:'POST',redirect:'manual',
        body:new URLSearchParams({username,password:process.env.STUDIO_TEST_PASSWORD})});
    assert.equal(login.headers.get('X-TeamSpace-Fixture'),'isolated-api-roles');
    assert.equal(login.headers.get('location'),'/');
    const cookie = login.headers.getSetCookie().map(x=>x.split(';')[0]).join('; ');
    for(const route of routes) {
        const [method,path]=route.split(' ');
        const target=path.replace(/:type/g,'customer').replace(/:\w+/g,'99999999');
        const r=await fetch(base+'/api'+target,{method,redirect:'manual',
            headers:{Cookie:cookie,Accept:'application/json','X-Requested-With':'XMLHttpRequest','Content-Type':'application/json'},
            body:method==='GET'?undefined:JSON.stringify(path==='/settings/test-smtp'?{test_email:'qa@example.invalid'}:{})});
        const body=await r.text();
        let code=String(r.status);
        if(r.headers.get('content-type')?.includes('application/json')){
            try {
                const obj=JSON.parse(body);
                if (obj?.success===false || obj?.error) code+=':rejected';
                else if(obj?.success===true) code+=':ok';
            } catch {errors.push([role,route,'invalid json']);}
        }
        if (method!=='GET' && path.includes(':') && code==='200:ok') errors.push([role,route,'false success']);
        if (r.status>=500 || /Fatal error:|Uncaught PDO|Warning: |Parse error:/.test(body) || r.status===401) errors.push([role,route,code]);
        if (role!=='admin' && (/^\/settings(?:\/|$)/.test(path)||path==='/webdatabase/setup-demo-samples'
            || (method!=='GET' && ['/organizations','/users'].includes(path))) &&
            !(r.status===403 || (r.status===302 && r.headers.get('location')==='/'))) errors.push([role,route,'admin only']);
        if (path.startsWith('/scim/') && r.status!==403) errors.push([role,route,'SCIM gate']);
        (report[route]??={})[role]=code;
    }
}
(async()=>{
    await new Promise(resolve=>sink.listen(18944,"127.0.0.1",resolve));
    assert(routes.size>=180);
    for (const [role,name] of Object.entries({user:process.env.TEST_USER,manager:process.env.TEST_MANAGER,admin:'admin'})) {
        await exercise(role,name);
        console.log(role,routes.size);
    }
    if(process.env.MATRIX_OUTPUT)fs.writeFileSync(process.env.MATRIX_OUTPUT,JSON.stringify(report,null,2)+'\n');
    assert.deepEqual(errors,[]);
    assert.deepEqual(report,require('./api-role-expectations.json'));
})().catch(e=>{console.error(e.message.slice(0,1800)); process.exitCode=1;}).finally(()=>sink.close());
