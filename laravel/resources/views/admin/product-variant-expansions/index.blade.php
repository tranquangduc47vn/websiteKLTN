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
	$expansionSvc = app(\App\Services\Catalog\ProductVariantExpansionService::class);
@endphp
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin') }}">Trang chủ</a></li>
		<li class="breadcrumb-item active">Bổ sung biến thể</li>
	</ol>
</nav>
<div class="admin-page-header d-flex flex-wrap justify-content-between align-items-start gap-2">
	<div>
		<h1 class="admin-page-title">
			@if ($isReviewQueue)
				Duyệt bổ sung biến thể
			@else
				Đề xuất bổ sung của tôi
			@endif
		</h1>
		<p class="admin-page-subtitle">Tìm thấy: {{ $total }}</p>
	</div>
	@if (! $isReviewQueue && ($canSubmit ?? true))
		<a class="btn btn-primary" href="{{ route('admin.product-submissions.expand.pick') }}"><i class="fa-solid fa-plus me-1"></i>Chọn sản phẩm</a>
	@endif
</div>
@if ($canReview ?? false)
	<ul class="nav nav-pills mb-3 flex-wrap gap-1">
		<li class="nav-item">
			<a class="nav-link @if(! $isReviewQueue) active @endif" href="{{ route('admin.product-submissions.expand.index', ['queue' => 'mine']) }}">Đề xuất của tôi</a>
		</li>
		<li class="nav-item">
			<a class="nav-link @if($isReviewQueue) active @endif" href="{{ route('admin.product-submissions.expand.index', ['queue' => 'review', 'tab' => \App\Models\ProductVariantExpansion::STATUS_PENDING]) }}">Hàng đợi duyệt</a>
		</li>
	</ul>
@endif
<ul class="nav nav-tabs mb-3 flex-wrap">
	@if ($isReviewQueue)
		@foreach ($tabs as $key => $label)
			<li class="nav-item">
				<a class="nav-link @if(($filters['tab'] ?? '') === (string) $key) active @endif" href="{{ route('admin.product-submissions.expand.index', $routeParams(['tab' => $key])) }}">{{ $label }}</a>
			</li>
		@endforeach
	@else
		<li class="nav-item"><a class="nav-link @if(($filters['tab'] ?? '') === '') active @endif" href="{{ route('admin.product-submissions.expand.index', $routeParams()) }}">Tất cả</a></li>
		@foreach ($tabs as $tab)
			<li class="nav-item">
				<a class="nav-link @if(($filters['tab'] ?? '') === $tab) active @endif" href="{{ route('admin.product-submissions.expand.index', $routeParams(['tab' => $tab])) }}">{{ \App\Models\ProductVariantExpansion::statusLabel($tab) }}</a>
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
					<th>Sản phẩm</th>
					<th>Danh mục</th>
					@if ($isReviewQueue)
						<th>Người gửi</th>
					@endif
					<th>Biến thể mới</th>
					<th>Trạng thái</th>
					<th>Gửi lúc</th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				@forelse ($rows as $row)
					@php
						$colorSizes = is_string($row->color_sizes ?? null) ? json_decode($row->color_sizes, true) : (array) ($row->color_sizes ?? []);
						$pairs = $expansionSvc->pairCountFromColorSizes(is_array($colorSizes) ? $colorSizes : []);
					@endphp
					<tr>
						<td>
							@if (! empty($row->image_link))
								<img src="{{ \App\Support\Storefront\Product::imageUrl($row->image_link) }}" alt="" width="48" height="48" class="rounded object-fit-cover">
							@else
								<span class="text-muted">—</span>
							@endif
						</td>
						<td>{{ $row->product_name }}</td>
						<td>{{ $row->category_name }}</td>
						@if ($isReviewQueue)
							<td>{{ $row->creator_name ?? '—' }}</td>
						@endif
						<td>{{ $pairs }}</td>
						<td>{{ \App\Models\ProductVariantExpansion::statusLabel($row->status) }}</td>
						<td>{{ $row->created_at ? \Carbon\Carbon::parse($row->created_at)->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') : '—' }}</td>
						<td class="text-end">
							@if ($isReviewQueue)
								<a class="btn btn-sm btn-outline-primary" href="{{ route('admin.product-submissions.expand.review.show', $row->id) }}">Duyệt</a>
							@else
								<a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.product-submissions.expand.show', $row->id) }}">Chi tiết</a>
							@endif
						</td>
					</tr>
				@empty
					<tr><td colspan="8" class="text-center text-muted py-4">Chưa có đề xuất.</td></tr>
				@endforelse
			</tbody>
		</table>
	</div>
</div>
@endsection