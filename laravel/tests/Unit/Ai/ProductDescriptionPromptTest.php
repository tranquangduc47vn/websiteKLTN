<?php

namespace Tests\Unit\Ai;

use App\Support\Ai\ProductDescriptionPrompt;
use PHPUnit\Framework\TestCase;

class ProductDescriptionPromptTest extends TestCase
{
    public function test_user_message_lists_only_provided_facts(): void
    {
        $msg = ProductDescriptionPrompt::userMessage([
            'name' => 'Áo sơ mi Oxford',
            'catalog' => 'Áo nam',
            'colors' => ['Trắng', 'Xanh navy'],
            'sizes' => ['M', 'L'],
            'price' => '450.000đ',
            'image_count' => 2,
        ], true);

        $this->assertStringContainsString('Áo sơ mi Oxford', $msg);
        $this->assertStringContainsString('Trắng, Xanh navy', $msg);
        $this->assertStringContainsString('M, L', $msg);
        $this->assertStringContainsString('450.000đ', $msg);
        $this->assertStringContainsString('Có 2 ảnh đính kèm', $msg);
        $this->assertStringContainsString('Thương hiệu: (không có trong hệ thống', $msg);
        $this->assertStringContainsString('Chất liệu: (không có trong hệ thống', $msg);
    }

    public function test_user_message_without_images(): void
    {
        $msg = ProductDescriptionPrompt::userMessage([
            'name' => 'Quần jean slim',
            'image_count' => 0,
        ], false);

        $this->assertStringContainsString('Không có ảnh', $msg);
        $this->assertStringNotContainsString('Có 1 ảnh', $msg);
    }

    public function test_system_instruction_requires_html_structure_and_no_marketing_fillers(): void
    {
        $sys = ProductDescriptionPrompt::systemInstruction();

        $this->assertStringContainsString('chuyên gia sáng tạo nội dung thương mại điện tử', $sys);
        $this->assertStringContainsString('Gợi ý phối đồ', $sys);
        $this->assertStringContainsString('Không Markdown', $sys);
        $this->assertStringContainsString('Không tự tạo chất liệu', $sys);
        $this->assertStringContainsString('cấm <ul>', $sys);
        $this->assertStringContainsString('TUYỆT ĐỐI không có giá bán', $sys);
        $this->assertStringContainsString('<p><strong>Nhãn:</strong>', $sys);
        $this->assertStringNotContainsString('<ul><li>', $sys);
    }

    public function test_user_message_price_is_reference_only_not_for_html(): void
    {
        $msg = ProductDescriptionPrompt::userMessage([
            'name' => 'Áo test',
            'price' => '100.000đ',
            'image_count' => 0,
        ], false);

        $this->assertStringContainsString('KHÔNG đưa vào HTML mô tả', $msg);
        $this->assertStringContainsString('không ul/ol/li', $msg);
    }
}