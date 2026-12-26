<div class="data-row">{{ __('Subtotal') }}<b>{{ usd($summary['subtotal']) }}</b></div>
<div class="data-row">{{ __('Discount') }}<b class="positive">{{ $summary['discount'] > 0 ? '−' : '' }}{{ usd($summary['discount']) }}</b></div>
<h3 class="between mt-4">{{ __('Total') }} <span class="total">{{ usd($summary['total']) }}</span></h3>
