# R2B — Gate 7B: Read-only UI Smoke Test

**Project:** `D:\webshop\laravel`  
**Date:** 2026-11-28  
**Site:** `https://webshop.comm` (live)  
**Method:** Browser accessibility snapshots + HTTP GET (no POST)  
**Prior:** [Gate 7A Reopen](WEBSHOP_EMERGENCY_RECOVERY_R2B_GATE_7A_REOPEN_REPORT.md)

---

## Verdict

# **PASS WITH WARNINGS**

Core storefront pages (**home**, **`/moi`**, **SP00001 PDP**), **admin login UI**, and **static images** render with **HTTP 200**. Navigation header/footer present. **Admin back-office** not exercised (no operator session). **Cart page** redirects guests to customer login (by app design). **Home banner** region shows missing banner-table message. **Vietnamese product text** may display incorrectly in some automated accessibility trees (encoding); visual screenshot shows product cards on home.

**No POST, no login attempts, no DML.**

---

## 1. Storefront

### 1.1 Home `/`

| Check | Result |
|-------|--------|
| HTTP | **200** |
| Title | `qD Design` |
| Header | Logo, menu (HOME, THỜI TRANG NAM/NỮ/GIA ĐÌNH), search, account, cart |
| Footer | Policy links, social, company text |
| Product region | **Sản phẩm bán chạy** — multiple cards with prices (e.g. 300 000đ, 585 000đ) |
| Banner | **Warning text:** *"Hệ thống chưa tìm thấy dữ liệu trong bảng banner danh mục…"* (banners table empty — not imported in Gate 6D) |
| AI widget | "Đăng nhập để chat" (guest) |

### 1.2 Listing `/moi`

| Check | Result |
|-------|--------|
| HTTP | **200** |
| Title | `San pham moi nhat - qD Design` |
| Products on page 1 | **8** cards + pagination (**2** pages → **9** sellable SKUs total, consistent with Gate 6E) |
| Filters | Category, color, size, price radios — UI present (not submitted) |
| Sort | Combobox "Mới nhất" |

### 1.3 PDP — SP00001

**URL:** `https://webshop.comm/o-ki-u-c-polo-c-c-tay-p1`  
**HTTP:** **200** (no redirect)

| Element | Observed |
|---------|----------|
| Price | **355.000 ₫** |
| Sizes | **S, M, L** |
| Colors | Multiple options (list present) |
| Qty | Stepper + **THÊM VÀO GIỎ HÀNG** (not clicked) |
| Images | Gallery links present |
| Stock UX | "Cảnh báo tồn kho" copy present (client-side pattern) |
| Reviews | Form visible — **not submitted** |

### 1.4 Product image (static)

| URL | HTTP |
|-----|------|
| `/upload/product/Ao-kieu-co-polo-coc-tay.jpg` | **200** |

### 1.5 Responsive (mobile viewport ~390×844)

| Check | Result |
|-------|--------|
| Home at mobile width | **Mở menu** hamburger; layout loads; product strip visible in screenshot |
| Desktop snapshot | Full nav links inline |

*(No layout breakage observed; banner warning still visible on mobile.)*

---

## 2. Authentication

### 2.1 Customer `/dang-nhap`

| Check | Result |
|-------|--------|
| Trigger | GET `/gio-hang` → **302/redirect** → `/dang-nhap` |
| Form | Email, Mật khẩu, Ghi nhớ, Quên mật khẩu, Đăng ký |
| Action | **No credentials entered** |

**Note:** `CartController::index` calls `redirectGuest()` — empty cart page **requires customer login** (CI3 parity). This is **expected behavior**, not a 500 error.

### 2.2 Admin `/admin/login`

| Check | Result |
|-------|--------|
| HTTP | **200** |
| UI | E-mail, Mật khẩu, Đăng nhập; heading *Webshop Admin* |
| Brute-force / password test | **Not performed** |

---

## 3. Admin panel (unauthenticated GET)

| Path | HTTP | Final URL |
|------|------|-----------|
| `/admin/products` | 200 | `/admin/login` |
| `/admin/catalog` | 200 | `/admin/login` |
| `/admin/inventory` | 200 | `/admin/login` |
| `/admin/ai-models` (correct path) | *(not probed)* | Route defined as `ai-models` per `web.php` |
| `/admin/ai/models` (wrong path) | **404** | Typo — use `ai-models` after login |

**Operator:** Log in as admin **471** in browser locally to verify dashboard, product list, AI manager menu — **out of scope** for automated Gate 7B (no password).

---

## 4. Cart

| Action | Result |
|--------|--------|
| GET `/gio-hang` | Redirect to **`/dang-nhap`** |
| Header mini-cart | Shows **"Giỏ hàng trống"** (read-only) |
| Add to cart | **Not triggered** |

---

## 5. Database / production

| Item | Status |
|------|--------|
| DML | **None** in Gate 7B |
| PHPUnit | **Not run** |
| Maintenance | **Unchanged** (site live per 7A) |

---

## 6. Issues logged (no fixes in Gate 7B)

| ID | Severity | URL / Step | Expected | Actual |
|----|----------|------------|----------|--------|
| W1 | Low | `/` home banner region | Category banners or silent empty | Red message about missing **banner** table data |
| W2 | Info | Guest GET `/gio-hang` | Some sites allow guest cart view | Redirect to **`/dang-nhap`** (code: `redirectGuest`) |
| W3 | Info | `/admin/ai/models` vs `ai-models` | Admin AI manager | Wrong URL **404**; correct route is **`/admin/ai-models`** |
| W4 | Low | Accessibility tree product names | UTF-8 Vietnamese | Mojibake in **automation snapshot only**; screenshot shows cards |

---

## 7. Operator follow-up (manual)

1. Admin login at `/admin/login` — verify products (**13**), categories, inventory, AI manager.  
2. Optional: import **banners/sliders** to clear home warning.  
3. Customer journey: register/login → `/gio-hang` → add item (separate session).  
4. Confirm Vietnamese rendering in target browsers (Chrome/Edge) if mojibake appears in production.

---

**Gate 7B complete. Read-only UI smoke. No code or DB changes.**