@php
	use App\Support\Admin\CatalogTreePresenter;
	$fashionRootId = CatalogTreePresenter::FASHION_ROOT_ID;
	$cat = $node['catalog'];
	$id = (int) $cat->id;
	$name = (string) $cat->name;
	$sort = (int) ($cat->sort_order ?? 0);
	$children = $node['children'] ?? [];
	$hasChildren = count($children) > 0;
	$productCount = (int) ($productCounts[$id] ?? 0);
	$childCount = (int) ($childCounts[$id] ?? 0);
	$isParentLevel = $hasChildren || $childCount > 0;
	$pathLabel = ($search ?? '') !== '' ? CatalogTreePresenter::breadcrumbPath($id, $allCatalogs) : '';
	$mayDelete = $canDelete && $productCount === 0 && $id !== $fashionRootId;
	$deleteWarn = 'Bạn chắc chắn muốn xóa danh mục «' . $name . '»?';
	if ($childCount > 0) {
		$deleteWarn .= ' Danh mục có ' . $childCount . ' danh mục con — các con sẽ được chuyển lên danh mục cha khi xóa (không xóa sản phẩm).';
	}
@endphp
<li class="qd-cat-tree__item" data-cat-id="{{ $id }}" data-cat-name="{{ $name }}" data-depth="{{ $depth }}">
	<div class="qd-cat-tree__row @if ($isParentLevel) qd-cat-tree__row--parent @endif" style="--qd-cat-depth: {{ $depth }}">
		<div class="qd-cat-tree__indent" aria-hidden="true">
			@if ($depth > 0)
				<span class="qd-cat-tree__connector"></span>
			@endif
		</div>
		@if ($hasChildren)
			<button type="button" class="qd-cat-tree__toggle" aria-expanded="true" aria-label="Thu gọn nhánh {{ $name }}">
				<i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
			</button>
		@else
			<span class="qd-cat-tree__toggle qd-cat-tree__toggle--spacer" aria-hidden="true"></span>
		@endif
		<span class="qd-cat-tree__folder" aria-hidden="true"><i class="fa-solid fa-folder{{ $hasChildren ? '-open' : '' }}"></i></span>
		<div class="qd-cat-tree__main">
			<div class="qd-cat-tree__title-wrap">
				<span class="qd-cat-tree__name">{{ $name }}</span>
				@if ($isParentLevel)
					<span class="qd-cat-tree__badge">Danh mục cha</span>
				@endif
				@if ($productCount > 0)
					<span class="qd-cat-tree__badge qd-cat-tree__badge--products" title="Không thể xóa khi còn sản phẩm">Có {{ $productCount }} sản phẩm</span>
				@endif
				<span class="qd-cat-tree__meta text-muted small">Thứ tự {{ $sort }}</span>
			</div>
			@if ($pathLabel !== '' && $depth > 0)
				<div class="qd-cat-tree__path small text-muted">{{ $pathLabel }}</div>
			@endif
		</div>
		<div class="qd-cat-tree__actions dropdown">
			<button type="button" class="btn btn-sm btn-light qd-cat-tree__actions-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Thao tác {{ $name }}">
				<i class="fa-solid fa-ellipsis-vertical" aria-hidden="true"></i>
			</button>
			<ul class="dropdown-menu dropdown-menu-end">
				<li>
					<a class="dropdown-item" href="{{ url('admin/catalog/add?parent_id=' . $id) }}">
						<i class="fa-solid fa-plus text-success" aria-hidden="true"></i> Thêm danh mục con
					</a>
				</li>
				<li>
					<a class="dropdown-item" href="{{ url('admin/catalog/edit/' . $id) }}">
						<i class="fa-solid fa-pen text-primary" aria-hidden="true"></i> Chỉnh sửa
					</a>
				</li>
				@if ($mayDelete)
					<li><hr class="dropdown-divider"></li>
					<li>
						<form method="post" action="{{ url('admin/catalog/del/' . $id) }}" data-adm-confirm="{{ $deleteWarn }}">
							@csrf
							<button type="submit" class="dropdown-item text-danger">
								<i class="fa-solid fa-trash" aria-hidden="true"></i> Xóa
							</button>
						</form>
					</li>
				@elseif ($canDelete && $productCount > 0)
					<li><hr class="dropdown-divider"></li>
					<li><span class="dropdown-item-text small text-danger">Không xóa được — còn {{ $productCount }} sản phẩm.</span></li>
				@endif
			</ul>
			<div class="qd-cat-tree__actions-inline d-none d-md-inline-flex">
				<a class="btn btn-sm btn-light" href="{{ url('admin/catalog/add?parent_id=' . $id) }}" title="Thêm danh mục con">
					<i class="fa-solid fa-plus text-success" aria-hidden="true"></i>
				</a>
				<a class="btn btn-sm btn-light" href="{{ url('admin/catalog/edit/' . $id) }}" title="Chỉnh sửa">
					<i class="fa-solid fa-pen text-primary" aria-hidden="true"></i>
				</a>
				@if ($mayDelete)
					<form method="post" action="{{ url('admin/catalog/del/' . $id) }}" data-adm-confirm="{{ $deleteWarn }}" class="d-inline">
						@csrf
						<button type="submit" class="btn btn-sm btn-light" title="Xóa">
							<i class="fa-solid fa-trash text-danger" aria-hidden="true"></i>
						</button>
					</form>
				@elseif ($canDelete && $productCount > 0)
					<span class="btn btn-sm btn-light disabled" title="Không xóa được — còn {{ $productCount }} sản phẩm">
						<i class="fa-solid fa-ban text-danger" aria-hidden="true"></i>
					</span>
				@endif
			</div>
		</div>
	</div>
	@if ($hasChildren)
		<ul class="qd-cat-tree__children">
			@foreach ($children as $child)
				@include('admin.catalog.partials.tree-node', [
					'node' => $child,
					'depth' => $depth + 1,
					'productCounts' => $productCounts,
					'childCounts' => $childCounts,
					'canDelete' => $canDelete,
					'allCatalogs' => $allCatalogs,
					'search' => $search,
				])
			@endforeach
		</ul>
	@endif
</li>