// Run with node tests/refresh_tracking_checks.cjs. No browser, network or wall-clock waits.
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');
const read = file => fs.readFileSync(path.join(__dirname, '..', file), 'utf8');
const csrf = read('resources/views/partials/prevent_page_expired.blade.php').split('<script>')[1].split('</script>')[0];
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
    console.log('CSRF scheduling, visibility, concurrent refresh, token propagation and tracking checks passed');
}
check().catch(error => { console.error(error); process.exitCode=1; });
