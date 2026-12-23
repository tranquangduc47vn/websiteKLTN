<?php

namespace Tests\Unit\Storefront;

use App\Support\Storefront\Urls;
use PHPUnit\Framework\TestCase;

class SearchKeywordLimitTest extends TestCase
{
    public function test_keyword_longer_than_the_limit_is_cut(): void
    {
        $keyword = str_repeat('a', Urls::SEARCH_KEYWORD_MAX + 25);

        $this->assertSame(Urls::SEARCH_KEYWORD_MAX, mb_strlen(Urls::limitSearchKeyword($keyword)));
        $this->assertSame(str_repeat('a', Urls::SEARCH_KEYWORD_MAX), Urls::limitSearchKeyword($keyword));
    }

    public function test_special_characters_are_kept_when_within_the_limit(): void
    {
        $this->assertSame('%,', Urls::limitSearchKeyword('  %,  '));
    }
}
