@extends('layouts.admin.app')

@section('content')
@php
	use App\Support\Admin\AdminPermission;
	$range = $dash['range'];
	$perm = $dash['perm'];
	$pills = ['today' => 'Hôm nay', '7d' => '7 ngày', '30d' => '30 ngày', 'month' => 'Tháng này', 'year' => 'Năm nay', 'custom' => 'Tùy chọn'];
	$formatKpi = function (array $kpi): string {
		if (($kpi['value'] ?? null) === null) {
			return (string) ($kpi['unavailable'] ?? 'Chưa đầy đủ');
		}

		return ($kpi['format'] ?? '') === 'money'
			? number_format((float) $kpi['value'], 0, ',', '.') . ' ₫'
			: number_format((int) $kpi['value'], 0, ',', '.');
	};
	$kpiByKey = [];
	foreach ($dash['kpi_groups'] as $group) {
		foreach ($group['items'] as $item) {
			$kpiByKey[$item['key']] = $item;
		}
	}
	$chartPayload = [
		'labels' => $dash['charts']['labels'],
		'revenue' => $dash['charts']['revenue'],
		'orders' => $dash['charts']['orders'],
		'statusLabels' => $dash['status_chart']['labels'],
		'statusValues' => $dash['status_chart']['values'],
	];
	$orderStatusTone = [
		'pending' => 'admin-status-0', 'confirmed' => 'admin-status-1', 'packed' => 'admin-status-2',
		'completed' => 'admin-status-3', 'cancelled' => 'admin-status-4',
	];
	$deltaHtml = function (array $kpi): string {
		if (! empty($kpi['static_delta'])) {
			return '';
		}
		$d = (float) ($kpi['delta'] ?? 0);
		if ($d > 0) {
			return '<span class="adm-dash-kpi__delta is-up"><i class="fa-solid fa-arrow-trend-up" aria-hidden="true"></i> +' . $d . '%</span>';
		}
		if ($d < 0) {
			return '<span class="adm-dash-kpi__delta is-down"><i class="fa-solid fa-arrow-trend-down" aria-hidden="true"></i> ' . $d . '%</span>';
		}

		return '<span class="adm-dash-kpi__delta text-muted">—</span>';
	};
@endphp
<link rel="stylesheet" href="{{ url('assets/admin/css/admin-dashboard.css') }}?v=17">

<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin') }}">Trang chủ</a></li>
		<li class="breadcrumb-item active">Tổng quan quản trị</li>
	</ol>
</nav>

<div class="adm-dash">
	<div class="adm-dash-hero admin-page-header">
		<div>
			<h1 class="admin-page-title adm-dash-hero__title">Tổng quan quản trị</h1>
			<p class="admin-page-subtitle adm-dash-hero__sub">Theo dõi đơn hàng, doanh thu và tồn kho · <strong>{{ $range['label'] }}</strong> · lịch <span data-timezone="{{ $range['timezone'] }}">{{ $range['timezone'] }}</span></p>
		</div>
		<form class="adm-dash-filter" method="get" action="{{ url('admin/home') }}">
			<div class="adm-dash-filter__pills">
				@foreach ($pills as $key => $label)
					<label>
						<input type="radio" name="period" value="{{ $key }}" @checked($range['key'] === $key)>
						<span>{{ $label }}</span>
					</label>
				@endforeach
			</div>
			<div id="admDashCustomRange" class="adm-dash-filter__custom" @if ($range['key'] !== 'custom') hidden @endif>
				<input type="date" name="from" value="{{ request('from') }}" aria-label="Từ ngày">
				<input type="date" name="to" value="{{ request('to') }}" aria-label="Đến ngày">
				<button type="submit" class="btn btn-sm btn-primary">Áp dụng</button>
			</div>
		</form>
	</div>

	@include('admin.partials.export-toolbar', ['module' => 'dashboard', 'query' => request()->only(['period', 'from', 'to'])])

	<div id="admDashKpiRows">
		<div class="row g-3 adm-dash-summary-row mb-3">
			@if (! empty($kpiByKey['orders_today']) && AdminPermission::kpiAllowed('orders_today', $login ?? null))
				<div class="col-6 col-xl-3">
					<article class="adm-dash-kpi adm-dash-kpi--summary" data-kpi="orders_today">
						<div class="adm-dash-kpi__top">
							<span class="adm-dash-kpi__icon" aria-hidden="true"><i class="fa-solid fa-bag-shopping"></i></span>
							{!! $deltaHtml($kpiByKey['orders_today']) !!}
						</div>
						<div class="adm-dash-kpi__label">Đơn hàng</div>
						<div class="adm-dash-kpi__value" data-kpi-value="{{ (int) $kpiByKey['orders_today']['value'] }}">{{ $formatKpi($kpiByKey['orders_today']) }}</div>
						<div class="adm-dash-kpi__hint">{{ $kpiByKey['orders_today']['hint'] ?? '' }}</div>
					</article>
				</div>
			@endif
			@if (! empty($kpiByKey['revenue_today']) && AdminPermission::kpiAllowed('revenue_today', $login ?? null))
				<div class="col-6 col-xl-3">
					<article class="adm-dash-kpi adm-dash-kpi--summary" data-kpi="revenue_today">
						<div class="adm-dash-kpi__top">
							<span class="adm-dash-kpi__icon" aria-hidden="true"><i class="fa-solid fa-wallet"></i></span>
							{!! $deltaHtml($kpiByKey['revenue_today']) !!}
						</div>
						<div class="adm-dash-kpi__label">Doanh thu</div>
						<div class="adm-dash-kpi__value" data-kpi-value="{{ (int) $kpiByKey['revenue_today']['value'] }}">{{ $formatKpi($kpiByKey['revenue_today']) }}</div>
						<div class="adm-dash-kpi__hint">Đơn hoàn thành · {{ $kpiByKey['revenue_today']['hint'] ?? '' }}</div>
					</article>
				</div>
			@endif
			@if ($dash['totals']['products'] !== null)
				<div class="col-6 col-xl-3">
					<article class="adm-dash-kpi adm-dash-kpi--summary">
						<div class="adm-dash-kpi__top">
							<span class="adm-dash-kpi__icon" aria-hidden="true"><i class="fa-solid fa-box"></i></span>
						</div>
						<div class="adm-dash-kpi__label">Tổng sản phẩm</div>
						<div class="adm-dash-kpi__value">{{ number_format((int) $dash['totals']['products'], 0, ',', '.') }}</div>
						<div class="adm-dash-kpi__hint">Trong kho hệ thống</div>
					</article>
				</div>
			@endif
			@if ($dash['totals']['customers'] !== null)
				<div class="col-6 col-xl-3">
					<article class="adm-dash-kpi adm-dash-kpi--summary">
						<div class="adm-dash-kpi__top">
							<span class="adm-dash-kpi__icon" aria-hidden="true"><i class="fa-solid fa-users"></i></span>
						</div>
						<div class="adm-dash-kpi__label">Tổng khách hàng</div>
						<div class="adm-dash-kpi__value">{{ number_format((int) $dash['totals']['customers'], 0, ',', '.') }}</div>
						<div class="adm-dash-kpi__hint">Tài khoản đã đăng ký</div>
					</article>
				</div>
			@endif
		</div>

		@foreach ($dash['kpi_groups'] as $group)
			@php
				$detailKeys = ['pending', 'shipping', 'completed', 'cancelled', 'stock_import', 'inventory_value', 'cogs', 'gross_profit', 'collected_cash', 'unverified_cod', 'low_stock', 'new_users'];
				$visible = array_values(array_filter($group['items'], function ($kpi) use ($detailKeys, $login) {
					if (! in_array($kpi['key'], $detailKeys, true)) {
						return false;
					}

					return AdminPermission::kpiAllowed($kpi['key'], $login ?? null);
				}));
			@endphp
			@continue($visible === [])
			<section class="adm-dash-kpi-group adm-dash-kpi-group--{{ $group['id'] }}" aria-label="{{ $group['title'] }}">
				<div class="adm-dash-kpi-group__head">
					<i class="{{ $group['icon'] ?? 'fa-solid fa-chart-simple' }}" aria-hidden="true"></i>
					<h3 class="adm-dash-kpi-group__title">{{ $group['title'] }} — chi tiết</h3>
				</div>
				<div class="row g-3 adm-dash-kpi-row">
					@foreach ($visible as $kpi)
						<div class="col-6 col-md-4 col-xl-3">
							<article class="adm-dash-kpi adm-dash-kpi--{{ $kpi['key'] }} @if (! empty($kpi['tone'])) adm-dash-kpi--{{ $kpi['tone'] }} @endif" data-kpi="{{ $kpi['key'] }}">
								<div class="adm-dash-kpi__label">{{ $kpi['label'] }}</div>
								<div class="adm-dash-kpi__value" @if (($kpi['value'] ?? null) !== null) data-kpi-value="{{ (int) $kpi['value'] }}" @endif>{{ $formatKpi($kpi) }}</div>
								@if (! empty($kpi['caption']))
									<div class="adm-dash-kpi__caption">{{ $kpi['caption'] }}</div>
								@endif
								<div class="adm-dash-kpi__hint">{{ $kpi['hint'] ?? '' }}</div>
								{!! $deltaHtml($kpi) !!}
							</article>
						</div>
					@endforeach
				</div>
			</section>
		@endforeach
	</div>

	@if (! empty($perm['orders']))
		<section class="adm-dash-schema mb-3" aria-label="Trạng thái triển khai">
			@foreach (['returns' => 'Đổi trả', 'refunds' => 'Hoàn tiền', 'cod_verifications' => 'Xác minh COD', 'shipments' => 'Vận đơn'] as $schemaKey => $schemaLabel)
				<article class="adm-dash-schema__item">
					<div class="adm-dash-kpi__label">{{ $schemaLabel }}</div>
					@if (empty($dash['schema'][$schemaKey]))
						<div class="adm-dash-schema__missing">Chưa triển khai trên production</div>
					@else
						<div class="adm-dash-kpi__value">{{ number_format((int) ($dash['operations'][$schemaKey] ?? 0), 0, ',', '.') }}</div>
						<div class="adm-dash-kpi__hint">Trong {{ $range['label'] }}</div>
					@endif
				</article>
			@endforeach
		</section>
	@endif

	<div class="row g-3 adm-dash-main-grid">
		@if (! empty($perm['revenue']) && ! empty($dash['charts']['labels']))
			<div class="col-12 col-lg-8">
				<div class="adm-dash-card adm-dash-card--chart h-100">
					<div class="adm-dash-card__head adm-dash-card__head--between">
						<span><i class="fa-solid fa-chart-area text-primary" aria-hidden="true"></i> Biểu đồ doanh thu</span>
						<span class="small text-muted fw-normal">{{ $range['label'] }}</span>
					</div>
					<div class="adm-dash-card__body">
						<p class="small text-muted mb-2">Doanh thu đơn hoàn thành và số đơn theo lịch {{ $range['timezone'] }}.</p>
						<div class="adm-dash-chart">
							<canvas id="admChartRevenue" data-chart="revenue"></canvas>
						</div>
					</div>
				</div>
			</div>
		@endif

		@if (! empty($perm['inventory']))
			<div class="col-12 {{ ! empty($perm['revenue']) && ! empty($dash['charts']['labels']) ? 'col-lg-4' : 'col-lg-12' }}">
				<div class="adm-dash-card adm-dash-card--stock h-100">
					<div class="adm-dash-card__head">
						<i class="fa-solid fa-triangle-exclamation text-warning" aria-hidden="true"></i> Cảnh báo kho
					</div>
					<div class="adm-dash-card__body">
						<div class="adm-dash-stock-badges mb-3">
							<span class="adm-dash-pill adm-dash-pill--warning">{{ (int) $dash['stock_alert_counts']['low'] }} sắp hết hàng</span>
							<span class="adm-dash-pill adm-dash-pill--danger">{{ (int) $dash['stock_alert_counts']['out'] }} hết hàng</span>
						</div>
						<p class="small text-muted">Biến thể sắp hết khi tồn &gt; 0 và tồn ≤ ngưỡng tối thiểu của biến thể.</p>
						@if (empty($dash['low_stock']))
							<p class="admin-empty mb-0">Không có cảnh báo tồn kho.</p>
						@else
							<ul class="adm-dash-stock-list">
								@foreach (array_slice($dash['low_stock'], 0, 6) as $row)
									<li class="adm-dash-stock-list__item">
										<a class="adm-dash-stock-list__name" href="{{ url('admin/inventory/low-stock?sku=' . urlencode((string) $row->sku)) }}">{{ $row->name }} · {{ $row->sku }}</a>
										<span class="adm-dash-stock-list__qty is-low">Tồn {{ (int) $row->quantity }}</span>
									</li>
								@endforeach
							</ul>
							<a class="small" href="{{ url('admin/inventory/low-stock') }}">Xem cảnh báo tồn kho</a>
						@endif
					</div>
				</div>
			</div>
		@endif
	</div>

	@if (! empty($perm['orders']) && ! empty($dash['status_chart']['labels']))
		<div class="row g-3 adm-dash-main-grid mt-1">
			<div class="col-12 col-lg-6">
				<div class="adm-dash-card h-100">
					<div class="adm-dash-card__head">
						<i class="fa-solid fa-chart-pie text-primary" aria-hidden="true"></i> Đơn theo trạng thái
					</div>
					<div class="adm-dash-card__body">
						<div class="adm-dash-chart adm-dash-chart--sm">
							<canvas id="admChartStatus" data-chart="status"></canvas>
						</div>
					</div>
				</div>
			</div>
			@if (! empty($perm['revenue']))
				<div class="col-12 col-lg-6">
					<div class="adm-dash-card h-100">
						<div class="adm-dash-card__head">
							<i class="fa-solid fa-chart-column text-primary" aria-hidden="true"></i> Số đơn theo kỳ
						</div>
						<div class="adm-dash-card__body">
							<div class="adm-dash-chart adm-dash-chart--sm">
								<canvas id="admChartOrders" data-chart="orders"></canvas>
							</div>
						</div>
					</div>
				</div>
			@endif
		</div>
	@endif

	<div class="row g-3 adm-dash-main-grid mt-1">
		@if (! empty($perm['orders']))
			<div class="col-12 col-lg-8">
				<div class="adm-dash-card h-100">
					<div class="adm-dash-card__head adm-dash-card__head--between">
						<span><i class="fa-solid fa-receipt text-primary" aria-hidden="true"></i> Đơn hàng gần đây</span>
						<a class="btn btn-sm btn-outline-primary" href="{{ url('admin/orders') }}">Xem tất cả</a>
					</div>
					<div class="adm-dash-card__body adm-dash-card__body--table p-0">
						@if (count($dash['pending_orders']) === 0)
							<div class="admin-empty p-3">Không có đơn mới hoặc chờ xác nhận.</div>
						@else
							<div class="adm-dash-table-wrap">
								<table class="adm-dash-table">
									<thead>
										<tr>
											<th>Mã</th>
											<th>Khách</th>
											<th>Tổng</th>
											<th>Trạng thái</th>
										</tr>
									</thead>
									<tbody>
										@foreach (array_slice($dash['pending_orders'], 0, 8) as $order)
											@php $st = (string) $order->status; @endphp
											<tr>
												<td><a href="{{ url('admin/orders/detail/' . (int) $order->id) }}">#{{ (int) $order->id }}</a></td>
												<td>{{ ! empty($order->user_id) ? 'KH #' . (int) $order->user_id : 'Khách vãng lai' }}</td>
												<td>{{ number_format((float) $order->amount, 0, ',', '.') }} ₫</td>
												<td><span class="admin-status-badge {{ $orderStatusTone[$st] ?? 'admin-status-0' }}">{{ AdminPermission::orderStatusText($st) }}</span></td>
											</tr>
										@endforeach
									</tbody>
								</table>
							</div>
						@endif
					</div>
				</div>
			</div>
		@endif

		@if (! empty($dash['notify_groups']))
			<div class="col-12 {{ ! empty($perm['orders']) ? 'col-lg-4' : 'col-lg-12' }}">
				<div class="adm-dash-card adm-dash-card--notify h-100">
					<div class="adm-dash-card__head">
						<i class="fa-solid fa-bell text-primary" aria-hidden="true"></i> Thông báo
					</div>
					<div class="adm-dash-card__body adm-dash-card__body--flush">
						<ul class="adm-notify-rows">
							@foreach ($dash['notify_groups'] as $group)
								@foreach ($group['lines'] as $line)
									<li class="adm-notify-row adm-notify-row--{{ $group['tone'] ?? 'info' }}">
										<span class="adm-notify-row__icon" aria-hidden="true"><i class="{{ $group['icon'] ?? 'fa-solid fa-circle-info' }}"></i></span>
										<span class="adm-notify-row__text">{{ $line }}</span>
										@if ($loop->first)
											<a class="btn btn-sm btn-outline-secondary adm-notify-row__action" href="{{ $group['action_url'] ?? '#' }}">{{ $group['action_label'] ?? 'Xem' }}</a>
										@endif
									</li>
								@endforeach
							@endforeach
						</ul>
					</div>
				</div>
			</div>
		@endif
	</div>

	@if (! empty($perm['products']) || ! empty($perm['users']) || ! empty($perm['catalog']))
		<div class="row g-3 mt-1 adm-dash-extra">
			@if (! empty($perm['products']) && ! empty($dash['top_products']))
				<div class="col-12 col-md-6 col-xl-4">
					<div class="adm-dash-card h-100">
						<div class="adm-dash-card__head">Top sản phẩm bán chạy</div>
						<ul class="adm-dash-mini-list">
							@foreach (array_slice($dash['top_products'], 0, 5) as $product)
								<li>{{ $product->name }} <span class="text-muted">— {{ (int) $product->total_sold }}</span></li>
							@endforeach
						</ul>
					</div>
				</div>
			@endif
			@if (! empty($perm['users']) && ! empty($dash['top_customers']))
				<div class="col-12 col-md-6 col-xl-4">
					<div class="adm-dash-card h-100">
						<div class="adm-dash-card__head">Khách hàng mua nhiều</div>
						<ul class="adm-dash-mini-list">
							@foreach (array_slice($dash['top_customers'], 0, 5) as $customer)
								<li>KH #{{ (int) $customer->user_id }} <span class="text-muted">— {{ (int) $customer->order_count }} đơn</span></li>
							@endforeach
						</ul>
					</div>
				</div>
			@endif
			@if (! empty($perm['catalog']) && ! empty($dash['top_categories']))
				<div class="col-12 col-md-6 col-xl-4">
					<div class="adm-dash-card h-100">
						<div class="adm-dash-card__head">Danh mục bán chạy</div>
						<ul class="adm-dash-mini-list">
							@foreach (array_slice($dash['top_categories'], 0, 5) as $category)
								<li>{{ $category->name }} <span class="text-muted">— {{ (int) $category->total_sold }}</span></li>
							@endforeach
						</ul>
					</div>
				</div>
			@endif
		</div>
	@endif
</div>

@if ((! empty($perm['revenue']) && ! empty($dash['charts']['labels'])) || (! empty($perm['orders']) && ! empty($dash['status_chart']['labels'])))
	<script>
		window.admDashboardChart = @json($chartPayload);
	</script>
	<script src="{{ url('assets/admin/js/chart.min.js') }}?v=4"></script>
@endif
<script src="{{ url('assets/admin/js/admin-dashboard.js') }}?v=12"></script>
@endsection