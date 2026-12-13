<link rel="stylesheet" href="{{ asset('css/pos-recent-transactions.css') }}?v={{ filemtime(public_path('css/pos-recent-transactions.css')) }}">
<div class="modal fade no-print" id="recent_transactions_modal" tabindex="-1" role="dialog" aria-labelledby="recent-transactions-title">
	<div class="modal-dialog modal-lg" role="document">
		<div class="modal-content">
			<div class="modal-header">
				<div class="pos-recent-heading-icon"><i class="fas fa-clock" aria-hidden="true"></i></div>
				<h4 class="modal-title" id="recent-transactions-title">@lang('lang_v1.recent_transactions')</h4>
				<button type="button" class="pos-recent-close-icon" data-dismiss="modal" aria-label="{{ __('messages.close') }}"><span aria-hidden="true">&times;</span></button>
			</div>
			<div class="modal-body">
				<div class="nav-tabs-custom">
					<ul class="nav nav-tabs">
						<li class="active"><a href="#tab_final" data-toggle="tab" aria-expanded="true"><i class="fa fa-check-circle" aria-hidden="true"></i> @lang('sale.final')</a></li>

						<li><a href="#tab_quotation" data-toggle="tab" aria-expanded="false"><i class="fa fa-file-alt" aria-hidden="true"></i> @lang('lang_v1.quotation')</a></li>
						
						<li><a href="#tab_draft" data-toggle="tab" aria-expanded="false"><i class="fa fa-edit" aria-hidden="true"></i> @lang('sale.draft')</a></li>
					</ul>
					<div class="tab-content">
						<div class="tab-pane active" id="tab_final">
						</div>
						<div class="tab-pane" id="tab_quotation">
						</div>
						<div class="tab-pane" id="tab_draft">
						</div>
					</div>
				</div>
			</div>
			<div class="modal-footer">
			    <button type="button" class="pos-recent-footer-button" data-dismiss="modal">@lang('messages.close')</button>
			</div>
		</div><!-- /.modal-content -->
	</div><!-- /.modal-dialog -->
</div>
