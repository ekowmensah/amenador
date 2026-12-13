(function () {
    'use strict';
    var lastUpdate = 0;
    var previous = '';
    var configured = false;
    var fullscreenAttempted = false;
    var processingShownAt = 0;
    var resultDelay = null;
    var scrollTimer = null;
    var previousItems = '';
    var itemCount = 0;
    var hasItemDetails = false;
    var autoScroll = true;
    var displayParameters = new URLSearchParams(window.location.search);
    var channel = displayParameters.get('channel') || '';
    var locationId = displayParameters.get('location_id') || '';
    var byId = function (id) { return document.getElementById(id); };
    var orderItems = byId('order-items');
    var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)');
    function fitOrderItems() {
        orderItems.classList.remove('is-compact');
        if (itemCount && orderItems.clientHeight > 0 && orderItems.scrollHeight > orderItems.clientHeight + 1) {
            var height = Math.max(hasItemDetails ? 24 : 12, Math.min(42, Math.floor(orderItems.clientHeight / itemCount)));
            var fontSize = hasItemDetails ? Math.max(10, Math.min(16, Math.floor((height - 3) / 2))) : Math.max(9, Math.min(17, Math.floor(height * 0.65)));
            orderItems.style.setProperty('--compact-row-height', height + 'px');
            orderItems.style.setProperty('--compact-font-size', fontSize + 'px');
            orderItems.classList.add('is-compact');
        }
    }
    function scheduleOrderScroll() {
        clearTimeout(scrollTimer);
        if (!previousItems || !autoScroll || (reducedMotion && reducedMotion.matches)) return;
        scrollTimer = setTimeout(function () {
            var maximum = Math.max(0, orderItems.scrollHeight - orderItems.clientHeight);
            if (maximum > 1 && orderItems.clientHeight > 0 && !document.hidden) {
                var next = orderItems.scrollTop >= maximum - 2 ? 0 : Math.min(maximum, orderItems.scrollTop + orderItems.clientHeight * 0.8);
                if (typeof orderItems.scrollTo === 'function') orderItems.scrollTo({top: next, behavior: 'smooth'});
                else orderItems.scrollTop = next;
            }
            scheduleOrderScroll();
        }, 5000);
    }
    ['wheel', 'touchstart', 'pointerdown', 'keydown'].forEach(function (event) {
        orderItems.addEventListener(event, scheduleOrderScroll, {passive: true});
    });
    if (window.ResizeObserver) new window.ResizeObserver(fitOrderItems).observe(orderItems);
    else window.addEventListener('resize', fitOrderItems);
    function clear() {
        clearTimeout(resultDelay);
        clearTimeout(scrollTimer);
        previousItems = '';
        itemCount = 0;
        hasItemDetails = false;
        processingShownAt = 0;
        byId('order-items').replaceChildren();
        byId('empty-order').hidden = false;
        byId('item-count').textContent = '0 items';
        byId('order-amount-heading').textContent = 'AMOUNT';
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
        var itemsSignature = JSON.stringify(order.items);
        var itemsChanged = itemsSignature !== previousItems;
        var nextAutoScroll = order.auto_scroll !== false;
        var scrollSettingChanged = autoScroll !== nextAutoScroll;
        autoScroll = nextAutoScroll;
        var symbol = typeof order.currency_symbol === 'string' ? order.currency_symbol.trim() : '';
        if (!symbol && order.items.length) {
            var sample = String(order.total || order.items[0].amount || '');
            var prefix = sample.match(/^[^0-9]*/)[0].replace(/[\s+\-()]/g, '');
            var suffix = sample.match(/[^0-9]*$/)[0].replace(/[\s+\-()]/g, '');
            symbol = prefix || suffix;
        }
        byId('order-amount-heading').textContent = symbol ? 'AMOUNT (' + symbol + ')' : 'AMOUNT';
        var oldScrollTop = orderItems.scrollTop;
        var showItemDetails = order.show_item_details !== false;
        hasItemDetails = showItemDetails && order.items.some(function (item) { return !!(item.lot_number || item.expiry_date); });
        orderItems.classList.toggle('has-details', hasItemDetails);
        var fragment = document.createDocumentFragment();
        order.items.forEach(function (item, index) {
            var row = document.createElement('div'); row.className = 'order-item';
            var name = document.createElement('div');
            var sequence = document.createElement('small'); sequence.textContent = String(index + 1).padStart(2, '0');
            var copy = document.createElement('div'); copy.className = 'order-item-copy';
            var label = document.createElement('strong'); label.textContent = item.name; label.title = item.name;
            copy.append(label);
            var details = [];
            if (showItemDetails && item.expiry_date) details.push('Expires: ' + item.expiry_date);
            if (showItemDetails && item.lot_number) details.push('Batch: ' + item.lot_number);
            if (details.length) {
                var meta = document.createElement('span'); meta.className = 'order-item-meta';
                meta.textContent = details.join(' · '); meta.title = meta.textContent; copy.append(meta);
            }
            name.append(sequence, copy); row.append(name);
            var quantity = document.createElement('span'); quantity.textContent = item.quantity; row.append(quantity);
            var amount = document.createElement('span'); amount.className = 'order-item-amount';
            var formatted = String(item.amount == null ? '' : item.amount);
            amount.textContent = symbol ? formatted.replace(symbol, '').trim() : formatted;
            row.append(amount);
            fragment.append(row);
        });
        orderItems.replaceChildren(fragment);
        itemCount = order.items.length;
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
        fitOrderItems();
        orderItems.scrollTop = itemsChanged ? orderItems.scrollHeight : oldScrollTop;
        if (itemsChanged) {
            previousItems = order.items.length ? itemsSignature : '';
        }
        if (itemsChanged || scrollSettingChanged) scheduleOrderScroll();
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
