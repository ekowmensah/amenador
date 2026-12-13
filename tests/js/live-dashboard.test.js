const test = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

test('dashboard refreshes live figures and honors a location filter', async () => {
    const elements = {}, listeners = {}, timers = [], requests = [];
    function makeElement(id) {
        return {id, textContent: '', value: '', hidden: false, style: {}, dataset: {}, children: [], attributes: {},
            classList: {add() {}, remove() {}}, addEventListener(name, fn) { listeners[id + ':' + name] = fn; },
            appendChild(child) { this.children.push(child); }, replaceChildren(...children) { this.children = children; }, setAttribute(name, value) { this.attributes[name] = value; }};
    }
    function get(id) { return elements[id] ||= makeElement(id); }
    const status = makeElement('status');
    const root = get('live-dashboard'); root.dataset = {url: '/live-dashboard/data', today: '2026-12-13'}; root.querySelector = () => status;
    get('live-start').value = '2026-12-13'; get('live-end').value = '2026-12-13'; get('live-period').value = 'today';
    const document = {hidden: false, getElementById: get, createElement: makeElement, createElementNS: (_, name) => makeElement(name), addEventListener(name, fn) { listeners['document:' + name] = fn; }};
    let sales = 100;
    function response() { return {totals: {sell: sales, purchase: 20, expense: 5, sales_count: 1}, stock: {tracked: 2, healthy: 1, low: 1, out: 0, alerts: []}, series: [{label: '10:00', sell: sales, purchase: 20, expense: 5}], stock_series: [{label: '10:00', sell: 1, purchase: 0, stock_adjustment: 0}], hourly: true, recent: [], updated_at: '2026-12-13T10:00:00Z'}; }
    const context = {document, window: {matchMedia: () => ({matches: true})}, URLSearchParams, AbortController, Intl, Date, Set, Math,
        fetch(url) { requests.push(url); return Promise.resolve({ok: true, json: () => Promise.resolve(response())}); },
        setTimeout(fn, delay) { timers.push({fn, delay}); return timers.length; }, clearTimeout() {},
        requestAnimationFrame() {}, cancelAnimationFrame() {}, __currency_trans_from_en: value => 'GHS ' + value};
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/js/live-dashboard.js'), 'utf8'), context);
    const settle = () => new Promise(resolve => setImmediate(resolve));
    await settle();
    assert.equal(get('live-sales').textContent, 'GHS 100');
    assert.equal(get('live-alert-count').textContent, '1');
    assert.match(get('live-path-sell').attributes.d, /^M/);
    assert.match(get('live-stock-path-sell').attributes.d, /^M/);
    assert.equal(timers.at(-1).delay, 5000);
    sales = 150; timers.at(-1).fn(); await settle();
    assert.equal(get('live-sales').textContent, 'GHS 150');
    get('live-location').value = '2'; listeners['live-location:change'](); await settle();
    assert.match(requests.at(-1), /location_id=2/);
});
