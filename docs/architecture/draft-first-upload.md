# Emun — Draft-first File Upload
## Development Contract

**Status:** Proposed — Implementation Baseline  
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

Informasi yang tidak dapat diperoleh tidak boleh dibuat-buat.

### 2.3 Create Draft Items

Setiap file yang berhasil disimpan menghasilkan satu Item.

Nilai awal:

| Field | Initial value |
|---|---|
| `title` | Nama file tanpa ekstensi, dirapikan |
| `collection_id` | `NULL` |
| `creator` | `NULL` |
| `item_type` | Hasil deteksi file |
| `metadata_schema` | `NULL` |
| `metadata` | `NULL` atau kosong sesuai representasi model |
| `item_date` | `NULL` |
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
- Creator.
- Item Date.
- Item Type jika diperlukan.
- Metadata Schema.
- Metadata.
- Manual Cover.

Collection dipilih dari Collection yang sudah tersedia dan dapat diakses pengguna.

Metadata fields ditampilkan berdasarkan Metadata Schema yang dipilih.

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
- `items.creator` dan `items.item_date` dapat kosong pada draft.
- `items.status` menggunakan nilai `draft`, `published`, atau `archived`.
- `metadata_schema` dan `metadata` tetap mengikuti struktur yang sudah ada.

Tidak mengubah atau menghapus data Item lama.

Setiap perubahan database harus memiliki migration yang dapat dijalankan dan diuji pada database yang didukung Emun.

## 4. File Storage Contract

File disimpan menggunakan mekanisme repository yang sudah ada:

`writable/uploads/repository/YYYY/mm/`

Ketentuan:

- File asli disimpan sebagai record `item_files` dengan `kind = original`.
- Thumbnail otomatis tetap menggunakan `kind = thumbnail`.
- Manual cover tetap menggunakan `kind = preview`.
- File tambahan tetap menggunakan `kind = attachment`.
- `stored_name` tidak menggunakan nama asli file.
- Checksum dihitung setelah file berhasil disimpan.
- File yang gagal dicatat ke database tidak boleh meninggalkan file yatim.
- Kegagalan pembuatan thumbnail tidak boleh menggagalkan penyimpanan file asli.

Tidak menggunakan temporary storage sebagai bagian dari alur normal Draft-first.

## 5. Upload Batch Contract

Setiap file diproses secara independen.

Urutan untuk setiap file:

1. Validate uploaded file.
2. Inspect file information.
3. Generate temporary title from original filename.
4. Determine item type.
5. Store original file.
6. Create Draft Item.
7. Create original `item_files` record.
8. Generate automatic thumbnail when supported.
9. Return the created Draft Item or file-specific error.

Implementasi harus menjaga konsistensi antara database Item, database File, dan filesystem.

Jika proses penyimpanan gagal di tengah jalan, lakukan cleanup terhadap record atau file yang sudah dibuat untuk file tersebut.

Jangan membatalkan hasil file lain yang sudah berhasil.

## 6. Security and Visibility Contract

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
- Reuse `ThumbnailGenerator`.
- Reuse mekanisme manual cover.
- Pertahankan route naming yang konsisten.
- Hindari Service, Entity, Helper, atau Library baru kecuali benar-benar diperlukan.

Jangan melakukan refactor besar terhadap arsitektur Collection, Item, File, dan Metadata sebagai bagian dari pekerjaan ini.

Pemisahan `item_type` dan `metadata_schema` merupakan pembahasan desain terpisah dan tidak menjadi prasyarat fitur upload Draft-first.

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