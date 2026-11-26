<div class="qd-sc-product-grid">
	@foreach ($products as $p)
		@php
			$pid = (int) ($p['id'] ?? 0);
			$url = (string) ($p['url'] ?? '#');
			$name = (string) ($p['name'] ?? '');
		@endphp
		<article class="qd-sc-pcard" @if ($pid) data-product-id="{{ $pid }}" @endif>
			<a class="qd-sc-pcard__media" href="{{ $url }}" target="_blank" rel="noopener">
				@if (! empty($p['image_url']))
					<img class="qd-sc-pcard__img" src="{{ $p['image_url'] }}" alt="" loading="lazy" decoding="async">
				@else
					<div class="qd-sc-pcard__img qd-sc-pcard__img--empty" aria-hidden="true"></div>
				@endif
			</a>
			<div class="qd-sc-pcard__body">
				<a class="qd-sc-pcard__name" href="{{ $url }}" target="_blank" rel="noopener">{{ $name }}</a>
				@if (! empty($p['price_fmt']))
					<div class="qd-sc-pcard__prices">
						<span class="qd-sc-pcard__price">{{ $p['price_fmt'] }}</span>
						@if (! empty($p['list_price_fmt']))
							<span class="qd-sc-pcard__price-old">{{ $p['list_price_fmt'] }}</span>
						@endif
					</div>
				@endif
				@if (! empty($p['stock_label']))
					<span class="qd-sc-pcard__stock {{ ! empty($p['in_stock']) ? 'qd-sc-pcard__stock--in' : 'qd-sc-pcard__stock--out' }}">{{ $p['stock_label'] }}</span>
				@endif
				<div class="qd-sc-pcard__actions">
					<a class="qd-sc-act qd-sc-act--link" href="{{ $url }}" target="_blank" rel="noopener">Xem sản phẩm</a>
				</div>
			</div>
		</article>
	@endforeach
</div>