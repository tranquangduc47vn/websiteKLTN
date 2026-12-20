@php
	$current = request()->segment(2) ?: 'home';
	$segment3 = request()->segment(3);
	$allowed = fn ($slug) => \App\Support\Admin\AdminPermission::sidebarAllowed($slug, $login ?? null);
	$can = fn (string $permission) => \App\Support\Admin\AdminPermission::can($login ?? null, $permission);
	$active = function ($slug) use ($current, $segment3) {
		$items = (array) $slug;
		if (! in_array($current, $items, true)) {
			return '';
		}
		if ($current === 'orders' && $segment3 === 'chat') {
			return '';
		}
		return 'active';
	};
	$link = function (array $item, bool $sub = false) use ($allowed, $active, $admin_pending_orders, $can) {
		if (isset($item['nav_can']) && is_callable($item['nav_can'])) {
			if (! $item['nav_can']()) {
				return '';
			}
		} else {
			$navPerm = $item['permission'] ?? null;
			if ($navPerm !== null) {
				if (! $can($navPerm)) {
					return '';
				}
			} elseif (! $allowed($item['slug'])) {
				return '';
			}
		}
		$isActive = $item['is_active'] ?? null;
		if (is_callable($isActive)) {
			$class = $isActive() ? 'active' : '';
		} else {
			$class = $active($item['slug']);
		}
		$badge = '';
		if (($item['badge'] ?? '') === 'orders' && ($admin_pending_orders ?? 0) > 0) {
			$n = $admin_pending_orders > 99 ? '99+' : (int) $admin_pending_orders;
			$badge = '<span class="admin-nav-badge admin-nav-badge--urgent">' . $n . '</span>';
		}
		$linkClass = 'nav-link ' . $class . ($sub ? ' admin-nav-sub-link' : '');

		return '<a class="' . $linkClass . '" href="' . e($item['url']) . '">'
			. '<i class="' . e($item['icon']) . ' admin-nav-icon"></i>'
			. '<span>' . e($item['label']) . '</span>'
			. $badge
			. '</a>';
	};
	$overview = [
		['slug' => 'home', 'url' => url('admin'), 'icon' => 'fa-solid fa-gauge-high', 'label' => 'Dashboard'],
	];
	$operations = [
		['slug' => 'orders', 'url' => url('admin/orders'), 'icon' => 'fa-solid fa-receipt', 'label' => 'Đơn đặt hàng', 'badge' => 'orders'],
		['slug' => 'returns', 'url' => url('admin/returns'), 'icon' => 'fa-solid fa-rotate-left', 'label' => 'Yêu cầu trả hàng'],
		['slug' => 'refunds', 'url' => url('admin/refunds'), 'icon' => 'fa-solid fa-money-bill-transfer', 'label' => 'Hoàn tiền COD'],
		['slug' => 'reports', 'url' => url('admin/reports'), 'icon' => 'fa-solid fa-chart-column', 'label' => 'Report Center'],
		['slug' => 'report', 'url' => url('admin/report'), 'icon' => 'fa-solid fa-chart-line', 'label' => 'Thống kê'],
		['slug' => 'users', 'url' => url('admin/users'), 'icon' => 'fa-solid fa-users', 'label' => 'Khách hàng'],
		['slug' => 'voucher', 'url' => url('admin/voucher'), 'icon' => 'fa-solid fa-ticket', 'label' => 'Voucher'],
	];
	$catalog = [
		[
			'slug' => 'product-submissions',
			'url' => url('admin/product-submissions'),
			'icon' => 'fa-solid fa-file-circle-plus',
			'label' => 'Đề xuất sản phẩm',
			'nav_can' => fn () => $can('product.submit') || $can('product.review'),
			'is_active' => fn () => $current === 'product-submissions' && ! in_array($segment3, ['pricing', 'expand'], true),
		],
		[
			'permission' => 'product.submit',
			'slug' => 'product-submissions',
			'url' => url('admin/product-submissions/expand'),
			'icon' => 'fa-solid fa-layer-group',
			'label' => 'Bổ sung biến thể',
			'is_active' => fn () => $current === 'product-submissions' && $segment3 === 'expand',
		],
		[
			'permission' => 'product.price',
			'slug' => 'product-submissions',
			'url' => url('admin/product-submissions/pricing'),
			'icon' => 'fa-solid fa-tags',
			'label' => 'Định giá & công khai',
			'is_active' => fn () => $current === 'product-submissions' && $segment3 === 'pricing',
		],
		['slug' => 'products', 'url' => url('admin/products'), 'icon' => 'fa-solid fa-shirt', 'label' => 'Sản phẩm'],
		['slug' => 'product-reviews', 'url' => url('admin/product-reviews'), 'icon' => 'fa-solid fa-star', 'label' => 'Đánh giá sản phẩm'],
		['slug' => 'catalog', 'url' => url('admin/catalog'), 'icon' => 'fa-solid fa-folder-tree', 'label' => 'Danh mục'],
	];
	$warehouse = [
		['slug' => 'inventory', 'url' => url('admin/inventory'), 'icon' => 'fa-solid fa-boxes-stacked', 'label' => 'Tồn kho'],
		['slug' => 'receipts', 'url' => url('admin/receipts'), 'icon' => 'fa-solid fa-dolly', 'label' => 'Nhập Kho'],
		['slug' => 'inventory-adjust', 'url' => url('admin/inventory/low-stock'), 'icon' => 'fa-solid fa-clipboard-check', 'label' => 'Cảnh báo tồn'],
		['slug' => 'inventory-adjust', 'url' => url('admin/inventory/reconciliation'), 'icon' => 'fa-solid fa-scale-balanced', 'label' => 'Đối soát kho'],
		['slug' => 'stock-movements', 'url' => url('admin/stock-movements'), 'icon' => 'fa-solid fa-clock-rotate-left', 'label' => 'Lịch sử biến động'],
		['slug' => 'suppliers', 'url' => url('admin/suppliers'), 'icon' => 'fa-solid fa-truck-field', 'label' => 'Nhà cung cấp'],
	];
	$content = [
		['slug' => 'slider', 'url' => url('admin/slider'), 'icon' => 'fa-solid fa-images', 'label' => 'Slider'],
		['slug' => 'posts', 'url' => url('admin/posts'), 'icon' => 'fa-solid fa-newspaper', 'label' => 'Tin tức'],
		['slug' => 'page', 'url' => url('admin/page'), 'icon' => 'fa-solid fa-file-lines', 'label' => 'Trang nội dung'],
		['slug' => 'banner', 'url' => url('admin/banner'), 'icon' => 'fa-solid fa-panorama', 'label' => 'Banner'],
		['slug' => 'branding', 'url' => url('admin/branding'), 'icon' => 'fa-solid fa-image', 'label' => 'Logo website'],
		['slug' => 'store', 'url' => url('admin/store'), 'icon' => 'fa-solid fa-map-location-dot', 'label' => 'Hệ thống cửa hàng'],
		['slug' => 'tuyendung', 'url' => url('admin/tuyendung'), 'icon' => 'fa-solid fa-briefcase', 'label' => 'Tuyển dụng'],
		['slug' => 'hoptac', 'url' => url('admin/hoptac'), 'icon' => 'fa-solid fa-handshake', 'label' => 'Hợp tác'],
		['slug' => 'vanchuyen', 'url' => url('admin/vanchuyen'), 'icon' => 'fa-solid fa-truck', 'label' => 'Vận chuyển'],
	];
	$system = [
		['slug' => 'admin', 'url' => url('admin/admin'), 'icon' => 'fa-solid fa-user-shield', 'label' => 'Nhân viên'],
		['permission' => 'audit.view', 'slug' => 'audit-logs', 'url' => url('admin/audit-logs'), 'icon' => 'fa-solid fa-clipboard-list', 'label' => 'Nhật ký thao tác'],
	];
	$aiNav = [
		['permission' => 'ai.manage', 'slug' => 'ai-usage', 'url' => url('admin/ai-usage'), 'icon' => 'fa-solid fa-chart-line', 'label' => 'Thống kê sử dụng'],
		['permission' => 'ai.manage', 'slug' => 'ai-models', 'url' => url('admin/ai-models'), 'icon' => 'fa-solid fa-robot', 'label' => 'Quản lý model'],
		[
			'permission' => 'ai.manage',
			'slug' => 'ai-assistant',
			'url' => url('admin/ai-assistant/settings'),
			'icon' => 'fa-solid fa-sliders',
			'label' => 'Cấu hình chatbot',
			'is_active' => fn () => $current === 'ai-assistant' && ($segment3 === null || $segment3 === 'settings'),
		],
		[
			'permission' => 'ai.manage',
			'slug' => 'ai-assistant',
			'url' => url('admin/ai-assistant/faq'),
			'icon' => 'fa-solid fa-circle-question',
			'label' => 'FAQ chatbot',
			'is_active' => fn () => $current === 'ai-assistant' && $segment3 === 'faq',
		],
	];
	$catalogSlugs = ['products', 'product-submissions', 'product-reviews', 'catalog'];
	$whSlugs = ['inventory', 'receipts', 'inventory-adjust', 'stock-movements', 'suppliers', 'stock-receipts', 'stock-inventory'];
	$contentSlugs = ['slider', 'posts', 'page', 'banner', 'branding', 'store', 'tuyendung', 'hoptac', 'vanchuyen'];
	$aiSlugs = ['ai-usage', 'ai-models', 'ai-assistant'];
	$operationsVisible = array_values(array_filter($operations, fn ($item) => $allowed($item['slug'])));
	$catalogVisible = array_values(array_filter($catalog, fn ($item) => $allowed($item['slug'])));
	$warehouseVisible = array_values(array_filter($warehouse, fn ($item) => $allowed($item['slug'])));
	$contentVisible = array_values(array_filter($content, fn ($item) => $allowed($item['slug'])));
	$systemVisible = array_values(array_filter($system, fn ($item) => $allowed($item['slug'])));
	$aiVisible = $aiNav;
	$showSupport = $can('order.chat');
@endphp
<div class="offcanvas offcanvas-start offcanvas-lg admin-sidebar" tabindex="-1" id="adminSidebar" aria-label="Menu quản trị">
	<div class="offcanvas-body p-0 d-flex flex-column">
		<div class="admin-sidebar-brand">
			<span class="admin-brand-mark" aria-hidden="true">W</span>
			<div class="admin-sidebar-brand-title">Webshop<small>Quản trị bán hàng</small></div>
		</div>
		<nav class="admin-nav nav flex-column flex-grow-1" aria-label="Admin navigation">
			<div class="admin-nav-section">Tổng quan</div>
			@foreach ($overview as $item)
				{!! $link($item) !!}
			@endforeach

			@if ($operationsVisible !== [])
				<div class="admin-nav-section">Vận hành</div>
				@foreach ($operationsVisible as $item)
					{!! $link($item) !!}
				@endforeach
			@endif

			@if ($catalogVisible !== [])
				@php $catalogOpen = in_array($current, $catalogSlugs, true); @endphp
				<div class="admin-nav-group {{ $catalogOpen ? 'is-open' : '' }}">
					<button type="button" class="nav-link admin-nav-group-toggle w-100 border-0 bg-transparent text-start" data-bs-toggle="collapse" data-bs-target="#adminNavCatalog" aria-expanded="{{ $catalogOpen ? 'true' : 'false' }}">
						<i class="fa-solid fa-tags admin-nav-icon"></i>
						<span class="flex-grow-1">Sản phẩm &amp; danh mục</span>
						<i class="fa-solid fa-chevron-down admin-nav-group-chevron"></i>
					</button>
					<div class="collapse {{ $catalogOpen ? 'show' : '' }}" id="adminNavCatalog">
						<div class="admin-nav-sub">
							@foreach ($catalogVisible as $item)
								{!! $link($item, true) !!}
							@endforeach
						</div>
					</div>
				</div>
			@endif

			@if ($warehouseVisible !== [])
				@php $whOpen = in_array($current, $whSlugs, true); @endphp
				<div class="admin-nav-group {{ $whOpen ? 'is-open' : '' }}">
					<button type="button" class="nav-link admin-nav-group-toggle w-100 border-0 bg-transparent text-start" data-bs-toggle="collapse" data-bs-target="#adminNavWarehouse" aria-expanded="{{ $whOpen ? 'true' : 'false' }}">
						<i class="fa-solid fa-warehouse admin-nav-icon"></i>
						<span class="flex-grow-1">Kho &amp; nhập hàng</span>
						<i class="fa-solid fa-chevron-down admin-nav-group-chevron"></i>
					</button>
					<div class="collapse {{ $whOpen ? 'show' : '' }}" id="adminNavWarehouse">
						<div class="admin-nav-sub">
							@foreach ($warehouseVisible as $item)
								{!! $link($item, true) !!}
							@endforeach
						</div>
					</div>
				</div>
			@endif

			@if ($contentVisible !== [])
				@php $contentOpen = in_array($current, $contentSlugs, true); @endphp
				<div class="admin-nav-section">Website</div>
				<div class="admin-nav-group {{ $contentOpen ? 'is-open' : '' }}">
					<button type="button" class="nav-link admin-nav-group-toggle w-100 border-0 bg-transparent text-start" data-bs-toggle="collapse" data-bs-target="#adminNavContent" aria-expanded="{{ $contentOpen ? 'true' : 'false' }}">
						<i class="fa-solid fa-layer-group admin-nav-icon"></i>
						<span class="flex-grow-1">Nội dung &amp; trang</span>
						<i class="fa-solid fa-chevron-down admin-nav-group-chevron"></i>
					</button>
					<div class="collapse {{ $contentOpen ? 'show' : '' }}" id="adminNavContent">
						<div class="admin-nav-sub">
							@foreach ($contentVisible as $item)
								{!! $link($item, true) !!}
							@endforeach
						</div>
					</div>
				</div>
			@endif

			@if ($showSupport || $aiVisible !== [])
				<div class="admin-nav-section">Hỗ trợ &amp; AI</div>
			@endif
			@if ($showSupport)
				<a class="nav-link {{ $current === 'support-chat' ? 'active' : '' }}" href="{{ url('admin/support-chat') }}">
					<i class="fa-solid fa-headset admin-nav-icon"></i>
					<span>Chat hỗ trợ khách</span>
					@if (($admin_support_waiting ?? 0) > 0)
						<span class="admin-nav-badge admin-nav-badge--urgent">{{ (int) $admin_support_waiting }}</span>
					@endif
				</a>
			@endif
			@if ($can('ai.manage') && $aiVisible !== [])
				@php $aiOpen = in_array($current, $aiSlugs, true); @endphp
				<div class="admin-nav-group {{ $aiOpen ? 'is-open' : '' }}">
					<button type="button" class="nav-link admin-nav-group-toggle w-100 border-0 bg-transparent text-start" data-bs-toggle="collapse" data-bs-target="#adminNavAi" aria-expanded="{{ $aiOpen ? 'true' : 'false' }}">
						<i class="fa-solid fa-wand-magic-sparkles admin-nav-icon"></i>
						<span class="flex-grow-1">Trí tuệ nhân tạo</span>
						<i class="fa-solid fa-chevron-down admin-nav-group-chevron"></i>
					</button>
					<div class="collapse {{ $aiOpen ? 'show' : '' }}" id="adminNavAi">
						<div class="admin-nav-sub">
							@foreach ($aiVisible as $item)
								{!! $link($item, true) !!}
							@endforeach
						</div>
					</div>
				</div>
			@endif

			@if ($systemVisible !== [])
				<div class="admin-nav-section">Hệ thống</div>
				@foreach ($systemVisible as $item)
					{!! $link($item) !!}
				@endforeach
			@endif
		</nav>
		<form method="post" action="{{ route('admin.logout') }}" class="admin-sidebar-logout">
			@csrf
			<button type="submit" class="nav-link w-100 border-0 bg-transparent text-start">
				<i class="fa-solid fa-right-from-bracket admin-nav-icon"></i>
				<span>Đăng xuất</span>
			</button>
		</form>
	</div>
</div>