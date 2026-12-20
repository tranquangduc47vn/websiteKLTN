<?php

namespace Tests\Support;

use App\Models\Catalog;
use App\Support\Storefront\Slug;
use App\Support\Storefront\Urls;
use Illuminate\Support\Facades\DB;

/**
 * Danh mục có slug trùng route chức năng. Test DB checkout không seed sẵn các tên này.
 */
final class ReservedCatalogFixture
{
    public static function firstReserved(): Catalog
    {
        foreach (Catalog::query()->orderBy('id')->get() as $row) {
            $slug = Slug::make($row->name);
            if (in_array($slug, ['ban-chay', 'khuyen-mai', 'tin-tuc'], true)) {
                return $row;
            }
        }

        $parentId = Catalog::query()->orderBy('id')->value('id');
        $id = (int) DB::table('categories')->insertGetId([
            'name' => 'Bán chạy',
            'parent_id' => $parentId ?: null,
            'sort_order' => 99,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $catalog = Catalog::query()->findOrFail($id);
        if (Slug::make($catalog->name) !== 'ban-chay' || ! Urls::isReservedCatalogSlug('ban-chay')) {
            throw new \RuntimeException('Fixture danh mục reserved không tạo được slug ban-chay.');
        }

        return $catalog;
    }
}
