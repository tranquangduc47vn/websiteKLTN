@extends('layouts.storefront.sub')

@section('content')
<link rel="stylesheet" href="{{ \App\Support\Storefront\Shop::assetUrl('css/account-luxury.css') }}?v=13">
<div class="col-xs-12 jm-account-lux">
	<div class="jm-account-lux__inner">
		<section class="jm-account-panel">
			<div class="jm-account-panel__head">
				<h1 class="jm-account-panel__title">Tạo yêu cầu trả hàng</h1>
				<p class="jm-account-panel__sub">Đơn #{{ (int) $order_id }}</p>
			</div>
			<div class="jm-account-panel__body">
				@if (session('message_fail'))
					<div class="jm-account-flash jm-account-flash--err">{{ session('message_fail') }}</div>
				@endif
				<form method="post" action="{{ url('user/returns') }}" enctype="multipart/form-data">
					@csrf
					<input type="hidden" name="order_id" value="{{ (int) $order_id }}">
					@foreach ($lines as $line)
						<p>
							{{ $line['name'] }} — đã mua {{ $line['bought'] }}, còn được trả {{ $line['remain'] }}
							@if ($line['remain'] > 0)
								<input type="number" name="qty[{{ $line['item_id'] }}]" min="0" max="{{ $line['remain'] }}" value="0">
							@endif
						</p>
					@endforeach
					<p><label>Lý do trả hàng</label><br><textarea name="reason" required maxlength="500">{{ old('reason') }}</textarea></p>
					<p><label>Ghi chú</label><br><textarea name="note" maxlength="1000">{{ old('note') }}</textarea></p>
					<p><label>Ảnh minh chứng</label><br><input type="file" name="evidence[]" accept=".jpg,.jpeg,.png,.gif,.webp" multiple></p>
					<button type="submit">Gửi yêu cầu</button>
				</form>
			</div>
		</section>
	</div>
</div>
@endsection
