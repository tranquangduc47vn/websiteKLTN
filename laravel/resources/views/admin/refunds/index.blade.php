@extends('layouts.admin.app')

@section('content')
<div class="admin-page-header">
	<h1 class="admin-page-title">Hoàn tiền COD</h1>
</div>
<div class="admin-card">
	<table class="table admin-table mb-0">
		<thead><tr><th>Mã</th><th>Đơn</th><th>Yêu cầu trả</th><th>Trạng thái</th><th>Số tiền công thức</th><th></th></tr></thead>
		<tbody>
			@forelse ($refunds as $row)
				<tr>
					<td>#{{ $row['id'] }}</td>
					<td>#{{ $row['order_id'] }}</td>
					<td>#{{ $row['return_request_id'] }}</td>
					<td>{{ $row['status_label'] }}</td>
					<td>{{ $row['calculated_amount'] }}</td>
					<td><a href="{{ url('admin/refunds/' . $row['id']) }}">Chi tiết</a></td>
				</tr>
			@empty
				<tr><td colspan="6">{{ ! empty($ready) ? 'Chưa có hồ sơ hoàn tiền.' : 'Chức năng hoàn tiền chưa sẵn sàng.' }}</td></tr>
			@endforelse
		</tbody>
	</table>
</div>
@endsection
