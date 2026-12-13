@extends('layouts.app')
@section('title', 'Pharmacy products')
@section('content')
<section class="content-header"><h1>Pharmacy products</h1><p>Record medicine information for your business.</p></section>
<section class="content"><div class="box box-primary"><div class="box-body"><p><a href="{{ route('pharmacy.index') }}" class="btn btn-default">&larr; Dispensing</a></p>
<form method="get" class="form-inline"><input name="q" value="{{ $q }}" class="form-control" placeholder="Product name"><button class="btn btn-primary">Search</button></form>
<p class="help-block">Prescription-required is an informational flag; it does not block a POS sale. Review prescriptions and confirm directions in the dispensing record.</p>
@foreach($products as $product)<form class="well" method="post" action="{{ route('pharmacy.products.save', $product->id) }}">@csrf<strong>{{ $product->name }}</strong> <small>{{ $product->sku }}</small>
<div class="row" style="margin-top:8px"><div class="col-sm-3"><label><input type="checkbox" name="is_medicine" value="1" @checked($product->is_medicine)> Medicine</label><br><label><input type="checkbox" name="prescription_required" value="1" @checked($product->prescription_required)> Prescription required</label></div>
<div class="col-sm-3"><label>Strength</label><input name="strength" maxlength="100" class="form-control" value="{{ $product->strength }}"></div><div class="col-sm-3"><label>Dosage form</label><input name="dosage_form" maxlength="100" class="form-control" value="{{ $product->dosage_form }}"></div><div class="col-sm-3"><button class="btn btn-primary" style="margin-top:24px">Save</button></div></div></form>@endforeach
{{ $products->links() }}</div></div></section>
@endsection
