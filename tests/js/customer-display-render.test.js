const test = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

test('display keeps processing visible for two seconds after receiving it', () => {
    let now = 10000;
    const timers = [], handlers = {}, elements = {};
    function element() { return { textContent: '', hidden: false, dataset: {}, append() { }, replaceChildren() { }, addEventListener() { } }; }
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
