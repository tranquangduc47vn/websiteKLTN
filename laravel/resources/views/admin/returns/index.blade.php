@extends('layouts.admin.app')

@section('content')
<div class="admin-page-header">
	<h1 class="admin-page-title">Yêu cầu trả hàng</h1>
</div>
<div class="admin-card">
	<div class="table-responsive adm-table-wrap">
		<table class="table admin-table mb-0">
			<thead>
				<tr><th>Mã</th><th>Đơn</th><th>Trạng thái</th><th>Lý do</th><th>Thời gian</th><th></th></tr>
			</thead>
			<tbody>
				@forelse ($returns as $row)
					<tr>
						<td>#{{ $row['id'] }}</td>
						<td>#{{ $row['order_id'] }}</td>
						<td>{{ $row['status_label'] }}</td>
						<td>{{ $row['reason'] }}</td>
						<td>{{ $row['created_at'] }}</td>
						<td><a class="btn btn-sm btn-outline-primary" href="{{ url('admin/returns/' . $row['id']) }}">Chi tiết</a></td>
					</tr>
				@empty
					<tr><td colspan="6">{{ ! empty($ready) ? 'Chưa có yêu cầu trả hàng.' : 'Chức năng trả hàng chưa sẵn sàng.' }}</td></tr>
				@endforelse
			</tbody>
		</table>
	</div>
</div>
@endsection
