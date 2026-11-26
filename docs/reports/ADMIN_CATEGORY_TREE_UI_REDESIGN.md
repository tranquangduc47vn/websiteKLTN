# ADMIN CATEGORY TREE UI REDESIGN

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-26

## Mục tiêu

Thay bảng phẳng (ID, Parent ID, …) bằng **Category Tree Management** trong Admin, giữ nguyên model, bảng `categories`, routes, validation và quyền.

## File đã sửa / thêm

| File | Mô tả |
|------|--------|
| `app/Support/Admin/CatalogTreePresenter.php` | Build cây, lọc tìm kiếm/cha, dropdown phân cấp, `isDescendant` |
| `app/Http/Controllers/Admin/CatalogController.php` | Index truyền cây + thống kê; form dropdown đầy đủ; `add?parent_id=` |
| `resources/views/admin/catalog/index.blade.php` | Header, toolbar, cây danh mục |
| `resources/views/admin/catalog/partials/tree-node.blade.php` | Node đệ quy, badge, thao tác |
| `resources/views/admin/catalog/form.blade.php` | Dropdown cha theo cấp |
| `assets/admin/css/catalog-tree.css` | Style qD Design (v1) |
| `assets/admin/js/catalog-tree.js` | Thu gọn/mở rộng, tìm kiếm client (v1) |
| `laravel/public/assets/admin/css|js/catalog-tree.*` | Mirror deploy (đồng bộ từ `assets/admin/`) |
| `tests/Unit/Admin/CatalogTreePresenterTest.php` | Unit cây & descendant |
| `tests/Feature/Admin/CatalogTreeUiTest.php` | Render tree, preset parent, search |

**Không sửa:** migration, schema DB, `StoreCatalogRequest` / `UpdateCatalogRequest`, logic `destroy` (chặn nếu có sản phẩm, reparent con khi xóa).

## Giao diện mới

- **Header:** Quản lý danh mục, mô tả, tổng số, nút Thêm danh mục.
- **Toolbar:** Tìm theo tên (GET `q`), lọc nhánh cha (GET `parent`), Mở rộng / Thu gọn tất cả.
- **Cây:** folder icon, connector, thụt lề theo `--qd-cat-depth`, chevron nhánh có con, badge «Danh mục cha», thứ tự hiển thị.
- **Thao tác:** Desktop — nút nhanh; mobile — dropdown (thêm con, sửa, xóa).
- **Xóa:** `data-adm-confirm` nêu số sản phẩm / số con (cảnh báo reparent, không xóa chuỗi sản phẩm).

## Cách hiển thị cây

- `CatalogTreePresenter::forest()` — nhóm theo `parent_id` (null/0 = gốc), sort `sort_order` rồi `id`.
- Tìm kiếm server: giữ nhánh tổ tiên nếu con khớp (không phân biệt hoa thường qua `mb_strtolower`).
- Lọc `parent`: chỉ hiển thị subtree.
- Khi có `q`, node con hiển thị đường dẫn breadcrumb (`Thời trang › …`).

## Form thêm/sửa

- Dropdown từ `parentSelectOptions()` — nhãn `├` + thụt theo depth.
- `admin/catalog/add?parent_id={id}` preset danh mục cha.
- Sửa: loại trừ chính nó và mọi con (`isDescendant`) — validation controller không đổi.

## Kiểm thử

```text
php artisan test --filter=Catalog
```

- `CatalogTreePresenterTest` — 3 passed  
- `CatalogTreeUiTest` — 3 passed  
- `ProductCatalogTest` — 7 passed (regression CRUD/quyền)

## Chưa hoàn thiện / ghi chú

- Tìm kiếm realtime trong JS chỉ khi ô search trống lúc load (tránh đè bộ lọc server); submit form vẫn tìm server-side.
- `parentChoices` trước đây chỉ 2 cấp; nay hiển thị **toàn bộ** cây (đúng spec), bỏ hardcode option «Thời trang» riêng — vẫn có trong DB nếu tồn tại.
- Asset public: nguồn `assets/admin/`; copy sang `laravel/public` khi không bị file lock.

## Dừng phase

Không đổi storefront, chatbot, hoặc module khác.