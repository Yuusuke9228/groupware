// Disposable localhost DB only. See docs/navigation.md for fixtures.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const base = 'http://127.0.0.1:18949';
const adminPath = '/settings/menu', personal = '/preferences/menu';
const nav = p => p.locator('#moduleList a').evaluateAll(links => links.map(a => a.pathname));
const goto = async (p, path) => {
    const res = await p.goto(base + path, {waitUntil:'domcontentloaded'});
    assert.equal(res.status(), 200, path);
    assert.equal(new URL(p.url()).pathname, path);
};
const errors = [];
async function login(browser, name) {
    const p = await browser.newPage();
    p.setDefaultTimeout(25000);
    p.on('pageerror', e => errors.push(e.message));
    p.on('response', r => { if (r.url().startsWith(base) && r.status() >= 500) errors.push(r.url()); });
    await goto(p, '/login');
    await p.fill('#username', name);
    await p.fill('#password', process.env.TEST_PASSWORD);
    await p.click('button[type=submit]');
    await p.waitForURL(base + '/', {waitUntil:'domcontentloaded'});
    return p;
}
async function submit(p, action = 'save') {
    if (action === 'reset') p.once('dialog', d => d.accept());
    await p.click('[name=action][value='+action+']');
    await p.waitForSelector('[role=status].alert-success');
}
(async () => {
    const browser = await chromium.launch({channel:'chrome', headless:false});
    try {
        const a = await login(browser, 'admin');
        await goto(a, adminPath);
        await a.check('[name="pinned[]"][value=bulletin]');
        await a.uncheck('[name="shown[]"][value=facility]');
        await submit(a);
        const u = await login(browser, process.env.TEST_USER);
        const m = await login(browser, process.env.TEST_MANAGER);
        const initial = await nav(u);
        assert.equal(await u.locator('.home-org-timeline, a[href*="/schedule/organization-week"]').count() > 0, true);
        assert.equal(initial[1], '/bulletin');
        for (const path of ['/chat','/file-share','/visual-boards','/integrations','/messages/inbox','/settings','/facility'])
            assert(!initial.includes(path),path);
        assert(initial.includes('/workflow') && initial.includes('/files'));
        assert((await nav(m)).includes('/chat') && (await nav(m)).includes('/file-share'));
        for (const path of [adminPath,'/visual-boards','/file-share','/integrations']) {
            const r = await u.request.get(base + path, {maxRedirects:0});
            assert([302,403].includes(r.status()),path + ':' + r.status());
        }
        await goto(u, personal);
        const token = await u.inputValue('#menu-editor [name=csrf_token]');
        const post = (path, form) => u.request.post(base+path,{form,maxRedirects:0});
        assert.equal((await post(adminPath,{csrf_token:token,action:'reset'})).status(),403);
        assert.equal((await post(personal,{action:'reset'})).status(),403);
        assert.equal((await post(personal,{csrf_token:token,'order[]':'chat'})).status(),422);
        assert.equal(await u.locator('[name="widgets[]"][value=inbox]').count(),0);
        await u.uncheck('[name="widgets[]"][value=week]');
        await u.click('[data-preset=basic]');
        await u.locator('li:has([value=workflow]) [data-dir=up]').click();
        await submit(u);
        await u.reload({waitUntil:'domcontentloaded'});
        const basic = ['/','/bulletin','/workflow','/schedule','/task'];
        assert.deepEqual(await nav(u),basic);
        await goto(u, '/');
        assert.equal(await u.locator('.gw-portal a[href*="/schedule/organization-day"]').count(),1);
        assert.equal(await u.locator('.home-org-timeline, .gw-portal a[href*="/messages/"]').count(),0);
        await goto(u,personal);
        assert(!await u.isChecked('[name="widgets[]"][value=week]'));
        await u.click('#localeDropdown');
        await u.click('a[href*="/locale/en"]');
        await u.waitForLoadState('domcontentloaded');
        await u.getByRole('heading',{name:'My menu'}).waitFor();
        await u.setViewportSize({width:390,height:844});
        assert(await u.locator('.mobile-quick-nav').isVisible());
        assert(await u.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth));
        assert.deepEqual(await u.locator('.mobile-quick-nav a').evaluateAll(l=>l.map(a=>a.pathname)),basic.map(v=>v==='/workflow'?v+'/approvals':v));
        await a.check('[name=locked]');
        await submit(a);
        await goto(u,personal);
        assert.deepEqual(await nav(u), initial);
        assert.equal((await post(personal,{csrf_token:token,action:'reset'})).status(),403);
        await a.uncheck('[name=locked]');
        await submit(a);
        await goto(u,personal);
        assert.deepEqual(await nav(u),basic);
        await submit(u,'reset');
        assert.deepEqual(await nav(u),initial);
        await submit(a,'reset');
        assert((await nav(a)).includes('/facility'));
        await goto(a, '/settings/security');
        const toggle = async enabled => {
            await a.setChecked('#feature_visual_boards_enabled',enabled);
            const response = a.waitForResponse(r => r.url() === base + '/api/settings' && r.request().method() === 'POST');
            await a.click('#moduleFeatureSettingsForm button[type=submit]');
            assert((await (await response).json()).success);
            await goto(m,personal);
            assert.equal((await nav(m)).includes('/visual-boards'),enabled);
        };
        await toggle(false);
        await toggle(true);
        await m.locator('li:has([value=task])').dragTo(m.locator('li:has([value=schedule])'), {
            sourcePosition:{x:6,y:6},targetPosition:{x:6,y:5}
        });
        await submit(m);
        assert.equal((await nav(m))[1],'/task');
        await submit(m,'reset');
        assert.deepEqual(errors,[]);
        console.log('PASS: 3 roles, policy, mobile, isolation, CSRF, reset');
    } finally { await browser.close(); }
})().catch(e=>{ console.error(e); process.exitCode=1; });
