@php
	$subtype = '';
@endphp
@if(!empty($transaction_sub_type))
	@php
		$subtype = '?sub_type='.$transaction_sub_type;
	@endphp
@endif

@if($transactions->isNotEmpty())
	<table class="table pos-recent-table">
		@foreach ($transactions as $transaction)
			<tr
			title="Customer: {{$transaction->contact?->name}}
				@if(!empty($transaction->contact->mobile) && $transaction->contact->is_default == 0)
					<br/>Mobile: {{$transaction->contact->mobile}}
				@endif
			" >
				<td class="pos-recent-number">
					{{ $loop->iteration}}.
				</td>
				<td class="col-md-4 pos-recent-summary">
					<div class="pos-recent-identity"><strong>{{ $transaction->invoice_no }}</strong><span>{{$transaction->contact?->name}}</span></div>
					@if(!empty($transaction->table))
						- {{$transaction->table->name}}
					@endif
					<div class="pos-recent-meta">
						{{ @format_datetime($transaction->transaction_date) }}
						@if(!empty($transaction->contact->mobile) && !$transaction->contact->is_default)
							 &middot; {{ $transaction->contact->mobile }}
						@endif
					</div>
					@php
						$recentLines = $transaction->sell_lines->sortByDesc(function ($line) {
							$multiplier = (float) ($line->sub_unit->base_unit_multiplier ?? 1);
							return $line->quantity / ($multiplier > 0 ? $multiplier : 1);
						});
					@endphp
					@if($recentLines->isNotEmpty())
						<div class="pos-recent-products">
							@foreach($recentLines->take(3) as $line)
								@php
									$multiplier = (float) ($line->sub_unit->base_unit_multiplier ?? 1);
									$quantity = $line->quantity / ($multiplier > 0 ? $multiplier : 1);
									$unit = $line->sub_unit ?? $line->product?->unit;
								@endphp
								<span class="pos-recent-product" title="{{ $line->product->name ?? __('sale.product') }}"><strong>{{ @format_quantity($quantity) }}{{ !empty($unit->short_name) ? ' '.$unit->short_name : '' }} &times;</strong> <span>{{ $line->product->name ?? __('sale.product') }}@if(($line->product->type ?? '') === 'variable' && !empty($line->variations->name)) - {{ $line->variations->name }}@endif</span></span>
							@endforeach
						</div>
						@if($recentLines->count() > 3)
							<details class="pos-recent-more">
								<summary>+{{ $recentLines->count() - 3 }} {{ __('sale.products') }}</summary>
								<div class="pos-recent-products">
									@foreach($recentLines->slice(3) as $line)
										@php
											$multiplier = (float) ($line->sub_unit->base_unit_multiplier ?? 1);
											$quantity = $line->quantity / ($multiplier > 0 ? $multiplier : 1);
											$unit = $line->sub_unit ?? $line->product?->unit;
										@endphp
										<span class="pos-recent-product" title="{{ $line->product->name ?? __('product.product') }}"><strong>{{ @format_quantity($quantity) }}{{ !empty($unit->short_name) ? ' '.$unit->short_name : '' }} &times;</strong> <span>{{ $line->product->name ?? __('product.product') }}@if(($line->product->type ?? '') === 'variable' && !empty($line->variations->name)) - {{ $line->variations->name }}@endif</span></span>
									@endforeach
								</div>
							</details>
						@endif
					@endif
				</td>
				<td class="display_currency col-md-2 pos-recent-total">
					{{ $transaction->final_total }}
				</td>
				<td class="col-md-6 pos-recent-actions">
					@if(auth()->user()->can('sell.update') || auth()->user()->can('direct_sell.update'))
					<a href="{{action([\App\Http\Controllers\SellPosController::class, 'edit'], [$transaction->id]).$subtype}}" class="pos-recent-action pos-recent-action-edit">
					<i class="fas fa-pen" aria-hidden="true"></i>
                        @lang('messages.edit')
				</a>
				@endif

					@if(!auth()->user()->can('sell.update') && auth()->user()->can('edit_pos_payment'))
						<a href="{{route('edit-pos-payment', ['id' => $transaction->id])}}"
						title="@lang('lang_v1.add_edit_payment')" class="pos-recent-action pos-recent-action-edit">
						    <i class="fas fa-money-bill-alt" aria-hidden="true"></i> @lang('lang_v1.add_edit_payment')
						</a>
					@endif

				<a href="{{action([\App\Http\Controllers\SellPosController::class, 'printInvoice'], [$transaction->id])}}" class="print-invoice-link pos-recent-action">
					<i class="fa fa-print" aria-hidden="true"></i>
                        @lang('messages.print')
				</a>

                    @if(auth()->user()->can('sell.delete') || auth()->user()->can('direct_sell.delete'))
				    <a href="{{action([\App\Http\Controllers\SellPosController::class, 'destroy'], [$transaction->id])}}" class="delete-sale pos-recent-action pos-recent-action-delete">
							<i class="fa fa-trash" aria-hidden="true"></i>
                            @lang('messages.delete')
                        </a>
				@endif
				</td>
			</tr>
		@endforeach
	</table>
@else
	<div class="pos-recent-empty"><i class="far fa-folder-open" aria-hidden="true"></i><p>@lang('sale.no_recent_transactions')</p></div>
@endif
