<!-- Left side column. contains the logo and sidebar -->
<aside class="side-bar tw-relative tw-hidden tw-h-full tw-bg-white tw-w-64 xl:tw-w-64 lg:tw-flex lg:tw-flex-col tw-shrink-0">

    <!-- sidebar: style can be found in sidebar.less -->

    {{-- <a href="{{route('home')}}" class="logo">
		<span class="logo-lg">{{ Session::get('business.name') }}</span>
	</a> --}}

    <a href="{{route('home')}}"
        class="app-sidebar-brand tw-flex tw-items-center tw-w-full tw-shrink-0">
        <span class="app-sidebar-mark" aria-hidden="true"><i class="fas fa-store"></i></span>
        <span class="app-sidebar-brand-text"><strong class="side-bar-heading">{{ Session::get('business.name') }}</strong><small>Business workspace</small></span>
    </a>

    <!-- Sidebar Menu -->
    {!! Menu::render('admin-sidebar-menu', 'adminltecustom') !!}

    <!-- /.sidebar-menu -->
    <!-- /.sidebar -->
</aside>
