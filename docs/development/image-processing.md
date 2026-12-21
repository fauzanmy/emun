# Kontrak Pengembangan Image Processing dan Responsive Image Variants

> **Catatan:** dokumen ini adalah kontrak desain awal untuk pemrosesan gambar. Penyimpanan thumbnail kini mengikuti model asset di [Storage](../storage.md#5-thumbnail-assets): path acak tanpa ID item, tanpa fallback/migrasi file lama, dan visibilitas per asset.

**Proyek:** Emun – Simple Cloud Repository  
**Target versi:** v0.7.3  
**Status:** Kontrak implementasi  
**Platform acuan:** PHP shared hosting dengan GD sebagai engine wajib dan Imagick opsional

---

## 1. Tujuan

Mengembangkan pemrosesan gambar saat upload agar Emun menghasilkan tiga ukuran gambar responsif: Small, Medium, dan Large. Dimensi ketiga ukuran dapat diubah melalui Dashboard, sedangkan nama, jumlah, dan identitas ukuran tetap agar theme dapat meminta ukuran secara konsisten.

Pengembangan mempertahankan arsitektur penyimpanan Emun dan tidak mengubah file original.

## 2. Prinsip dan Batasan Utama

- Tidak menambahkan kolom atau tabel database.
- Tidak mengubah nilai `item_files.kind`; generated variants dan manual thumbnail tetap menggunakan `thumbnail`.
- Tidak mengubah atau menimpa file original maupun manual thumbnail source.
- Tidak mewajibkan Imagick atau aplikasi eksternal.
- GD merupakan engine dasar; Imagick bersifat opsional.
- Kegagalan image processing tidak boleh menggagalkan penyimpanan Item atau file original.
- Pemrosesan gambar dilakukan saat upload, bukan saat halaman frontend dibuka.
- Thumbnail publik disajikan sebagai file statis (disk lokal: `public/uploads/thumbnails/`; S3: URL publik); thumbnail non-publik lewat `media/{id}/{variant}`.
- Tidak menambahkan queue, worker, atau cron sebagai dependency.
- Tidak membuat migrasi atau fallback untuk generated thumbnail lama.

Database tetap menjadi sumber data utama. Informasi setiap generated variant disimpan pada JSON `item_files.metadata`.

## 3. Nama dan Identitas Variant

Jumlah dan nama variant bersifat tetap:

| Nama Dashboard | Key metadata | Suffix file | Default width | Default height | Crop |
|---|---|---|---:|---:|---|
| Small | `small` | `s` | 150 px | 150 px | Yes |
| Medium | `medium` | `m` | 480 px | 480 px | No |
| Large | `large` | `l` | 1024 px | 1024 px | No |

Ketentuan:

- Nama Small, Medium, dan Large tidak dapat diubah.
- Pengguna dapat mengubah width dan height setiap variant melalui Dashboard.
- Pengguna tetap dapat mengaktifkan atau menonaktifkan setiap variant.
- Crop merupakan perilaku tetap: Small menggunakan center crop; Medium dan Large mempertahankan rasio aspek.
- Batas input width dan height adalah 1–4096 px.
- Dimensi merupakan batas maksimum; sistem tidak melakukan upscale.
- Ukuran aktual hasil pemrosesan dicatat pada metadata.

## 4. Pengaturan Dashboard

Pengaturan tersedia pada `dash/settings#images`. Setiap variant menampilkan status enabled/disabled, width, height, metode resize, dan suffix nama file.

Pengaturan quality WebP, quality JPEG fallback, dan sharpening tetap tersedia.

Perubahan dimensi berlaku untuk upload berikutnya. Mengubah pengaturan tidak otomatis memproses ulang file yang sudah ada. Regenerasi massal tidak termasuk ruang lingkup versi ini.

## 5. Format dan Kualitas Output

WebP merupakan format utama dan JPEG merupakan fallback.

| Format | Default quality |
|---|---:|
| WebP | 85 |
| JPEG | 85 |

Ketentuan:

- Periksa kemampuan encoding WebP pada engine yang dipilih.
- Jika WebP tidak dapat dibuat, gunakan JPEG apabila encoder tersedia.
- Ekstensi dan MIME harus mengikuti format keluaran aktual.
- Quality dapat diatur melalui Dashboard pada rentang 1–100.
- Mild sharpening aktif secara default dan dapat dinonaktifkan. Sharpening hanya diterapkan pada variant yang benar-benar diperkecil; variant yang tetap berukuran asli (gambar sumber lebih kecil dari batas variant) tidak di-sharpen agar noise dan artefak JPEG tidak diperkuat.
- Kekuatan sharpening setara di kedua engine: Imagick memakai `sharpenImage(0, 0.35)`, GD memakai kernel ringan `[[0,-1,0],[-1,20,-1],[0,-1,0]]` dengan pembagi 16.
- Transparansi dipertahankan pada WebP. JPEG menggunakan latar putih untuk sumber transparan.

## 6. Engine Pemrosesan

### 6.1. GD

GD merupakan baseline dan fallback yang wajib didukung.

### 6.2. Imagick

Imagick boleh digunakan jika tersedia dan kompatibel. Imagick tidak menjadi dependency Composer wajib.

### 6.3. Pemilihan Engine

- Mode `auto` memilih Imagick jika tersedia dan kompatibel.
- Jika Imagick tidak tersedia, gunakan GD.
- Jika Imagick gagal dan fallback aktif, coba GD.
- Jika tidak ada engine yang dapat memproses gambar, generated variants gagal dengan aman.
- Original dan manual thumbnail source tetap tersimpan meskipun pemrosesan gagal.

Tidak boleh mengklaim Imagick selalu lebih cepat daripada GD tanpa benchmark dengan input dan output yang sama.

## 7. Sumber Gambar dan Prioritas

Sumber generated variants dipilih dengan urutan:

1. Manual thumbnail yang tersedia.
2. Primary original image.
3. Original image pertama sesuai urutan fallback deterministik uploader.

Manual thumbnail tetap menjadi master/source dan tidak boleh dihapus atau ditimpa ketika generated variants dibuat. Generated variants adalah file turunan; penghapusan atau regenerasinya tidak boleh menghapus manual source maupun original.

## 8. Penyimpanan dan Nama File Publik

### 8.1. Lokasi

Semua public variants baru disimpan berdasarkan tahun dan bulan pembuatan record file:

```text
public/uploads/thumbnails/YYYY/MM/
```

### 8.2. Pola Nama File

Pola nama file:

```text
{hash}-{suffix}.{extension}
```

Contoh:

```text
public/uploads/thumbnails/2026/12/
├── hashxxxx-s.webp
├── hashxxxx-m.webp
└── hashxxxx-l.webp
```

Suffix `s` untuk Small, `m` untuk Medium, dan `l` untuk Large. Hash merupakan identitas unik file hasil pemrosesan. Ekstensi mengikuti format keluaran aktual, misalnya `.webp` atau `.jpg`.

### 8.3. Database dan Storage

- Setiap generated variant memiliki record `item_files` dengan `kind = thumbnail`.
- `metadata.variant` berisi `small`, `medium`, atau `large`.
- `metadata.width` dan `metadata.height` berisi dimensi aktual.
- `metadata.format` dan `metadata.engine` mencatat format dan engine.
- `created_at` menjadi dasar direktori publik `YYYY/MM`.
- Path internal storage tetap dicatat pada kolom `path`.
- File publik merupakan salinan statis yang disinkronkan dari storage.

Tidak diperlukan query database atau pemrosesan gambar pada setiap request frontend.

## 9. Responsive Delivery

Theme menggunakan helper responsive image yang disediakan Emun.

- `src` menggunakan variant terbaik yang tersedia.
- `srcset` dibangun dari variant yang tersedia dan aktif.
- Descriptor `w` menggunakan lebar aktual pada metadata.
- Atribut HTML `width` dan `height` menggunakan dimensi aktual agar layout tidak bergeser (CLS).
- Jika variant tertentu tidak tersedia, gunakan variant lain yang tersedia.
- File publik disajikan langsung oleh web server.

## 10. Sinkronisasi dan Cleanup

Public thumbnail synchronization hanya memublikasikan variant untuk Item yang tidak soft-deleted, berstatus `published`, dan berada dalam Collection dengan visibility `public`.

Ketentuan cleanup:

- Variant yang dinonaktifkan tidak boleh tetap disajikan sebagai variant aktif setelah sinkronisasi selesai.
- Saat sumber berubah atau dihapus, generated variants terkait harus diperbarui atau dibersihkan.
- Manual source tidak boleh terhapus saat generated variants dibersihkan.
- Cleanup dibatasi pada direktori tahun/bulan dan prefix Item terkait.
- Jangan memindai seluruh root thumbnail untuk setiap request.
- Kegagalan cleanup tidak boleh menyebabkan original ikut terhapus.

## 11. Data Lama dan Kompatibilitas

Emun masih dalam tahap pengembangan dan belum memiliki pengguna produksi. Karena itu, versi ini tidak menyediakan backward compatibility untuk generated thumbnail lama.

- Path database lama dan file fisik lama dibiarkan apa adanya.
- Tidak ada migrasi file lama.
- Tidak ada fallback pembacaan generated variant dengan key atau struktur path lama.
- Kode baru hanya menghasilkan dan membaca variant dengan key `small`, `medium`, dan `large` serta pola nama publik baru.
- Tidak ada penghapusan otomatis terhadap seluruh file lama.

## 12. Keamanan dan Batas Resource

- MIME diperiksa berdasarkan isi file, bukan ekstensi dari nama klien.
- Format raster yang didukung: JPEG, PNG, dan WebP.
- GIF animasi tidak diproses pada versi ini.
- Batas dimensi sumber, jumlah pixel, dan estimasi memory harus diterapkan.
- Tidak melakukan upscale.
- Temporary files dan image resources harus dibersihkan pada jalur sukses maupun gagal.
- Path storage menggunakan abstraction storage Emun.
- Tidak menggunakan shell command atau binary eksternal.

## 13. Pengujian dan Acceptance Criteria

### 13.1. Unit Tests

- Default variant Small, Medium, dan Large.
- Default Medium adalah 480 × 480 px.
- Validasi width dan height 1–4096.
- Normalisasi konfigurasi dan enabled/disabled variant.
- Suffix publik `s`, `m`, dan `l`.
- Path publik menggunakan `YYYY/MM`.
- Metadata menyimpan dimensi aktual.
- Crop dan preserve aspect ratio.
- Tidak ada upscale.
- Format WebP dan JPEG fallback.
- Engine auto-selection dan fallback.

### 13.2. Integration Tests

- Upload gambar menghasilkan hanya variant yang aktif.
- Upload dokumen non-image tidak memicu image processing.
- Perubahan ukuran Dashboard digunakan untuk upload berikutnya.
- Manual thumbnail tetap menjadi sumber generated variants.
- Manual source dan original tidak terhapus saat cleanup.
- Kegagalan image processing tidak membatalkan original upload.
- Public sync hanya berlaku untuk Item published dalam Collection public.
- Unpublish, soft delete, atau Collection private membersihkan public variants.
- URL frontend sesuai dengan file publik yang dihasilkan.
- Original dan attachment access control tidak berubah.

### 13.3. Release Gate

v0.7.3 dinyatakan siap jika unit dan integration tests relevan lulus, test suite existing tidak mengalami regresi, PHP lint/static analysis lulus, skenario GD-only lulus, skenario Imagick-enabled lulus jika Imagick tersedia, tidak ada pemrosesan gambar pada request frontend, dan original serta manual thumbnail source tetap aman.

## 14. Di Luar Ruang Lingkup v0.7.3

- Mengubah nama atau menambah jumlah variant.
- Menambah custom variant selain Small, Medium, dan Large.
- Mengubah crop behavior melalui Dashboard.
- Regenerasi massal untuk file lama.
- Queue, worker, atau cron.
- AVIF atau format output tambahan.
- Focal point editor.
- CDN atau image proxy.
- Konversi GIF animasi.
- Perubahan kebijakan akses original dan attachment.

## 15. Keputusan Kontrak

Implementasi v0.7.3 menetapkan:

- Tiga variant tetap: Small, Medium, dan Large.
- Default ukuran: 150 × 150, 480 × 480, dan 1024 × 1024 px.
- Width dan height dapat diubah melalui `dash/settings#images` dengan batas 1–4096 px.
- Key metadata: `small`, `medium`, dan `large`.
- Suffix nama file publik: `-s`, `-m`, dan `-l`.
- WebP sebagai format utama dan JPEG sebagai fallback.
- GD sebagai baseline; Imagick opsional.
- Metadata variant disimpan pada JSON `item_files.metadata`.
- `item_files.kind` tidak berubah.
- Manual thumbnail tetap menjadi master/source.
- Pemrosesan dilakukan saat upload.
- Tidak ada migrasi atau backward compatibility untuk generated thumbnail lama.

**Dokumen ini menjadi acuan implementasi image processing Emun v0.7.3.**
