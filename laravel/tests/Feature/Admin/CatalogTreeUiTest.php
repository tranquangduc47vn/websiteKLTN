<?php

namespace Tests\Feature\Admin;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CatalogTreeUiTest extends AdminTestCase
{
    /** @var list<int> */
    private array $catalogIds = [];

    protected function tearDown(): void
    {
        if ($this->catalogIds !== []) {
            foreach (array_reverse($this->catalogIds) as $id) {
                DB::table('categories')->where('id', $id)->delete();
            }
        }
        parent::tearDown();
    }

    public function test_catalog_index_renders_tree_layout(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin');

        $this->get('/admin/catalog')
            ->assertOk()
            ->assertSee('Quản lý danh mục')
            ->assertSee('qd-cat-tree', false)
            ->assertSee('Cây danh mục')
            ->assertSee('Mở rộng tất cả');
    }

    public function test_add_child_prefills_parent_from_query(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin');
        $parentId = (int) (DB::table('categories')->orderBy('id')->value('id') ?? 1);

        $this->get('/admin/catalog/add?parent_id=' . $parentId)
            ->assertOk()
            ->assertSee('value="' . $parentId . '"', false);
    }

    public function test_tree_search_keeps_parent_branch_visible(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin');
        $suffix = Str::lower(Str::random(5));
        $rootName = 'TreeRoot ' . $suffix;
        $leafName = 'TreeLeaf ' . $suffix;

        $rootId = (int) DB::table('categories')->insertGetId([
            'name' => $rootName,
            'description' => null,
            'parent_id' => 1,
            'sort_order' => 9,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->catalogIds[] = $rootId;

        $leafId = (int) DB::table('categories')->insertGetId([
            'name' => $leafName,
            'description' => null,
            'parent_id' => $rootId,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->catalogIds[] = $leafId;

        $this->get('/admin/catalog?q=' . urlencode('TreeLeaf ' . $suffix))
            ->assertOk()
            ->assertSee($leafName)
            ->assertSee($rootName);
    }
}