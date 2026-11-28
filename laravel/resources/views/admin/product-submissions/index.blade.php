@extends('layouts.admin.app')

@section('content')
@php
	$total = (int) $page['total'];
	$rows = $page['rows'];
	$isReviewQueue = ($queue ?? 'mine') === 'review';
	$routeParams = fn (array $extra = []) => array_merge(
		['queue' => $isReviewQueue ? 'review' : 'mine'],
		$extra
	);
@endphp
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin') }}">Trang chủ</a></li>
		<li class="breadcrumb-item active">Đề xuất sản phẩm</li>
	</ol>
</nav>
<div class="admin-page-header d-flex flex-wrap justify-content-between align-items-start gap-2">
	<div>
		<h1 class="admin-page-title">
			@if ($isReviewQueue)
				Hàng đợi duyệt nội dung
			@else
				Đề xuất sản phẩm của tôi
			@endif
		</h1>
		<p class="admin-page-subtitle">Tìm thấy: {{ $total }}</p>
	</div>
	@if (! $isReviewQueue && ($canSubmit ?? true))
		<a class="btn btn-primary" href="{{ route('admin.product-submissions.create') }}"><i class="fa-solid fa-plus me-1"></i>Tạo đề xuất</a>
	@endif
</div>
@if ($canReview ?? false)
	<ul class="nav nav-pills mb-3 flex-wrap gap-1">
		<li class="nav-item">
			<a class="nav-link @if(! $isReviewQueue) active @endif" href="{{ route('admin.product-submissions.index', ['queue' => 'mine']) }}">Đề xuất của tôi</a>
		</li>
		<li class="nav-item">
			<a class="nav-link @if($isReviewQueue) active @endif" href="{{ route('admin.product-submissions.index', ['queue' => 'review', 'tab' => \App\Support\Catalog\ProductSubmissionStatus::PENDING]) }}">Hàng đợi duyệt</a>
		</li>
	</ul>
@endif
<ul class="nav nav-tabs mb-3 flex-wrap">
	@if ($isReviewQueue)
		@foreach ($tabs as $key => $label)
			<li class="nav-item">
				<a class="nav-link @if(($filters['tab'] ?? '') === (string) $key) active @endif" href="{{ route('admin.product-submissions.index', $routeParams(['tab' => $key])) }}">{{ $label }}</a>
			</li>
		@endforeach
	@else
		<li class="nav-item"><a class="nav-link @if(($filters['tab'] ?? '') === '') active @endif" href="{{ route('admin.product-submissions.index', $routeParams()) }}">Tất cả</a></li>
		@foreach ($tabs as $tab)
			<li class="nav-item">
				<a class="nav-link @if(($filters['tab'] ?? '') === $tab) active @endif" href="{{ route('admin.product-submissions.index', $routeParams(['tab' => $tab])) }}">{{ \App\Support\Catalog\ProductSubmissionStatus::label($tab) }}</a>
			</li>
		@endforeach
	@endif
</ul>
<div class="admin-card">
	<div class="table-responsive adm-table-wrap">
		<table class="table admin-table table-hover mb-0">
			<thead>
				<tr>
					<th>Ảnh</th>
					<th>Tên</th>
					<th>Danh mục</th>
					@if ($isReviewQueue)
						<th>Người tạo</th>
						<th>Gửi lúc</th>
						<th>Trạng thái</th>
						<th>Biến thể</th>
					@else
						<th>Biến thể</th>
						<th>Trạng thái</th>
						<th>Gửi duyệt</th>
					@endif
					<th></th>
				</tr>
			</thead>
			<tbody>
				@forelse ($rows as $row)
					<tr>
						<td>
							@if (! empty($row->image_link))
								<img src="{{ \App\Support\Storefront\Product::imageUrl($row->image_link) }}" alt="" width="48" height="48" class="rounded object-fit-cover">
							@else
								<span class="text-muted small">—</span>
							@endif
						</td>
						<td>{{ $row->name }}</td>
						<td>{{ $row->category_name }}</td>
						@if ($isReviewQueue)
							<td>{{ $row->creator_name ?? '—' }}</td>
							<td>{{ $row->submitted_at ? \Illuminate\Support\Carbon::parse($row->submitted_at)->format('d/m/Y H:i') : '—' }}</td>
							<td>{{ \App\Support\Catalog\ProductSubmissionStatus::label((string) $row->submission_status) }}</td>
							<td>{{ (int) $row->variant_count }}</td>
							<td class="text-end text-nowrap">
								<a class="btn btn-sm btn-primary" href="{{ route('admin.product-submissions.review.show', $row->id) }}">Duyệt</a>
							</td>
						@else
							<td>{{ (int) $row->variant_count }}</td>
							<td><span class="badge bg-secondary">{{ \App\Support\Catalog\ProductSubmissionStatus::label((string) $row->submission_status) }}</span></td>
							<td>{{ $row->submitted_at ? \Illuminate\Support\Carbon::parse($row->submitted_at)->format('d/m/Y H:i') : '—' }}</td>
							<td class="text-end text-nowrap">
								<a class="btn btn-sm btn-outline-primary" href="{{ route('admin.product-submissions.show', $row->id) }}">Xem</a>
								@if (in_array((string) $row->submission_status, \App\Services\Catalog\ProductSubmissionService::editableBySubmitterStatuses(), true))
									<a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.product-submissions.edit', $row->id) }}">Sửa</a>
								@endif
							</td>
						@endif
					</tr>
				@empty
					<tr><td colspan="{{ $isReviewQueue ? 8 : 7 }}" class="text-center text-muted py-4">{{ $isReviewQueue ? 'Không có bản ghi.' : 'Chưa có đề xuất nào.' }}</td></tr>
				@endforelse
			</tbody>
		</table>
	</div>
</div>
@endsection