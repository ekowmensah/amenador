(function () {
    'use strict';
    var root = document.getElementById('live-dashboard');
    if (!root) return;
    var byId = function (id) { return document.getElementById(id); };
    var location = byId('live-location'), period = byId('live-period'), start = byId('live-start'), end = byId('live-end');
    var timer, request, generation = 0, lastFilter = '', previousSeries = {}, animation = {};
    var keys = ['sell', 'purchase', 'expense'], svgNS = 'http://www.w3.org/2000/svg';
    var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    function money(value) {
        return typeof __currency_trans_from_en === 'function' ? __currency_trans_from_en(Number(value) || 0, true) : (Number(value) || 0).toLocaleString();
    }
    function dateOffset(date, days) {
        var parts = date.split('-').map(Number), value = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2] + days));
        return value.toISOString().slice(0, 10);
    }
    function setPeriod() {
        if (period.value !== 'custom') {
            var today = root.dataset.today;
            end.value = today;
            start.value = dateOffset(today, period.value === 'today' ? 0 : 1 - Number(period.value));
        }
        refresh(true);
    }
    function node(tag, className, text) {
        var el = document.createElement(tag);
        if (className) el.className = className;
        if (text != null) el.textContent = text;
        return el;
    }
    function svg(tag, attributes, text) {
        var el = document.createElementNS(svgNS, tag);
        Object.keys(attributes).forEach(function (key) { el.setAttribute(key, attributes[key]); });
        if (text != null) el.textContent = text;
        return el;
    }
    function drawChart(rows, hourly, stock) {
        var chart = stock ? 'stock' : 'activity', prefix = stock ? 'live-stock-' : 'live-';
        var chartKeys = stock ? ['sell', 'purchase', 'stock_adjustment'] : keys;
        var max = 0, min = 0;
        rows.forEach(function (row) { chartKeys.forEach(function (key) { max = Math.max(max, Number(row[key]) || 0); min = Math.min(min, Number(row[key]) || 0); }); });
        var hasActivity = rows.some(function (row) { return chartKeys.some(function (key) { return Number(row[key]) !== 0; }); });
        byId(prefix + 'chart-empty').hidden = hasActivity;
        if (!stock) byId('live-chart-subtitle').textContent = hourly ? 'Hourly sales, purchases and expenses' : 'Daily sales, purchases and expenses';
        var ceiling = max > 0 ? max * 1.12 : 1, floor = min < 0 ? min * 1.12 : 0;
        if (stock) { ceiling = Math.max(4, Math.ceil(max / 4) * 4); floor = 0; }
        var grid = byId(prefix + 'chart-grid'), labels = byId(prefix + 'chart-labels');
        grid.replaceChildren(); labels.replaceChildren();
        for (var n = 0; n <= 4; n++) {
            var y = 12 + n * 51;
            grid.appendChild(svg('line', {x1: 72, x2: 790, y1: y, y2: y, class: 'live-chart-gridline'}));
            labels.appendChild(svg('text', {x: 65, y: y + 4, 'text-anchor': 'end', class: 'live-chart-label'}, new Intl.NumberFormat(undefined, {notation: 'compact', maximumFractionDigits: 1}).format(ceiling - (ceiling - floor) * n / 4)));
        }
        if (rows.length) {
            var ticks = new Set([0, Math.floor((rows.length - 1) / 4), Math.floor((rows.length - 1) / 2), Math.floor((rows.length - 1) * 3 / 4), rows.length - 1]);
            ticks.forEach(function (index) {
                var x = 72 + 718 * (rows.length === 1 ? .5 : index / (rows.length - 1));
                labels.appendChild(svg('text', {x: x, y: 242, 'text-anchor': index === 0 ? 'start' : (index === rows.length - 1 ? 'end' : 'middle'), class: 'live-chart-label'}, hourly ? rows[index].label : rows[index].label.slice(5)));
            });
        }
        var data = rows.map(function (row) { return chartKeys.map(function (key) { return Number(row[key]) || 0; }); });
        var old = previousSeries[chart] && previousSeries[chart].length === data.length ? previousSeries[chart] : data.map(function () { return [0, 0, 0]; });
        if (animation[chart]) cancelAnimationFrame(animation[chart]);
        function render(progress) {
            chartKeys.forEach(function (key, j) {
                var path = data.map(function (values, index) {
                    var x = 72 + 718 * (data.length === 1 ? .5 : index / (data.length - 1));
                    var value = old[index][j] + (values[j] - old[index][j]) * progress;
                    var y = Math.max(12, Math.min(216, 12 + (ceiling - value) / (ceiling - floor) * 204));
                    return (index ? 'L' : 'M') + x.toFixed(1) + ' ' + y.toFixed(1);
                }).join(' ');
                byId(prefix + 'path-' + key).setAttribute('d', path);
            });
        }
        if (!reducedMotion && JSON.stringify(old) !== JSON.stringify(data)) {
            var begin = null;
            function frame(time) { if (begin === null) begin = time; var p = Math.min(1, (time - begin) / 650); render(1 - Math.pow(1 - p, 3)); if (p < 1) animation[chart] = requestAnimationFrame(frame); }
            animation[chart] = requestAnimationFrame(frame);
        } else render(1);
        previousSeries[chart] = data;
    }
    function renderList(container, rows, isStock) {
        container.replaceChildren();
        if (!rows.length) { container.appendChild(node('p', 'live-empty', isStock ? 'No low or out-of-stock products.' : 'No activity in this period yet.')); return; }
        rows.forEach(function (row) {
            var item = node('div', 'live-list-row'), icon = node('span', 'live-list-icon');
            var glyph = node('i', isStock ? 'fas fa-box' : (row.type === 'sell' ? 'fas fa-shopping-cart' : row.type === 'purchase' ? 'fas fa-box' : 'fas fa-receipt'));
            glyph.setAttribute('aria-hidden', 'true'); icon.appendChild(glyph); item.appendChild(icon);
            var copy = node('div', 'live-list-copy');
            var title = isStock ? row.name : ({sell: 'Sale', purchase: 'Purchase', expense: 'Expense'}[row.type] + ' · ' + (row.invoice_no || row.ref_no || '—'));
            copy.appendChild(node('strong', '', title));
            copy.appendChild(node('small', '', isStock ? ((row.sku || '—') + ' · ' + row.location) : ((row.location || '—') + ' · ' + String(row.transaction_date || '').slice(0, 16))));
            item.appendChild(copy);
            item.appendChild(node('strong', 'live-list-value', isStock ? Number(row.quantity).toLocaleString(undefined, {maximumFractionDigits: 4}) : money(row.final_total)));
            container.appendChild(item);
        });
    }
    function update(data) {
        byId('live-sales').textContent = money(data.totals.sell);
        byId('live-purchases').textContent = money(data.totals.purchase);
        byId('live-expenses').textContent = money(data.totals.expense);
        byId('live-sales-count').textContent = Number(data.totals.sales_count).toLocaleString();
        byId('live-alert-count').textContent = Number(data.stock.low + data.stock.out).toLocaleString();
        ['tracked', 'healthy', 'low', 'out'].forEach(function (key) { byId('live-' + (key === 'tracked' ? 'tracked' : key + '-count')).textContent = Number(data.stock[key]).toLocaleString(); });
        ['healthy', 'low', 'out'].forEach(function (key) { byId('live-stock-' + key).style.width = (data.stock.tracked ? data.stock[key] / data.stock.tracked * 100 : 0) + '%'; });
        drawChart(data.series, data.hourly);
        drawChart(data.stock_series, data.hourly, true);
        renderList(byId('live-activity'), data.recent, false);
        renderList(byId('live-alerts'), data.stock.alerts, true);
        byId('live-status-text').textContent = 'Live · updates every 5 sec';
        byId('live-updated').textContent = 'Updated ' + new Date(data.updated_at).toLocaleTimeString();
        root.querySelector('.live-status').classList.remove('is-stale');
        byId('live-error').hidden = true;
    }
    function refresh(changed) {
        clearTimeout(timer);
        if (document.hidden) return;
        if (request) request.abort();
        var current = ++generation;
        var filter = [location.value, start.value, end.value].join('|');
        if (!start.value || !end.value || start.value > end.value || (new Date(end.value) - new Date(start.value)) / 86400000 > 365) {
            byId('live-error').textContent = 'Choose a valid date range of at most 366 days.'; byId('live-error').hidden = false; return;
        }
        if (changed && filter !== lastFilter) {
            previousSeries = {};
            Object.keys(animation).forEach(function (chart) { cancelAnimationFrame(animation[chart]); });
            animation = {};
            ['live-sales', 'live-purchases', 'live-expenses', 'live-alert-count', 'live-tracked', 'live-healthy-count', 'live-low-count', 'live-out-count'].forEach(function (id) { byId(id).textContent = '—'; });
            byId('live-sales-count').textContent = '—';
            ['live-activity', 'live-alerts'].forEach(function (id) { byId(id).replaceChildren(node('p', 'live-empty', 'Loading…')); });
            keys.forEach(function (key) { byId('live-path-' + key).setAttribute('d', ''); });
            ['sell', 'purchase', 'stock_adjustment'].forEach(function (key) { byId('live-stock-path-' + key).setAttribute('d', ''); });
            ['healthy', 'low', 'out'].forEach(function (key) { byId('live-stock-' + key).style.width = '0%'; });
            byId('live-updated').textContent = '';
            byId('live-status-text').textContent = 'Updating…';
        }
        lastFilter = filter;
        request = new AbortController();
        var params = new URLSearchParams({start: start.value, end: end.value, location_id: location.value});
        fetch(root.dataset.url + '?' + params.toString(), {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin', signal: request.signal})
            .then(function (response) { if (response.redirected) throw new Error('Your session has expired. Please sign in again.'); if (!response.ok) throw new Error(response.status === 403 ? 'Access denied. Check your dashboard and location permissions.' : response.status === 401 || response.status === 419 ? 'Your session has expired. Please sign in again.' : 'Could not update the dashboard. Retrying…'); return response.json(); })
            .then(function (data) { if (current === generation) update(data); })
            .catch(function (error) { if (error.name === 'AbortError' || current !== generation) return; byId('live-status-text').textContent = 'Connection interrupted'; root.querySelector('.live-status').classList.add('is-stale'); byId('live-error').textContent = error.message; byId('live-error').hidden = false; })
            .finally(function () { if (current === generation && !document.hidden) timer = setTimeout(function () { refresh(false); }, 5000); });
    }
    period.addEventListener('change', setPeriod);
    [start, end].forEach(function (input) { input.addEventListener('change', function () { period.value = 'custom'; refresh(true); }); });
    location.addEventListener('change', function () { refresh(true); });
    byId('live-refresh').addEventListener('click', function () { refresh(true); });
    document.addEventListener('visibilitychange', function () { if (document.hidden) { clearTimeout(timer); if (request) request.abort(); } else refresh(false); });
    refresh(true);
})();
