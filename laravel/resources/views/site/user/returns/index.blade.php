@extends('layouts.storefront.sub')

@section('content')
<link rel="stylesheet" href="{{ \App\Support\Storefront\Shop::assetUrl('css/account-luxury.css') }}?v=13">
<div class="col-xs-12 jm-account-lux">
	<div class="jm-account-lux__inner">
		<section class="jm-account-panel">
			<div class="jm-account-panel__head">
				<h1 class="jm-account-panel__title">Yêu cầu trả hàng</h1>
				<p class="jm-account-panel__sub"><a href="{{ url('user') }}">Về tài khoản</a></p>
			</div>
			<div class="jm-account-panel__body">
				@if (session('message_success'))
					<div class="jm-account-flash jm-account-flash--ok">{{ session('message_success') }}</div>
				@endif
				@if (session('message_fail'))
					<div class="jm-account-flash jm-account-flash--err">{{ session('message_fail') }}</div>
				@endif
				@if (empty($ready))
					<p>Chức năng trả hàng chưa sẵn sàng.</p>
				@elseif ($returns === [])
					<p>Chưa có yêu cầu trả hàng.</p>
				@else
					<ul>
						@foreach ($returns as $row)
							<li>
								<a href="{{ url('user/returns/' . $row['id']) }}">Yêu cầu #{{ $row['id'] }}</a>
								— Đơn #{{ $row['order_id'] }}
								— {{ $row['status_label'] }}
								— {{ $row['created_at'] }}
							</li>
						@endforeach
					</ul>
				@endif
			</div>
		</section>
	</div>
</div>
@endsection
