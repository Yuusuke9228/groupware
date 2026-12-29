const assert=require('node:assert/strict');
const {request}=require('playwright');
const base='http://127.0.0.1:18943';
(async()=>{
    const contexts=[];
    try {
        for(let n=0;n<8;n++) {
            const client=await request.newContext({baseURL:base});
            const login=await client.get('/login');
            const csrf=(await login.text()).match(/name="csrf_token"\s+value="([^"]+)"/)?.[1]||'';
            await client.post('/login',{form:{username:'admin',password:process.env.STUDIO_TEST_PASSWORD,csrf_token:csrf}});
            const html=await (await client.get('/webdatabase/studio')).text();
            const {token,visible}=JSON.parse(html.match(/id="studio-data">([^<]+)/)[1]);
            const app=Object.values(visible).find(v=>v.name.startsWith('[Studio] 得意先別'));
            contexts.push({client,token,definition:JSON.parse(app.definition)});
        }
        const samples=[];
        const start=performance.now();
        let expected;
        await Promise.all(contexts.map(async({client,token,definition})=>{
            for(let i=0;i<50;i++) {
                const then=performance.now();
                const res=await client.post('/webdatabase/studio',{data:{token,definition,action:'run'}});
                assert.equal(res.status(),200);
                const data=await res.json();
                assert.equal(data.rows.length,14);
                expected??=data;
                assert.deepEqual(data,expected);
                samples.push(performance.now()-then);
            }
        }));
        samples.sort((a,b)=>a-b);
        console.log({count:samples.length,rps:Math.round(samples.length*1000/(performance.now()-start)),p50:samples[199],p95:samples[379],p99:samples[395]});
    } finally {await Promise.all(contexts.map(c=>c.client.dispose()));}
})().catch(e=>{console.error(e.message);process.exitCode=1;});
