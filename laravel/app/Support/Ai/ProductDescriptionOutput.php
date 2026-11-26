<?php

namespace App\Support\Ai;

/**
 * Chuẩn hóa HTML trả về từ Gemini trước khi sanitize.
 */
final class ProductDescriptionOutput
{
    public static function normalizeModelHtml(string $raw): string
    {
        $text = trim($raw);
        if ($text === '') {
            return '';
        }

        if (preg_match('/^```(?:html)?\s*(.*?)```$/is', $text, $m)) {
            $text = trim((string) $m[1]);
        }

        $text = preg_replace('/^```(?:html)?\s*/i', '', $text) ?? $text;
        $text = preg_replace('/\s*```\s*$/', '', $text) ?? $text;
        $text = trim($text);

        if (preg_match('/^(<h[1-6]|<p|<ul|<ol|<div)/i', $text)) {
            return $text;
        }

        if (preg_match('/(<h[1-6]|<p|<ul|<ol)(\s|>)/i', $text, $m, PREG_OFFSET_CAPTURE)) {
            return trim(substr($text, (int) $m[0][1]));
        }

        $preamble = '/^(?:\s*(?:dưới đây|sau đây|đây là|mô tả sản phẩm)[^\n<]*\n?)+/iu';
        $stripped = preg_replace($preamble, '', $text);
        if (is_string($stripped) && $stripped !== $text) {
            $text = trim($stripped);
        }

        return $text;
    }

    /**
     * Chuyển danh sách ul/ol do model vô tình tạo thành các đoạn <p> (qD Design).
     */
    public static function flattenListsToParagraphs(string $html): string
    {
        $html = trim($html);
        if ($html === '' || ! preg_match('/<(?:ul|ol)\b/i', $html)) {
            return $html;
        }

        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML(
            '<?xml encoding="UTF-8"><div id="product-desc-flatten-root">' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $dom->getElementById('product-desc-flatten-root');
        if (! $root instanceof \DOMElement) {
            return $html;
        }

        self::flattenListsInNode($dom, $root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }

        return trim($out);
    }

    private static function flattenListsInNode(\DOMDocument $dom, \DOMElement $node): void
    {
        $toProcess = [];
        foreach ($node->getElementsByTagName('*') as $el) {
            if (! $el instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($el->tagName);
            if ($tag === 'ul' || $tag === 'ol') {
                $toProcess[] = $el;
            }
        }

        foreach ($toProcess as $list) {
            $parent = $list->parentNode;
            if (! $parent instanceof \DOMNode) {
                continue;
            }
            $insertBefore = $list->nextSibling;
            foreach ($list->getElementsByTagName('li') as $li) {
                if (! $li instanceof \DOMElement || $li->parentNode !== $list) {
                    continue;
                }
                $p = $dom->createElement('p');
                while ($li->firstChild !== null) {
                    $p->appendChild($li->firstChild);
                }
                $text = trim($p->textContent ?? '');
                if ($text === '') {
                    continue;
                }
                if ($insertBefore !== null) {
                    $parent->insertBefore($p, $insertBefore);
                } else {
                    $parent->appendChild($p);
                }
            }
            $parent->removeChild($list);
        }
    }
}