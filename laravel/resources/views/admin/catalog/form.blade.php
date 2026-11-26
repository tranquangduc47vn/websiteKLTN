@extends('layouts.admin.app')

@section('content')
@php
	use App\Support\Admin\CatalogTreePresenter;
	$isEdit = $catalog !== null;
	$isFashionRoot = $isEdit && (int) $catalog->id === CatalogTreePresenter::FASHION_ROOT_ID;
	$action = $isEdit ? url('admin/catalog/edit/'.$catalog->id) : url('admin/catalog/add');
	$currentSort = (int) old('sort_order', $catalog->sort_order ?? 1);
	$sortOptions = range(1, 9);
	if (! in_array($currentSort, $sortOptions, true)) {
		$sortOptions[] = $currentSort;
	}
	sort($sortOptions);
	$selectedParent = (int) old('parent_id', $catalog->parent_id ?? ($presetParentId ?? 0));
@endphp
<link rel="stylesheet" href="{{ url('assets/admin/css/catalog-tree.css') }}?v=1">
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin/catalog') }}">Danh mục</a></li>
		<li class="breadcrumb-item active">{{ $isEdit ? 'Sửa danh mục' : 'Thêm danh mục' }}</li>
	</ol>
</nav>
<div class="admin-page-header">
	<h1 class="admin-page-title">{{ $isEdit ? 'Sửa danh mục' : 'Thêm danh mục' }}</h1>
	<p class="admin-page-subtitle mb-0">Chọn danh mục cha theo cấu trúc cây; không thể chọn chính nó hoặc nhánh con làm cha.</p>
</div>
<form method="post" action="{{ $action }}" class="admin-form adm-form">
	@csrf
	<div class="admin-card">
		<div class="admin-card-body">
			<div class="mb-3">
				<label for="name" class="form-label">Tên danh mục</label>
				<input type="text" name="name" id="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $catalog->name ?? '') }}" maxlength="100" required>
				@error('name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
			</div>
			<div class="mb-3">
				<label for="description" class="form-label">Mô tả <span class="text-muted small">(tuỳ chọn)</span></label>
				<textarea name="description" id="description" class="form-control @error('description') is-invalid @enderror" rows="3" maxlength="255">{{ old('description', $catalog->description ?? '') }}</textarea>
				@error('description')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
			</div>
			<div class="mb-3">
				<label for="parent_id" class="form-label">Danh mục cha</label>
				@if ($isFashionRoot)
					<input type="hidden" name="parent_id" value="0">
					<p class="form-control-plaintext mb-0 text-muted">Thời trang là danh mục gốc sản phẩm (không đổi cha).</p>
				@else
					<select name="parent_id" id="parent_id" class="form-select qd-cat-parent-select" required>
						@foreach ($parentOptions as $opt)
							<option value="{{ $opt['value'] }}" @selected($selectedParent === (int) $opt['value']) data-depth="{{ $opt['depth'] }}">
								{{ $opt['label'] }}
							</option>
						@endforeach
					</select>
				@endif
			</div>
			<div class="mb-0">
				<label for="sort_order" class="form-label">Thứ tự hiển thị</label>
				<select name="sort_order" id="sort_order" class="form-select">
					@foreach ($sortOptions as $order)
						<option value="{{ $order }}" @selected($currentSort === (int) $order)>{{ $order }}</option>
					@endforeach
				</select>
			</div>
		</div>
	</div>
	<div class="d-flex flex-wrap gap-2 mb-4">
		<button class="btn btn-primary" type="submit">{{ $isEdit ? 'Lưu' : 'Thêm mới' }}</button>
		<a class="btn btn-outline-secondary" href="{{ url('admin/catalog') }}">Hủy bỏ</a>
	</div>
</form>
@endsection