@extends('layouts.app')
@section('title', 'Disable Pharmacy')
@section('content')
<section class="content-header"><h1>Disable Pharmacy</h1></section>
<section class="content"><div class="box box-primary"><div class="box-body"><p>Disabling Pharmacy removes access to its screens for all businesses. Prescription files and dispensing records are retained for reinstallation.</p>
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<form method="post" action="{{ route('pharmacy.uninstall.run') }}">@csrf<button class="btn btn-danger">Disable Pharmacy</button></form>
</div></div></section>
@endsection
