@extends('layouts.app')
@section('title', 'Pharmacy dispensing')
@section('content')
<section class="content-header"><h1>Pharmacy dispensing</h1><p>Find a sale to record patient instructions and prescriptions.</p></section>
<section class="content"><div class="box box-primary"><div class="box-body">
<div class="row"><div class="col-md-7"><form method="get" class="form-inline"><label for="pharmacy-search">Invoice number</label> <input id="pharmacy-search" name="q" value="{{ $search }}" class="form-control" placeholder="Search invoices"> <button class="btn btn-primary">Search</button> <a class="btn btn-default" href="{{ route('pharmacy.index') }}">Clear</a></form></div>
@can('pharmacy.products')<div class="col-md-5 text-right"><a class="btn btn-default" href="{{ route('pharmacy.products') }}">Pharmacy products</a></div>@endcan</div>
<p class="help-block">Only sales from your permitted locations are shown. Directions and prescriptions are managed after the sale is saved.</p>
<div class="table-responsive"><table class="table table-striped table-hover"><thead><tr><th>Invoice</th><th>Date</th><th>Customer</th><th>Location</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($sales as $sale)<tr><td>{{ $sale->invoice_no ?: 'Draft #'.$sale->id }}</td><td>{{ $sale->transaction_date }}</td><td>{{ $sale->contact->name ?? 'Walk-in customer' }}</td><td>{{ $sale->location->name ?? '—' }}</td><td>{{ ucfirst($sale->status) }}</td><td><a class="btn btn-primary btn-sm" href="{{ route('pharmacy.sale', $sale->id) }}">Open dispensing</a></td></tr>
@empty<tr><td colspan="6">No matching sales found.</td></tr>@endforelse
</tbody></table></div>{{ $sales->links() }}
</div></div></section>
@endsection
