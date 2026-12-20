<!DOCTYPE html>
<html lang="vi">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title>{{ $definition['title'] }} · Xem trước khi in</title>
	<link rel="stylesheet" href="{{ url('assets/admin/css/admin-report-print.css') }}?v=1">
	<style>
		@page { size: A4 {{ $definition['orientation'] }}; margin: 14mm 12mm 16mm; }
	</style>
</head>
<body class="report-print {{ $definition['orientation'] === 'landscape' ? 'is-landscape' : 'is-portrait' }}">
	<div class="print-toolbar no-print">
		<a href="{{ url('admin/reports/' . $definition['slug'] . '?' . http_build_query(request()->except(['orientation', 'print']))) }}">Quay lại báo cáo</a>
		<a href="{{ url('admin/reports/' . $definition['slug'] . '/preview?' . http_build_query(array_merge(request()->except('print'), ['orientation' => 'portrait']))) }}">Portrait</a>
		<a href="{{ url('admin/reports/' . $definition['slug'] . '/preview?' . http_build_query(array_merge(request()->except('print'), ['orientation' => 'landscape']))) }}">Landscape</a>
		<button type="button" onclick="window.print()">Print</button>
		<a href="{{ url('admin/reports/' . $definition['slug'] . '/pdf?' . http_build_query(request()->except('print'))) }}">Download PDF</a>
	</div>
	{!! $html !!}
	@if (! empty($autoPrint))
		<script>window.addEventListener('load', function () { window.print(); });</script>
	@endif
</body>
</html>
