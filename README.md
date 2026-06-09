# Emun

Emun adalah aplikasi repository digital berbasis CodeIgniter 4 untuk mengelola koleksi, item digital, dan berkas pendukungnya. Proyek ini memakai CodeIgniter Shield untuk autentikasi dan otorisasi, serta menyiapkan skema database untuk kebutuhan repository seperti metadata item, tag, permission, statistik, event pengguna, likes, dan audit log.

Dashboard utama berada di `/dash` dan ditujukan untuk pengelolaan repository oleh pengguna yang sudah login. Modul administrasi saat ini dibatasi untuk grup `admin`.

## Stack

- PHP 8.2+
- CodeIgniter 4.7+
- CodeIgniter Shield 1.3+
- MySQL/MariaDB dengan engine InnoDB
- PHPUnit 10 untuk test

## Modul yang Sudah Berjalan

### Autentikasi dan Otorisasi

Autentikasi disediakan oleh CodeIgniter Shield. Route bawaan Shield seperti `/login`, `/register`, `/logout`, dan reset password didaftarkan melalui `service('auth')->routes($routes)`.

Grup yang tersedia:

- `superadmin`
- `admin`
- `developer`
- `user`
- `beta`

Pengguna baru masuk ke grup default `user`. Route dashboard umum memakai filter `auth`, sedangkan modul admin di bawah `/dash` memakai filter `group:admin`.

### Dashboard

Route: `/dash`

Dashboard menampilkan halaman awal repository dengan konfigurasi judul situs dari `Config\Site` atau nilai yang disimpan melalui settings.

### Settings

Route: `/dash/settings`

Modul settings menyimpan konfigurasi situs melalui layanan `setting()`:

- `Site.siteTitle`
- `Site.siteTagline`
- `Site.siteDesc`
- `Site.siteLogo`
- `Site.siteFavicon`

### Collections

Route utama: `/dash/collections`

Modul collections mengelola wadah atau hierarki repository. Collection mendukung parent-child melalui `parent_id`, slug unik otomatis, visibility, deskripsi, dan urutan tampil.

Operasi yang tersedia:

- List collection
- Create collection
- Edit collection
- Delete collection

Visibility yang valid:

- `private`
- `internal`
- `public`

### Items

Route utama: `/dash/items`

Modul items mengelola entri repository di dalam collection. Setiap item memiliki ULID, collection, uploader, judul, tipe item, tanggal, status, creator, dan ruang metadata JSON.

Operasi yang tersedia:

- List item dengan pagination 20 data per halaman
- Create item
- View detail item
- Edit item
- Delete item

Status yang valid:

- `draft`
- `published`
- `archived`

Tipe item yang saat ini divalidasi oleh model:

- `file`

### Files

Route utama per item: `/dash/items/{item_id}/files`

Modul files mengelola berkas fisik untuk setiap item. File diunggah ke `writable/uploads/repository/YYYY/MM` dengan nama acak, sementara nama asli dan metadata file disimpan di database.

Operasi yang tersedia:

- List file milik item
- Upload file
- View file inline
- Edit metadata file
- Delete file dan berkas fisiknya

Jenis file yang valid:

- `original`
- `preview`
- `thumbnail`
- `attachment`

Metadata file yang disimpan:

- Nama asli file
- Nama tersimpan
- Disk penyimpanan
- Path relatif
- MIME type
- Ekstensi
- Ukuran file
- Checksum SHA-256
- Penanda file utama (`is_primary`)

Ukuran upload maksimum pada controller saat ini adalah 102400 KB.

## Skema Database Repository

Migrasi custom berada di `app/Database/Migrations`.

### Tabel Utama

`collections`

Menyimpan struktur koleksi repository. Mendukung nested collection melalui `parent_id`, slug unik, visibility, soft delete, timestamp, dan relasi `created_by` ke user Shield.

`items`

Menyimpan item repository. Terhubung ke `collections`, memiliki ULID unik, uploader, status, tanggal item, creator, metadata JSON, soft delete, dan timestamp.

`item_files`

Menyimpan metadata file fisik milik item. File fisik berada di folder writable, sedangkan metadata dan checksum berada di database.

### Klasifikasi

`tags`

Menyimpan tag reusable dengan `name` dan `slug` unik.

`item_tags`

Pivot many-to-many antara `items` dan `tags`.

### Akses dan Permission

`item_permissions`

Menyimpan permission berbasis group untuk item, termasuk `can_view` dan `can_download`.

### Statistik dan Interaksi

`item_counters`

Menyimpan agregat statistik per item:

- `view_count`
- `download_count`
- `like_count`

`item_events`

Menyimpan event interaksi pengguna, session, IP address, user agent, referer, dan waktu event.

Event yang valid:

- `view`
- `download`
- `like`
- `unlike`

`item_likes`

Menyimpan like per user per item. Primary key gabungan `item_id` dan `user_id` mencegah user menyukai item yang sama lebih dari sekali.

### Audit

`activity_logs`

Menyimpan aktivitas sistem atau audit trail, termasuk user, IP address, user agent, action, entity type, entity id, metadata JSON, dan waktu aktivitas.

### Relasi ke User Shield

Migrasi `AddUserForeignKeys` menambahkan relasi ke tabel users milik CodeIgniter Shield:

- `collections.created_by`
- `items.uploaded_by`
- `activity_logs.user_id`
- `item_events.user_id`
- `item_likes.user_id`

## Route Penting

| Method | Path | Nama Route | Keterangan |
| --- | --- | --- | --- |
| GET | `/` | - | Halaman publik |
| GET | `/dash` | `dashboard` | Dashboard setelah login |
| GET/POST | `/dash/settings` | `dashboard.settings.*` | Pengaturan situs |
| GET | `/dash/collections` | `dashboard.collections.index` | List collection |
| GET/POST | `/dash/collections/create`, `/dash/collections` | `dashboard.collections.*` | Create collection |
| GET/POST | `/dash/collections/{id}/edit`, `/dash/collections/{id}` | `dashboard.collections.*` | Edit collection |
| POST | `/dash/collections/{id}/delete` | `dashboard.collections.delete` | Delete collection |
| GET | `/dash/items` | `dashboard.items.index` | List item |
| GET/POST | `/dash/items/create`, `/dash/items` | `dashboard.items.*` | Create item |
| GET | `/dash/items/{id}` | `dashboard.items.show` | Detail item |
| GET/POST | `/dash/items/{id}/edit`, `/dash/items/{id}` | `dashboard.items.*` | Edit item |
| POST | `/dash/items/{id}/delete` | `dashboard.items.delete` | Delete item |
| GET | `/dash/items/{id}/files` | `dashboard.files.index` | List file item |
| GET/POST | `/dash/items/{id}/files/create`, `/dash/items/{id}/files` | `dashboard.files.*` | Upload file |
| GET | `/dash/files/{id}/view` | `dashboard.files.view` | View file inline |
| GET/POST | `/dash/files/{id}/edit`, `/dash/files/{id}` | `dashboard.files.*` | Edit metadata file |
| POST | `/dash/files/{id}/delete` | `dashboard.files.delete` | Delete file |

## Instalasi Lokal

1. Install dependency PHP.

   ```bash
   composer install
   ```

2. Salin file environment.

   ```bash
   cp env .env
   ```

   Di Windows PowerShell:

   ```powershell
   Copy-Item env .env
   ```

3. Atur konfigurasi utama di `.env`.

   ```ini
   CI_ENVIRONMENT = development
   app.baseURL = 'http://localhost:8080/'

   database.default.hostname = localhost
   database.default.database = emun
   database.default.username = root
   database.default.password =
   database.default.DBDriver = MySQLi
   ```

4. Jalankan migrasi.

   ```bash
   php spark migrate --all
   ```

   Gunakan `--all` agar migrasi dari CodeIgniter Shield ikut dijalankan bersama migrasi aplikasi.

5. Jalankan server development.

   ```bash
   php spark serve
   ```

6. Buka aplikasi di `http://localhost:8080`.

## Struktur Direktori Penting

```text
app/Config/Routes.php                 Route aplikasi dan Shield
app/Config/Site.php                   Default konfigurasi situs
app/Controllers/Dashboard/            Controller dashboard repository
app/Database/Migrations/              Migrasi skema repository
app/Models/                           Model collection, item, dan item file
app/Views/dashboard/                  View dashboard
public/assets/css/dashboard.css       Styling dashboard
public/assets/js/dashboard.js         Script dashboard
writable/uploads/                     Penyimpanan upload lokal
```

## Testing

Jalankan test dengan:

```bash
composer test
```

atau:

```bash
vendor/bin/phpunit
```

## Catatan Pengembangan

Beberapa skema sudah tersedia namun belum semuanya memiliki controller atau UI penuh. Area yang sudah disiapkan untuk pengembangan berikutnya:

- Manajemen tags dan relasi item-tags
- Permission item berbasis group
- Statistik view, download, dan like
- Event tracking item
- Audit log aktivitas
- Halaman publik repository selain halaman bawaan CodeIgniter
- Pengelolaan user dan group dari dashboard

## Lisensi

Proyek ini mengikuti lisensi CodeIgniter app starter, yaitu MIT.
