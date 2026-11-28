<ul class="list-group list-group-flush small mb-0">
	@forelse ($history as $h)
		<li class="list-group-item">
			<div class="fw-semibold">{{ \App\Models\ProductSubmissionHistory::eventLabel((string) $h->event_type) }}</div>
			@if ($h->status_from || $h->status_to)
				<div class="text-muted">
					@if ($h->status_from)
						{{ \App\Support\Catalog\ProductSubmissionStatus::label((string) $h->status_from) }}
					@else
						—
					@endif
					→
					@if ($h->status_to)
						{{ \App\Support\Catalog\ProductSubmissionStatus::label((string) $h->status_to) }}
					@else
						—
					@endif
				</div>
			@endif
			<div class="text-muted">
				{{ $h->admin?->name ?? 'Hệ thống' }}
				@if ($h->displayCreatedAt())
					· {{ $h->displayCreatedAt() }}
				@endif
			</div>
			@php $historyNote = $h->displayNote(); @endphp
			@if ($historyNote)
				<div class="mt-1 @if((string)$h->event_type === \App\Models\ProductSubmissionHistory::EVENT_REJECTED) text-danger @endif">
					@if ((string) $h->event_type === \App\Models\ProductSubmissionHistory::EVENT_REJECTED)
						Lý do: {{ $historyNote }}
					@else
						{{ $historyNote }}
					@endif
				</div>
			@endif
		</li>
	@empty
		<li class="list-group-item text-muted">Chưa có lịch sử.</li>
	@endforelse
</ul>