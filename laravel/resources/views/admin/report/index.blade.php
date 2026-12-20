@extends('layouts.admin.app')

@section('content')
@php
	$type = $page['type'];
	$exportQuery = array_filter([
		'type' => $type,
		'date_from' => $type === '' ? $page['date_from'] : '',
		'date_to' => $type === '' ? $page['date_to'] : '',
	], fn ($value) => $value !== '' && $value !== null);
	$statusLabels = [
		'pending' => 'Chờ xử lý',
		'confirmed' => 'Đã xác nhận',
		'packed' => 'Đang giao',
		'completed' => 'Hoàn thành',
		'cancelled' => 'Đã hủy',
	];
@endphp
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin') }}">Trang chủ</a></li>
		<li class="breadcrumb-item active">Thống kê doanh thu</li>
	</ol>
</nav>
<div class="admin-page-header">
	<h1 class="admin-page-title">Thống kê doanh thu</h1>
	<p class="admin-page-subtitle mb-0">Lọc theo lịch {{ $page['timezone'] }}. Doanh thu chỉ tính đơn hoàn thành.</p>
</div>
<div class="admin-card mb-3">
	<div class="admin-card-header">Bộ lọc thống kê</div>
	<div class="admin-card-body">
		<div class="adm-report-pills mb-3">
			<a href="{{ url('admin/report?type=day') }}" class="{{ $type === 'day' ? 'is-active' : '' }}">Hôm nay</a>
			<a href="{{ url('admin/report?type=week') }}" class="{{ $type === 'week' ? 'is-active' : '' }}">Tuần này</a>
			<a href="{{ url('admin/report?type=month') }}" class="{{ $type === 'month' ? 'is-active' : '' }}">Tháng này</a>
			<a href="{{ url('admin/report?type=year') }}" class="{{ $type === 'year' ? 'is-active' : '' }}">Năm nay</a>
		</div>
		<form method="get" action="{{ url('admin/report') }}" class="row g-2 align-items-end">
			<div class="col-md-3">
				<label class="form-label" for="report-from">Từ ngày</label>
				<input type="date" name="date_from" id="report-from" class="form-control" value="{{ $page['date_from'] }}">
			</div>
			<div class="col-md-3">
				<label class="form-label" for="report-to">Đến ngày</label>
				<input type="date" name="date_to" id="report-to" class="form-control" value="{{ $page['date_to'] }}">
			</div>
			<div class="col-md-4 d-flex flex-wrap gap-2">
				<button type="submit" class="btn btn-primary btn-sm">Lọc dữ liệu</button>
				<a href="{{ url('admin/report') }}" class="btn btn-outline-secondary btn-sm">Xóa bộ lọc</a>
			</div>
		</form>
	</div>
</div>

@include('admin.partials.export-toolbar', ['module' => 'revenue', 'query' => $exportQuery])

<div class="row g-3 mb-3">
	<div class="col-md-4">
		<div class="admin-stat-card">
			<div>
				<div class="stat-value" data-orders="{{ $page['total_orders'] }}">{{ number_format($page['total_orders']) }}</div>
				<div class="stat-label">Đơn hàng thành công</div>
			</div>
			<span class="admin-stat-icon icon-primary"><i class="fa-solid fa-receipt"></i></span>
		</div>
	</div>
	<div class="col-md-4">
		<div class="admin-stat-card">
			<div>
				<div class="stat-value" data-qty="{{ $page['total_qty'] }}">{{ number_format($page['total_qty']) }}</div>
				<div class="stat-label">Số lượng bán ra</div>
			</div>
			<span class="admin-stat-icon icon-info"><i class="fa-solid fa-boxes-stacked"></i></span>
		</div>
	</div>
	<div class="col-md-4">
		<div class="admin-stat-card">
			<div>
				<div class="stat-value" data-revenue="{{ $page['total_revenue'] }}">{{ number_format($page['total_revenue']) }}</div>
				<div class="stat-label">Doanh thu đơn hoàn thành (VNĐ)</div>
			</div>
			<span class="admin-stat-icon icon-success"><i class="fa-solid fa-sack-dollar"></i></span>
		</div>
	</div>
</div>

<div class="row g-3 mb-3">
	<div class="col-md-3">
		<div class="admin-stat-card">
			<div>
				<div class="stat-value" data-collected="{{ $page['collected_amount'] }}">{{ number_format($page['collected_amount']) }}</div>
				<div class="stat-label">Tiền đã ghi nhận thu</div>
			</div>
		</div>
	</div>
	<div class="col-md-3">
		<div class="admin-stat-card">
			<div>
				<div class="stat-value" data-processing="{{ $page['processing_value'] }}">{{ number_format($page['processing_value']) }}</div>
				<div class="stat-label">Giá trị đơn đang xử lý</div>
			</div>
		</div>
	</div>
	<div class="col-md-3">
		<div class="admin-stat-card">
			<div>
				<div class="stat-value" data-cancelled="{{ $page['cancelled_value'] }}">{{ number_format($page['cancelled_value']) }}</div>
				<div class="stat-label">Giá trị đơn đã hủy</div>
			</div>
		</div>
	</div>
	<div class="col-md-3">
		<div class="admin-stat-card">
			<div>
				<div class="stat-value">{{ number_format($page['order_value_all']) }}</div>
				<div class="stat-label">Tổng giá trị đơn trong kỳ</div>
			</div>
		</div>
	</div>
</div>

<div class="admin-card mb-3">
	<div class="admin-card-header">Đơn hàng theo trạng thái</div>
	<div class="table-responsive adm-table-wrap">
		<table class="table table-sm admin-table mb-0">
			<thead><tr><th>Trạng thái</th><th>Số đơn</th><th>Giá trị</th><th>Tính vào doanh thu</th></tr></thead>
			<tbody>
				@foreach ($statusLabels as $key => $label)
					<tr>
						<td>{{ $label }}</td>
						<td data-status-count="{{ $key }}">{{ number_format($page['status_counts'][$key] ?? 0) }}</td>
						<td>{{ number_format($page['status_values'][$key] ?? 0) }}</td>
						<td>{{ $key === 'completed' ? 'Có' : 'Không' }}</td>
					</tr>
				@endforeach
			</tbody>
		</table>
	</div>
	<div class="admin-card-body">
		<p class="small text-muted mb-0">{{ $page['collected_note'] }} Đơn hủy không được cộng vào doanh thu. COD đang pending không được coi là tiền đã thu.</p>
	</div>
</div>

<div class="admin-card mb-3">
	<div class="admin-card-header">{{ $page['chart_title'] }}</div>
	<div class="admin-card-body">
		<div class="adm-report-chart"><canvas id="admReportChart"></canvas></div>
		<div class="table-responsive adm-table-wrap mt-3">
		<table class="table table-sm admin-table mb-0">
			<thead><tr>@foreach ($page['chart_labels'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
			<tbody><tr>
				@foreach ($page['chart'] as $amount)
					<td data-month-revenue="{{ $amount }}">{{ number_format($amount) }}</td>
				@endforeach
			</tr></tbody>
		</table>
		</div>
	</div>
</div>

@include('admin.partials.export-toolbar', ['module' => 'top_products', 'query' => $exportQuery])

<div class="admin-card mb-3">
	<div class="admin-card-header">Chi tiết bán ra &amp; tồn kho</div>
	<div class="table-responsive adm-table-wrap">
		<table class="table admin-table" id="reportProductsTable">
			<thead>
				<tr>
					<th>STT</th><th>Mã SP</th><th>Tên sản phẩm</th><th>Giá niêm yết</th><th>Đã bán</th><th>Doanh thu dòng</th><th>Tồn kho</th><th>Trạng thái</th>
				</tr>
			</thead>
			<tbody>
				@foreach ($page['products'] as $index => $row)
					@php
						$stock = (int) ($row->quantity ?? 0);
						$sold = (int) ($row->da_ban ?? 0);
						if ($stock <= 0) { $label = 'Hết hàng'; }
						elseif ($stock <= 5) { $label = 'Sắp hết hàng'; }
						else { $label = 'An toàn'; }
					@endphp
					<tr>
						<td>{{ $index + 1 }}</td>
						<td>#{{ $row->id }}</td>
						<td>{{ $row->name }}</td>
						<td>{{ number_format((float) $row->price) }} VNĐ</td>
						<td>{{ $sold }}</td>
						<td>{{ number_format((float) ($row->revenue ?? 0)) }} VNĐ</td>
						<td>{{ $stock }}</td>
						<td><span class="admin-status-badge {{ $stock <= 0 ? 'adm-stock--out' : ($stock <= 5 ? 'adm-stock--low' : 'adm-stock--ok') }}">{{ $label }}</span></td>
					</tr>
				@endforeach
			</tbody>
		</table>
	</div>
</div>

<div class="admin-card mb-3">
	<div class="admin-card-header">Bán theo biến thể (màu / size)</div>
	<div class="table-responsive adm-table-wrap">
		<table class="table admin-table mb-0">
			<thead><tr><th>SKU</th><th>Sản phẩm</th><th>Màu</th><th>Size</th><th>Đã bán</th><th>Doanh thu dòng</th><th>Tồn</th></tr></thead>
			<tbody>
				@forelse ($page['variants'] as $row)
					<tr>
						<td>{{ $row->sku }}</td>
						<td>{{ $row->product_name }}</td>
						<td>{{ $row->color_name ?: '—' }}</td>
						<td>{{ $row->size_name ?: '—' }}</td>
						<td data-variant-sold="{{ (int) $row->id }}">{{ (int) $row->sold }}</td>
						<td>{{ number_format((float) $row->revenue) }}</td>
						<td>{{ (int) $row->stock }}</td>
					</tr>
				@empty
					<tr><td colspan="7" class="text-muted">Chưa có biến thể phát sinh đơn hoàn thành trong kỳ.</td></tr>
				@endforelse
			</tbody>
		</table>
	</div>
</div>

<div class="admin-card mb-3">
	<div class="admin-card-header">Sản phẩm không phát sinh đơn hoàn thành</div>
	<div class="table-responsive adm-table-wrap">
		<table class="table admin-table mb-0">
			<thead><tr><th>Mã SP</th><th>Tên</th><th>Tồn</th></tr></thead>
			<tbody>
				@forelse ($page['unsold'] as $row)
					<tr><td>#{{ $row->id }}</td><td>{{ $row->name }}</td><td>{{ (int) $row->quantity }}</td></tr>
				@empty
					<tr><td colspan="3" class="text-muted">Mọi sản phẩm trong danh sách đều có đơn hoàn thành, hoặc chưa có sản phẩm.</td></tr>
				@endforelse
			</tbody>
		</table>
	</div>
</div>

<div class="admin-card mb-3">
	<div class="admin-card-header">Sản phẩm sắp hết hàng</div>
	<div class="table-responsive adm-table-wrap">
		<table class="table admin-table mb-0">
			<thead><tr><th>SKU</th><th>Sản phẩm</th><th>Màu</th><th>Size</th><th>Tồn</th><th>Tối thiểu</th></tr></thead>
			<tbody>
				@forelse ($page['low_stock'] as $row)
					<tr>
						<td>{{ $row->sku }}</td>
						<td>{{ $row->product_name }}</td>
						<td>{{ $row->color_name ?: '—' }}</td>
						<td>{{ $row->size_name ?: '—' }}</td>
						<td>{{ (int) $row->stock }}</td>
						<td>{{ (int) $row->min_stock }}</td>
					</tr>
				@empty
					<tr><td colspan="6" class="text-muted">Không có biến thể sắp hết hàng.</td></tr>
				@endforelse
			</tbody>
		</table>
	</div>
</div>

@include('admin.partials.export-toolbar', ['module' => 'fifo_cost', 'query' => $exportQuery])

<div class="admin-card mb-3">
	<div class="admin-card-header">Giá vốn FIFO và lợi nhuận gộp</div>
	<div class="admin-card-body">
		<div class="row g-3 mb-3">
			<div class="col-md-3"><div class="stat-label">Doanh thu hàng bán</div><div class="stat-value" data-merchandise="{{ $page['merchandise_revenue'] }}">{{ number_format($page['merchandise_revenue']) }}</div></div>
			<div class="col-md-3"><div class="stat-label">Giá vốn hàng đã bán</div><div class="stat-value" data-cogs="{{ $page['cogs'] }}">{{ $page['cogs_available'] ? number_format($page['cogs']) : 'Chưa có allocation' }}</div></div>
			<div class="col-md-3"><div class="stat-label">Lợi nhuận gộp</div><div class="stat-value" data-gross="{{ $page['gross_profit'] === null ? '' : (int) $page['gross_profit'] }}">{{ $page['gross_profit'] === null ? 'Chưa đầy đủ' : number_format($page['gross_profit']) }}</div></div>
			<div class="col-md-3"><div class="stat-label">Giá trị tồn FIFO</div><div class="stat-value" data-inventory-value="{{ $page['inventory_value'] }}">{{ $page['inventory_value_available'] ? number_format($page['inventory_value']) : '—' }}</div></div>
		</div>
		<p class="small mb-1">Giá vốn gốc × tồn hiện tại: {{ number_format($page['original_cost_stock']) }} VNĐ. Số này khác giá trị FIFO còn lại.</p>
		<p class="small mb-1">Lợi nhuận gộp = doanh thu hàng bán hợp lệ − giá vốn FIFO. Đây không phải lợi nhuận ròng.</p>
		<p class="small mb-1">Chưa có dữ liệu chi phí vận hành, vận chuyển, marketing hoặc chi phí khác nên chưa tính được lợi nhuận ròng.</p>
		<p class="small mb-0">Có {{ (int) $page['trace_gap_variants'] }} biến thể có lịch sử stock movement không khớp tồn hiện tại. Báo cáo không tự tạo movement hay điều chỉnh cost layer. Dòng hoàn thành thiếu allocation: {{ (int) $page['missing_allocations'] }}.</p>
		@if (empty($page['cogs_complete']))
			<p class="small mb-0">Lợi nhuận gộp chưa đầy đủ vì thiếu dữ liệu FIFO. Hệ thống không suy diễn giá vốn.</p>
		@endif
	</div>
	<div class="table-responsive adm-table-wrap">
		<table class="table admin-table mb-0">
			<thead><tr><th>SKU</th><th>Sản phẩm</th><th>Màu</th><th>Size</th><th>Tồn</th><th>Giá vốn gốc</th><th>SL lớp còn lại</th><th>Giá trị FIFO còn lại</th></tr></thead>
			<tbody>
				@foreach ($page['fifo_variants'] as $row)
					<tr>
						<td>{{ $row->sku }}</td>
						<td>{{ $row->product_name }}</td>
						<td>{{ $row->color_name ?: '—' }}</td>
						<td>{{ $row->size_name ?: '—' }}</td>
						<td>{{ (int) $row->stock }}</td>
						<td>{{ number_format((float) $row->cost_price) }}</td>
						<td>{{ (int) $row->layer_qty }}</td>
						<td>{{ number_format((float) $row->layer_value) }}</td>
					</tr>
				@endforeach
			</tbody>
		</table>
	</div>
</div>
<script src="{{ url('assets/admin/js/chart.min.js') }}"></script>
<script>
(function () {
	var canvas = document.getElementById('admReportChart');
	if (!canvas || typeof Chart === 'undefined') {
		return;
	}
	new Chart(canvas.getContext('2d'), {
		type: 'line',
		data: {
			labels: @json(array_values($page['chart_labels'])),
			datasets: [{
				label: 'Doanh thu',
				data: @json(array_map('floatval', array_values($page['chart']))),
				borderColor: '#2563eb',
				backgroundColor: 'rgba(37, 99, 235, 0.12)',
				fill: true,
				tension: 0.25,
			}],
		},
		options: {
			responsive: true,
			maintainAspectRatio: false,
			animation: false,
			scales: { y: { beginAtZero: true } },
		},
	});
})();
</script>
@endsection
