@extends('layouts.storefront.sub')

@section('content')
<link rel="stylesheet" href="{{ \App\Support\Storefront\Shop::assetUrl('css/account-luxury.css') }}?v=13">
<div class="col-xs-12 jm-account-lux">
	<div class="jm-account-lux__inner">
		<section class="jm-account-panel">
			<div class="jm-account-panel__head">
				<h1 class="jm-account-panel__title">Yêu cầu trả hàng #{{ $detail['id'] }}</h1>
				<p class="jm-account-panel__sub"><a href="{{ url('user/returns') }}">Danh sách yêu cầu</a></p>
			</div>
			<div class="jm-account-panel__body">
				@if (session('message_success'))
					<div class="jm-account-flash jm-account-flash--ok">{{ session('message_success') }}</div>
				@endif
				@if (session('message_fail'))
					<div class="jm-account-flash jm-account-flash--err">{{ session('message_fail') }}</div>
				@endif
				<p>Đơn #{{ $detail['order_id'] }}</p>
				<p>Trạng thái: {{ $detail['status_label'] }}</p>
				<p>Lý do: {{ $detail['reason'] }}</p>
				@if (! empty($detail['note']))
					<p>Ghi chú: {{ $detail['note'] }}</p>
				@endif
				@if (! empty($detail['reject_reason']))
					<p>Lý do từ chối: {{ $detail['reject_reason'] }}</p>
				@endif
				<ul>
					@foreach ($detail['items'] as $item)
						<li>{{ $item['name'] }} — SL yêu cầu {{ $item['qty'] }}@if ($item['qty_received'] !== null) — thực nhận {{ $item['qty_received'] }}@endif @if ($item['qty_inspection_passed'] !== null) — kiểm tra đạt {{ $item['qty_inspection_passed'] }}@endif</li>
					@endforeach
				</ul>
				@foreach ($detail['attachments'] as $filename)
					<p><a href="{{ url('user/returns/' . $detail['id'] . '/file/' . $filename) }}">Ảnh minh chứng</a></p>
				@endforeach
				@if (! empty($refund))
					<h2>Hoàn tiền</h2>
					<p>{{ $refund['status_label'] }} — số tiền theo công thức {{ $refund['calculated_amount'] }}</p>
				@endif
				<h2>Thông tin bổ sung</h2>
				@forelse ($detail['supplements'] as $row)
					<p>{{ $row['created_at'] }} — {{ $row['body'] }}</p>
				@empty
					<p>Chưa có thông tin bổ sung.</p>
				@endforelse
				<h2>Lịch sử xử lý</h2>
				<ol>
					@foreach ($detail['history'] as $event)
						<li>{{ $event['changed_at'] }} — {{ $event['to_label'] }} — {{ $event['actor_name'] }}@if (! empty($event['note'])) — {{ $event['note'] }}@endif</li>
					@endforeach
				</ol>
				@if (! empty($detail['can_supplement']))
					<form method="post" action="{{ url('user/returns/' . $detail['id'] . '/supplement') }}" enctype="multipart/form-data">
						@csrf
						<p><textarea name="body" required maxlength="1000" placeholder="Nội dung bổ sung"></textarea></p>
						<p><input type="file" name="evidence[]" accept=".jpg,.jpeg,.png,.gif,.webp" multiple></p>
						<button type="submit">Gửi bổ sung</button>
					</form>
				@endif
				@if (! empty($detail['can_cancel']))
					<form method="post" action="{{ url('user/returns/' . $detail['id'] . '/cancel') }}">
						@csrf
						<button type="submit">Hủy yêu cầu</button>
					</form>
				@endif
			</div>
		</section>
	</div>
</div>
@endsection
