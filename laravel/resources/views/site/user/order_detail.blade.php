@php
    $st = \App\Support\Storefront\OrderStatus::display($transaction->status);
    $discount = (int) ($transaction->discount_amount ?? 0);
    $voucherCode = trim((string) ($transaction->voucher_code ?? ''));
    $subtotal = 0;
    foreach ($order_lines as $line) {
        $subtotal += (float) $line->amount;
    }
@endphp
<div class="jm-account-order-detail">
	<div class="jm-account-order-detail__head">
		<p class="jm-account-order-detail__id">Đơn hàng #{{ (int) $transaction->id }}</p>
		<span class="jm-account-status {{ $st['class'] }}">{{ $st['label'] }}</span>
	</div>

	<dl class="jm-account-order-detail__meta">
		<div>
			<dt>Ngày đặt</dt>
			<dd>{{ \App\Support\Storefront\OrderStatus::formatCreated($transaction->created) }}</dd>
		</div>
		<div>
			<dt>Người nhận</dt>
			<dd>{{ $transaction->user_name }}</dd>
		</div>
		<div>
			<dt>SĐT nhận</dt>
			<dd>{{ $transaction->user_phone }}</dd>
		</div>
		<div>
			<dt>Địa chỉ giao</dt>
			<dd>{{ $transaction->user_address }}</dd>
		</div>
		@if (! empty($transaction->payment))
		<div>
			<dt>Thanh toán</dt>
			<dd>
				{{ $transaction->payment }}
				@if ((string) $transaction->payment === 'Chuyển khoản')
					@php
						$payState = (string) ($transaction->payment_status ?? '');
					@endphp
					— {{ $payState === 'paid' ? 'Đã thanh toán' : 'Đang chờ thanh toán' }}
					@if (! empty($transaction->payment_ref))
						<span>({{ $transaction->payment_ref }})</span>
					@endif
				@endif
			</dd>
		</div>
		@endif
		@if (! empty($transaction->message))
		<div class="jm-account-order-detail__meta--full">
			<dt>Ghi chú</dt>
			<dd>{!! nl2br(e($transaction->message)) !!}</dd>
		</div>
		@endif
		@if ((string) $transaction->status === 'cancelled' && ! empty($transaction->reason))
		<div class="jm-account-order-detail__meta--full">
			<dt>Lý do hủy</dt>
			<dd>{{ $transaction->reason }}</dd>
		</div>
		@endif
	</dl>

	@if (! empty($order_lines))
		<div class="jm-account-order-detail__items">
			<h3 class="jm-account-order-detail__items-title">Sản phẩm đã đặt</h3>
			<ul class="jm-account-order-detail__list">
				@foreach ($order_lines as $line)
					@php
						$img = \App\Support\Storefront\Product::imageUrl($line->image_link);
						$productUrl = ($line->product_id > 0 && ! empty($line->product))
							? \App\Support\Storefront\Urls::product($line->product)
							: '#';
						$size = trim((string) $line->size);
						$color = trim((string) $line->color);
					@endphp
					<li class="jm-account-order-detail__item">
						<a href="{{ $productUrl }}" class="jm-account-order-detail__thumb">
							<img src="{{ $img }}" alt="">
						</a>
						<div class="jm-account-order-detail__info">
							<a href="{{ $productUrl }}" class="jm-account-order-detail__name">
								{{ \App\Support\Storefront\Product::displayName($line->name) }}
							</a>
							@if ($size !== '' || $color !== '')
								<p class="jm-account-order-detail__variant">
									@if ($size !== '')<span>Size: {{ $size }}</span>@endif
									@if ($color !== '')<span>Màu: {{ $color }}</span>@endif
								</p>
							@endif
							<p class="jm-account-order-detail__qty">Số lượng: {{ (int) $line->qty }}</p>
						</div>
						<div class="jm-account-order-detail__price">
							{{ number_format($line->amount) }} ₫
						</div>
					</li>
				@endforeach
			</ul>
		</div>
	@else
		<p class="jm-account-order-detail__empty">Không có dòng sản phẩm trong đơn này.</p>
	@endif

	@php
		$shipment = $shipment ?? ['present' => false, 'status_label' => 'Chưa có dữ liệu vận chuyển', 'history' => []];
	@endphp
	<div class="jm-account-order-detail__history jm-account-order-detail__shipment">
		<h3 class="jm-account-order-detail__items-title">Vận chuyển</h3>
		<p class="jm-account-order-detail__shipment-status">{{ $shipment['status_label'] }}</p>
		@if (! empty($shipment['present']))
			<p class="jm-account-order-detail__timeline-meta">Đơn vị vận chuyển: {{ $shipment['carrier_name'] ?: 'Chưa có dữ liệu' }}</p>
			<p class="jm-account-order-detail__timeline-meta">Mã vận đơn: {{ $shipment['tracking_label'] }}</p>
			<p class="jm-account-order-detail__timeline-meta">Thời điểm gửi: {{ $shipment['shipped_at'] ?: 'Chưa có dữ liệu' }}</p>
			<p class="jm-account-order-detail__timeline-meta">Thời điểm giao thành công: {{ $shipment['delivered_at'] ?: 'Chưa có dữ liệu' }}</p>
		@else
			<p class="jm-account-order-detail__empty">Chưa có dữ liệu vận chuyển.</p>
		@endif
		@if (! empty($shipment['history']))
			<ol class="jm-account-order-detail__timeline">
				@foreach ($shipment['history'] as $event)
					<li>
						<p class="jm-account-order-detail__timeline-status">
							@if (! empty($event['from_label']))
								{{ $event['from_label'] }} → {{ $event['to_label'] }}
							@else
								{{ $event['to_label'] }}
							@endif
						</p>
						<p class="jm-account-order-detail__timeline-meta">
							{{ $event['changed_at'] }}
							· {{ $event['actor_label'] }}
						</p>
						@if (! empty($event['note']))
							<p class="jm-account-order-detail__timeline-note">{{ $event['note'] }}</p>
						@endif
					</li>
				@endforeach
			</ol>
		@endif
	</div>

	<div class="jm-account-order-detail__history">
		<h3 class="jm-account-order-detail__items-title">Lịch sử trạng thái</h3>
		@if (! empty($status_history))
			<ol class="jm-account-order-detail__timeline">
				@foreach ($status_history as $event)
					<li>
						<p class="jm-account-order-detail__timeline-status">
							@if (! empty($event['from_label']))
								{{ $event['from_label'] }} → {{ $event['to_label'] }}
							@else
								{{ $event['to_label'] }}
							@endif
						</p>
						<p class="jm-account-order-detail__timeline-meta">
							{{ $event['changed_at'] }}
							· {{ $event['actor_label'] }}
						</p>
						@if (! empty($event['note']))
							<p class="jm-account-order-detail__timeline-note">{{ $event['note'] }}</p>
						@endif
					</li>
				@endforeach
			</ol>
		@else
			<p class="jm-account-order-detail__empty">Chưa có lịch sử trạng thái cho đơn này.</p>
		@endif
	</div>

	@if ((string) $transaction->status === 'completed')
		<p class="jm-account-order-detail__return">
			<a href="{{ url('user/returns/create/' . (int) $transaction->id) }}">Yêu cầu trả hàng</a>
		</p>
	@endif

	<div class="jm-account-order-detail__summary">
		@if ($discount > 0 || $voucherCode !== '')
			<div class="jm-account-order-detail__summary-row">
				<span>Tạm tính</span>
				<strong>{{ number_format($subtotal) }} ₫</strong>
			</div>
			@if ($voucherCode !== '')
				<div class="jm-account-order-detail__summary-row">
					<span>Voucher</span>
					<strong>{{ $voucherCode }}</strong>
				</div>
			@endif
			@if ($discount > 0)
				<div class="jm-account-order-detail__summary-row">
					<span>Giảm giá</span>
					<strong>-{{ number_format($discount) }} ₫</strong>
				</div>
			@endif
		@endif
		<div class="jm-account-order-detail__summary-row jm-account-order-detail__summary-row--total">
			<span>Tổng thanh toán</span>
			<strong>{{ number_format($transaction->amount) }} ₫</strong>
		</div>
	</div>
</div>
