@extends('layouts.app')
@section('title', 'Dispensing record')
@section('content')
<section class="content-header"><h1>Dispensing record <small>{{ $sale->invoice_no ?: 'Draft #'.$sale->id }}</small></h1><p>{{ $sale->location->name ?? '' }} · {{ $sale->contact->name ?? 'Walk-in customer' }}</p></section>
<section class="content"><p><a href="{{ route('pharmacy.index') }}" class="btn btn-default">&larr; Sales</a></p>
@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="box box-primary"><div class="box-body">
<p class="help-block">Enter the prescribed directions and review them with a qualified pharmacist. The system does not determine or verify a dose.</p>
<form method="post" action="{{ route('pharmacy.save', $sale->id) }}">@csrf
<div class="row"><div class="col-sm-4"><label>Patient name</label><input class="form-control" name="patient_name" maxlength="191" value="{{ old('patient_name', $record->patient_name ?? '') }}" @cannot('pharmacy.dispense') disabled @endcannot></div>
<div class="col-sm-4"><label>Prescriber</label><input class="form-control" name="prescriber" maxlength="191" value="{{ old('prescriber', $record->prescriber ?? '') }}" @cannot('pharmacy.dispense') disabled @endcannot></div>
<div class="col-sm-4"><label>Prescription date</label><input class="form-control" type="date" name="prescription_date" value="{{ old('prescription_date', $record->prescription_date ?? '') }}" @cannot('pharmacy.dispense') disabled @endcannot></div></div>
@foreach($sale->sell_lines as $item)
@php $direction = $directions->get($item->id); @endphp
<div class="box box-default" style="margin-top:18px"><div class="box-header"><h3 class="box-title">{{ $item->product->name ?? 'Product' }} <small>Qty: {{ $item->quantity }}</small></h3>
@if($currentConfirmations[$item->id] ?? false)<span class="label label-success">Confirmed</span> @if($sale->status === 'final') @can('pharmacy.confirm')<a class="btn btn-default btn-xs pull-right" target="_blank" rel="noopener" href="{{ route('pharmacy.label', [$sale->id, $item->id]) }}">Print label</a>@endcan @endif @elseif($direction && $direction->confirmed_at)<span class="label label-warning">Review again: sale or patient changed</span> @else <span class="label label-default">Not confirmed</span> @endif
@if($item->lot_details && ($item->lot_details->lot_number || $item->lot_details->exp_date))<p class="help-block">Batch: {{ $item->lot_details->lot_number ?: '—' }} · Expiry: {{ $item->lot_details->exp_date ?: '—' }}</p>@endif</div>
<div class="box-body"><div class="row">
@foreach(['dose' => 'Dose and unit', 'route' => 'Route', 'frequency' => 'Frequency / schedule', 'duration' => 'Duration'] as $field => $label)
<div class="col-md-3 col-sm-6"><label>{{ $label }}</label><input class="form-control" name="lines[{{ $item->id }}][{{ $field }}]" maxlength="{{ $field == 'frequency' ? 191 : 80 }}" value="{{ old('lines.'.$item->id.'.'.$field, $direction->$field ?? '') }}" @cannot('pharmacy.dispense') disabled @endcannot></div>
@endforeach
</div><label style="margin-top:10px">Patient-facing directions</label><textarea class="form-control" name="lines[{{ $item->id }}][patient_instruction]" rows="2" maxlength="2000" placeholder="Write the complete directions in plain language" @cannot('pharmacy.dispense') disabled @endcannot>{{ old('lines.'.$item->id.'.patient_instruction', $direction->patient_instruction ?? '') }}</textarea>
@can('pharmacy.dispense')<label style="margin-top:8px">Frequency shortcut</label> <select class="form-control pharmacy-frequency" data-line="{{ $item->id }}"><option value="">Choose a shortcut (optional)</option><option>Once daily</option><option>Twice daily</option><option>Three times daily</option><option>Four times daily</option><option>Every other day</option><option>As needed</option></select><small class="help-block">Shortcuts fill the frequency only. Enter and confirm the complete patient-facing directions yourself.</small>@endcan
@can('pharmacy.confirm') @can('pharmacy.dispense')<label style="margin-top:8px;font-weight:normal"><input type="checkbox" name="lines[{{ $item->id }}][confirm]" value="1"> I have reviewed and confirm these directions</label>@endcan @endcan
</div></div>
@endforeach
@can('pharmacy.dispense')<button class="btn btn-primary">Save dispensing information</button>@endcan
</form></div></div>
<div class="box box-default"><div class="box-header"><h3 class="box-title">Prescription documents</h3></div><div class="box-body">
@forelse($attachments as $file)<p><a href="{{ route('pharmacy.attachment', [$sale->id, $file->id]) }}">{{ $file->original_name }}</a> <small>{{ $file->created_at }}</small></p>@empty<p>No prescription uploaded.</p>@endforelse
@can('pharmacy.attach')<form method="post" enctype="multipart/form-data" action="{{ route('pharmacy.upload', $sale->id) }}">@csrf<label for="rx-file">Upload prescription (PDF, JPG or PNG; max 10 MB)</label><input id="rx-file" type="file" name="prescription" accept="application/pdf,image/jpeg,image/png" required><button class="btn btn-default" style="margin-top:8px">Upload</button></form>@endcan
</div></div>
@if($history->count())<div class="box box-default"><div class="box-header"><h3 class="box-title">Dispensing history</h3></div><div class="box-body"><p class="help-block">Changes and confirmations are retained for review.</p>@foreach($history as $entry) @php $snapshot = json_decode($entry->snapshot); @endphp <p><strong>{{ ucfirst($entry->action) }}</strong> · {{ $entry->created_at }} · {{ trim(($entry->first_name ?? '').' '.($entry->last_name ?? '')) ?: 'User #'.$entry->actor_id }} @if($entry->sell_line_id) · Item #{{ $entry->sell_line_id }}@endif<br>{{ $snapshot->patient_instruction ?? ($snapshot->file ?? '') }}</p>@endforeach</div></div>@endif
</section>
@endsection
@section('javascript')
<script>document.querySelectorAll('.pharmacy-frequency').forEach(function(select){select.addEventListener('change',function(){if(!this.value)return;var input=document.querySelector('input[name="lines['+this.dataset.line+'][frequency]"]');if(input)input.value=this.value;});});</script>
@endsection
