@extends('layouts.admin.app')

@php
	use App\Support\Admin\SupportChatPresenter;
	$lastId = $messages->isNotEmpty() ? (int) $messages->last()->id : 0;
	$customerName = $customer ? trim((string) $customer->name) : '';
	if ($customerName === '' && $customer) {
		$customerName = trim((string) $customer->email);
	}
	$customerLabel = SupportChatPresenter::customerLabel($conversation);
	$customerInitials = SupportChatPresenter::initials($customerLabel);
	$conversationStaffName = trim((string) $conversation->staff_name);
	$status = (string) $conversation->status;
	$isClosed = $status === 'closed';
	$statusBadgeClass = SupportChatPresenter::statusBadgeClass($status);
	$lastActivity = SupportChatPresenter::lastActivityAt($conversation);
	$discussedProducts = [];
	foreach ($messages as $msgRow) {
		$m = json_decode((string) ($msgRow->meta ?? ''), true);
		if (! is_array($m) || empty($m['products']) || ! is_array($m['products'])) {
			continue;
		}
		foreach ($m['products'] as $p) {
			$pid = (int) ($p['id'] ?? 0);
			if ($pid > 0 && ! isset($discussedProducts[$pid])) {
				$discussedProducts[$pid] = $p;
			}
		}
	}
	$customerEmail = $customer ? trim((string) $customer->email) : '';
	$customerPhone = '';
	if ($customer) {
		try {
			$customerPhone = trim((string) $customer->phone);
		} catch (\Throwable) {
			$customerPhone = '';
		}
	}
	$closeReasonRaw = $conversation->getAttributes()['close_reason'] ?? null;
	$closeReasonLabel = is_string($closeReasonRaw) && trim($closeReasonRaw) !== ''
		? SupportChatPresenter::closeReasonLabel($closeReasonRaw)
		: '';
	$canTake = ! $isClosed && ! in_array($status, ['staff_joined'], true);
@endphp

@section('content')
<link rel="stylesheet" href="{{ url('assets/admin/css/support-chat.css') }}?v=2">

<nav aria-label="breadcrumb" class="admin-breadcrumb qd-sc-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin') }}">Trang chủ</a></li>
		<li class="breadcrumb-item"><a href="{{ url('admin/support-chat') }}">Hỗ trợ khách hàng</a></li>
		<li class="breadcrumb-item active" aria-current="page">Hội thoại #{{ $conversation->id }}</li>
	</ol>
</nav>

<header class="qd-sc-header">
	<div class="qd-sc-header__main">
		<div class="qd-sc-header__identity">
			<div class="qd-sc-header__avatar" aria-hidden="true">{{ $customerInitials }}</div>
			<div>
				<h1 class="qd-sc-header__title">Hội thoại #{{ $conversation->id }}</h1>
				<p class="qd-sc-header__customer mb-0">{{ $customerLabel }}</p>
			</div>
		</div>
		<div class="qd-sc-header__meta">
			<span class="adm-sc-badge {{ $statusBadgeClass }}" id="support-admin-status-badge">{{ SupportChatPresenter::statusLabel($status) }}</span>
			<span class="qd-sc-header__activity small text-muted" id="support-admin-status" hidden>{{ SupportChatPresenter::statusLabel($status) }}</span>
			@if ($lastActivity)
				<span class="qd-sc-header__activity small text-muted">Hoạt động gần nhất: {{ $lastActivity->timezone(config('app.timezone'))->format('H:i d/m/Y') }}</span>
			@endif
			@if ($closeReasonLabel !== '')
				<span class="qd-sc-header__activity small text-muted">Lý do đóng: {{ $closeReasonLabel }}</span>
			@endif
		</div>
	</div>
	<div class="qd-sc-header__toolbar">
		<button type="button" class="btn btn-light btn-sm qd-sc-sidebar-toggle d-lg-none" id="support-admin-sidebar-open" aria-controls="support-admin-sidebar" aria-expanded="false">
			<i class="fa-regular fa-user" aria-hidden="true"></i> Thông tin khách
		</button>
		<div class="qd-sc-actions-bar" role="group" aria-label="Thao tác hội thoại">
			<button type="button" class="btn btn-primary btn-sm" id="support-admin-take" @if (! $canTake) disabled @endif>
				<i class="fa-solid fa-headset" aria-hidden="true"></i> Nhận chat
			</button>
			<button type="button" class="btn btn-outline-danger btn-sm" id="support-admin-end" @if ($isClosed) disabled @endif>
				<i class="fa-solid fa-circle-stop" aria-hidden="true"></i> Kết thúc
			</button>
			<button type="button" class="btn btn-outline-secondary btn-sm" id="support-admin-return-ai" @if ($isClosed) disabled @endif>
				<i class="fa-solid fa-robot" aria-hidden="true"></i> Trả về AI
			</button>
		</div>
	</div>
</header>

<div class="qd-sc-layout">
	<section class="qd-sc-chat-panel" aria-label="Khung chat">
		<div class="qd-sc-chat-card admin-card">
			<div id="support-admin-messages" class="qd-sc-thread support-admin-chat__messages">
				@foreach ($messages as $message)
					@include('admin.support.partials.message', [
						'message' => $message,
						'customerName' => $customerName !== '' ? $customerName : $customerLabel,
						'conversationStaffName' => $conversationStaffName,
					])
				@endforeach
			</div>
			@if (! $isClosed)
				<div class="qd-sc-composer" id="support-admin-composer">
					<form method="post" action="{{ url('admin/support-chat/send') }}" id="support-admin-form" class="qd-sc-composer__form" autocomplete="off">
						@csrf
						<input type="hidden" name="conversation_id" value="{{ $conversation->id }}">
						<label class="visually-hidden" for="support-admin-input">Tin nhắn nhân viên</label>
						<textarea class="form-control qd-sc-composer__input" name="message" id="support-admin-input" rows="2" maxlength="500" placeholder="Viết tin nhắn cho khách..."></textarea>
						<button class="btn btn-primary qd-sc-composer__send" type="submit">
							<i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
							<span class="d-none d-sm-inline">Gửi</span>
						</button>
					</form>
				</div>
			@else
				<div class="qd-sc-composer qd-sc-composer--closed" id="support-admin-composer">
					<p class="mb-0 small text-muted"><i class="fa-solid fa-lock" aria-hidden="true"></i> Hội thoại đã đóng — không thể gửi tin nhắn mới.</p>
				</div>
			@endif
		</div>
	</section>

	<aside class="qd-sc-sidebar" id="support-admin-sidebar" aria-label="Thông tin khách hàng">
		<div class="qd-sc-sidebar__head">
			<h2 class="qd-sc-sidebar__title">Khách hàng</h2>
			<button type="button" class="btn btn-link btn-sm qd-sc-sidebar-close d-lg-none" id="support-admin-sidebar-close" aria-label="Đóng thông tin khách">
				<i class="fa-solid fa-xmark" aria-hidden="true"></i>
			</button>
			<button type="button" class="btn btn-link btn-sm qd-sc-sidebar-collapse d-none d-lg-inline-flex" id="support-admin-sidebar-collapse" aria-expanded="true" title="Thu gọn sidebar">
				<i class="fa-solid fa-angles-right" aria-hidden="true"></i>
			</button>
		</div>
		<div class="qd-sc-sidebar__body">
			<dl class="qd-sc-facts">
				<div class="qd-sc-facts__row">
					<dt>Tên</dt>
					<dd>{{ $customerLabel }}</dd>
				</div>
				@if ($customer && (int) $customer->id > 0)
					<div class="qd-sc-facts__row">
						<dt>Mã khách</dt>
						<dd>#{{ (int) $customer->id }}</dd>
					</div>
				@endif
				@if ($customerEmail !== '')
					<div class="qd-sc-facts__row">
						<dt>Email</dt>
						<dd><a href="mailto:{{ e($customerEmail) }}">{{ $customerEmail }}</a></dd>
					</div>
				@endif
				@if ($customerPhone !== '')
					<div class="qd-sc-facts__row">
						<dt>Điện thoại</dt>
						<dd><a href="tel:{{ preg_replace('/\s+/', '', $customerPhone) }}">{{ $customerPhone }}</a></dd>
					</div>
				@endif
				@if ($conversationStaffName !== '')
					<div class="qd-sc-facts__row">
						<dt>Nhân viên phụ trách</dt>
						<dd>{{ $conversationStaffName }}</dd>
					</div>
				@endif
			</dl>

			@if ($customer && $customerName !== '')
				<div class="qd-sc-sidebar__section">
					<h3 class="qd-sc-sidebar__subtitle">Lịch sử hội thoại</h3>
					<a class="qd-sc-inbox-link" href="{{ url('admin/support-chat?q=' . urlencode($customerName)) }}">Xem hội thoại của khách trong hộp thư</a>
				</div>
			@endif

			@if ($discussedProducts !== [])
				<div class="qd-sc-sidebar__section">
					<h3 class="qd-sc-sidebar__subtitle">Sản phẩm đã trao đổi</h3>
					<ul class="qd-sc-product-list">
						@foreach ($discussedProducts as $p)
							<li>
								<a href="{{ $p['url'] ?? '#' }}" target="_blank" rel="noopener">{{ $p['name'] ?? ('SP #' . (int) ($p['id'] ?? 0)) }}</a>
							</li>
						@endforeach
					</ul>
				</div>
			@endif
		</div>
	</aside>
	<div class="qd-sc-sidebar-backdrop" id="support-admin-sidebar-backdrop" hidden></div>
</div>

<script>
window.__SUPPORT_ADMIN_CHAT__ = {
	conversationId: {{ (int) $conversation->id }},
	staffId: {{ (int) $staffId }},
	status: @json($status),
	statusLabels: @json(SupportChatPresenter::statusLabels()),
	statusBadgeClasses: {
		ai_active: 'adm-sc-badge--ai',
		waiting_staff: 'adm-sc-badge--waiting',
		staff_joined: 'adm-sc-badge--staff',
		closed: 'adm-sc-badge--closed'
	},
	lastMessageId: {{ $lastId }},
	customerName: @json($customerName !== '' ? $customerName : $customerLabel),
	customerInitials: @json($customerInitials),
	staffDisplayName: @json((string) (auth('admin')->user()->name ?? 'Nhân viên')),
	conversationStaffName: @json($conversationStaffName),
	pollUrl: @json(url('admin/support-chat/poll')),
	sendUrl: @json(url('admin/support-chat/send')),
	takeUrl: @json(url('admin/support-chat/take/' . $conversation->id)),
	endUrl: @json(url('admin/support-chat/end/' . $conversation->id)),
	returnAiUrl: @json(url('admin/support-chat/return_ai/' . $conversation->id)),
	pollIntervalMs: 1500
};
</script>
<script src="{{ url('assets/admin/js/support-chat.js') }}?v=4" defer></script>
@endsection