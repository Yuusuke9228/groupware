// Unauthenticated session boundary, isolated local test HTTP server only.
const fs=require('node:fs'),assert=require('node:assert/strict');
const routes=new Set();
for(const file of ['public/index.php','Core/Router.php']){
    const src=fs.readFileSync(file,'utf8');
    for(const [,verb,other,path] of src.matchAll(/\$(?:router|this)->api(?:(Get|Post|Delete)\(|\('(\w+)',\s*)'([^']+)'/g)){
        routes.add((verb||other).toUpperCase()+' '+path);
    }
}
(async()=>{
    assert.ok(routes.size>=175);
    const failures=[];
    for(const route of routes){
        const [method,path]=route.split(' ');
        const res=await fetch('http://127.0.0.1:18941/api'+path.replace(/:\w+/g,'99999999'),{
            method,redirect:'manual',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}
        });
        await res.arrayBuffer();
        // SCIM disabled without a token; the public translation endpoint rejects empty input.
        const expected=path.startsWith('/scim/')?403:path==='/i18n/translate'?422:401;
        if(res.status!==expected)failures.push([route,res.status]);
    }
    console.log(routes.size,'distinct API methods/paths');
    assert.deepEqual(failures,[]);
})();
