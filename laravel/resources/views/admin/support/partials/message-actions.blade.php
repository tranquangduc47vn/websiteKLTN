<div class="qd-sc-actions">
	@foreach ($actions as $a)
		@php
			$label = (string) ($a['label'] ?? '');
			$kind = (string) ($a['kind'] ?? '');
		@endphp
		@if ($label === '')
			@continue
		@endif
		@if ($kind === 'link' && ! empty($a['url']))
			<a class="qd-sc-act qd-sc-act--link" href="{{ $a['url'] }}" target="_blank" rel="noopener">{{ $label }}</a>
		@else
			<span class="qd-sc-act qd-sc-act--muted">{{ $label }}</span>
		@endif
	@endforeach
</div>