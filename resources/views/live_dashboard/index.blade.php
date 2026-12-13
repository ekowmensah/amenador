@extends('layouts.app')
@section('title', 'Live Sales Dashboard')
@section('css')
<link rel="stylesheet" href="{{ asset('css/live-dashboard.css?v='.filemtime(public_path('css/live-dashboard.css'))) }}">
@endsection
@section('content')
<section class="live-dashboard" id="live-dashboard" data-url="{{ route('live-dashboard.data') }}" data-today="{{ now()->format('Y-m-d') }}">
    <header class="live-hero">
        <div><span class="live-eyebrow"><i class="fas fa-chart-line" aria-hidden="true"></i> BUSINESS MONITOR</span><h1>Live Sales Dashboard</h1><p>Watch sales, purchases, expenses and stock as your business moves.</p></div>
        <div class="live-status" role="status"><span class="live-status-dot"></span><span id="live-status-text">Connecting…</span><small id="live-updated"></small></div>
    </header>
    <div class="live-filters">
        <div class="live-filter-group"><label for="live-location">Location</label><select id="live-location"><option value="">All permitted locations</option>@foreach($locations as $location)<option value="{{ $location->id }}">{{ $location->name }}</option>@endforeach</select></div>
        <div class="live-filter-group"><label for="live-period">Period</label><select id="live-period"><option value="today">Today</option><option value="7">Last 7 days</option><option value="30">Last 30 days</option><option value="custom">Custom dates</option></select></div>
        <div class="live-filter-group"><label for="live-start">From</label><input type="date" id="live-start" value="{{ now()->format('Y-m-d') }}"></div>
        <div class="live-filter-group"><label for="live-end">To</label><input type="date" id="live-end" value="{{ now()->format('Y-m-d') }}"></div>
        <button type="button" id="live-refresh" class="live-refresh"><i class="fas fa-sync-alt" aria-hidden="true"></i> Refresh</button>
    </div>
    <p id="live-error" class="live-error" role="alert" hidden></p>
    <div class="live-kpis">
        <article class="live-kpi live-kpi-sales"><span class="live-kpi-icon"><i class="fas fa-shopping-cart"></i></span><div><span>Sales</span><strong id="live-sales">—</strong><small><span id="live-sales-count">0</span> finalized sales</small></div></article>
        <article class="live-kpi live-kpi-purchase"><span class="live-kpi-icon"><i class="fas fa-box"></i></span><div><span>Purchases</span><strong id="live-purchases">—</strong><small>All purchase statuses</small></div></article>
        <article class="live-kpi live-kpi-expense"><span class="live-kpi-icon"><i class="fas fa-receipt"></i></span><div><span>Expenses</span><strong id="live-expenses">—</strong><small>Recorded expenses</small></div></article>
        <article class="live-kpi live-kpi-stock"><span class="live-kpi-icon"><i class="fas fa-exclamation-triangle"></i></span><div><span>Stock alerts</span><strong id="live-alert-count">—</strong><small>Low or out of stock now</small></div></article>
    </div>
    <div class="live-grid">
        <article class="live-card live-trend-card"><div class="live-card-head"><div><span class="live-card-kicker">PERFORMANCE</span><h2>Business activity</h2><p id="live-chart-subtitle">Sales, purchases and expenses in the selected period</p></div><div class="live-legend"><span><i class="sales"></i>Sales</span><span><i class="purchase"></i>Purchases</span><span><i class="expense"></i>Expenses</span></div></div><div class="live-chart"><svg id="live-chart" viewBox="0 0 800 260" role="img" aria-label="Sales, purchase and expense totals over the selected period" preserveAspectRatio="none"><g id="live-chart-grid"></g><path class="live-chart-line sales" id="live-path-sell"></path><path class="live-chart-line purchase" id="live-path-purchase"></path><path class="live-chart-line expense" id="live-path-expense"></path><g id="live-chart-labels"></g></svg><div id="live-chart-empty" class="live-chart-empty" hidden>No activity in this period yet.</div></div><div class="live-chart-note">Gross transaction totals; sales exclude drafts and suspended sales. Returns are not deducted.</div></article>
        <article class="live-card live-stock-card"><div class="live-card-head"><div><span class="live-card-kicker">INVENTORY</span><h2>Stock health</h2><p>Current product stock by location</p></div><span class="live-now">CURRENT</span></div><div class="live-stock-total"><strong id="live-tracked">—</strong><span>tracked product / location entries</span></div><div class="live-stock-bar" aria-label="Stock status distribution"><span id="live-stock-healthy"></span><span id="live-stock-low"></span><span id="live-stock-out"></span></div><div class="live-stock-breakdown"><div><i class="healthy"></i><span>Healthy</span><strong id="live-healthy-count">—</strong></div><div><i class="low"></i><span>Low stock</span><strong id="live-low-count">—</strong></div><div><i class="out"></i><span>Out of stock</span><strong id="live-out-count">—</strong></div></div><p class="live-muted">Stock is current and does not change with the date filter.</p></article>
        <article class="live-card live-trend-card"><div class="live-card-head"><div><span class="live-card-kicker">INVENTORY ACTIVITY</span><h2>Stock movement</h2><p>Stock-affecting transactions in the selected period</p></div><div class="live-legend"><span><i class="sales"></i>Sales</span><span><i class="purchase"></i>Received purchases</span><span><i class="expense"></i>Adjustments</span></div></div><div class="live-chart"><svg viewBox="0 0 800 260" role="img" aria-label="Counts of sales, received purchases and stock adjustments involving tracked products" preserveAspectRatio="none"><g id="live-stock-chart-grid"></g><path class="live-chart-line sales" id="live-stock-path-sell"></path><path class="live-chart-line purchase" id="live-stock-path-purchase"></path><path class="live-chart-line expense" id="live-stock-path-stock_adjustment"></path><g id="live-stock-chart-labels"></g></svg><div id="live-stock-chart-empty" class="live-chart-empty" hidden>No stock movement in this period yet.</div></div><div class="live-chart-note">Counts transactions containing stock-tracked products, not quantities. Returns, transfers and opening stock are not included.</div></article>
        <article class="live-card"><div class="live-card-head"><div><span class="live-card-kicker">LATEST ACTIVITY</span><h2>Recent transactions</h2><p>Most recently recorded in this period</p></div></div><div id="live-activity" class="live-list"><p class="live-empty">Waiting for activity…</p></div></article>
        <article class="live-card"><div class="live-card-head"><div><span class="live-card-kicker">NEEDS ATTENTION</span><h2>Stock alerts</h2><p>Lowest available quantities at permitted locations</p></div></div><div id="live-alerts" class="live-list"><p class="live-empty">Checking stock…</p></div></article>
    </div>
</section>
@endsection
@section('javascript')
<script src="{{ asset('js/live-dashboard.js?v='.filemtime(public_path('js/live-dashboard.js'))) }}"></script>
@endsection
