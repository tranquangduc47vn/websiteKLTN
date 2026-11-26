@php
	use App\Support\Admin\SupportChatPresenter;
	$sender = SupportChatPresenter::normalizeMessageSender($message->sender ?? '');
	$meta = json_decode((string) ($message->meta ?? ''), true);
	$meta = is_array($meta) ? $meta : [];
	$products = isset($meta['products']) && is_array($meta['products']) ? $meta['products'] : [];
	$actions = isset($meta['actions']) && is_array($meta['actions']) ? $meta['actions'] : [];
	$displayName = SupportChatPresenter::messageSenderDisplayName(
		$sender,
		$meta,
		$customerName,
		$conversationStaffName
	);
	$initials = SupportChatPresenter::initials($displayName);
	$createdAt = $message->created_at;
	$timeLabel = $createdAt ? $createdAt->timezone(config('app.timezone'))->format('H:i d/m/Y') : '';
	$content = trim((string) $message->content);
@endphp
@if ($sender === 'system')
	<div class="qd-sc-msg qd-sc-msg--system" data-msg-id="{{ (int) $message->id }}">
		<div class="qd-sc-msg__system">{!! $content !== '' ? nl2br(e($content)) : '—' !!}</div>
	</div>
@else
	<div class="qd-sc-msg qd-sc-msg--{{ $sender }}" data-msg-id="{{ (int) $message->id }}">
		<div class="qd-sc-msg__inner">
			@if ($sender === 'customer')
				<div class="qd-sc-msg__avatar qd-sc-msg__avatar--customer" aria-hidden="true">{{ $initials }}</div>
			@endif
			<div class="qd-sc-msg__stack">
				<div class="qd-sc-msg__head">
					<span class="qd-sc-msg__name">{{ $displayName }}</span>
					@if ($sender === 'ai')
						<span class="qd-sc-msg__ai-tag">Trợ lý AI</span>
					@endif
					@if ($timeLabel !== '')
						<time class="qd-sc-msg__time" datetime="{{ $createdAt?->toIso8601String() }}">{{ $timeLabel }}</time>
					@endif
				</div>
				@if ($content !== '')
					<div class="qd-sc-msg__bubble">{!! nl2br(e($content)) !!}</div>
				@endif
				@if ($products !== [])
					@include('admin.support.partials.product-cards', ['products' => $products])
				@endif
				@if ($actions !== [])
					@include('admin.support.partials.message-actions', ['actions' => $actions])
				@endif
			</div>
			@if ($sender === 'staff' || $sender === 'ai')
				<div class="qd-sc-msg__avatar qd-sc-msg__avatar--{{ $sender }}" aria-hidden="true">{{ $initials }}</div>
			@endif
		</div>
	</div>
@endif