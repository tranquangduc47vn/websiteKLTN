<?php

namespace App\Support\Ai;

final class AiProviderSetupGuide
{
    /**
     * @return list<array{
     *     provider: string,
     *     label: string,
     *     icon: string,
     *     steps: list<string>,
     *     notes: list<string>,
     *     model_id_hint: string,
     *     api_key_url: string,
     *     docs_url: string,
     *     billing_note: string|null
     * }>
     */
    public static function cards(): array
    {
        $out = [];

        foreach (AiProviderType::allowedForManager() as $provider) {
            $card = self::card($provider);
            if ($card !== null) {
                $out[] = $card;
            }
        }

        return $out;
    }

    /**
     * @return array{
     *     provider: string,
     *     label: string,
     *     icon: string,
     *     steps: list<string>,
     *     notes: list<string>,
     *     model_id_hint: string,
     *     api_key_url: string,
     *     docs_url: string,
     *     billing_note: string|null
     * }|null
     */
    public static function card(string $provider): ?array
    {
        return match ($provider) {
            AiProviderType::GEMINI => [
                'provider' => AiProviderType::GEMINI,
                'label' => AiProviderType::label(AiProviderType::GEMINI),
                'icon' => 'fa-brands fa-google',
                'steps' => [
                    'Mở Google AI Studio.',
                    'Đăng nhập tài khoản Google.',
                    'Tạo API Key mới hoặc chọn key hiện có.',
                    'Sao chép API Key và nhập vào trường API Key khi thêm/sửa model.',
                    'Lưu cấu hình, quay lại danh sách và nhấn <strong>Test</strong> để kiểm tra kết nối.',
                ],
                'notes' => [
                    'Provider: Google Gemini.',
                    'Model ID phải là model được API và tài khoản của bạn hỗ trợ.',
                    'API Key là thông tin bí mật — chỉ nhập trong trang quản trị.',
                ],
                'model_id_hint' => 'Ví dụ: gemini-3.1-flash-lite (thay bằng model bạn được phép dùng).',
                'api_key_url' => 'https://aistudio.google.com/apikey',
                'docs_url' => 'https://ai.google.dev/gemini-api/docs/get-started',
                'billing_note' => 'Một số tài khoản cần bật billing hoặc gói trả phí để dùng model nhất định. Có thể phát sinh chi phí — cần người phụ trách thanh toán hỗ trợ.',
            ],
            AiProviderType::OPENAI => [
                'provider' => AiProviderType::OPENAI,
                'label' => AiProviderType::label(AiProviderType::OPENAI),
                'icon' => 'fa-brands fa-openai',
                'steps' => [
                    'Mở OpenAI Platform.',
                    'Đăng nhập tài khoản.',
                    'Tạo API Key trong project phù hợp.',
                    'Sao chép key và nhập vào trường API Key khi thêm/sửa model.',
                    'Lưu cấu hình, quay lại danh sách và nhấn <strong>Test</strong> để kiểm tra kết nối.',
                ],
                'notes' => [
                    'Provider: OpenAI.',
                    'Model ID: nhập đúng model mà tài khoản và API hỗ trợ (vd. gpt-4o-mini).',
                    'Secret key chỉ hiển thị đầy đủ lúc tạo — lưu lại an toàn trước khi đóng cửa sổ.',
                ],
                'model_id_hint' => 'Ví dụ: gpt-4o-mini (thay bằng model bạn được phép dùng).',
                'api_key_url' => 'https://platform.openai.com/api-keys',
                'docs_url' => 'https://developers.openai.com/api/docs/quickstart',
                'billing_note' => 'OpenAI thường yêu cầu thiết lập thanh toán (billing) trước khi gọi API. Có thể phát sinh chi phí — cần người phụ trách thanh toán hỗ trợ.',
            ],
            default => null,
        };
    }

    public static function securityNotice(): string
    {
        return 'API Key là thông tin bí mật. Không chia sẻ API Key qua tin nhắn, ảnh chụp màn hình hoặc mã nguồn công khai. Chỉ nhập key trong trang quản trị của hệ thống.';
    }
}