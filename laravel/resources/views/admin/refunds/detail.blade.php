@extends('layouts.admin.app')

@section('content')
<div class="admin-page-header">
	<h1 class="admin-page-title">Hồ sơ hoàn tiền #{{ $detail['id'] }}</h1>
	<p>Đơn #{{ $detail['order_id'] }} — {{ $detail['status_label'] }}</p>
	<p>Số tiền theo công thức: {{ $detail['calculated_amount'] }}</p>
</div>
<div class="admin-card mb-3">
	<div class="admin-card-body">
		@foreach ($detail['items'] as $item)
			<p>SL hoàn {{ $item['qty'] }} — giảm giá phân bổ {{ $item['allocated_discount'] }} — thực trả dòng {{ $item['line_net'] }} — hoàn {{ $item['refund_amount'] }}</p>
		@endforeach
		@if ($verification)
			<p>COD đã xác minh: {{ $verification->verified_amount }} lúc {{ $verification->verified_at }}</p>
		@else
			<p>Chưa xác minh tiền COD đã thu.</p>
			@if ($can_confirm)
				<form method="post" action="{{ url('admin/orders/' . $detail['order_id'] . '/cod-verify') }}" enctype="multipart/form-data">
					@csrf
					<p><label>Số tiền COD thực thu</label><input class="form-control" type="number" step="0.01" min="0.01" name="verified_amount" required></p>
					<p><label>Ghi chú</label><input class="form-control" type="text" name="note" maxlength="500"></p>
					<p><input type="file" name="evidence" accept=".jpg,.jpeg,.png,.gif,.webp"></p>
					<button class="btn btn-primary" type="submit">Xác minh tiền COD</button>
				</form>
			@endif
		@endif
	</div>
</div>
<div class="admin-card mb-3">
	<div class="admin-card-header">Lịch sử</div>
	<ul>
		@foreach ($detail['history'] as $event)
			<li>{{ $event['changed_at'] }} — {{ $event['to_label'] }} — {{ $event['actor_name'] }} — {{ $event['note'] }}</li>
		@endforeach
	</ul>
</div>
@if ($can_confirm && $detail['status'] === 'verified')
	<form method="post" action="{{ url('admin/refunds/' . $detail['id'] . '/approve') }}">
		@csrf
		<button class="btn btn-primary" type="submit">Duyệt số tiền hoàn</button>
	</form>
@endif
@if ($can_confirm && $detail['status'] === 'refund_pending')
	<form method="post" action="{{ url('admin/refunds/' . $detail['id'] . '/confirm') }}" enctype="multipart/form-data">
		@csrf
		<p><label>Số tiền thực hoàn</label><input class="form-control" type="number" step="0.01" name="refunded_amount" value="{{ $detail['calculated_amount'] }}" required></p>
		<p><label>Phương thức hoàn</label><input class="form-control" type="text" name="refund_method" required maxlength="64"></p>
		<p><label>Mã tham chiếu</label><input class="form-control" type="text" name="reference" required maxlength="120"></p>
		<p><label>Ghi chú</label><input class="form-control" type="text" name="note" maxlength="500"></p>
		<p><input type="file" name="evidence" accept=".jpg,.jpeg,.png,.gif,.webp"></p>
		<button class="btn btn-primary" type="submit">Xác nhận đã hoàn tiền</button>
	</form>
@endif
@endsection
