# API Documentation — CMS Pages, Finance Orders & Store Admin (Paket 2A)

Seluruh endpoint di bawah ini dilindungi autentikasi `Bearer Token` Sanctum dan otorisasi permission Spatie (`web` guard). Definisi skema juga terdaftar otomatis pada OpenAPI Swagger (`/api/documentation`).

---

## 1. CMS Pages (`PageController`)

Prefix: `/api/v1/cms/pages`  
Permissions: `manage_cms_content | publish_cms_content | manage_global_settings`

| Method | Path | Deskripsi | Query / Body Utama |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/cms/pages` | Daftar halaman statis | `?status=draft\|published&search=...&page=1&limit=15` |
| `POST` | `/api/v1/cms/pages` | Buat halaman statis baru | `{ title, content, status, meta_title, meta_description }` |
| `GET` | `/api/v1/cms/pages/{id}` | Detail halaman berdasarkan ID | `-` |
| `PUT` | `/api/v1/cms/pages/{id}` | Perbarui halaman statis & SEO metadata | `{ title?, content?, status?, meta_title?, meta_description? }` |
| `DELETE` | `/api/v1/cms/pages/{id}` | Hapus halaman statis | `-` |

---

## 2. Finance Orders Tracking & Settlement (`OrderController`)

Prefix: `/api/v1/finance/orders`

| Method | Path | Permission | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/finance/orders` | `finance-order.view \| finance-order.manage \| view_finance_analytics` | Daftar order pembelian program seluruh siswa (`?status=pending\|paid\|refund_requested\|refunded\|failed\|expired&search=...&per_page=15`) |
| `POST` | `/api/v1/finance/orders/{id}/confirm` | `finance-order.manage \| finance-transaction.approve` | Konfirmasi pembayaran order tertunda secara atomik (`ConfirmPaidOrder`), mengubah status menjadi `paid`, mencatat `paid_at`, memberi cashback poin, dan mengaktifkan `ProgramAccess` siswa |
| `PATCH` | `/api/v1/finance/orders/{id}/status` | `finance-order.manage` | Ubah status order belum lunas (`pending \| failed \| expired`). Order lunas atau dalam proses/tercatat refund ditolak dengan `422`; race perubahan status menghasilkan `409` |

`refund_requested` hanya mencatat pengajuan: belum ada pengembalian dana dan akses program tetap aktif selama ditinjau. Approval/rejection transaksi pembayaran yang bertentangan dengan state order ditolak dengan `409` tanpa mengubah order atau mengkredit wallet. Untuk data lama berstatus `refunded`, status itu sendiri belum membuktikan dana telah kembali dan perlu rekonsiliasi keuangan.

---

## 3. Store Catalog & Shipments (`StoreAdminController`)

Prefix: `/api/v1/admin/store`

| Method | Path | Permission | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/admin/store/products` | `store-catalog.view \| store-catalog.manage \| manage_global_settings` | Daftar produk store (`?category=book\|merchandise\|module&search=...`) |
| `POST` | `/api/v1/admin/store/products` | `store-catalog.manage \| manage_global_settings` | Tambah produk baru `{ name, description, image_url, price_points, price_cash, stock, category, is_active }` |
| `PUT` | `/api/v1/admin/store/products/{id}` | `store-catalog.manage \| manage_global_settings` | Perbarui katalog produk & stok |
| `DELETE` | `/api/v1/admin/store/products/{id}` | `store-catalog.manage \| manage_global_settings` | Soft delete produk dari etalase |
| `GET` | `/api/v1/admin/store/orders` | `store-shipments.view \| store-shipments.manage \| manage_global_settings` | Daftar pesanan merchandise & pengiriman fisik (`?status=...&search=...`) |
| `PATCH` | `/api/v1/admin/store/orders/{id}/status` | `store-shipments.manage \| manage_global_settings` | Update status pesanan (`confirmed \| shipped \| completed \| cancelled`) dan `tracking_number`. Status `cancelled` otomatis mengembalikan poin & stok produk |
