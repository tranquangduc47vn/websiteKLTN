<?php

namespace Tests\Unit\Admin;

use App\Support\Admin\CatalogTreePresenter;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

class CatalogTreePresenterTest extends TestCase
{
    public function test_forest_orders_and_nests_by_parent(): void
    {
        $all = new Collection([
            (object) ['id' => 1, 'name' => 'Root', 'parent_id' => null, 'sort_order' => 1],
            (object) ['id' => 2, 'name' => 'Child B', 'parent_id' => 1, 'sort_order' => 2],
            (object) ['id' => 3, 'name' => 'Child A', 'parent_id' => 1, 'sort_order' => 1],
        ]);

        $forest = CatalogTreePresenter::forest($all);
        $this->assertCount(1, $forest);
        $this->assertSame(1, (int) $forest[0]['catalog']->id);
        $this->assertCount(2, $forest[0]['children']);
        $this->assertSame(3, (int) $forest[0]['children'][0]['catalog']->id);
    }

    public function test_search_keeps_ancestor_branches(): void
    {
        $all = new Collection([
            (object) ['id' => 1, 'name' => 'Thời trang', 'parent_id' => null, 'sort_order' => 1],
            (object) ['id' => 2, 'name' => 'Nam', 'parent_id' => 1, 'sort_order' => 1],
            (object) ['id' => 3, 'name' => 'Áo phông', 'parent_id' => 2, 'sort_order' => 1],
        ]);

        $filtered = CatalogTreePresenter::filterBySearch(CatalogTreePresenter::forest($all), 'phông');
        $this->assertCount(1, $filtered);
        $this->assertSame(1, (int) $filtered[0]['catalog']->id);
        $this->assertCount(1, $filtered[0]['children']);
        $this->assertSame(3, (int) $filtered[0]['children'][0]['children'][0]['catalog']->id);
    }

    public function test_scope_product_catalog_keeps_only_fashion_branch(): void
    {
        $all = new Collection([
            (object) ['id' => 1, 'name' => 'Thời trang', 'parent_id' => null, 'sort_order' => 1],
            (object) ['id' => 2, 'name' => 'Bán chạy', 'parent_id' => null, 'sort_order' => 2],
            (object) ['id' => 3, 'name' => 'Nam', 'parent_id' => 1, 'sort_order' => 1],
        ]);

        $scoped = CatalogTreePresenter::scopeProductCatalog($all);
        $this->assertCount(2, $scoped);
        $this->assertTrue(CatalogTreePresenter::isInProductCatalog(3, $all));
        $this->assertFalse(CatalogTreePresenter::isInProductCatalog(2, $all));
    }

    public function test_is_descendant_blocks_self_parent_loop(): void
    {
        $all = new Collection([
            (object) ['id' => 5, 'name' => 'A', 'parent_id' => null, 'sort_order' => 1],
            (object) ['id' => 6, 'name' => 'B', 'parent_id' => 5, 'sort_order' => 1],
            (object) ['id' => 7, 'name' => 'C', 'parent_id' => 6, 'sort_order' => 1],
        ]);

        $this->assertTrue(CatalogTreePresenter::isDescendant(5, 7, $all));
        $this->assertFalse(CatalogTreePresenter::isDescendant(5, 5, $all));
        $this->assertFalse(CatalogTreePresenter::isDescendant(5, 8, $all));
    }
}