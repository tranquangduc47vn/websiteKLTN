@extends('layouts.admin.app')

@section('content')
<link rel="stylesheet" href="{{ url('assets/admin/css/catalog-tree.css') }}?v=1">

<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin') }}">Trang chủ</a></li>
		<li class="breadcrumb-item active">Danh mục</li>
	</ol>
</nav>

<div class="admin-page-header d-flex flex-wrap justify-content-between align-items-start gap-2 qd-cat-header">
	<div>
		<h1 class="admin-page-title">Quản lý danh mục</h1>
		<p class="admin-page-subtitle mb-1">Chỉ quản lý nhánh <strong>Thời trang</strong> (danh mục sản phẩm). Menu Bán chạy, Khuyến mãi, Tin tức… không hiển thị tại đây.</p>
		@if ($totalCount > 0)
			<p class="small text-muted mb-0">Tổng danh mục: <strong>{{ $totalCount }}</strong></p>
		@endif
	</div>
	<a href="{{ url('admin/catalog/add') }}" class="btn btn-primary">
		<i class="fa-solid fa-plus" aria-hidden="true"></i> Thêm danh mục
	</a>
</div>

<div class="admin-card qd-cat-toolbar-card mb-3">
	<div class="admin-card-body">
		<form method="get" action="{{ url('admin/catalog') }}" class="qd-cat-toolbar" id="qd-cat-filter-form">
			<div class="qd-cat-toolbar__search">
				<label class="visually-hidden" for="qd-cat-search">Tìm danh mục</label>
				<span class="qd-cat-toolbar__icon" aria-hidden="true"><i class="fa-solid fa-magnifying-glass"></i></span>
				<input type="search" name="q" id="qd-cat-search" value="{{ $search }}" class="form-control" placeholder="Tìm tên danh mục..." autocomplete="off">
			</div>
			<div class="qd-cat-toolbar__parent">
				<label class="visually-hidden" for="qd-cat-parent-filter">Lọc danh mục cha</label>
				<select name="parent" id="qd-cat-parent-filter" class="form-select">
					@foreach ($parentFilterOptions as $opt)
						<option value="{{ $opt['value'] }}" @selected((int) $parentFilter === (int) $opt['value'])>{{ $opt['label'] }}</option>
					@endforeach
				</select>
			</div>
			<button class="btn btn-outline-primary" type="submit">Lọc</button>
			<div class="qd-cat-toolbar__expand ms-md-auto">
				<button type="button" class="btn btn-outline-secondary btn-sm" id="qd-cat-expand-all">Mở rộng tất cả</button>
				<button type="button" class="btn btn-outline-secondary btn-sm" id="qd-cat-collapse-all">Thu gọn tất cả</button>
			</div>
		</form>
	</div>
</div>

<div class="admin-card qd-cat-tree-card">
	<div class="qd-cat-tree-card__head">
		<h2 class="qd-cat-tree-card__title">Cây danh mục</h2>
		<span class="small text-muted">Tên danh mục · Thao tác</span>
	</div>
	@if ($tree === [])
		<div class="admin-card-body">
			<p class="admin-empty mb-0">Không có danh mục phù hợp bộ lọc.</p>
		</div>
	@else
		<ul class="qd-cat-tree list-unstyled mb-0" id="qd-cat-tree" role="tree">
			@foreach ($tree as $node)
				@include('admin.catalog.partials.tree-node', [
					'node' => $node,
					'depth' => 0,
					'productCounts' => $productCounts,
					'childCounts' => $childCounts,
					'canDelete' => $canDelete,
					'allCatalogs' => $allCatalogs,
					'search' => $search,
				])
			@endforeach
		</ul>
	@endif
	<div class="qd-cat-tree-card__foot">
		<span class="small text-muted">Minh họa cách phân cấp danh mục trên cửa hàng.</span>
		<span class="qd-cat-tree__hint-badge">Dễ quan sát</span>
	</div>
</div>

<script src="{{ url('assets/admin/js/catalog-tree.js') }}?v=1" defer></script>
@endsection