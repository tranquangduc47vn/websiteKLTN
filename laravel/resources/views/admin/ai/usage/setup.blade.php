@extends('layouts.admin.app')

@section('content')
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin') }}">Trang chủ</a></li>
		<li class="breadcrumb-item active">AI Usage</li>
	</ol>
</nav>
<div class="admin-page-header">
	<h1 class="admin-page-title">AI Usage Dashboard</h1>
</div>
<div class="alert alert-warning">{{ $message }}</div>
<p class="text-muted small mb-0">Migration: <code>database/migrations/2026_11_28_120000_create_ai_usage_logs_table.php</code></p>
@endsection