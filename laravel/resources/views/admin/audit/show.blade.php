@extends('layouts.admin.app')

@section('content')
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin/audit-logs') }}">Nhật ký thao tác</a></li>
		<li class="breadcrumb-item active">#{{ $log->id }}</li>
	</ol>
</nav>
<div class="admin-page-header">
	<h1 class="admin-page-title">Chi tiết nhật ký #{{ $log->id }}</h1>
	<p class="admin-page-subtitle">Dữ liệu đã được làm sạch. Không hiển thị mật khẩu, API key hoặc token.</p>
</div>
<div class="admin-card">
	<div class="table-responsive adm-table-wrap">
		<table class="table admin-table adm-kv mb-0">
			<tbody>
				<tr><td>Thời gian</td><td>{{ $log->created_at?->format('d/m/Y H:i:s') }}</td></tr>
				<tr><td>Người thực hiện</td><td>{{ $log->actor_name ?: '—' }} ({{ $log->actor_type }}{{ $log->actor_role ? ', ' . $log->actor_role : '' }}{{ $log->actor_id ? ', #' . $log->actor_id : '' }})</td></tr>
				<tr><td>Hành động</td><td><code>{{ $log->action }}</code></td></tr>
				<tr><td>Đối tượng</td><td>{{ $log->target_type ?: '—' }}{{ $log->target_id ? ' #' . $log->target_id : '' }}</td></tr>
				<tr><td>Mô tả</td><td>{{ $log->description }}</td></tr>
				<tr><td>IP</td><td>{{ $log->ip_address ?: '—' }}</td></tr>
				<tr><td>Trước</td><td><pre class="mb-0">{{ $log->before_json ? json_encode($log->before_json, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : '—' }}</pre></td></tr>
				<tr><td>Sau</td><td><pre class="mb-0">{{ $log->after_json ? json_encode($log->after_json, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : '—' }}</pre></td></tr>
			</tbody>
		</table>
	</div>
</div>
<a class="btn btn-outline-secondary mt-3" href="{{ url('admin/audit-logs') }}">Quay lại danh sách</a>
@endsection
