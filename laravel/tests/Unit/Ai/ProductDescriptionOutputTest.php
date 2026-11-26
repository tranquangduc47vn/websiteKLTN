<?php

namespace Tests\Unit\Ai;

use App\Support\Ai\ProductDescriptionOutput;
use PHPUnit\Framework\TestCase;

class ProductDescriptionOutputTest extends TestCase
{
    public function test_strips_markdown_fence(): void
    {
        $raw = "```html\n<h2>Title</h2><p>Body</p>\n```";
        $this->assertSame('<h2>Title</h2><p>Body</p>', ProductDescriptionOutput::normalizeModelHtml($raw));
    }

    public function test_strips_preamble_before_html(): void
    {
        $raw = "Dưới đây là mô tả sản phẩm:\n<h2>Áo thun</h2><p>Nội dung.</p>";
        $this->assertStringStartsWith('<h2>', ProductDescriptionOutput::normalizeModelHtml($raw));
    }

    public function test_keeps_clean_html_unchanged(): void
    {
        $html = '<h2>T</h2><p>P</p>';
        $this->assertSame($html, ProductDescriptionOutput::normalizeModelHtml($html));
    }

    public function test_flatten_lists_to_paragraphs(): void
    {
        $html = '<h3>Đặc điểm</h3><ul><li>Một</li><li><strong>Hai</strong></li></ul>';
        $out = ProductDescriptionOutput::flattenListsToParagraphs($html);

        $this->assertStringNotContainsString('<ul', strtolower($out));
        $this->assertStringNotContainsString('<li', strtolower($out));
        $this->assertStringContainsString('<p>Một</p>', $out);
        $this->assertStringContainsString('<strong>Hai</strong>', $out);
    }
}