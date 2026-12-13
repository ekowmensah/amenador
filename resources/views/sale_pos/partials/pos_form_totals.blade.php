<div class="row pos_form_totals">
	<div class="col-md-12">
		<table class="table table-condensed">
			<tr class="pos-cart-summary-row">
				<td class="pos-cart-summary-item">
					<span class="pos-cart-summary-icon"><i class="fas fa-shopping-basket"></i></span>
					<span class="pos-cart-summary-copy"><b>@lang('sale.item')</b>
					<span class="total_quantity">0</span></span></td>
				<td class="pos-cart-summary-item pos-cart-summary-total">
					<span class="pos-cart-summary-icon"><i class="fas fa-receipt"></i></span>
					<span class="pos-cart-summary-copy"><b>@lang('sale.total')</b>
					<span class="price_total">0</span></span>
				</td>
				
					@if(!empty($pos_settings['amount_rounding_method']) && $pos_settings['amount_rounding_method'] !== 'none')
				<td class="pos-cart-summary-item pos-cart-summary-rounding">
					<span class="pos-cart-summary-icon"><i class="fas fa-adjust"></i></span>
					<span class="pos-cart-summary-copy"><b id="round_off">@lang('lang_v1.round_off')</b><span id="round_off_text">0</span></span>								
					<input type="hidden" name="round_off_amount" id="round_off_amount" value=0>
				</td>
				@endif 
			</tr>
			<tr class="pos-cart-adjustments-row">
				
					<td class="pos-cart-adjustment @if((Gate::check('disable_discount') && !auth()->user()->can('superadmin') && !auth()->user()->can('admin')) || (!$is_discount_enabled && !$is_rp_enabled)) hide @endif">
						<div class="pos-cart-adjustment-content">
						<span class="pos-cart-adjustment-label">
							@if($is_discount_enabled)
								@lang('sale.discount') (-)
								@show_tooltip(__('tooltip.sale_discount'))
							@endif
							@if($is_rp_enabled)
								{{session('business.rp_name')}}
							@endif
						</span>
							@if($is_discount_enabled)
								<span class="pos-cart-adjustment-value"><span id="total_discount">0</span>
								@if($edit_discount)
								<button type="button" class="pos-cart-adjustment-edit" id="pos-edit-discount" title="@lang('sale.edit_discount')" aria-label="@lang('sale.edit_discount')" data-toggle="modal" data-target="#posEditDiscountModal"><i class="fas fa-pen" aria-hidden="true"></i></button>
								@endif
								</span>
							@endif
						</div>
								<input type="hidden" name="discount_type" id="discount_type" value="@if(empty($edit)){{'percentage'}}@else{{$transaction->discount_type}}@endif" data-default="percentage">

								<input type="hidden" name="discount_amount" id="discount_amount" value="@if(empty($edit)) {{@num_format($business_details->default_sales_discount)}} @else {{@num_format($transaction->discount_amount)}} @endif" data-default="{{$business_details->default_sales_discount}}">

								<input type="hidden" name="rp_redeemed" id="rp_redeemed" value="@if(empty($edit)){{'0'}}@else{{$transaction->rp_redeemed}}@endif">

								<input type="hidden" name="rp_redeemed_amount" id="rp_redeemed_amount" value="@if(empty($edit)){{'0'}}@else {{$transaction->rp_redeemed_amount}} @endif">

					</td>
				
				<td class="pos-cart-adjustment @if($pos_settings['disable_order_tax'] != 0) hide @endif">
					<div class="pos-cart-adjustment-content">
						<span class="pos-cart-adjustment-label">@lang('sale.order_tax') (+) @show_tooltip(__('tooltip.sale_tax'))</span>
						<span class="pos-cart-adjustment-value"><span id="order_tax">
							@if(empty($edit))
								0
							@else
								{{$transaction->tax_amount}}
							@endif
						</span><button type="button" class="pos-cart-adjustment-edit" title="@lang('sale.edit_order_tax')" aria-label="@lang('sale.edit_order_tax')" data-toggle="modal" data-target="#posEditOrderTaxModal" id="pos-edit-tax"><i class="fas fa-pen" aria-hidden="true"></i></button></span>
					</div>

						<input type="hidden" name="tax_rate_id" 
							id="tax_rate_id" 
							value="@if(empty($edit)) {{$business_details->default_sales_tax}} @else {{$transaction->tax_id}} @endif" 
							data-default="{{$business_details->default_sales_tax}}">

						<input type="hidden" name="tax_calculation_amount" id="tax_calculation_amount" 
							value="@if(empty($edit)) {{@num_format($business_details->tax_calculation_amount)}} @else {{@num_format($transaction->tax?->amount)}} @endif" data-default="{{$business_details->tax_calculation_amount}}">

				</td>
		<!--		<td>
					<span class="tw-text-base md:tw-text-lg tw-font-semibold">

						<b class="tw-text-base md:tw-text-lg tw-font-bold">@lang('sale.shipping')(+): @show_tooltip(__('tooltip.shipping'))</b> 
						<i class="fas fa-edit cursor-pointer"  title="@lang('sale.shipping')" aria-hidden="true" data-toggle="modal" data-target="#posShippingModal"></i>
						<span id="shipping_charges_amount">0</span>
						<input type="hidden" name="shipping_details" id="shipping_details" value="@if(empty($edit)){{''}}@else{{$transaction->shipping_details}}@endif" data-default="">

						<input type="hidden" name="shipping_address" id="shipping_address" value="@if(empty($edit)){{''}}@else{{$transaction->shipping_address}}@endif">

						<input type="hidden" name="shipping_status" id="shipping_status" value="@if(empty($edit)){{''}}@else{{$transaction->shipping_status}}@endif">

						<input type="hidden" name="delivered_to" id="delivered_to" value="@if(empty($edit)){{''}}@else{{$transaction->delivered_to}}@endif">

						<input type="hidden" name="delivery_person" id="delivery_person" value="@if(empty($edit)){{''}}@else{{$transaction->delivery_person}}@endif">

						<input type="hidden" name="shipping_charges" id="shipping_charges" value="@if(empty($edit)){{@num_format(0.00)}} @else{{@num_format($transaction->shipping_charges)}} @endif" data-default="0.00">
					</span>
				</td> -->
				@if(in_array('types_of_service', $enabled_modules))
					<td class="pos-cart-adjustment pos-cart-adjustment-service">
						<b class="tw-text-base md:tw-text-lg tw-font-bold">@lang('lang_v1.packing_charge')(+):</b>
						<i class="fas fa-edit cursor-pointer service_modal_btn"></i> 
						<span  class="tw-text-base md:tw-text-lg tw-font-semibold" id="packing_charge_text">
							0
						</span>
					</td>
				@endif
			<!--	@if(!empty($pos_settings['amount_rounding_method']) && $pos_settings['amount_rounding_method'] !== 'none')
				<td>
					<b class="tw-text-base md:tw-text-lg tw-font-bold" id="round_off">@lang('lang_v1.round_off'):</b> <span id="round_off_text">0</span>								
					<input type="hidden" name="round_off_amount" id="round_off_amount" value=0>
				</td>
				@endif -->
			</tr>
		</table>
	</div>
</div>
