const test = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

test('display keeps processing visible for two seconds after receiving it', () => {
    let now = 10000;
    const timers = [], handlers = {}, elements = {};
    function element() { return { textContent: '', hidden: false, dataset: {}, style: {setProperty() {}}, classList: {add() {}, remove() {}, toggle() {}}, append() { }, replaceChildren() { }, addEventListener() { } }; }
    const document = {
        body: { dataset: {} }, documentElement: {}, getElementById(id) { return elements[id] ||= element(); },
        createElement: element, createDocumentFragment: element, addEventListener() { }
    };
    const opener = { closed: false, postMessage() { } };
    const window = { location: { search: '', origin: 'http://localhost' }, opener, addEventListener(name, fn) { handlers[name] = fn; }, setInterval() { } };
    const context = {
        window, document, URLSearchParams, Date: class extends Date { static now() { return now; } },
        setTimeout(fn, delay) { const timer = { fn, due: now + delay, cancelled: false }; timers.push(timer); return timer; },
        clearTimeout(timer) { if (timer) timer.cancelled = true; }
    };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/js/customer-display.js'), 'utf8'), context);
    const order = {
        items: [{ name: 'Item', quantity: '1', amount: '10' }], subtotal: '10', total: '10', discount: '0', tax: '0', adjustments: '0',
        payment: { state: 'processing', entered: '10', balance: '0', change: '0' }
    };
    const send = value => handlers.message({ origin: 'http://localhost', source: opener, data: { type: 'pos-customer-order', order: value } });
    send(order);
    assert.equal(elements['display-payment-status'].textContent, 'Processing payment…');
    assert.equal(elements['payment-status-overlay'].hidden, false);
    assert.equal(elements['payment-status-overlay'].dataset.state, 'processing');
    now += 1000;
    send({ ...order, payment: { ...order.payment, state: 'complete', fully_paid: true, receipt: true } });
    assert.equal(elements['display-payment-status'].textContent, 'Processing payment…');
    now += 1000;
    timers.filter(timer => !timer.cancelled && timer.due <= now).forEach(timer => timer.fn());
    assert.equal(elements['display-payment-status'].textContent, 'Payment successful');
    assert.equal(elements['payment-overlay-title'].textContent, 'Payment successful');
    assert.equal(elements['payment-overlay-note'].textContent, 'Please collect your receipt and or Change before you leave.');
    assert.equal(elements['payment-overlay-amounts'].hidden, false);
    send({ ...order, payment: { ...order.payment, state: 'failed' } });
    assert.equal(elements['payment-status-overlay'].hidden, true);
});

test('long baskets cycle through pages and preserve position on payment updates', () => {
    const handlers = {}, elements = {}, timers = [];
    function element() { return { textContent: '', children: [], hidden: false, dataset: {}, scrollTop: 0, scrollHeight: 0, clientHeight: 0, style: {setProperty(name, value) { this[name] = value; }}, classList: {values: new Set(), add(name) { this.values.add(name); }, remove(name) { this.values.delete(name); }, toggle(name, on) { if (on) this.add(name); else this.remove(name); }},
        append(...children) { this.children.push(...children); }, replaceChildren(...children) { this.children = children; }, addEventListener(name, fn) { this[name] = fn; }, scrollTo(options) { this.scrollTop = options.top; } }; }
    const document = {body: {dataset: {}}, documentElement: {}, getElementById(id) { return elements[id] ||= element(); }, createElement: element, createDocumentFragment: element, addEventListener() {}};
    const opener = {closed: false, postMessage() {}};
    const window = {location: {search: '', origin: 'http://localhost'}, opener, addEventListener(name, fn) { handlers[name] = fn; }, setInterval() {}};
    const context = {window, document, URLSearchParams, Date, setTimeout(fn, delay) { const timer = {fn, delay}; timers.push(timer); return timer; }, clearTimeout(timer) { if (timer) timer.cancelled = true; }};
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/js/customer-display.js'), 'utf8'), context);
    const list = elements['order-items']; list.scrollHeight = 1000; list.clientHeight = 200;
    const order = {items: [{name: 'One', quantity: '1', amount: '₵ 5.00'}], currency_symbol: '₵', subtotal: '5', total: '5'};
    const send = value => handlers.message({origin: 'http://localhost', source: opener, data: {type: 'pos-customer-order', order: value}});
    send(order);
    const amount = list.children[0].children[0].children[2];
    assert.equal(elements['order-amount-heading'].textContent, 'AMOUNT (₵)');
    assert.equal(amount.textContent, '5.00');
    send({...order, items: [{name: 'One', quantity: '1', amount: '-5.00 ₵'}]});
    assert.equal(list.children[0].children[0].children[2].textContent, '-5.00');
    send(order);
    assert.equal(list.classList.values.has('is-compact'), true);
    assert.equal(list.style['--compact-row-height'], '42px');
    list.scrollTop = 800; // Browsers clamp the initial scroll to the maximum.
    let timer = timers.at(-1); assert.equal(timer.delay, 5000); timer.fn();
    assert.equal(list.scrollTop, 0);
    timer = timers.at(-1); timer.fn(); assert.equal(list.scrollTop, 160);
    send({...order, payment: {state: 'pending'}});
    assert.equal(list.scrollTop, 160);
    send({...order, auto_scroll: false});
    assert.equal(timers.at(-1).cancelled, true);
    send({...order, auto_scroll: true});
    const oldTimer = timers.at(-1); list.wheel();
    assert.equal(oldTimer.cancelled, true);
    assert.equal(timers.at(-1).delay, 5000);
    send({...order, items: Array.from({length: 10}, () => order.items[0])});
    assert.equal(list.style['--compact-row-height'], '20px');
    assert.equal(list.style['--compact-font-size'], '13px');
    send({...order, items: Array.from({length: 20}, () => order.items[0])});
    assert.equal(list.style['--compact-row-height'], '12px');
    assert.equal(list.style['--compact-font-size'], '9px');
    const detailed = {...order, items: [{...order.items[0], sku: 'A1', lot_number: 'LOT-7', expiry_date: '31/12/2027'}]};
    send(detailed);
    assert.equal(list.children[0].children[0].children[0].children[1].children[1].textContent, 'Expires: 31/12/2027 · Batch: LOT-7');
    assert.equal(list.classList.values.has('has-details'), true);
    send({...detailed, show_item_details: false});
    assert.equal(list.children[0].children[0].children[0].children[1].children.length, 1);
    assert.equal(list.classList.values.has('has-details'), false);
    handlers.message({origin: 'http://localhost', source: opener, data: {type: 'pos-customer-clear'}});
    assert.equal(timers.at(-1).cancelled, true);
});
