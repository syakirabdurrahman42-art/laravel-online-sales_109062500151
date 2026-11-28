# ruangbelanja: Proyek Penjualan Online Laravel

Aplikasi penjualan online berbasis **Laravel 13** dengan dua role (admin dan pelanggan), website Blade, **REST API v1** (Laravel Sanctum), pengujian otomatis, dan deployment ke **Vercel** dengan database **MySQL Railway**.

## Production

| Item | Nilai |
|---|---|
| Website | https://online-sales-syakir.vercel.app |
| Base URL API | https://online-sales-syakir.vercel.app/api/v1 |
| Hosting aplikasi | Vercel (Container Runtime, FrankenPHP) |
| Database | Railway MySQL (TCP Proxy publik) |

Catatan: upload gambar produk **tidak persisten** di Vercel karena container bersifat stateless. Solusi lanjutan: object storage (Vercel Blob atau S3-compatible).

## Fitur

- Login dua role: admin dan pelanggan
- Katalog produk dengan pencarian, filter kategori, rentang harga, stok tersedia, dan pengurutan
- Keranjang, checkout, dan riwayat pesanan pelanggan
- Manajemen kategori, produk, stok, ekspedisi, dan transaksi oleh admin
- Alur status pesanan: `pending` → `confirmed` → `processed` → `shipped` → `completed` (pembatalan dari `pending` atau `confirmed` mengembalikan stok)
- REST API `/api/v1` dengan Bearer token (Sanctum)
- Automated Feature Test dan koleksi Postman

## Teknologi

Laravel 13, PHP 8.3+, MySQL, Laravel Sanctum, Blade, PHPUnit, Postman, Docker (FrankenPHP), Vercel, Railway.

## Menjalankan secara lokal

```bash
composer install
copy .env.example .env
php artisan key:generate
```

Atur koneksi database di `.env` (`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`), lalu:

```bash
php artisan migrate
php artisan db:seed
php artisan serve
```

Website: `http://127.0.0.1:8000`, API: `http://127.0.0.1:8000/api/v1`.

Akun admin awal dibuat oleh `database/seeders/AdminUserSeeder.php`. Akun pelanggan dibuat lewat halaman Daftar.

## Menjalankan pengujian

```bash
php artisan test
php artisan test tests/Feature/Api
```

Pengujian memakai SQLite `:memory:` (lihat `phpunit.xml`), sehingga data database development tidak tersentuh.

| File test | Yang diuji |
|---|---|
| `ProductApiTest` | katalog publik hanya menampilkan produk aktif |
| `AuthApiTest` | login menghasilkan Bearer token |
| `CheckoutApiTest` | checkout membuat order, `stock_movements` OUT, dan mengurangi stok |
| `AdminStatsApiTest` | statistik admin, ditolak untuk customer (403) dan tanpa token (401) |

## Dokumentasi API v1

Semua request JSON memakai header `Accept: application/json`. Endpoint terlindungi memakai `Authorization: Bearer <token>`. Setiap token mendapat ability `admin` atau `customer` sesuai role akun.

### Ringkasan endpoint

| Method | URL | Akses |
|---|---|---|
| GET | `/products` | Publik |
| GET | `/products/{slug}` | Publik |
| GET | `/categories` | Publik |
| GET | `/shipping-services` | Publik |
| POST | `/auth/login` | Publik (throttle 10 per menit) |
| GET | `/auth/me` | Token |
| POST | `/auth/logout` | Token |
| POST | `/checkout` | Customer |
| GET | `/orders` | Customer |
| GET | `/orders/{order}` | Customer (pemilik order) |
| GET | `/admin/orders` | Admin |
| GET | `/admin/orders/{order}` | Admin |
| PATCH | `/admin/orders/{order}/confirm` | Admin |
| PATCH | `/admin/orders/{order}/status` | Admin |
| PATCH | `/admin/orders/{order}/cancel` | Admin |
| GET | `/admin/stats` | Admin |

### Kode status

| Kode | Arti |
|---|---|
| 200 | OK |
| 201 | Created (checkout berhasil) |
| 401 | Unauthenticated (token tidak ada atau tidak valid) |
| 403 | Forbidden (role tidak sesuai) |
| 404 | Resource tidak ditemukan |
| 409 | Conflict (transisi status tidak sah) |
| 422 | Validasi gagal |
| 429 | Terlalu banyak percobaan login |

### Publik

#### GET `/products`

Query opsional: `q` (nama atau SKU), `category` (ID), `min_price`, `max_price`, `ready=1` (stok > 0), `sort` (`price_asc`, `price_desc`, `name`; bawaan terbaru), `per_page` (bawaan 12), `page`.

Respons 200:

```json
{
  "data": [
    {
      "id": 1,
      "sku": "SKU-001",
      "name": "Airpods Apple",
      "slug": "airpods-apple",
      "description": "Bluetooth Connection",
      "price": 250000,
      "stock": 15,
      "is_active": true,
      "image": "products/xxxx.webp",
      "category": { "id": 4, "name": "Elektronik", "slug": "elektronik" },
      "created_at": "2026-11-12T05:41:16.000000Z"
    }
  ],
  "links": { "first": "...", "last": "...", "prev": null, "next": null },
  "meta": { "current_page": 1, "per_page": 12, "total": 1 }
}
```

#### GET `/products/{slug}`

Respons 200: satu produk dalam `data` (format sama seperti di atas). Respons 404 jika produk tidak ada atau tidak aktif.

#### GET `/categories`

```json
{ "data": [ { "id": 4, "name": "Elektronik", "slug": "elektronik" } ] }
```

#### GET `/shipping-services`

```json
{ "data": [ { "id": 1, "courier": "JNE", "service": "REG", "eta": "2-4 hari", "cost": "18000.00" } ] }
```

### Autentikasi

#### POST `/auth/login`

Body:

```json
{
  "email": "pelanggan@example.com",
  "password": "kata-sandi",
  "device_name": "Postman"
}
```

Respons 200:

```json
{
  "message": "Login API berhasil.",
  "token_type": "Bearer",
  "access_token": "1|xxxxxxxx",
  "user": { "id": 2, "name": "Nama", "email": "pelanggan@example.com", "role": "customer" }
}
```

Respons error: `422` `{"message": "Email atau password tidak valid."}` atau `422` dengan `errors` bila field kosong, `429` bila melebihi batas percobaan.

#### GET `/auth/me`

Header: `Authorization: Bearer <token>`. Respons 200: `{"data": { ...user }}`. Tanpa token: `401 {"message": "Unauthenticated."}`.

#### POST `/auth/logout`

Header: `Authorization: Bearer <token>`. Respons 200: `{"message": "Token aktif telah dicabut."}`. Token yang sama sesudahnya menghasilkan 401.

### Customer

#### POST `/checkout`

Header: `Authorization: Bearer <token customer>`. Keranjang dikirim eksplisit di body (tanpa session). Harga, ongkir, dan total dihitung ulang oleh server dari database.

Body:

```json
{
  "recipient_name": "Nama Penerima",
  "phone": "081234567890",
  "address": "Alamat lengkap",
  "shipping_service_id": 1,
  "items": [
    { "product_id": 1, "quantity": 2 },
    { "product_id": 2, "quantity": 1 }
  ]
}
```

Aturan: `items` minimal 1, `product_id` tidak boleh duplikat, `quantity` 1 sampai 100.

Respons 201:

```json
{
  "data": {
    "id": 7,
    "code": "ORD-20261127-EYPCX4",
    "status": "pending",
    "recipient_name": "Nama Penerima",
    "phone": "081234567890",
    "address": "Alamat lengkap",
    "shipping": { "courier": "JNE", "service": "REG", "eta": "2-4 hari", "cost": 18000 },
    "subtotal": 555000,
    "grand_total": 573000,
    "ordered_at": "2026-11-27T09:48:32.000000Z",
    "validated_at": null,
    "items": [
      { "id": 8, "product_id": 1, "product_name": "Airpods Apple", "price": 250000, "quantity": 2, "subtotal": 500000 }
    ]
  },
  "message": "Checkout API berhasil. Pesanan menunggu validasi admin."
}
```

Respons error: `401` tanpa token, `403` bila token bukan customer, `422` bila validasi gagal (field kosong, produk duplikat, `shipping_service_id` tidak ada, `quantity` lebih dari 100) atau stok tidak mencukupi, misalnya:

```json
{
  "message": "Stok produk ID 1 tidak mencukupi atau produk tidak aktif.",
  "errors": { "items": ["Stok produk ID 1 tidak mencukupi atau produk tidak aktif."] }
}
```

#### GET `/orders`

Daftar pesanan milik customer yang login (10 per halaman, terbaru lebih dulu), format `data`, `links`, `meta`.

#### GET `/orders/{order}`

Respons 200: satu pesanan beserta `items`. Respons `404` bila pesanan milik pengguna lain.

### Admin

Semua endpoint admin membutuhkan token admin. Token customer menghasilkan `403`, tanpa token `401`.

#### GET `/admin/orders`

Query opsional: `status`, `q` (kode order atau nama pelanggan). 15 per halaman, memuat `customer` dan `items`.

#### GET `/admin/orders/{order}`

Respons 200: detail pesanan beserta `customer` dan `items`.

#### PATCH `/admin/orders/{order}/confirm`

Tanpa body. Hanya untuk status `pending`.

```json
{ "message": "Pesanan berhasil divalidasi.", "data": { "status": "confirmed" } }
```

Respons `409`: `{"message": "Hanya pesanan pending yang dapat divalidasi."}`.

#### PATCH `/admin/orders/{order}/status`

Body:

```json
{ "status": "processed" }
```

Nilai yang diizinkan berurutan: `processed`, `shipped`, `completed`. Alur sah: `confirmed` → `processed` → `shipped` → `completed`.

Respons 200: `{"message": "Status pesanan diperbarui.", "data": { ... }}`. Respons `409`: `{"message": "Perubahan status tidak sesuai alur transaksi."}`. Respons `422` bila nilai `status` tidak valid.

#### PATCH `/admin/orders/{order}/cancel`

Tanpa body. Hanya untuk status `pending` atau `confirmed`. Stok dikembalikan dan dicatat pada `stock_movements` bertipe IN.

Respons 200: `{"message": "Pesanan dibatalkan dan stok dikembalikan.", "data": { "status": "cancelled" }}`. Respons `409`: `{"message": "Pesanan pada status ini tidak dapat dibatalkan."}`.

#### GET `/admin/stats`

Statistik pesanan. Respons 200:

```json
{
  "data": {
    "total_orders": 7,
    "orders_by_status": {
      "pending": 2,
      "confirmed": 1,
      "processed": 0,
      "shipped": 0,
      "completed": 3,
      "cancelled": 1
    },
    "revenue_completed": 1465000
  }
}
```

## Postman

Koleksi ada di folder `postman/` (`online-sales-rest-api.postman_collection.json`). Variabel koleksi: `base_url`, `customer_token`, `admin_token`, `order_id`. Token tersimpan otomatis lewat script Post-response pada request login.

Urutan uji: Products, Login Customer, Me, Checkout, Login Admin, Admin Orders, Admin Confirm, Admin Status, Admin Cancel, Admin Stats.

## Deployment

Arsitektur: GitHub → Vercel (container Laravel) → Railway MySQL.

File konfigurasi di root repository:

| File | Fungsi |
|---|---|
| `Dockerfile.vercel` | image FrankenPHP + ekstensi PHP (`pdo_mysql`, `intl`, `zip`, `opcache`) |
| `Caddyfile` | server mendengarkan `$PORT`, document root `public/` |
| `vercel.json` | `framework: container` |
| `.dockerignore` | mengecualikan `.git`, `.env`, `vendor`, `tests`, dan cache |

Environment variable production diatur di Vercel (tidak disimpan di repository): `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY`, `APP_URL`, `LOG_CHANNEL=stderr`, `DB_*` (host dan port TCP Proxy Railway), `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=sync`.

Migrasi database cloud dijalankan dari komputer lokal dengan environment variable sementara (`php artisan migrate --force` dan `php artisan db:seed --force`).

Catatan teknis:

- Middleware `role` didaftarkan sebagai alias di `bootstrap/app.php`.
- `trustProxies(at: '*')` diaktifkan agar URL aset memakai HTTPS di belakang proxy Vercel.
- Session dan cache memakai database karena filesystem container tidak persisten.

## Riwayat milestone Git

| Tag | Milestone |
|---|---|
| `m8-final` | Web Blade selesai (M0 sampai M8) |
| `m9-rest-api` | REST API v1 dengan Sanctum |
| `m10-api-tested` | Pengujian API (Postman dan Feature Test) |
| `m11-vercel-live` | Deployment Vercel dan MySQL Railway |

Lihat riwayat lengkap:

```bash
git log --oneline --graph --decorate --all
git tag
```

## Keamanan

- Password dan token tidak disimpan di repository (`.env` tidak ikut Git).
- Token Sanctum hanya ditampilkan sekali saat login, database menyimpan hash-nya.
- Harga, ongkir, subtotal, dan total dihitung ulang di server saat checkout.
- Checkout memakai `DB::transaction()` dan `lockForUpdate()` untuk mencegah stok ganda.
- Pesanan milik pengguna lain dibalas `404` agar keberadaannya tidak bocor.