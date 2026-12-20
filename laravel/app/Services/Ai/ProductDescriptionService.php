<?php

namespace App\Services\Ai;

use App\Models\Catalog;
use App\Models\Product;
use App\Support\Ai\ProductDescriptionImageCollector;
use App\Support\Ai\ProductDescriptionOutput;
use App\Support\Ai\ProductDescriptionPrompt;
use App\Support\Ai\AiFeature;
use App\Support\HtmlSanitizer;
use Illuminate\Support\Facades\Auth;

/**
 * Gợi ý mô tả sản phẩm cho admin — model/provider qua AIModelManager.
 */
class ProductDescriptionService
{
    public function __construct(
        private readonly AiCompletionService $ai,
        private readonly ProductDescriptionImageCollector $imageCollector,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{ok: bool, html: string, message: string, error: string}
     */
    public function generate(array $input, ?Product $product = null): array
    {
        if (! $this->allowRate()) {
            return [
                'ok' => false,
                'html' => '',
                'message' => 'Bạn thao tác quá nhanh. Vui lòng đợi vài giây rồi thử lại.',
                'error' => 'rate_limited',
            ];
        }

        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '' && $product) {
            $name = trim((string) $product->name);
        }
        if ($name === '') {
            return [
                'ok' => false,
                'html' => '',
                'message' => 'Vui lòng nhập tên sản phẩm trước khi tạo mô tả.',
                'error' => 'missing_name',
            ];
        }

        $catalogName = $this->catalogName($input, $product);
        $colors = $this->stringList($input['color'] ?? $input['colors'] ?? [], $product?->colorList() ?? []);
        $sizes = $this->stringList($input['size'] ?? $input['sizes'] ?? [], $product?->sizeList() ?? []);
        $priceLine = $this->priceLine($input, $product);
        $code = trim((string) ($input['code'] ?? $input['product_code'] ?? ''));
        if ($code === '' && $product) {
            $code = trim((string) $product->code);
        }

        $imageParts = $this->imageCollector->collect($input, $product);
        $hasImages = $imageParts !== [];

        $facts = [
            'name' => $name,
            'catalog' => $catalogName,
            'code' => $code,
            'colors' => $colors,
            'sizes' => $sizes,
            'price' => $priceLine,
            'image_count' => count($imageParts),
        ];

        $system = ProductDescriptionPrompt::systemInstruction();
        $userText = ProductDescriptionPrompt::userMessage($facts, $hasImages);

        $parts = [['text' => $userText]];
        foreach ($imageParts as $imagePart) {
            $parts[] = $imagePart;
        }

        $cfg = config('ai.product_description', []);
        $generation = [
            'temperature' => (float) ($cfg['temperature'] ?? 0.45),
            'maxOutputTokens' => (int) ($cfg['max_output_tokens'] ?? 2048),
            'timeout' => max(1, (int) ($cfg['timeout'] ?? 30)),
        ];

        $result = $this->ai->generateFromUserParts(AiFeature::PRODUCT_DESCRIPTION, $parts, $system, $generation);
        if (
            ! $result['ok']
            && $hasImages
            && in_array($result['error'], ['timeout', 'server_error', 'rate_limited'], true)
        ) {
            $fallbackText = $userText . "\n\n(Gọi AI kèm ảnh quá chậm — viết mô tả chỉ từ DỮ LIỆU HỆ THỐNG, bỏ qua phân tích ảnh.)";
            $result = $this->ai->generateFromUserParts(
                AiFeature::PRODUCT_DESCRIPTION,
                [['text' => $fallbackText]],
                $system,
                $generation
            );
        }
        if (! $result['ok']) {
            return [
                'ok' => false,
                'html' => '',
                'message' => $this->humanError($result['error']),
                'error' => $result['error'],
            ];
        }

        $html = ProductDescriptionOutput::normalizeModelHtml($result['content']);
        $html = ProductDescriptionOutput::flattenListsToParagraphs($html);
        $html = HtmlSanitizer::clean($html);
        if (trim(strip_tags($html)) === '') {
            return [
                'ok' => false,
                'html' => '',
                'message' => 'AI không trả về nội dung hợp lệ. Vui lòng thử lại.',
                'error' => 'empty_response',
            ];
        }

        return [
            'ok' => true,
            'html' => $html,
            'message' => 'Đã tạo mô tả. Xem trước, chỉnh sửa nếu cần rồi chèn vào trình soạn thảo.',
            'error' => '',
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function catalogName(array $input, ?Product $product): string
    {
        $id = (int) ($input['catalog_id'] ?? $input['category_id'] ?? 0);
        if ($id <= 0 && $product) {
            $id = (int) $product->category_id;
        }
        if ($id <= 0) {
            return '';
        }

        return (string) (Catalog::query()->whereKey($id)->value('name') ?? '');
    }

    /**
     * @param  mixed  $fromRequest
     * @param  list<string>  $fromProduct
     * @return list<string>
     */
    private function stringList(mixed $fromRequest, array $fromProduct): array
    {
        $items = [];
        if (is_array($fromRequest)) {
            foreach ($fromRequest as $value) {
                $value = trim((string) $value);
                if ($value !== '') {
                    $items[] = $value;
                }
            }
        }
        if ($items === [] && $fromProduct !== []) {
            $items = $fromProduct;
        }

        return array_values(array_unique($items));
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function priceLine(array $input, ?Product $product): string
    {
        $list = $this->parseMoney($input['price'] ?? $input['list_price'] ?? null);
        if ($list <= 0 && $product) {
            $list = (float) $product->list_price;
        }
        $discountPercent = $this->parsePercent($input['discount'] ?? null);
        if ($discountPercent <= 0 && $product && (float) $product->list_price > 0) {
            $discountPercent = (int) round(((float) $product->discount_amount / (float) $product->list_price) * 100);
        }
        if ($list <= 0) {
            return '';
        }
        $final = $list;
        if ($discountPercent > 0) {
            $final = max(0, $list - ($list * $discountPercent / 100));
        }

        return number_format($final, 0, ',', '.') . 'đ';
    }

    private function parseMoney(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }
        $digits = preg_replace('/[^\d]/', '', (string) $value);

        return $digits === '' ? 0.0 : (float) $digits;
    }

    private function parsePercent(mixed $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        return max(0, min(100, (int) preg_replace('/[^\d]/', '', (string) $value)));
    }

    private function humanError(string $code): string
    {
        return match ($code) {
            'missing_api_key' => 'Chưa cấu hình khóa Gemini. Liên hệ quản trị hệ thống.',
            'timeout' => 'AI phản hồi quá lâu (mạng chậm hoặc ảnh lớn). Hệ thống có thể đã thử lại không ảnh — bấm 「Tạo lại」 hoặc chờ vài phút.',
            'server_error' => 'Máy chủ Google AI tạm bận (503). Vui lòng thử lại sau 1–2 phút.',
            'rate_limited' => 'Dịch vụ AI đang bận. Vui lòng đợi và thử lại.',
            'unauthorized' => 'Khóa API AI không hợp lệ.',
            'empty_response' => 'AI không trả về nội dung hợp lệ. Vui lòng thử lại.',
            'bad_response' => 'Model AI không dùng được hoặc phản hồi sai định dạng. Nội dung sản phẩm hiện tại được giữ nguyên.',
            default => 'Không tạo được mô tả. Vui lòng thử lại sau.',
        };
    }

    private function allowRate(): bool
    {
        $cfg = config('ai.product_description', []);
        $window = max(1, (int) ($cfg['rate_limit_window'] ?? 60));
        $max = max(1, (int) ($cfg['rate_limit_max'] ?? 5));
        $adminId = (int) (Auth::guard('admin')->id() ?? 0);
        $key = 'admin_product_ai_rate_' . $adminId;
        $now = time();
        $log = session($key, []);
        $log = array_values(array_filter(is_array($log) ? $log : [], fn ($ts) => ($now - (int) $ts) <= $window));
        if (count($log) >= $max) {
            session([$key => $log]);

            return false;
        }
        $log[] = $now;
        session([$key => $log]);

        return true;
    }
}