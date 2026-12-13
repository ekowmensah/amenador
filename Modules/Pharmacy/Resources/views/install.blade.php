@extends('layouts.app')
@section('title', 'Install Pharmacy')
@section('content')
<section class="content-header"><h1>Install Pharmacy</h1></section>
<section class="content"><div class="box box-primary"><div class="box-body">
<h3>Prescription and dispensing records</h3>
<p>Install the module tables and enable Pharmacy role permissions. Prescription uploads are stored in private application storage. Existing sales and products remain available.</p>
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<form method="post" action="{{ route('pharmacy.install.run') }}">@csrf<button type="submit" class="btn btn-primary">Install / update Pharmacy</button></form>
</div></div></section>
@endsection
