@inject('request', 'Illuminate\Http\Request')

@if (
    $request->segment(1) == 'pos' &&
        ($request->segment(2) == 'create' || $request->segment(3) == 'edit' || $request->segment(2) == 'payment'))
    @php
        $pos_layout = true;
    @endphp
@else
    @php
        $pos_layout = false;
    @endphp
@endif

@php
    $whitelist = ['127.0.0.1', '::1'];
    $modern_pos = request()->is('pos/create') || request()->is('pos/*/edit');
    $selected_pos_layout = $pos_layout_key ?? session('business.common_settings.pos_layout', 'restaurant');
    if (!array_key_exists($selected_pos_layout ?? '', config('pos_layouts'))) {
        $selected_pos_layout = 'restaurant';
    }
@endphp

<!DOCTYPE html>
<html class="tw-bg-white tw-scroll-smooth" lang="{{ app()->getLocale() }}"
    dir="{{ in_array(session()->get('user.language', config('app.locale')), config('constants.langs_rtl')) ? 'rtl' : 'ltr' }}">
<head>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <!-- Tell the browser to be responsive to screen width -->
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no"
        name="viewport">
    <!-- CSRF Token -->
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') - {{ Session::get('business.name') }}</title>

    @include('layouts.partials.css')
    

    @include('layouts.partials.extracss')

    @if (!$pos_layout)
        <link rel="stylesheet" href="{{ asset('css/sidebar-sticky.css?v=' . filemtime(public_path('css/sidebar-sticky.css'))) }}">
    @endif

    @if ($pos_layout)
        <link rel="stylesheet" href="{{ asset('css/pos-redesign.css?v=' . filemtime(public_path('css/pos-redesign.css'))) }}">
    @endif

    @yield('css')

    <link rel="stylesheet" href="{{ asset('css/system-theme.css?v=' . filemtime(public_path('css/system-theme.css'))) }}">
    <link rel="stylesheet" href="{{ asset('css/selected-theme.css?v=' . filemtime(public_path('css/selected-theme.css'))) }}">
    @if (!$pos_layout)
        <link rel="stylesheet" href="{{ asset('css/app-navigation.css?v=' . filemtime(public_path('css/app-navigation.css'))) }}">
        <link rel="stylesheet" href="{{ asset('css/app-workspace.css?v=' . filemtime(public_path('css/app-workspace.css'))) }}">
        <link rel="stylesheet" href="{{ asset('css/list-tables.css?v=' . filemtime(public_path('css/list-tables.css'))) }}">
    @endif
    @if ($modern_pos)
        <link rel="stylesheet" href="{{ asset('css/pos-hospitality.css?v=' . filemtime(public_path('css/pos-hospitality.css'))) }}">
        <link rel="stylesheet" href="{{ asset('css/pos-retail.css?v=' . filemtime(public_path('css/pos-retail.css'))) }}">
        <link rel="stylesheet" href="{{ asset('css/pos-header-dock.css?v=' . filemtime(public_path('css/pos-header-dock.css'))) }}">
    @endif
    @if ($pos_layout)
        <link rel="stylesheet" href="{{ asset('css/pos-checkout-controls.css?v=' . filemtime(public_path('css/pos-checkout-controls.css'))) }}">
        <link rel="stylesheet" href="{{ asset('css/pos-payment-modal.css?v=' . filemtime(public_path('css/pos-payment-modal.css'))) }}">
    @endif

</head>
<body
    class="tw-font-sans tw-antialiased tw-text-gray-900 tw-bg-gray-100 skin-{{ session('business.theme_color', 'primary') ?: 'primary' }} @if ($modern_pos) hospitality-pos pos-layout-{{ $selected_pos_layout }} @endif @if ($pos_layout) hold-transition lockscreen @else app-workspace hold-transition sidebar-mini @endif" >
    <div class="tw-flex">
        <script type="text/javascript">
            if (localStorage.getItem("upos_sidebar_collapse") == 'true') {
                var body = document.getElementsByTagName("body")[0];
                body.className += " sidebar-collapse";
            }
        </script>
        @if (!$pos_layout)
            @include('layouts.partials.sidebar')
        @endif

        @if (in_array($_SERVER['REMOTE_ADDR'], $whitelist))
            <input type="hidden" id="__is_localhost" value="true">
        @endif

        <!-- Add currency related field-->
        <input type="hidden" id="__code" value="{{ session('currency')['code'] }}">
        <input type="hidden" id="__symbol" value="{{ session('currency')['symbol'] }}">
        <input type="hidden" id="__thousand" value="{{ session('currency')['thousand_separator'] }}">
        <input type="hidden" id="__decimal" value="{{ session('currency')['decimal_separator'] }}">
        <input type="hidden" id="__symbol_placement" value="{{ session('business.currency_symbol_placement') }}">
        <input type="hidden" id="__precision" value="{{ session('business.currency_precision', 2) }}">
        <input type="hidden" id="__quantity_precision" value="{{ session('business.quantity_precision', 2) }}">
        <!-- End of currency related field-->
        @can('view_export_buttons')
            <input type="hidden" id="view_export_buttons">
        @endcan
        @if (isMobile())
            <input type="hidden" id="__is_mobile">
        @endif
        @if (session('status'))
            <input type="hidden" id="status_span" data-status="{{ session('status.success') }}"
                data-msg="{{ session('status.msg') }}">
        @endif
        <main class="tw-flex tw-flex-col tw-flex-1 tw-h-full tw-min-w-0 tw-bg-gray-100">

            @if (!$pos_layout)
                @include('layouts.partials.header')
            @endif
            @if (!$pos_layout)
                <!-- Vue mount used by the standard application layout. -->
                <div id="app">
                    @yield('vue')
                </div>
            @endif
            <div class="tw-flex-1 tw-overflow-y-auto tw-h-screen" id="scrollable-container">
                @if ($pos_layout)
                    @include('layouts.partials.header-pos')
                @endif
                @yield('content')
                @if (!$pos_layout)
                
                    @include('layouts.partials.footer')
                @endif
            </div>
            <div class='scrolltop no-print'>
                <div class='scroll icon'><i class="fas fa-angle-up"></i></div>
            </div>

            @if (config('constants.iraqi_selling_price_adjustment'))
                <input type="hidden" id="iraqi_selling_price_adjustment">
            @endif

            <!-- This will be printed -->
            <section class="invoice print_section" id="receipt_section">
            </section>
        </main>

        @include('home.todays_profit_modal')
        <!-- /.content-wrapper -->



        <audio id="success-audio">
            <source src="{{ asset('/audio/success.ogg?v=' . $asset_v) }}" type="audio/ogg">
            <source src="{{ asset('/audio/success.mp3?v=' . $asset_v) }}" type="audio/mpeg">
        </audio>
        <audio id="error-audio">
            <source src="{{ asset('/audio/error.ogg?v=' . $asset_v) }}" type="audio/ogg">
            <source src="{{ asset('/audio/error.mp3?v=' . $asset_v) }}" type="audio/mpeg">
        </audio>
        <audio id="warning-audio">
            <source src="{{ asset('/audio/warning.ogg?v=' . $asset_v) }}" type="audio/ogg">
            <source src="{{ asset('/audio/warning.mp3?v=' . $asset_v) }}" type="audio/mpeg">
        </audio>

        @if (!empty($__additional_html))
            {!! $__additional_html !!}
        @endif

        @include('layouts.partials.javascripts')

        <div class="modal fade view_modal" tabindex="-1" role="dialog" aria-labelledby="gridSystemModalLabel"></div>

        @if (!empty($__additional_views) && is_array($__additional_views))
            @foreach ($__additional_views as $additional_view)
                @includeIf($additional_view)
            @endforeach
        @endif
        </div>

            <div class="overlay tw-hidden"></div>
</body>
<style>
    @media print {
  #scrollable-container {
    overflow: visible !important;
    height: auto !important;
  }
}
</style>
<style>
    .small-view-side-active {
        display: grid !important;
        z-index: 1000;
        position: absolute;
    }
    .overlay {
        width: 100vw;
        height: 100vh;
        background: rgba(0, 0, 0, 0.8);
        position: fixed;
        top: 0;
        left: 0;
        display: none;
        z-index: 20;
    }

    .tw-dw-btn.tw-dw-btn-xs.tw-dw-btn-outline {
        width: max-content;
        margin: 2px;
    }

    #scrollable-container{
        position:relative;
    }
    



</style>

</html>
