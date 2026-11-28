@php
	$variantCollection = $variants instanceof \Illuminate\Support\Collection ? $variants : collect($variants ?? []);
	$fmt = fn ($n) => number_format((float) $n, 0, ',', '.') . ' ₫';
@endphp
<div class="admin-card mb-3">
	<div class="admin-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
		<span>Giá vốn từ đề xuất</span>
		<span class="badge bg-light text-muted border fw-normal">Chỉ xem — không sửa tại đây</span>
	</div>
	<div class="admin-card-body">
		@if ($variantCollection->isNotEmpty())
			<div class="table-responsive">
				<table class="table table-sm admin-table mb-0">
					<thead>
						<tr>
							<th>SKU</th>
							<th>Màu</th>
							<th>Size</th>
							<th class="text-end">Giá vốn</th>
						</tr>
					</thead>
					<tbody>
						@foreach ($variantCollection as $v)
							@php $cost = (float) $v->cost_price; @endphp
							<tr>
								<td><code>{{ $v->sku }}</code></td>
								<td>{{ $v->color_name ?: '—' }}</td>
								<td>{{ $v->size_name ?: '—' }}</td>
								<td class="text-end text-nowrap">{{ $cost > 0 ? $fmt($cost) : '—' }}</td>
							</tr>
						@endforeach
					</tbody>
				</table>
			</div>
		@else
			<p class="text-muted small mb-0">Chưa có biến thể hoặc chưa nhập giá vốn.</p>
		@endif
	</div>
</div>