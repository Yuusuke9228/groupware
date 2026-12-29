const {chromium}=require('playwright');
const fs=require('node:fs');
const base=process.env.STUDIO_BASE||'http://127.0.0.1:18941';
if(!['http://192.168.1.5/groupware','http://127.0.0.1:18941','https://groupware.yuus-program.com'].includes(base)) throw Error('Unknown target');
const routes=Array.from(fs.readFileSync('public/index.php','utf8').matchAll(/\$router->get\('(\/[^']*)'/g),m=>m[1])
    .filter(p=>!/[{:]/.test(p)&&!/^\/(auth|manifest|service-worker|offline|login|logout|integrations\/|daily-report\/template\/edit)/.test(p));
routes.push('/webdatabase/studio');
(async()=>{
    const browser=await chromium.launch({channel:'chrome',headless:false});
    const errors=[];
    try {
        const page=await browser.newPage();
        page.setDefaultTimeout(12000);
        await page.goto(base+'/login',{waitUntil:'domcontentloaded'});
        await page.fill('#username','admin');
        await page.fill('#password',process.env.STUDIO_TEST_PASSWORD);
        await page.click('button[type=submit]');
        await page.waitForURL(base+'/',{waitUntil:'commit'});
        let current;
        page.on('pageerror',e=>errors.push([current,e.message.slice(0,100)]));
        page.on('response',r=>{
            if(r.url().startsWith(base)&&r.status()>=400) errors.push([current,r.status(),new URL(r.url()).pathname]);
        });
        for(const path of routes) {
            current=path;
            try {
                await page.goto(base+path,{waitUntil:'domcontentloaded'});
                await page.waitForTimeout(180);
                const body=await page.innerText('body');
                if(path==='/notifications' && !(await page.locator('.gw-footer').count())) errors.push([path,'truncated HTML']);
                if (page.url().includes('/login')) throw new Error('redirected to login');
                if(!body.trim()||/Fatal error:|Uncaught PDO|Warning: |Parse error:/.test(body)) errors.push([path,'invalid body',body.length]);
            } catch(e){errors.push([path,e.message.slice(0,100)]); if(page.url().includes('/login'))break;}
        }
        console.log(base,routes.length,'routes',JSON.stringify(errors));
        if(errors.length)process.exitCode=1;
    } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
