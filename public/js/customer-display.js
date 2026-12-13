(function () {
    'use strict';
    var lastUpdate = 0;
    var previous = '';
    var configured = false;
    var fullscreenAttempted = false;
    var processingShownAt = 0;
    var resultDelay = null;
    var displayParameters = new URLSearchParams(window.location.search);
    var channel = displayParameters.get('channel') || '';
    var locationId = displayParameters.get('location_id') || '';
    var byId = function (id) { return document.getElementById(id); };
    function clear() {
        clearTimeout(resultDelay);
        processingShownAt = 0;
        byId('order-items').replaceChildren();
        byId('empty-order').hidden = false;
        byId('item-count').textContent = '0 items';
        ['subtotal', 'total'].forEach(function (key) { byId('order-' + key).textContent = '\u2014'; });
        ['discount', 'tax', 'adjustments'].forEach(function (key) { byId(key + '-row').hidden = true; });
        byId('display-payment').hidden = true;
        byId('payment-status-overlay').hidden = true;
        byId('connection-status').textContent = 'Waiting for register';
        previous = '';
    }
    window.addEventListener('message', function (event) {
        if (event.origin !== window.location.origin || !window.opener || event.source !== window.opener || !event.data) return;
        if (event.data.type === 'pos-customer-clear') { clear(); return; }
        if (event.data.type === 'pos-customer-fullscreen') {
            configured = true;
            enterFullscreen();
            return;
        }
        if (event.data.type !== 'pos-customer-order') return;
        renderOrder(event.data.order);
    });
    function renderOrder(order) {
        if (!order || !Array.isArray(order.items)) return;
        lastUpdate = Date.now();
        byId('connection-status').textContent = 'Connected to register';
        var incomingState = order.payment && order.payment.state;
        if (incomingState === 'processing') {
            if (!processingShownAt) processingShownAt = Date.now();
            clearTimeout(resultDelay);
        } else if (processingShownAt && ['complete', 'failed', 'unconfirmed'].includes(incomingState)) {
            var remaining = 2000 - (Date.now() - processingShownAt);
            if (remaining > 0) {
                clearTimeout(resultDelay);
                resultDelay = setTimeout(function () { renderOrder(order); }, remaining);
                return;
            }
            processingShownAt = 0;
        } else {
            clearTimeout(resultDelay);
            processingShownAt = 0;
        }
        var signature = JSON.stringify(order);
        if (signature === previous) return;
        previous = signature;
        byId('display-location').textContent = order.location || document.body.dataset.context || '';
        var fragment = document.createDocumentFragment();
        order.items.forEach(function (item, index) {
            var row = document.createElement('div'); row.className = 'order-item';
            var name = document.createElement('div');
            var sequence = document.createElement('small'); sequence.textContent = String(index + 1).padStart(2, '0');
            var label = document.createElement('strong'); label.textContent = item.name;
            name.append(sequence, label); row.append(name);
            [item.quantity, item.amount].forEach(function (value) { var cell = document.createElement('span'); cell.textContent = value; row.append(cell); });
            fragment.append(row);
        });
        byId('order-items').replaceChildren(fragment);
        byId('empty-order').hidden = order.items.length > 0;
        byId('item-count').textContent = order.items.length + (order.items.length === 1 ? ' item' : ' items');
        ['subtotal', 'total', 'discount', 'tax', 'adjustments'].forEach(function (key) { byId('order-' + key).textContent = order[key]; });
        ['discount', 'tax', 'adjustments'].forEach(function (key) { byId(key + '-row').hidden = !order['has_' + key]; });
        var payment = order.payment;
        byId('display-payment').hidden = !payment || !order.items.length;
        byId('payment-status-overlay').hidden = !payment || !order.items.length || !['processing', 'complete'].includes(payment.state);
        if (payment && order.items.length) {
            var complete = payment.state === 'complete';
            var status = payment.state === 'processing' ? 'Processing payment…' :
                payment.state === 'failed' ? 'Payment could not be completed' :
                    payment.state === 'unconfirmed' ? 'Payment could not be confirmed' :
                        complete ? (payment.fully_paid ? 'Payment successful' : 'Sale saved — balance due') : 'Payment in progress';
            var note = payment.state === 'processing' ? 'Please wait' :
                payment.state === 'failed' ? 'Please speak to the cashier' :
                    payment.state === 'unconfirmed' ? 'The cashier will check the sale before retrying' :
                        complete ? (payment.receipt ? 'Please collect your receipt and or Change before you leave.' : (payment.fully_paid ? 'Thank you' : 'A balance remains')) : 'Amounts entered, awaiting confirmation';
            byId('display-payment').dataset.state = payment.state;
            byId('display-payment-status').textContent = status;
            byId('display-payment-note').textContent = note;
            byId('display-payment-entered-label').textContent = complete ? 'Amount paid' : 'Amount entered';
            ['entered', 'balance', 'change'].forEach(function (key) { byId('display-payment-' + key).textContent = payment[key] || '—'; });
            byId('payment-status-overlay').dataset.state = payment.state;
            byId('payment-overlay-title').textContent = status;
            byId('payment-overlay-note').textContent = note;
            byId('payment-overlay-amounts').hidden = !complete;
            if (complete) ['entered', 'balance', 'change'].forEach(function (key) { byId('payment-overlay-' + key).textContent = payment[key] || '—'; });
        }
        byId('order-items').scrollTop = byId('order-items').scrollHeight;
    }
    async function enterFullscreen(interactive) {
        if (document.fullscreenElement || !document.documentElement.requestFullscreen) return;
        if (fullscreenAttempted && !interactive) return;
        fullscreenAttempted = true;
        try {
            var options = { navigationUI: 'hide' };
            if (window.getScreenDetails) {
                var permission = await navigator.permissions.query({ name: 'window-management' });
                if (permission.state === 'granted') {
                    var host = window.opener && !window.opener.closed ? window.opener : window;
                    var details = await host.getScreenDetails();
                    options.screen = host === window ? details.currentScreen :
                        Array.from(details.screens).find(function (screen) {
                            return screen !== details.currentScreen;
                        }) || details.currentScreen;
                }
            }
            await document.documentElement.requestFullscreen(options);
        } catch (error) {
            byId('display-fullscreen').title = 'Click to enter full screen';
        }
    }
    byId('display-fullscreen').addEventListener('click', function () { enterFullscreen(true); });
    document.addEventListener('fullscreenchange', function () {
        byId('display-fullscreen').hidden = !!document.fullscreenElement;
    });
    function requestOrder() {
        if (window.opener && !window.opener.closed) window.opener.postMessage({ type: 'pos-customer-ready', configured: configured, channel: channel, locationId: locationId }, window.location.origin);
        if (lastUpdate && Date.now() - lastUpdate > 5000) { clear(); lastUpdate = 0; }
    }
    if (window.amenadorDisplay) {
        byId('display-fullscreen').hidden = true;
        window.amenadorDisplay.onState(function (state) {
            if (!state.connected || !state.order) {
                clear();
                byId('connection-status').textContent = state.connected ? 'Waiting for register' : 'Disconnected — waiting to reconnect';
                return;
            }
            renderOrder(state.order);
        });
        window.amenadorDisplay.ready();
    } else {
        requestOrder();
        window.setInterval(requestOrder, 1000);
    }
})();
