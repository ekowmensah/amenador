const test = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const source = fs.readFileSync(path.join(__dirname, '../../public/js/customer-display-pos.js'), 'utf8');

function setup(storage = {}) {
    const handlers = {}, timers = [];
    let now = 10000;
    const state = {items: true, total: 100, entered: 40, balance: 60, change: 0};
    const popup = {closed: false, messages: [], postMessage(value) { this.messages.push(value); }, focus() {}, moveTo() {}, resizeTo() {}};
    const button = {dataset: {url: 'http://localhost/display'}, addEventListener(name, fn) { handlers['button:' + name] = fn; }};
    const toggle = {setAttribute() {}, querySelector() { return {}; }, addEventListener(name, fn) { handlers['details:' + name] = fn; }};
    const doc = {getElementById(id) { return id === 'open-customer-display' ? button : id === 'customer-display-details-toggle' ? toggle : null; }, querySelector() { return null; },
        addEventListener(name, fn) { handlers['document:' + name] = fn; }, dispatchEvent() {}};
    const win = {location: {href: 'http://localhost/pos/create', origin: 'http://localhost'}, screen: {},
        addEventListener() {}, setInterval() {}, open() { return popup; }};
    const row = {dataset: {displaySku: 'SKU-1'}, querySelector() { return state.lot || null; }};
    function collection(selector, context) {
        const obj = {
            length: selector === '#pos_table tbody tr.product_row' || selector === '.product_modifier' ? 0 : 1,
            first() { return this; },
            find(s) { return collection(s, context === row || selector === row ? row : doc); },
            is(s) { return s === 'input' && String(selector).startsWith('#') && ['#final_total_input', '#total_paying_input', '#in_balance_due', '#change_return'].includes(selector); },
            text() { if (selector === '.pos-cart-product-name') return 'Sample'; if (selector === '.price_total') return String(state.total); return '0'; },
            each(fn) { if (selector === '#pos_table tbody tr.product_row' && state.items) fn.call(row); return this; },
            on(name, selectorOrFn, fn) { if (typeof selectorOrFn === 'function') handlers[String(selector) + ':' + name] = selectorOrFn; else handlers[String(selector) + ':' + name] = fn; return this; },
            value() { return ({'#final_total_input': state.total, '#total_paying_input': state.entered, '#in_balance_due': state.balance, '#change_return': state.change})[selector] || 0; }
        };
        return obj;
    }
    function $(arg) { if (typeof arg === 'function') return arg(); return collection(arg, arg); }
    const ctx = {window: win, document: doc, jQuery: $, URL, Uint8Array, crypto: {getRandomValues: a => a.fill(7)},
        sessionStorage: {getItem: k => storage[k], setItem: (k, v) => { storage[k] = v; }, removeItem: k => { delete storage[k]; }}, localStorage: {getItem: k => storage[k], setItem: (k, v) => { storage[k] = v; }},
        Date: class extends Date { static now() { return now; } },
        setTimeout(fn, delay) { const timer = {fn, due: now + (delay || 0), cancelled: false}; timers.push(timer); return timer; }, clearTimeout(timer) { if (timer) timer.cancelled = true; },
        __read_number: el => el.value(), __number_uf: value => Number(value) || 0, __number_f: String,
        __currency_trans_from_en: value => String(value), MutationObserver: function () { this.observe = () => {}; }, CustomEvent: function () {}};
    vm.runInNewContext(source, ctx);
    handlers['button:click']();
    function flush() { while (timers.some(t => !t.cancelled && t.due <= now)) { const index = timers.findIndex(t => !t.cancelled && t.due <= now); timers.splice(index, 1)[0].fn(); } }
    function advance(ms) { now += ms; flush(); }
    function last() { return popup.messages.filter(message => message.type === 'pos-customer-order').at(-1).order; }
    return {state, handlers, timers, flush, advance, last, storage};
}

test('selected batch and expiry follow the item details toggle', () => {
    const app = setup();
    app.state.lot = {value: '12', dataset: {displayLot: 'B-7', displayExpiry: '31/12/2027'}};
    app.handlers['details:click']();
    assert.equal(app.last().show_item_details, false);
    assert.equal(app.storage['pos-customer-display-item-details'], 'off');
    app.handlers['details:click']();
    assert.equal(app.last().show_item_details, true);
    assert.equal(app.last().items[0].sku, undefined);
    assert.equal(app.last().items[0].lot_number, 'B-7');
    assert.equal(app.last().items[0].expiry_date, '31/12/2027');
    app.state.lot = {value: '', dataset: {displayLot: 'not selected'}};
    app.handlers['details:click']();
    assert.equal(app.last().items[0].lot_number, undefined);
});

test('checkout snapshots disappear on cancel and confirm only after success', () => {
    const app = setup();
    app.handlers['#modal_payment:show.bs.modal'](); app.flush();
    assert.equal(app.last().payment.state, 'pending');
    assert.equal(app.last().payment.entered, '40');
    assert.equal(app.last().payment.balance, '60');
    app.handlers['#modal_payment:hide.bs.modal'](); app.flush();
    assert.equal(app.last().payment, undefined);
    app.handlers['#modal_payment:show.bs.modal'](); app.flush();
    app.handlers['document:pos-customer-payment-processing']({detail: {}});
    assert.equal(app.last().payment.state, 'processing');
    app.handlers['document:pos-customer-payment-complete']({detail: {receipt: true}});
    assert.equal(app.last().payment.state, 'processing');
    app.advance(1999);
    assert.equal(app.last().payment.state, 'processing');
    app.advance(1);
    assert.equal(app.last().payment.state, 'complete');
    assert.equal(app.last().payment.fully_paid, false);
    assert.equal(app.last().payment.receipt, true);
    app.handlers['#modal_payment:hide.bs.modal']();
    app.state.items = false; app.flush();
    assert.equal(app.last().payment.state, 'complete');
    app.advance(10000);
    assert.equal(app.last().payment, undefined);
});

test('a fully paid checkout reports completion with its change', () => {
    const app = setup();
    app.state.entered = 120; app.state.balance = 0; app.state.change = 20;
    app.handlers['#modal_payment:show.bs.modal'](); app.flush();
    app.handlers['document:pos-customer-payment-processing']({detail: {}});
    app.handlers['document:pos-customer-payment-complete']({detail: {}}); app.advance(2000);
    assert.equal(app.last().payment.fully_paid, true);
    assert.equal(app.last().payment.change, '20');
});

test('express and credit sales display a saved status without an open payment modal', () => {
    const app = setup();
    app.state.entered = 100; app.state.balance = 0;
    app.handlers['document:pos-customer-payment-processing']({detail: {}});
    app.handlers['document:pos-customer-payment-complete']({detail: {receipt: true}}); app.advance(2000);
    assert.equal(app.last().payment.state, 'complete');
    assert.equal(app.last().payment.fully_paid, true);
    assert.equal(app.last().payment.receipt, true);

    const credit = setup();
    credit.handlers['document:pos-customer-payment-processing']({detail: {credit: true}});
    credit.handlers['document:pos-customer-payment-complete']({detail: {credit: true}}); credit.advance(2000);
    assert.equal(credit.last().payment.fully_paid, false);
    assert.equal(credit.last().payment.entered, '0');
    assert.equal(credit.last().payment.balance, '100');
});

test('slow and unsuccessful saves never report success', () => {
    const app = setup();
    app.handlers['document:pos-customer-payment-processing']({detail: {}});
    app.advance(5000);
    assert.equal(app.last().payment.state, 'processing');
    app.handlers['document:pos-customer-payment-failed']({detail: {confirmed: true}}); app.flush();
    assert.equal(app.last().payment.state, 'failed');

    app.handlers['document:pos-customer-payment-processing']({detail: {}});
    app.handlers['document:pos-customer-payment-failed']({detail: {confirmed: false}});
    app.advance(2000);
    assert.equal(app.last().payment.state, 'unconfirmed');
});

test('confirmed result survives navigation and clears when checkout starts again', () => {
    const first = setup();
    first.state.entered = 100; first.state.balance = 0;
    first.handlers['document:pos-customer-payment-processing']({detail: {}});
    first.handlers['document:pos-customer-payment-complete']({detail: {}}); first.advance(2000);
    const nextPage = setup(first.storage);
    assert.equal(nextPage.last().payment.state, 'complete');
    nextPage.handlers['#modal_payment:show.bs.modal'](); nextPage.flush();
    assert.equal(nextPage.last().payment.state, 'pending');
});
