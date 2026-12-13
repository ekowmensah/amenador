<!doctype html><html><head><meta charset="utf-8"><title>Dispensing label</title><style>body{font:16px Arial,sans-serif;margin:20px}.label{max-width:420px;border:1px solid #333;padding:14px}.label h1{font-size:20px;margin:0 0 8px}.label p{margin:6px 0;white-space:pre-wrap}@media print{button{display:none}body{margin:0}}</style></head><body>
<div class="label"><h1>{{ $item->product->name ?? 'Medicine' }}</h1>@if($record->patient_name)<p><strong>Patient:</strong> {{ $record->patient_name }}</p>@endif
<p><strong>Directions:</strong> {{ $direction->patient_instruction }}</p><p><strong>Quantity:</strong> {{ $item->quantity }}</p>
@if($item->lot_details && $item->lot_details->lot_number)<p><strong>Batch:</strong> {{ $item->lot_details->lot_number }}</p>@endif
@if($item->lot_details && $item->lot_details->exp_date)<p><strong>Expiry:</strong> {{ $item->lot_details->exp_date }}</p>@endif
<p><strong>Dispensed:</strong> {{ $direction->confirmed_at }}</p></div><p><button onclick="window.print()">Print label</button></p></body></html>
