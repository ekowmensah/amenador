<div class="col-md-12">
    <div class="box box-solid payment_row bg-lightgray">
            <div class="box-header pos-payment-row-header">
                <strong><i class="fas fa-wallet" aria-hidden="true"></i> @lang('lang_v1.payment') {{ $row_index + 1 }}</strong>
                @if ($removable)
                <div class="box-tools pull-right">
                    <button type="button" class="btn btn-box-tool remove_payment_row" aria-label="{{ __('messages.delete') }}"><i class="fa fa-times" aria-hidden="true"></i></button>
                </div>
                @endif
            </div>

        @if (!empty($payment_line['id']))
            {!! Form::hidden("payment[$row_index][payment_id]", $payment_line['id']) !!}
        @endif

        @php
            $pos_settings = !empty(session()->get('business.pos_settings')) ? json_decode(session()->get('business.pos_settings'), true) : [];
            $show_in_pos = '';
            if (in_array($pos_settings['enable_cash_denomination_on'] ?? '', ['all_screens', 'pos_screen'])) {
                $show_in_pos = true;
            }
        @endphp

        <div class="box-body">
            @include('sale_pos.partials.payment_row_form', [
                'row_index' => $row_index,
                'payment_line' => $payment_line,
                'show_denomination' => true,
				'show_in_pos' => $show_in_pos
            ])
        </div>
    </div>
</div>
