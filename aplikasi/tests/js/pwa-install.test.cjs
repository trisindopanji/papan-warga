const test = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const code = fs.readFileSync('public/pwa-install.js','utf8');
const sw = fs.readFileSync('public/sw.js','utf8');

function browser({secure = true, standalone = false, apple = false} = {}) {
    const callbacks = {};
    const registrations = [];
    const el = (tag) => ({
        tag, hidden: false, disabled: false, children: [], dataset: {}, textContent: '',
        append(...nodes) { this.children.push(...nodes); },
        prepend(...nodes) { this.children.unshift(...nodes); },
        setAttribute() {},
        addEventListener(name, fn) { this[name] = fn; },
        focus() { this.focused = true; }
    });
    const region = el('main');
    const manifest = {href: 'https://example.test/rt/manifest.webmanifest'};
    const document = {
        readyState: 'complete',
        querySelector(selector) { return selector.includes('manifest') ? manifest : selector === 'main' ? region : null; },
        createElement: el,
        getElementById() { return null; },
        addEventListener() {}
    };
    const window = {
        location: {origin: 'https://example.test'},
        isSecureContext: secure,
        matchMedia() { return {matches: standalone, addEventListener() {}}; },
        addEventListener(name, fn) { callbacks[name] = fn; }
    };
    const navigator = {userAgent: apple ? 'iPhone' : 'Android', serviceWorker: {
        register(url, options) { registrations.push({url, scope: options.scope}); return Promise.resolve({}); }
    }};
    vm.runInNewContext(code, {document, window,navigator,URL});
    const panel = region.children[0];
    return {panel, action: panel.children[1], status: panel.children[0].children[1], callbacks, registrations};
}

test('install button visible and scope relative, no automatic prompt', async () => {
    const b = browser();
    assert.equal(b.panel.hidden, false);
    assert.equal(b.action.textContent, 'Instal Papan Warga');
    assert.deepEqual(b.registrations, [{url:'https://example.test/rt/sw.js',scope:'https://example.test/rt/'}]);
    let prompted=0;
    let prevented=false;
    b.callbacks.beforeinstallprompt({preventDefault(){prevented=true;}, async prompt(){prompted++;}, userChoice: Promise.resolve({outcome:'accepted'})});
    assert.equal(prevented,true);
    assert.equal(prompted,0);
    await b.action.click();
    assert.equal(prompted,1);
    assert.equal(b.action.hidden,true);
    assert.match(b.status.textContent,/Pemasangan diterima/);
    b.callbacks.appinstalled();
    assert.match(b.status.textContent,/telah terpasang/);
});
test('dismissed prompt is not reused; browser help remains available', async () => {
    const b=browser();
    let called=0;
    b.callbacks.beforeinstallprompt({preventDefault(){}, async prompt(){called++;},userChoice:Promise.resolve({outcome:'dismissed'})});
    await b.action.click(); await b.action.click();
    assert.equal(called,1);
    assert.match(b.status.textContent,/menu browser/);
    assert.equal(b.action.disabled,false);
});
test('iOS fallback and insecure or standalone behavior', async () => {
    const apple=browser({apple:true}); await apple.action.click(); assert.match(apple.status.textContent,/Safari.*Bagikan/);
    const insecure=browser({secure:false}); await insecure.action.click(); assert.equal(insecure.registrations.length,0); assert.match(insecure.status.textContent,/HTTPS/);
    const installed=browser({standalone:true}); assert.equal(installed.panel.hidden,true);
});
test('service worker only intercepts same-origin GET navigation, no caches or uploads', async () => {
    const handlers={};
    let fail=false;
    let fetchOptions;
    const self={location:{origin:'https://example.test'}, clients:{claim(){return Promise.resolve();}},skipWaiting(){return Promise.resolve();},addEventListener(name,fn){handlers[name]=fn;}};
    vm.runInNewContext(sw,{self,URL,Response,fetch:async (_,options)=>{fetchOptions=options;if(fail) throw Error('offline');return new Response('online');}});
    let response;
    const fire=(method,mode,url)=>{response=undefined; handlers.fetch({request:{method,mode,url},respondWith(v){response=v;} });return response;};
    assert.equal(fire('POST','navigate','https://example.test/warga'),undefined);
    assert.equal(fire('GET','cors','https://example.test/api'),undefined);
    assert.equal(fire('GET','navigate','https://foreign.test/'),undefined);
    assert.equal(await (await fire('GET','navigate','https://example.test/warga')).text(),'online');
    assert.equal(fetchOptions.cache,'no-store');
    fail=true;
    const offline=await fire('GET','navigate','https://example.test/warga');
    assert.equal(offline.status,503);
    assert.equal(offline.headers.get('Cache-Control'),'no-store');
    assert.match(await offline.text(),/Tidak ada data warga disimpan/);
});