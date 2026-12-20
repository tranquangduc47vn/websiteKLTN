<!DOCTYPE html>
<html lang="vi">
<head>
	<meta charset="utf-8">
	<meta http-equiv="Cache-Control" content="no-store, no-cache, must-revalidate">
	<meta http-equiv="Pragma" content="no-cache">
	<meta http-equiv="Expires" content="0">
	@include('layouts.admin.partials.bfcache-guard')
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>{{ ($admin_header_title ?? 'Webshop Admin') }}</title>
	<link href="{{ url('assets/admin/css/bootstrap5.min.css') }}" rel="stylesheet">
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
	<link href="{{ url('assets/admin/css/admin-theme.css') }}?v=13" rel="stylesheet">
	<link href="{{ url('assets/admin/css/admin-manage.css') }}?v=4" rel="stylesheet">
	<link href="{{ url('assets/admin/css/admin-dark-mode.css') }}?v=1" rel="stylesheet">
	{!! \App\Support\Storefront\Csrf::bootstrapScript() !!}
	@stack('head')
</head>
<body class="admin-embed-body bg-body" data-bs-theme="light">
<script>
(function () {
	try {
		if (localStorage.getItem('webshop-admin-theme') === 'dark') {
			document.body.classList.add('admin-dark');
			document.body.setAttribute('data-bs-theme', 'dark');
		}
	} catch (e) {}
})();
</script>
	<div class="admin-embed-inner container-fluid py-2 px-2 px-sm-3">
		@include('layouts.admin.message')
		@yield('content')
	</div>
	@include('admin.partials.confirm-modal')
	<script src="{{ url('assets/admin/js/bootstrap5.bundle.min.js') }}"></script>
	<script src="{{ url('assets/admin/js/admin-manage.js') }}?v=5"></script>
	@stack('scripts')
</body>
</html>