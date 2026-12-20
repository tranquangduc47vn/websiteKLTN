@extends('layouts.admin.app')

@section('content')
<link rel="stylesheet" href="{{ url('assets/admin/css/admin-reports.css') }}?v=1">
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin') }}">Trang chủ</a></li>
		<li class="breadcrumb-item active">Report Center</li>
	</ol>
</nav>
<div class="admin-page-header">
	<h1 class="admin-page-title">Report Center</h1>
	<p class="admin-page-subtitle mb-0">Báo cáo số liệu theo lịch {{ $catalog['timezone'] }}. Trang thống kê cũ vẫn ở <a href="{{ url('admin/report') }}">/admin/report</a>.</p>
	@if (! empty($canHistory))
		<a class="btn btn-sm btn-outline-primary" href="{{ url('admin/reports/exports') }}">Export History</a>
	@endif
</div>

@forelse ($catalog['groups'] as $group => $items)
	<section class="adm-report-group">
		<h2 class="adm-report-group__title">{{ $group }}</h2>
		<div class="adm-report-grid">
			@foreach ($items as $item)
				<a class="adm-report-card" href="{{ url('admin/reports/' . $item['slug']) }}">
					<div class="adm-report-card__title">{{ $item['title'] }}</div>
					<p class="adm-report-card__summary">{{ $item['summary'] }}</p>
					@if (empty($item['deployed']))
						<span class="adm-report-card__badge">Chưa triển khai trên production</span>
					@else
						<span class="adm-report-card__ready">Sẵn sàng xem</span>
					@endif
				</a>
			@endforeach
		</div>
	</section>
@empty
	<div class="admin-empty">Không có báo cáo nào được cấp quyền.</div>
@endforelse
@endsection
