(function ($) {
    'use strict';
    $(function () {
        var button = document.getElementById('open-customer-display');
        if (!button) return;
        var autoOpenSetting = document.getElementById('customer-display-auto-open');
        var autoOpen = !autoOpenSetting || autoOpenSetting.value === '1';
        var scrollToggle = document.getElementById('customer-display-scroll-toggle');
        var detailsToggle = document.getElementById('customer-display-details-toggle');
        var autoScroll = true;
        var showDetails = true;
        try { autoScroll = localStorage.getItem('pos-customer-display-auto-scroll') !== 'off'; } catch (error) { /* Use the default for this session. */ }
        try { showDetails = localStorage.getItem('pos-customer-display-item-details') !== 'off'; } catch (error) { /* Use the default for this session. */ }
        function updateScrollToggle() {
            if (!scrollToggle) return;
            var label = 'Customer display auto-scroll: ' + (autoScroll ? 'on' : 'off');
            scrollToggle.setAttribute('aria-pressed', String(autoScroll));
            scrollToggle.setAttribute('aria-label', label);
            scrollToggle.title = label;
            var text = scrollToggle.querySelector('span');
            if (text) text.textContent = 'Auto-scroll: ' + (autoScroll ? 'On' : 'Off');
        }
        updateScrollToggle();
        if (scrollToggle) scrollToggle.addEventListener('click', function () {
            autoScroll = !autoScroll;
            try { localStorage.setItem('pos-customer-display-auto-scroll', autoScroll ? 'on' : 'off'); } catch (error) { /* Keep the choice until this page closes. */ }
            updateScrollToggle();
            send();
        });
        function updateDetailsToggle() {
            if (!detailsToggle) return;
            var label = 'Customer display product details: ' + (showDetails ? 'on' : 'off');
            detailsToggle.setAttribute('aria-pressed', String(showDetails));
            detailsToggle.setAttribute('aria-label', label);
            detailsToggle.title = label;
            var text = detailsToggle.querySelector('span');
            if (text) text.textContent = 'Item details: ' + (showDetails ? 'On' : 'Off');
        }
        updateDetailsToggle();
        if (detailsToggle) detailsToggle.addEventListener('click', function () {
            showDetails = !showDetails;
            try { localStorage.setItem('pos-customer-display-item-details', showDetails ? 'on' : 'off'); } catch (error) { /* Keep the choice until this page closes. */ }
            updateDetailsToggle();
            send();
        });
        var companionEnabled = false;
        var desktopAutomatic = false;
        try { desktopAutomatic = localStorage.getItem('amenador-display-mode') === 'desktop'; } catch (error) { /* Browser storage may be unavailable. */ }
        document.addEventListener('pos-companion-enabled', function (event) { companionEnabled = !!event.detail; send(); });
        document.addEventListener('pos-companion-mode', function (event) {
            desktopAutomatic = !!event.detail;
            if (desktopAutomatic && display && !display.closed) display.close();
        });
        var display = null;
        var screenDetails = null;
        var shuttingDown = false;
        var paymentVisible = false;
        var completedOrder = null;
        var completionSawEmpty = false;
        var completionTimer = null;
        var resultTimer = null;
        var processingStarted = 0;
        var lastOrder = null;
        var channel;
        try {
            channel = sessionStorage.getItem('pos_customer_display_channel');
            if (!channel) {
                channel = Array.from(crypto.getRandomValues(new Uint8Array(16)), function (value) { return value.toString(16).padStart(2, '0'); }).join('');
                sessionStorage.setItem('pos_customer_display_channel', channel);
            }
        } catch (error) {
            channel = Date.now().toString(36) + Math.random().toString(36).slice(2);
        }
        var windowName = 'customer-display-' + channel;
        var resultKey = 'pos_customer_display_result_' + channel;
        function clearResult() {
            clearTimeout(resultTimer);
            clearTimeout(completionTimer);
            completedOrder = null;
            processingStarted = 0;
            try { sessionStorage.removeItem(resultKey); } catch (error) { /* Storage is optional. */ }
        }
        function scheduleExpiry(delay) {
            clearTimeout(completionTimer);
            completionTimer = setTimeout(function () { clearResult(); send(); }, delay);
        }
        try {
            var savedResult = JSON.parse(sessionStorage.getItem(resultKey) || 'null');
            if (savedResult && savedResult.expires > Date.now() && savedResult.order && savedResult.order.payment && savedResult.order.payment.state === 'complete') {
                completedOrder = savedResult.order;
                scheduleExpiry(savedResult.expires - Date.now());
            } else {
                sessionStorage.removeItem(resultKey);
            }
        } catch (error) { /* Continue without restoring a previous result. */ }
        function displayUrl() {
            var url = new URL(button.dataset.url, window.location.href);
            var locationId = document.getElementById('location_id');
            if (locationId && locationId.value) url.searchParams.set('location_id', locationId.value);
            url.searchParams.set('channel', channel);
            return url;
        }
        function targetScreen() {
            if (!screenDetails) return window.screen;
            return Array.from(screenDetails.screens).find(function (screen) {
                return screen !== screenDetails.currentScreen;
            }) || screenDetails.currentScreen;
        }
        function placeDisplay() {
            if (!display || display.closed) return;
            var screen = targetScreen();
            try {
                display.moveTo(screen.availLeft || 0, screen.availTop || 0);
                display.resizeTo(screen.availWidth, screen.availHeight);
                display.postMessage({type: 'pos-customer-fullscreen'}, window.location.origin);
            } catch (error) { /* A browser may restrict window placement. */ }
        }
        async function detectScreens(interactive) {
            if (!window.getScreenDetails) return;
            try {
                if (!interactive) {
                    var permission = await navigator.permissions.query({name: 'window-management'});
                    if (permission.state !== 'granted') return;
                }
                if (!screenDetails) {
                    screenDetails = await window.getScreenDetails();
                    screenDetails.addEventListener('screenschange', placeDisplay);
                }
                placeDisplay();
            } catch (error) { /* Keep a full-size window if access is denied. */ }
        }
        function openDisplay(interactive) {
            if (shuttingDown) return;
            if (!display || display.closed) {
                var screen = targetScreen();
                display = window.open(displayUrl().toString(), windowName,
                    'popup=yes,fullscreen=yes,left=' + (screen.availLeft || 0) + ',top=' + (screen.availTop || 0) +
                    ',width=' + screen.availWidth + ',height=' + screen.availHeight);
            }
            if (!display) {
                button.title = 'Allow pop-ups, then click to enable the customer display';
                if (interactive) toastr.error('Allow pop-ups for this site to open the customer display automatically.');
                return;
            }
            button.title = 'Customer display: click to set up the second screen';
            if (interactive) display.focus();
            placeDisplay();
            send();
        }
        function number(selector, root) {
            var element = (root || $(document)).find(selector).first();
            if (!element.length) return 0;
            var value = element.is('input') ? __read_number(element) : __number_uf(element.text());
            return Number.isFinite(Number(value)) ? Number(value) : 0;
        }
        function money(value) { return __currency_trans_from_en(value, true); }
        function send() {
            if ((!display || display.closed) && !companionEnabled) { lastOrder = null; return; }
            var items = [];
            $('#pos_table tbody tr.product_row').each(function () {
                var row = $(this);
                var name = row.find('.pos-cart-product-name').first().text().trim();
                var item = {name: name || 'Item', quantity: __number_f(number('input.pos_quantity', row)), amount: money(number('input.pos_line_total', row))};
                var selectedLot = this.querySelector ? this.querySelector('select.lot_number option:checked') : null;
                if (selectedLot && selectedLot.value) {
                    if (selectedLot.dataset.displayLot) item.lot_number = selectedLot.dataset.displayLot;
                    if (selectedLot.dataset.displayExpiry) item.expiry_date = selectedLot.dataset.displayExpiry;
                }
                items.push(item);
                row.find('.product_modifier').each(function () {
                    var modifier = $(this);
                    var label = modifier.clone().children().remove().end().text().split('(')[0].trim();
                    items.push({name: '+ ' + label, quantity: __number_f(number('input.modifiers_quantity', modifier)), amount: money(number('input.modifiers_price', modifier) * number('input.modifiers_quantity', modifier))});
                });
            });
            var location = $('#select_location_id option:selected').text().trim() || $('.clean-pos-location-name').text().trim();
            var order = {
                items: items, location: location, currency_symbol: typeof __currency_symbol === 'string' ? __currency_symbol : '',
                subtotal: money(number('.price_total')),
                discount: money(number('#total_discount')),
                tax: money(number('#order_tax')),
                has_discount: items.length > 0 && number('#total_discount') !== 0,
                has_tax: items.length > 0 && number('#order_tax') !== 0,
                has_adjustments: items.length > 0 && Math.abs(number('#final_total_input') - number('.price_total') + number('#total_discount') - number('#order_tax')) > 0.005,
                total: items.length ? money(number('#final_total_input')) : money(0),
                adjustments: money(items.length ? number('#final_total_input') - number('.price_total') + number('#total_discount') - number('#order_tax') : 0)
            };
            if (completedOrder) {
                if (!items.length) completionSawEmpty = true;
                if (completionSawEmpty && items.length) {
                    clearResult();
                } else {
                    order = completedOrder;
                }
            }
            if (!completedOrder && paymentVisible && items.length) {
                order.payment = {
                    state: 'pending',
                    entered: money(number('#total_paying_input')),
                    balance: money(Math.max(0, number('#in_balance_due'))),
                    change: money(Math.max(0, number('#change_return')))
                };
            }
            order = Object.assign({}, order, {auto_scroll: autoScroll, show_item_details: showDetails});
            lastOrder = order;
            if (display && !display.closed) display.postMessage({type: 'pos-customer-order', order: order}, window.location.origin);
            if (companionEnabled) document.dispatchEvent(new CustomEvent('pos-customer-snapshot', {detail: order}));
        }
        button.addEventListener('click', function () {
            openDisplay(true);
            detectScreens(true);
        });
        window.addEventListener('message', function (event) {
            if (event.origin === window.location.origin && event.source && event.data && event.data.type === 'pos-customer-ready' &&
                event.data.channel === channel && (!display || display.closed || event.source === display)) {
                display = event.source;
                var desiredLocation = displayUrl().searchParams.get('location_id') || '';
                if ((event.data.locationId || '') !== desiredLocation) {
                    display.location.replace(displayUrl().toString());
                    return;
                }
                send();
                if (!event.data.configured) placeDisplay();
            }
        });
        $(document).on('invoice_total_calculated', function () { setTimeout(send, 0); });
        $('#modal_payment').on('show.bs.modal', function () {
            if (!completedOrder || completedOrder.payment.state !== 'processing') clearResult();
            paymentVisible = true;
            setTimeout(send, 0);
        }).on('hide.bs.modal', function () {
            paymentVisible = false;
            setTimeout(send, 0);
        });
        $(document).on('input change', '#modal_payment .payment-amount', function () { setTimeout(send, 0); });
        document.addEventListener('pos-customer-payment-processing', function (event) {
            clearResult();
            send();
            if (!lastOrder || !lastOrder.items.length) return;
            var credit = !!(event.detail && event.detail.credit);
            var entered = credit ? 0 : number('#total_paying_input');
            var total = number('#final_total_input');
            var payment = credit ? {entered: money(0), balance: money(Math.max(0, total)), change: money(0)} :
                (lastOrder.payment || {entered: money(entered), balance: money(Math.max(0, number('#in_balance_due'))), change: money(Math.max(0, number('#change_return')))});
            completedOrder = Object.assign({}, lastOrder, {payment: Object.assign({}, payment, {
                state: 'processing', fully_paid: !credit && total - entered <= 0.005
            })});
            processingStarted = Date.now();
            completionSawEmpty = false;
            send();
        });
        function showResult(state, detail) {
            if (!completedOrder || completedOrder.payment.state !== 'processing') return;
            var result = Object.assign({}, completedOrder, {payment: Object.assign({}, completedOrder.payment, {
                state: state, receipt: !!(detail && detail.receipt)
            })});
            var delay = Math.max(0, 2000 - (Date.now() - processingStarted));
            clearTimeout(resultTimer);
            resultTimer = setTimeout(function () {
                completedOrder = result;
                if (state === 'complete') {
                    try { sessionStorage.setItem(resultKey, JSON.stringify({order: result, expires: Date.now() + 10000})); } catch (error) { /* Storage is optional. */ }
                }
                send();
                scheduleExpiry(10000);
            }, delay);
        }
        document.addEventListener('pos-customer-payment-complete', function (event) { showResult('complete', event.detail); });
        document.addEventListener('pos-customer-payment-failed', function (event) { showResult(event.detail && event.detail.confirmed ? 'failed' : 'unconfirmed', event.detail); });
        $(document).on('input change', '#pos_table input, #pos_table select.lot_number, #final_total_input', function () { setTimeout(send, 0); });
        var orderRows = document.querySelector('#pos_table tbody');
        if (orderRows) new MutationObserver(function () { setTimeout(send, 0); }).observe(orderRows, {childList: true});
        // Also catches programmatic value changes, removals and form resets.
        window.setInterval(send, 500);
        window.addEventListener('pagehide', function () {
            shuttingDown = true;
        });
        window.addEventListener('pageshow', function (event) {
            if (event.persisted) {
                shuttingDown = false;
                if (autoOpen && !desktopAutomatic) {
                    setTimeout(function () { if (!display || display.closed) openDisplay(false); detectScreens(false); }, 1500);
                }
            }
        });
        if (autoOpen && !desktopAutomatic) {
            // Give an existing customer window time to reconnect before opening another.
            setTimeout(function () { if (!display || display.closed) openDisplay(false); detectScreens(false); }, 1500);
        }
    });
})(jQuery);
