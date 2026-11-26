@php
	use App\Support\Ai\AiProviderSetupGuide;
	$guideCards = AiProviderSetupGuide::cards();
	$securityNotice = AiProviderSetupGuide::securityNotice();
@endphp
<div class="offcanvas offcanvas-end adm-ai-guide" tabindex="-1" id="admAiModelSetupGuide" aria-labelledby="admAiModelSetupGuideTitle">
	<div class="offcanvas-header adm-ai-guide__head">
		<div>
			<h2 class="offcanvas-title h5 mb-1" id="admAiModelSetupGuideTitle">Hướng dẫn cấu hình API Key</h2>
			<p class="adm-ai-guide__sub mb-0">Lấy key, nhập Model ID và kiểm tra kết nối theo từng Provider.</p>
		</div>
		<button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Đóng"></button>
	</div>
	<div class="offcanvas-body adm-ai-guide__body">
		<div class="adm-ai-guide__security alert alert-warning border-0" role="alert">
			<div class="d-flex gap-2">
				<span class="adm-ai-guide__security-icon" aria-hidden="true"><i class="fa-solid fa-shield-halved"></i></span>
				<div>
					<strong class="d-block mb-1">Bảo mật</strong>
					<p class="mb-0 small">{{ $securityNotice }}</p>
				</div>
			</div>
		</div>

		<p class="adm-ai-guide__intro small text-muted">
			Sau khi có API Key, vào <a href="{{ url('admin/ai-models/create') }}">Thêm model</a> (hoặc Sửa model), điền <strong>Provider</strong>, <strong>Model ID</strong> và <strong>API Key</strong>, rồi dùng nút <strong>Test</strong> trên danh sách.
		</p>

		<div class="adm-ai-guide__cards">
			@foreach ($guideCards as $card)
				<article class="adm-ai-guide-card adm-ai-guide-card--{{ $card['provider'] }}">
					<header class="adm-ai-guide-card__head">
						<span class="adm-ai-guide-card__icon" aria-hidden="true"><i class="{{ $card['icon'] }}"></i></span>
						<div>
							<h3 class="adm-ai-guide-card__title">{{ $card['label'] }}</h3>
							<p class="adm-ai-guide-card__model small mb-0">Model ID: {{ $card['model_id_hint'] }}</p>
						</div>
					</header>
					<ol class="adm-ai-guide-card__steps">
						@foreach ($card['steps'] as $step)
							<li>{!! $step !!}</li>
						@endforeach
					</ol>
					<ul class="adm-ai-guide-card__notes small text-muted">
						@foreach ($card['notes'] as $note)
							<li>{{ $note }}</li>
						@endforeach
					</ul>
					@if ($card['billing_note'])
						<p class="adm-ai-guide-card__billing small mb-0">
							<i class="fa-solid fa-circle-info text-warning" aria-hidden="true"></i>
							{{ $card['billing_note'] }}
						</p>
					@endif
					<div class="adm-ai-guide-card__actions">
						<a href="{{ $card['api_key_url'] }}" class="btn btn-primary btn-sm" target="_blank" rel="noopener noreferrer">
							<i class="fa-solid fa-key" aria-hidden="true"></i> Mở trang lấy API Key
						</a>
						<a href="{{ $card['docs_url'] }}" class="btn btn-outline-secondary btn-sm" target="_blank" rel="noopener noreferrer">
							<i class="fa-solid fa-book" aria-hidden="true"></i> Xem tài liệu chính thức
						</a>
					</div>
				</article>
			@endforeach
		</div>
	</div>
</div>