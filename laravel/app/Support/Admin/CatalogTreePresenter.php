<?php

namespace App\Support\Admin;

use Illuminate\Support\Collection;

/**
 * Cây danh mục admin — build, lọc, dropdown phân cấp.
 *
 * @phpstan-type CatalogRow object{id: int|string, name: string, parent_id?: int|string|null, sort_order?: int|string}
 * @phpstan-type TreeNode array{catalog: CatalogRow, children: list<TreeNode>, child_count: int}
 */
final class CatalogTreePresenter
{
    /** Danh mục gốc sản phẩm (CI3 / CatalogTree). */
    public const FASHION_ROOT_ID = 1;

    /**
     * Chỉ nhánh Thời trang + con cháu — loại menu Bán chạy, Khuyến mãi, Tin tức, …
     *
     * @param  Collection<int, object>  $all
     * @return Collection<int, object>
     */
    public static function scopeProductCatalog(Collection $all): Collection
    {
        if ($all->isEmpty()) {
            return $all;
        }

        $parentOf = [];
        foreach ($all as $row) {
            $parentOf[(int) $row->id] = self::parentKey($row->parent_id ?? null);
        }

        $rootId = self::FASHION_ROOT_ID;
        $inScope = static function (int $id) use (&$inScope, $parentOf, $rootId): bool {
            if ($id === $rootId) {
                return true;
            }
            $parent = $parentOf[$id] ?? 0;
            if ($parent <= 0) {
                return false;
            }

            return $inScope($parent);
        };

        return $all->filter(static fn ($row) => $inScope((int) $row->id));
    }

    public static function isInProductCatalog(int $catalogId, Collection $all): bool
    {
        if ($catalogId <= 0) {
            return false;
        }

        return self::scopeProductCatalog($all)->contains(static fn ($row) => (int) $row->id === $catalogId);
    }

    /**
     * @param  Collection<int, object>  $all
     * @return list<TreeNode>
     */
    public static function forest(Collection $all): array
    {
        if ($all->isEmpty()) {
            return [];
        }

        /** @var array<int, list<CatalogRow>> $byParent */
        $byParent = [];
        foreach ($all as $row) {
            $pid = self::parentKey($row->parent_id ?? null);
            $byParent[$pid] ??= [];
            $byParent[$pid][] = $row;
        }

        foreach ($byParent as $pid => $rows) {
            usort($rows, static function ($a, $b): int {
                $order = ((int) ($a->sort_order ?? 0)) <=> ((int) ($b->sort_order ?? 0));
                if ($order !== 0) {
                    return $order;
                }

                return ((int) $a->id) <=> ((int) $b->id);
            });
            $byParent[$pid] = $rows;
        }

        return self::buildBranches($byParent, 0);
    }

    /**
     * @param  list<TreeNode>  $forest
     * @return list<TreeNode>
     */
    public static function filterBySearch(array $forest, string $query): array
    {
        $q = mb_strtolower(trim($query), 'UTF-8');
        if ($q === '') {
            return $forest;
        }

        $prune = static function (array $nodes) use (&$prune, $q): array {
            $out = [];
            foreach ($nodes as $node) {
                $name = mb_strtolower((string) ($node['catalog']->name ?? ''), 'UTF-8');
                $childMatches = $prune($node['children']);
                $selfMatch = $q !== '' && str_contains($name, $q);
                if ($selfMatch || $childMatches !== []) {
                    $node['children'] = $childMatches;
                    $node['child_count'] = count($childMatches);
                    $out[] = $node;
                }
            }

            return $out;
        };

        return $prune($forest);
    }

    /**
     * @param  list<TreeNode>  $forest
     * @return list<TreeNode>
     */
    public static function filterByParent(array $forest, int $parentId): array
    {
        if ($parentId <= 0) {
            return $forest;
        }

        $find = static function (array $nodes, int $target) use (&$find): ?array {
            foreach ($nodes as $node) {
                if ((int) $node['catalog']->id === $target) {
                    return $node['children'];
                }
                $found = $find($node['children'], $target);
                if ($found !== null) {
                    return $found;
                }
            }

            return null;
        };

        $sub = $find($forest, $parentId);

        return $sub ?? [];
    }

    /**
     * @param  Collection<int, object>  $all
     * @return list<array{value: int, label: string, depth: int}>
     */
    public static function parentSelectOptions(Collection $all, ?int $excludeCatalogId = null): array
    {
        $scoped = self::scopeProductCatalog($all);
        $forest = self::forest($scoped);
        $options = [];

        $walk = static function (array $nodes, int $depth) use (&$walk, &$options, $excludeCatalogId, $scoped): void {
            foreach ($nodes as $node) {
                $id = (int) $node['catalog']->id;
                if ($excludeCatalogId !== null && ($id === $excludeCatalogId || self::isDescendant($excludeCatalogId, $id, $scoped))) {
                    continue;
                }
                $prefix = $depth > 0 ? str_repeat('　', $depth) . '├ ' : '';
                $options[] = [
                    'value' => $id,
                    'label' => $prefix . (string) $node['catalog']->name,
                    'depth' => $depth,
                ];
                $walk($node['children'], $depth + 1);
            }
        };

        $walk($forest, 0);

        return $options;
    }

    /**
     * @param  Collection<int, object>  $all
     * @return list<array{value: int, label: string, depth: int}>
     */
    public static function filterParentOptions(Collection $all): array
    {
        $scoped = self::scopeProductCatalog($all);
        $forest = self::forest($scoped);
        $options = [['value' => 0, 'label' => 'Tất cả (Thời trang)', 'depth' => 0]];

        $walk = static function (array $nodes, int $depth) use (&$walk, &$options): void {
            foreach ($nodes as $node) {
                $id = (int) $node['catalog']->id;
                $prefix = $depth > 0 ? str_repeat('　', $depth) : '';
                $options[] = [
                    'value' => $id,
                    'label' => $prefix . (string) $node['catalog']->name,
                    'depth' => $depth,
                ];
                $walk($node['children'], $depth + 1);
            }
        };

        $walk($forest, 0);

        return $options;
    }

    public static function isDescendant(int $catalogId, int $maybeChild, Collection $all): bool
    {
        if ($maybeChild <= 0 || $maybeChild === $catalogId) {
            return false;
        }

        $parentOf = [];
        foreach ($all as $row) {
            $parentOf[(int) $row->id] = self::parentKey($row->parent_id ?? null);
        }

        $current = $maybeChild;
        for ($i = 0; $i < 32 && $current > 0; $i++) {
            if ($current === $catalogId) {
                return true;
            }
            $current = $parentOf[$current] ?? 0;
        }

        return false;
    }

    /**
     * @param  Collection<int, object>  $all
     */
    public static function breadcrumbPath(int $catalogId, Collection $all): string
    {
        $names = [];
        foreach ($all as $row) {
            $names[(int) $row->id] = (string) $row->name;
        }
        $parentOf = [];
        foreach ($all as $row) {
            $parentOf[(int) $row->id] = self::parentKey($row->parent_id ?? null);
        }

        $parts = [];
        $current = $catalogId;
        for ($i = 0; $i < 32 && $current > 0; $i++) {
            if (isset($names[$current])) {
                array_unshift($parts, $names[$current]);
            }
            $current = $parentOf[$current] ?? 0;
        }

        return implode(' › ', $parts);
    }

    /**
     * @param  array<int, list<CatalogRow>>  $byParent
     * @return list<TreeNode>
     */
    private static function buildBranches(array $byParent, int $parentId): array
    {
        $rows = $byParent[$parentId] ?? [];
        $nodes = [];
        foreach ($rows as $row) {
            $id = (int) $row->id;
            $children = self::buildBranches($byParent, $id);
            $nodes[] = [
                'catalog' => $row,
                'children' => $children,
                'child_count' => count($children),
            ];
        }

        return $nodes;
    }

    private static function parentKey(mixed $parentId): int
    {
        if ($parentId === null || $parentId === '' || (int) $parentId === 0) {
            return 0;
        }

        return (int) $parentId;
    }
}