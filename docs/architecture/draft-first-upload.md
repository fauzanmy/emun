# Emun — Draft-first File Upload
## Development Contract

**Status:** Development contract — original proposal; current storage behavior is documented in [Storage and File Management](../storage.md).  
**Target:** Emun v0.2.0  
**Baseline:** Emun v0.1.0  
**Scope:** Dashboard Item Upload and Draft Management

---

## 1. Purpose

Mengembangkan proses pembuatan Item agar pengguna dapat mengunggah satu atau banyak file sekaligus tanpa harus mengisi seluruh informasi Item terlebih dahulu.

Prinsip utama:

**Upload first. Complete later. Publish when ready.**

Setiap file yang berhasil diunggah langsung dibuat menjadi satu Item berstatus `draft`.

Pengguna dapat melengkapi informasi Item kapan saja sebelum memublikasikannya.

## 2. Workflow Contract

### 2.1 Upload Files

- Pengguna dapat memilih satu atau banyak file sekaligus.
- Antarmuka mendukung file picker dan drag-and-drop.
- Setiap file diproses secara independen.
- Kegagalan satu file tidak boleh membatalkan file lain yang berhasil.
- Upload membutuhkan autentikasi dan otorisasi Dashboard.
- Validasi ukuran, ekstensi, dan MIME type dilakukan di server.
- Nama file asli dipertahankan sebagai `original_name`.
- Nama penyimpanan dibuat secara acak dan aman.

### 2.2 Inspect Files

Emun melakukan pemeriksaan terhadap setiap file yang diunggah.

Informasi yang diperoleh sejauh tersedia:

- Original filename.
- Filename tanpa ekstensi untuk judul sementara.
- MIME type.
- Extension.
- File size.
- Checksum.
- Informasi tambahan yang dapat diekstrak dari format file.

Deteksi `item_type` dilakukan berdasarkan MIME type dan pemetaan format yang didukung.

`item_type` and `metadata_schema` are separate fields with separate purposes:

- `item_type` identifies the digital object, such as `document`, `image`, `audio`, `video`, or `dataset`.
- `metadata_schema` identifies the metadata structure used to describe the Item.

Do not use metadata schema keys as `item_type` values.

Metadata schemas are dynamically discovered from:

```text
app/Schemas/          Built-in schemas (read-only)
writable/schemas/     Custom schemas
```

The built-in schema currently includes `general`. Additional schema keys depend on the available custom schema definitions. Do not maintain a hardcoded list of schema keys in the upload workflow.

Informasi yang tidak dapat diperoleh tidak boleh dibuat-buat.

### 2.3 Create Draft Items

Setiap file yang berhasil disimpan menghasilkan satu Item.

Nilai awal:

| Field | Initial value |
|---|---|
| `title` | Nama file tanpa ekstensi, dirapikan |
| `collection_id` | `NULL` |
| `item_type` | Hasil deteksi file |
| `metadata_schema` | `NULL` |
| `metadata` | `NULL` atau kosong sesuai representasi model |
| `status` | `draft` |

Title sementara dapat diedit oleh pengguna.

Collection tidak dibuat otomatis berdasarkan ekstensi atau MIME type.

Satu file menghasilkan satu Item. Pengelompokan file ke dalam Collection dilakukan oleh pengguna.

### 2.4 Upload Results

Setelah proses upload selesai, Emun menampilkan hasil batch.

Informasi minimum:

- Jumlah file yang diproses.
- Jumlah file berhasil.
- Jumlah file gagal.
- Daftar Draft Item yang berhasil dibuat.
- Informasi kesalahan untuk setiap file yang gagal.

Kegagalan satu file tidak boleh menghapus Item atau file lain yang sudah berhasil disimpan.

Pengguna dapat membuka Draft Item dari halaman hasil upload.

### 2.5 Complete Item

Pengguna dapat melengkapi Draft Item melalui halaman Edit Item.

Informasi yang dapat dilengkapi:

- Title.
- Collection.
- Item Type jika diperlukan.
- Metadata Schema.
- Metadata.
- Manual Cover.

Collection dipilih dari Collection yang sudah tersedia dan dapat diakses pengguna.

Metadata fields ditampilkan berdasarkan Metadata Schema yang dipilih.

Schema yang tersedia berasal dari schema aktif yang ditemukan oleh Metadata Schema System. Pengguna tidak boleh mengandalkan daftar schema yang ditulis secara statis di dalam workflow upload.

Pengguna dapat menyimpan perubahan tanpa harus memublikasikan Item.

### 2.6 Publish

Item hanya dapat dipublikasikan apabila seluruh informasi wajib terpenuhi.

Persyaratan minimum:

- Title tidak kosong.
- Collection valid dan dapat diakses.
- Status publikasi valid.
- Metadata memenuhi aturan skema apabila skema dipilih dan memiliki field wajib.

Validasi dilakukan di server, bukan hanya melalui HTML form atau JavaScript.

Draft yang belum lengkap tetap dapat disimpan sebagai draft.

## 3. Data and Database Contract

Arsitektur relasi tetap:

`Collection → Item → File → Metadata`

Tidak menambahkan tabel baru untuk batch upload atau temporary upload pada tahap ini.

Tabel `items` tetap menjadi sumber data utama Item.

Perubahan database hanya dilakukan apabila constraint yang ada menghalangi penyimpanan Draft Item.

Kebijakan yang direncanakan:

- `items.title` tetap memiliki nilai, menggunakan nama file sebagai judul sementara.
- `items.collection_id` harus dapat bernilai `NULL` untuk draft.
- `items.status` menggunakan nilai `draft`, `published`, atau `archived`.
- `metadata_schema` dan `metadata` mengikuti struktur metadata Item yang sudah ada. Draft hasil upload dapat belum memiliki schema maupun metadata.

Tidak mengubah atau menghapus data Item lama.

Setiap perubahan database harus memiliki migration yang dapat dijalankan dan diuji pada database yang didukung Emun.

## 4. File Storage Contract

File disimpan melalui storage abstraction dan disk yang dikonfigurasi. Disk default untuk upload baru ditentukan oleh `STORAGE_DEFAULT`; saat ini tersedia disk `local` dan `s3`. Setiap record `item_files` menyimpan nama disk dan relative path agar file dapat dibaca kembali dari backend yang sama.

Ketentuan implementasi saat ini:

- File asli disimpan sebagai record `item_files` dengan `kind = original`.
- Thumbnail otomatis dan manual cover sama-sama menggunakan `kind = thumbnail`.
- File tambahan menggunakan `kind = attachment`.
- Nilai `preview` bukan lagi file kind yang valid.
- Thumbnail manual dibedakan dari thumbnail otomatis melalui `metadata.source = manual`; thumbnail otomatis menggunakan `metadata.source = generated`.
- `stored_name` tidak menggunakan nama asli file.
- Checksum SHA-256 dihitung dan disimpan bersama record file.
- Kolom `item_files.metadata` menyimpan JSON metadata bila tersedia; untuk gambar yang didukung, metadata mencakup dimensi dan format.
- File yang gagal dicatat ke database tidak boleh meninggalkan file yatim.
- Kegagalan pembuatan thumbnail tidak boleh menggagalkan penyimpanan file asli.

Path relatif disusun berdasarkan kategori MIME dan tahun/bulan. Thumbnail otomatis disimpan di subdirektori `thumbnails/` dari direktori file sumber. Rincian format path dan konfigurasi disk dijelaskan di [Storage and File Management](../storage.md).

## 5. Upload Batch Contract

Setiap file diproses secara independen.

Urutan untuk setiap file:

1. Validate the uploaded file and detect its actual MIME type.
2. Inspect file information and calculate the checksum/metadata.
3. Generate a temporary title from the original filename.
4. Determine the digital-object `item_type`.
5. Create the Draft Item with `collection_id = NULL`, `metadata_schema = NULL`, and `status = draft`.
6. Store the original object and create its `item_files` record.
7. Generate an automatic thumbnail when supported.
8. If storing the original file fails, remove the Draft Item created for that file.
9. Return the created Draft Item or a file-specific error.

Implementasi harus menjaga konsistensi antara database Item, database File, dan filesystem.

Jika proses penyimpanan gagal di tengah jalan, lakukan cleanup terhadap record atau file yang sudah dibuat untuk file tersebut.

Jangan membatalkan hasil file lain yang sudah berhasil.

## 6. Security and Visibility Contract

Per-file access policy is stored on `item_files.access` for `original` and `attachment` only:

- `public` requires a published Item in a public Collection.
- `authenticated` requires those same visibility conditions and a logged-in user.
- `private` requires `files.access.private` plus permission to view the parent Item.
- Missing or invalid values are treated as private.

The `thumbnail` kind is decorative and is not governed by per-file access control. Its public delivery copy is synchronized only for a published Item in a public Collection.

- Upload hanya tersedia bagi pengguna yang berwenang.
- Validasi MIME type dilakukan di server.
- Jangan mempercayai ekstensi atau MIME type yang dikirim browser.
- Gunakan generated storage filename.
- Draft tidak boleh tampil di halaman repository publik.
- Draft tidak boleh dapat diunduh melalui endpoint publik.
- Draft tidak boleh muncul di pencarian publik.
- Endpoint publik tetap mensyaratkan Item `published` dan Collection `public`.
- Akses Dashboard terhadap draft mengikuti authorization yang berlaku.

## 7. Architecture Constraints

Pertahankan struktur MVC CodeIgniter 4 yang sudah digunakan.

Prioritas implementasi:

- Reuse `ItemModel`.
- Reuse `ItemFileModel`.
- Reuse mekanisme penyimpanan file yang sudah ada.
- Reuse `ThumbnailService`.
- Reuse mekanisme manual thumbnail (`ItemThumbnailManager`).
- Pertahankan route naming yang konsisten.
- Hindari Service, Entity, Helper, atau Library baru kecuali benar-benar diperlukan.

Metadata Schema System sudah menjadi bagian dari arsitektur metadata Item. Workflow Draft-first harus menggunakan pemisahan yang sudah berlaku:

- `item_type` untuk mengidentifikasi jenis objek digital.
- `metadata_schema` untuk menentukan struktur metadata.

Jangan mengembalikan fungsi ganda `item_type` sebagai pemilih metadata schema.

Pekerjaan Draft-first tidak memerlukan redesign terhadap arsitektur Collection, Item, File, dan Metadata.

## 8. Implementation Scope

Pekerjaan dibagi menjadi tahapan:

1. Audit migration dan database constraints.
2. Penyesuaian validasi Item untuk Draft.
3. Penyesuaian nullable database jika diperlukan.
4. Implementasi multiple file upload.
5. Implementasi per-file inspection dan Draft creation.
6. Implementasi upload result page.
7. Penyempurnaan Edit Draft.
8. Implementasi Publish validation.
9. Pengujian keamanan, konsistensi file, dan akses publik.

Setiap tahap harus diuji sebelum melanjutkan tahap berikutnya.

## 9. Acceptance Criteria

Fitur dianggap memenuhi kontrak apabila:

- Pengguna dapat mengunggah satu file.
- Pengguna dapat mengunggah banyak file sekaligus.
- Setiap file sukses menghasilkan satu Draft Item.
- Title awal diambil dari nama file tanpa ekstensi.
- Collection tidak dibuat otomatis dan boleh kosong pada draft.
- File gagal tidak membatalkan file lain yang sukses.
- Pengguna dapat membuka dan melengkapi Draft Item.
- Draft dapat disimpan berulang kali.
- Publish ditolak jika Title atau Collection belum valid.
- Publish berhasil jika seluruh persyaratan terpenuhi.
- Draft tidak dapat diakses melalui endpoint publik.
- Thumbnail otomatis tetap berfungsi.
- Manual cover tetap berfungsi.
- Tidak ada file yatim akibat kegagalan proses penyimpanan.
- Tidak ada perubahan struktur database yang tidak diperlukan.

---

**Development principle:** Preserve the stable Emun architecture. Improve the upload workflow without introducing unnecessary complexity.