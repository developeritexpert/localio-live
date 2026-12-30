// Run with node tests/refresh_tracking_checks.cjs. No browser, network or wall-clock waits.
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');
const read = file => fs.readFileSync(path.join(__dirname, '..', file), 'utf8');
const csrf = read('resources/views/partials/prevent_page_expired.blade.php').split('<script>')[1].split('</script>')[0]
    // Supply the non-edge URL normally rendered by Blade.
    .replace(/@if\(request\(\)->attributes->.*$/gm, 'if (false) {')
    .replace(/@endif/g, '}')
    .replace(/@json\(request\(\).*?'\/refresh-csrf'\)/, "'/refresh-csrf'");
const tracking = read('public/front/js/tracking.js');
let now = 0, release, expired;
const events = {}, timers = new Map(), calls = [], activities = [], forms = [{}, {}];
const tag = { setAttribute(key, value) { this[key] = value; } };
const listen = (key, fn) => (events[key] ??= []).push(fn);
const emit = (key, data) => events[key].forEach(fn => fn(data));
const document = {
    readyState: 'complete', hidden: false, addEventListener: listen,
    querySelector: key => key.startsWith('meta') ? tag :
        key === '[data-business-id]' ? { dataset: { businessId: '12' } } : null,
    querySelectorAll: key => key.includes('_token') ? forms : [],
};
const env = {
    document, console, Date: { now: () => now }, Laravel: {}, livewireScriptConfig: {},
    Livewire: { onPageExpired(fn) { assert(!expired); expired = fn; } },
    localStorage: { getItem: () => 'session' }, location: { href: '/en-us/business' },
    setTimeout(fn, ms) { timers.set(fn, ms); return fn; },
    clearTimeout(id) { timers.delete(id); },
    setInterval() {}, addEventListener: listen, requestIdleCallback: fn => fn(),
    fetch(url, options) {
        if (url === '/api/track-activity') {
            activities.push(JSON.parse(options.body).activity.type);
            return Promise.resolve();
        }
        calls.push(url);
        assert.equal(options.cache, 'no-store');
        return new Promise(resolve => { release = () => resolve({ ok: true, json: () => ({token:'new'}) }); });
    }
};
env.window = env;
vm.createContext(env);
async function check() {
    vm.runInContext(csrf, env);
    vm.runInContext(csrf, env);
    emit('livewire:init');
    assert.equal(timers.size, 1);
    now = 1000;
    emit('visibilitychange');
    assert.equal(calls.length, 0);
    document.hidden = true;
    emit('visibilitychange');
    assert.equal(timers.size, 0);
    now = 700000;
    document.hidden = false;
    emit('visibilitychange');
    emit('visibilitychange');
    expired({preventDefault() {}});
    assert.deepEqual(calls, ['/refresh-csrf']);
    release();
    await new Promise(setImmediate);
    assert.equal(timers.size, 1);
    assert.deepEqual([tag.content, env.Laravel.csrfToken, env.livewireScriptConfig.csrf, ...forms.map(f => f.value)], Array(5).fill('new'));
    now += 600000;
    [...timers.keys()][0]();
    assert.equal(calls.length, 2);
    release();
    await new Promise(setImmediate);
    vm.runInContext(tracking, env);
    vm.runInContext(tracking, env);
    const target = {dataset: {track: '{"business_id":12}'}, tagName:'A', textContent:'View'};
    const click = () => emit('click', {target:{closest: () => target}});
    click(); click();
    now += 600;
    click();
    assert.deepEqual(activities, ['view', 'click', 'click']);
    await checkActivity();
    console.log('CSRF scheduling, visibility, concurrent refresh, token propagation and tracking checks passed');
}
check().catch(error => { console.error(error); process.exitCode=1; });

async function checkActivity() {
    const storage = new Map([['session_id', 'guest-session']]);
    const posts = [];
    const settle = () => new Promise(setImmediate);
    let reply = {status: 'success', recorded: true};
    function openTab(id, userId = null, prerendering = false) {
        const listeners = {};
        const on = (type, handler) => (listeners[type] ??= []).push(handler);
        const fire = (type, e) => (listeners[type] ?? []).forEach(f => f(e));
        const tab = {
            userId, location: env.location, Date: env.Date, requestIdleCallback: fn => fn(),
            localStorage: {getItem: k => storage.get(k), setItem: (k, v) => storage.set(k, v)},
            document: {
                readyState: 'complete', prerendering, hidden: prerendering, addEventListener: on,
                querySelector: k => k === '[data-business-id]' && id ? {dataset: {businessId: String(id)}} : null,
                querySelectorAll: () => []
            },
            addEventListener: on, setInterval() {}, clearInterval() {}, Blob,
            navigator: {sendBeacon(url, body) { posts.push('beacon'); return true; }},
            fetch: async (url, options) => {
                assert.equal(url, '/api/track-activity');
                posts.push(JSON.parse(options.body).activity.type);
                return {ok: true, json: () => reply};
            }
        };
        tab.window = tab;
        vm.createContext(tab);
        vm.runInContext(tracking, tab);
        vm.runInContext(tracking, tab);
        return fire;
    }

    openTab(null);
    const activate = openTab(20, null, true);
    assert.equal(posts.length, 0);
    activate('prerenderingchange');
    await settle();
    const second = openTab(20);
    const clickBusiness = id => second('click', {target: {closest: () => ({
        dataset: {track: JSON.stringify({business_id: id})}, tagName: 'A'
    })}});
    clickBusiness(20);
    await settle();
    now += 1200;
    clickBusiness(20);
    clickBusiness(21);
    await settle();
    assert.deepEqual(posts, ['view', 'click', 'click']);
    openTab(20, 8);
    await settle();
    storage.set('session_id', 'new-session');
    openTab(20);
    await settle();
    assert.equal(posts.length, 5);
    now += 300000;
    openTab(20);
    await settle();
    assert.equal(posts.length, 6);
    for (const result of [{status: 'error'}, {status: 'success', recorded: false}, {status: 'success'}]) {
        reply = result;
        const before = posts.length;
        openTab(22);
        await settle();
        openTab(22);
        await settle();
        assert.equal(posts.length, before + 2);
    }
    reply = {status: 'success', recorded: true};
    for (let i = 100; i < 140; i++) {
        openTab(i);
        await settle();
    }
    assert.equal(JSON.parse(storage.get('localio:activity:v1')).length, 32);
    second('beforeunload');
    assert.equal(posts.at(-1), 'beacon');
}
