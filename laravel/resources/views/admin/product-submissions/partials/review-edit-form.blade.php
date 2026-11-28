<form method="post" action="{{ route('admin.product-submissions.review.update', $product->id) }}" enctype="multipart/form-data" class="admin-card admin-form">
	@csrf
	<div class="admin-card-header">Chỉnh thông tin (trước khi duyệt)</div>
	<div class="admin-card-body">
		<div class="mb-3">
			<label class="form-label">Tên</label>
			<input type="text" name="name" class="form-control" value="{{ old('name', $product->name) }}" required>
		</div>
		<div class="mb-3">
			<label class="form-label">Danh mục</label>
			<select name="catalog_id" class="form-select" required>
				@foreach ($catalog as $group)
					@if (! empty($group->sub))
						@foreach ($group->sub as $child)
							<option value="{{ $child->id }}" @selected((int)$product->category_id === (int)$child->id)>{{ $child->name }}</option>
						@endforeach
					@endif
				@endforeach
			</select>
		</div>
		<textarea name="content" class="form-control mb-3" rows="5">{{ old('content', $product->content) }}</textarea>
		<input type="file" name="image" class="form-control mb-2" accept="image/*">
		<button type="submit" class="btn btn-outline-primary btn-sm">Lưu chỉnh sửa</button>
	</div>
</form>