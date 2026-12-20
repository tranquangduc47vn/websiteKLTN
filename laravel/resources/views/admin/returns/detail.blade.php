@extends('layouts.admin.app')

@section('content')
<div class="admin-page-header">
	<h1 class="admin-page-title">Yêu cầu trả hàng #{{ $detail['id'] }}</h1>
	<p>Đơn #{{ $detail['order_id'] }} — {{ $detail['status_label'] }}</p>
</div>
<div class="admin-card mb-3">
	<div class="admin-card-body">
		<p>Lý do: {{ $detail['reason'] }}</p>
		@if (! empty($detail['note']))<p>Ghi chú khách: {{ $detail['note'] }}</p>@endif
		@if (! empty($detail['reject_reason']))<p>Lý do từ chối: {{ $detail['reject_reason'] }}</p>@endif
		<ul>
			@foreach ($detail['items'] as $item)
				<li>
					{{ $item['name'] }} — SL yêu cầu {{ $item['qty'] }}
					@if ($item['qty_received'] !== null) — thực nhận {{ $item['qty_received'] }} @endif
					@if ($item['qty_inspection_passed'] !== null) — kiểm tra đạt {{ $item['qty_inspection_passed'] }} @endif
				</li>
			@endforeach
		</ul>
		@foreach ($detail['attachments'] as $filename)
			<p><a href="{{ url('admin/returns/' . $detail['id'] . '/file/' . $filename) }}">Ảnh minh chứng</a></p>
		@endforeach
		<h2 class="h6">Thông tin bổ sung</h2>
		@forelse ($detail['supplements'] as $row)
			<p>{{ $row['created_at'] }} — {{ $row['body'] }}</p>
		@empty
			<p>Chưa có thông tin bổ sung.</p>
		@endforelse
	</div>
</div>
<div class="admin-card mb-3">
	<div class="admin-card-header">Lịch sử xử lý</div>
	<table class="table admin-table mb-0">
		<thead><tr><th>Thời điểm</th><th>Sang</th><th>Người thực hiện</th><th>Ghi chú</th></tr></thead>
		<tbody>
			@foreach ($detail['history'] as $event)
				<tr>
					<td>{{ $event['changed_at'] }}</td>
					<td>{{ $event['to_label'] }}</td>
					<td>{{ $event['actor_name'] }}@if (! empty($event['actor_id'])) #{{ (int) $event['actor_id'] }}@endif</td>
					<td>{{ $event['note'] ?: '—' }}</td>
				</tr>
			@endforeach
		</tbody>
	</table>
</div>
@if (! empty($detail['next']))
<div class="admin-card">
	<div class="admin-card-header">Xử lý yêu cầu</div>
	<div class="admin-card-body">
		<form method="post" action="{{ url('admin/returns/' . $detail['id'] . '/transition') }}">
			@csrf
			<p>
				<label for="return-status">Bước tiếp theo</label>
				<select class="form-select" id="return-status" name="status" required>
					@foreach ($detail['next'] as $status)
						<option value="{{ $status }}">{{ \App\Support\Storefront\ReturnStatus::label($status) }}</option>
					@endforeach
				</select>
			</p>
			@if (in_array('received', $detail['next'], true))
				@foreach ($detail['items'] as $item)
					<p>
						<label>Số lượng thực nhận — {{ $item['name'] }}</label>
						<input class="form-control" type="number" name="received[{{ $item['id'] }}]" min="1" max="{{ $item['qty'] }}" value="{{ $item['qty'] }}">
					</p>
				@endforeach
			@endif
			@if (in_array('inspection_passed', $detail['next'], true) || in_array('inspection_failed', $detail['next'], true))
				@foreach ($detail['items'] as $item)
					<p>
						<label>Số lượng kiểm tra đạt — {{ $item['name'] }}</label>
						<input class="form-control" type="number" name="inspected[{{ $item['id'] }}]" min="0" max="{{ (int) $item['qty_received'] }}" required>
					</p>
				@endforeach
			@endif
			<p><label>Ghi chú</label><input class="form-control" type="text" name="note" maxlength="500"></p>
			<p><label>Lý do từ chối</label><input class="form-control" type="text" name="reject_reason" maxlength="500"></p>
			<button class="btn btn-primary" type="submit">Cập nhật yêu cầu</button>
		</form>
	</div>
</div>
@endif
@if (($detail['status'] ?? '') === 'inspection_passed')
	<form method="post" action="{{ url('admin/returns/' . $detail['id'] . '/refund') }}" class="mt-3">
		@csrf
		<button class="btn btn-outline-primary" type="submit">Lập hồ sơ hoàn tiền</button>
	</form>
@endif
<p class="mt-3"><a href="{{ url('admin/returns') }}">Quay lại danh sách</a></p>
@endsection
