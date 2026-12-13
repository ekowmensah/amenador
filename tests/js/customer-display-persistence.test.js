const test = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const source = fs.readFileSync(path.join(__dirname, '../../public/js/customer-display-pos.js'), 'utf8');

function posPage(storage, popup) {
    const listeners = {};
    const timers = [];
    const button = {dataset: {url: 'http://localhost/pos/customer-display'}, addEventListener: (name, fn) => { listeners['button:' + name] = fn; }};
    const toggleLabel = {};
    const toggle = {attributes: {}, setAttribute(key, value) { this.attributes[key] = value; }, querySelector() { return toggleLabel; }, addEventListener(name, fn) { listeners['toggle:' + name] = fn; }};
    const elements = {'open-customer-display': button, 'customer-display-scroll-toggle': toggle, 'customer-display-auto-open': {value: '1'}, location_id: {value: '1'}};
    const document = {
        getElementById: id => elements[id] || null,
        querySelector: () => null,
        addEventListener: (name, fn) => { listeners['document:' + name] = fn; },
        dispatchEvent: () => {},
    };
    const window = {
        location: {href: 'http://localhost/pos/create', origin: 'http://localhost'},
        screen: {}, addEventListener: (name, fn) => { listeners['window:' + name] = fn; },
        setInterval: () => {}, open: () => { popup.opens++; return popup; },
    };
    function collection() { return {length: 0, first() { return this; }, find() { return this; }, is() { return false; }, text() { return ''; }, each() { return this; }, on() { return this; }}; }
    function $(arg) { if (typeof arg === 'function') { arg(); return; } return collection(); }
    const store = {getItem: key => storage[key] || null, setItem: (key, value) => { storage[key] = value; }};
    const context = {window, document, jQuery: $, sessionStorage: store, localStorage: store,
        crypto: {getRandomValues: array => array.fill(7)}, URL, Uint8Array,
        setTimeout: fn => { timers.push(fn); }, MutationObserver: function () { this.observe = () => {}; },
        __number_f: value => String(value), __currency_trans_from_en: value => String(value), __number_uf: () => 0,
        CustomEvent: function () {}, toastr: {error: () => {}}};
    vm.runInNewContext(source, context);
    return {listeners, timers, window, toggle, toggleLabel};
}

test('auto-scroll toggle updates the display and persists across POS pages', () => {
    const storage = {};
    const popup = {opens: 0, closed: false, messages: [], postMessage(message) { this.messages.push(message); }, focus() {}, moveTo() {}, resizeTo() {}};
    const first = posPage(storage, popup);
    first.listeners['button:click']();
    first.listeners['toggle:click']();
    assert.equal(storage['pos-customer-display-auto-scroll'], 'off');
    assert.equal(first.toggle.attributes['aria-pressed'], 'false');
    assert.equal(popup.messages.at(-1).order.auto_scroll, false);
    const second = posPage(storage, popup);
    assert.equal(second.toggleLabel.textContent, 'Auto-scroll: Off');
    second.listeners['window:message']({origin: 'http://localhost', source: popup,
        data: {type: 'pos-customer-ready', channel: storage.pos_customer_display_channel, locationId: '1', configured: true}});
    assert.equal(popup.messages.at(-1).order.auto_scroll, false);
});

test('customer window survives navigation and reconnects to the next POS page', () => {
    const storage = {};
    const popup = {opens: 0, closed: false, messages: [], close() { this.closed = true; }, focus() {}, moveTo() {}, resizeTo() {},
        postMessage(message) { this.messages.push(message); }, location: {replace() { throw new Error('unexpected location change'); }}};
    const first = posPage(storage, popup);
    first.listeners['button:click']();
    assert.equal(popup.opens, 1);
    first.listeners['window:pagehide']();
    assert.equal(popup.closed, false);

    const second = posPage(storage, popup);
    second.listeners['window:message']({origin: 'http://localhost', source: popup,
        data: {type: 'pos-customer-ready', channel: storage.pos_customer_display_channel, locationId: '1', configured: true}});
    assert.equal(popup.messages.at(-1).type, 'pos-customer-order');
    second.timers.forEach(fn => fn());
    assert.equal(popup.opens, 1);
});

test('a different channel cannot claim the customer window', () => {
    const storage = {};
    const popup = {opens: 0, closed: false, messages: [], postMessage(message) { this.messages.push(message); }};
    const page = posPage(storage, popup);
    page.listeners['window:message']({origin: 'http://localhost', source: popup,
        data: {type: 'pos-customer-ready', channel: 'other', locationId: '1', configured: true}});
    assert.equal(popup.messages.length, 0);
});

test('reconnected display reloads for the active business location', () => {
    const storage = {};
    let replacement;
    const popup = {closed: false, messages: [], postMessage(message) { this.messages.push(message); },
        location: {replace(url) { replacement = new URL(url); }}};
    const page = posPage(storage, popup);
    page.listeners['window:message']({origin: 'http://localhost', source: popup,
        data: {type: 'pos-customer-ready', channel: storage.pos_customer_display_channel, locationId: '2', configured: true}});
    assert.equal(replacement.searchParams.get('location_id'), '1');
    assert.equal(replacement.searchParams.get('channel'), storage.pos_customer_display_channel);
    assert.equal(popup.messages.length, 0);
});
