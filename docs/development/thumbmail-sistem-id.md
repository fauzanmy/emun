# Kontrak Pengembangan Thumbnail, Item Cover, Ikon, dan OG Image

**Proyek:** Emun – Simple Cloud Repository  
**Status:** Kesepakatan pengembangan sebelum implementasi  
**Platform acuan:** PHP shared hosting dengan konfigurasi standar

---

## 1. Tujuan

Mengembangkan dukungan visual untuk Item di Emun, meliputi:

1. Thumbnail otomatis dari file asli.
2. Cover manual untuk Item, khususnya buku dan dokumen.
3. Ikon berdasarkan Item Type.
4. Open Graph (OG) Image untuk kebutuhan preview ketika URL Item dibagikan ke media sosial atau aplikasi pesan.

Pengembangan harus mempertahankan arsitektur dan sistem penyimpanan Emun yang sudah ada.

## 2. Prinsip dan Batasan Utama

- Tidak menambahkan kolom database.
- Tidak menambahkan tabel database.
- Tidak mengubah struktur relasi Collection → Item → File → Metadata.
- Tidak mengubah atau menimpa file asli.
- Tidak mewajibkan ekstensi atau aplikasi tambahan yang lazimnya tidak tersedia di shared hosting.
- Tidak ada query database berulang untuk setiap Item.
- Tidak ada abstraksi atau sistem tambahan tanpa manfaat yang jelas.
- Tidak membuat ulang sistem pengelolaan file apabila sistem yang ada masih dapat dikembangkan.
- Kegagalan proses thumbnail atau OG Image tidak boleh menggagalkan penyimpanan Item maupun file asli.
- Proses gambar dilakukan hanya ketika dibutuhkan.
- Kegagalan pemrosesan gambar tidak boleh mengganggu fungsi utama repository.


**Database yang sudah ada tetap menjadi sumber data utama.** Thumbnail menggunakan mekanisme pencatatan file yang sudah tersedia. OG Image merupakan file turunan/cache dan tidak dicatat sebagai data permanen di database.

## 3. Pemisahan Item Type dan Metadata Schema

Keduanya memiliki fungsi berbeda dan tidak boleh dicampur.

### Item Type

Menentukan jenis objek Item dan menjadi dasar pemilihan ikon.

Jenis yang digunakan:

- `general`
- `document`
- `thesis`
- `book`
- `image`
- `audio`
- `video`
- `dataset`

### Metadata Schema

Menentukan struktur metadata dinamis yang digunakan oleh Item.

Contoh:

- `book`
- `thesis`
- `journal`
- `archive`
- `kitab`
- `report`

Metadata Schema tidak menentukan ikon.

Contoh:

| Item Type | Metadata Schema | Ikon |
|---|---|---|
| document | book | document |
| document | thesis | document |
| document | journal | document |
| image | photo | image |
| video | video | video |
| audio | general | audio |
| dataset | dataset | dataset |

Dengan demikian, buku dan tesis tetap menggunakan ikon dokumen karena keduanya memiliki Item Type `document`.

## 4. Thumbnail Otomatis

### 4.1. Ukuran

Ukuran maksimum thumbnail adalah **480 × 480 px**.

Ketentuan:

- Mempertahankan rasio aspek gambar asli.
- Tidak melakukan crop paksa menjadi persegi.
- Tidak memperbesar gambar yang lebih kecil dari batas maksimum.
- Orientasi gambar memperhatikan informasi EXIF apabila tersedia.

### 4.2. Format

Semua gambar turunan Emun menggunakan WebP sebagai format utama, dengan JPEG sebagai fallback.

Berlaku untuk:
- Thumbnail otomatis.
- OG Image.

Ketentuan:
- Periksa dukungan encoding WebP pada GD saat runtime.
- Jika WebP didukung:
  - Thumbnail menggunakan WebP, kualitas 80.
  - OG Image menggunakan WebP, kualitas 80.
- Jika WebP tidak didukung:
  - Thumbnail menggunakan JPEG, kualitas 85.
  - OG Image menggunakan JPEG, kualitas 85.
- Ekstensi file harus mengikuti format keluaran aktual.
- Format file gambar original tetap dipertahankan sebagaimana file yang diunggah pengguna.
- File original tidak dikonversi atau dimodifikasi.

Pemilihan format dilakukan otomatis berdasarkan kemampuan server. Tidak diperlukan pengaturan manual dari pengguna.

### 4.3. Sumber Thumbnail

Thumbnail dibuat dari file gambar asli yang tersimpan di repository.

Jika Item memiliki beberapa file asli, pemilihan sumber harus deterministik:

1. Prioritaskan file asli dengan `is_primary = 1`.
2. Jika tidak ada, gunakan aturan pemilihan yang ditetapkan setelah audit kode penyimpanan file.

Pemilihan sumber tidak boleh bergantung pada urutan hasil query yang tidak terjamin.

### 4.4. Kegagalan

Jika thumbnail gagal dibuat:

- File asli tetap disimpan.
- Item tetap berhasil disimpan.
- Tidak menampilkan error fatal.
- Item dapat menggunakan ikon berdasarkan Item Type sebagai fallback.

### 4.5. Tahapan Dukungan

Tahap pertama hanya mencakup gambar raster yang dapat diproses oleh GD.

Dukungan preview PDF dan video merupakan pengembangan lanjutan karena mungkin membutuhkan PDF renderer atau FFmpeg yang belum tentu tersedia pada shared hosting.

## 5. Cover Manual

Cover manual digunakan ketika pemilik Item ingin menentukan gambar representatif sendiri, misalnya sampul buku.

### 5.1. Lokasi Pengelolaan

Upload cover tersedia langsung pada:

- Form Item Create.
- Form Item Edit.

Cover tidak perlu diunggah melalui halaman Manage Files.

### 5.2. Prioritas Tampilan

Urutan gambar representatif Item:

1. Cover manual.
2. Thumbnail otomatis.
3. Ikon berdasarkan Item Type.

Cover manual dan thumbnail otomatis harus tetap menjadi dua file yang terpisah.

Menghapus cover manual tidak boleh menghapus thumbnail otomatis.

Jika cover manual dihapus, sistem otomatis menggunakan thumbnail apabila tersedia.

### 5.3. Penggantian Cover

Penggantian cover harus aman:

1. Simpan file cover baru terlebih dahulu.
2. Pastikan penyimpanan berhasil.
3. Setelah berhasil, baru hapus cover lama.
4. Jika penyimpanan cover baru gagal, cover lama harus tetap tersedia.

### 5.4. Proses Create dan Edit

Saat membuat Item:

- Item disimpan terlebih dahulu untuk memperoleh identitas Item.
- Upload cover dilakukan setelah Item berhasil dibuat.
- Jika upload cover gagal, Item tetap tersimpan.
- Pengguna dapat mencoba kembali melalui halaman Edit.

Saat mengedit Item, kegagalan upload cover baru tidak boleh menghilangkan cover lama.

## 6. Ikon Item

Ikon dipilih berdasarkan `item_type`, bukan `metadata_schema`.

### 6.1. Sumber Ikon

Ikon menggunakan SVG dari Bootstrap Icons yang disediakan oleh pengembang.

### 6.2. Mekanisme

Menggunakan SVG sprite dengan konsep:

`icons/sprite.svg#document`

ID simbol mengikuti nilai Item Type.

Contoh:

| Item Type | Symbol ID |
|---|---|
| document | document |
| image | image |
| audio | audio |
| video | video |
| dataset | dataset |

Lokasi final SVG sprite mengikuti konvensi aset theme yang sudah digunakan Emun. Penentuannya dilakukan setelah audit struktur theme.

### 6.3. Fallback

Jika ikon tidak tersedia atau tidak dapat ditampilkan, gunakan fallback visual yang aman dan tidak menyebabkan tampilan Item rusak.

## 7. OG Image

OG Image merupakan gambar turunan untuk kebutuhan preview ketika URL Item dibagikan.

### 7.1. Ukuran

Ukuran keluaran: **1280 × 720 px (16:9)**.

### 7.2. Komposisi

OG Image memuat:

- Cover manual atau thumbnail otomatis.
- Judul Item.
- Metadata Item yang relevan.
- Branding global Emun.

Gambar cover atau thumbnail menggunakan prinsip `contain`, bukan crop paksa. Hal ini penting agar sampul buku dan dokumen dengan orientasi vertikal tetap terlihat utuh.

### 7.3. Branding Global

Pengaturan branding dilakukan melalui Settings.

Komponen branding yang direncanakan:

- Logo.
- Background image (opsional).
- Background color.
- Nama aplikasi atau brand.
- Tagline.

Gambar logo dan background diunggah melalui Settings, bukan melalui Theme Manager.

### 7.4. Tanggung Jawab Theme

- Pengaturan branding bersifat global.
- Komposisi dan layout OG Image menjadi tanggung jawab theme aktif.
- Theme menentukan bagaimana gambar, judul, metadata, dan branding disusun.
- Theme menyediakan metadata `og:title`, `og:description`, dan `og:image` pada bagian head.

Dengan demikian, setiap theme dapat memiliki desain OG Image sendiri tanpa membuat pengaturan branding terpisah untuk setiap theme.

## 8. Penyimpanan File Turunan

### 8.1. Prinsip

File asli, thumbnail, dan OG Image memiliki fungsi serta siklus hidup berbeda.

Gambaran konseptual:

```text
item-files/
├── original/
│   └── document.pdf
│
├── thumbnail/
│   └── image.webp
│
└── og/
    └── image.webp
```

Struktur di atas merupakan gambaran berdasarkan jenis file, bukan keputusan untuk mengganti struktur penyimpanan aktual Emun.

Implementasi harus mempertahankan konvensi penyimpanan yang sudah digunakan, termasuk struktur direktori dan mekanisme path yang ada.

### 8.2. Pencatatan Database

| Jenis file | Dicatat di database |
|---|---|
| Original | Ya |
| Thumbnail otomatis | Ya, menggunakan mekanisme `item_files` yang sudah ada |
| Cover manual | Ya, menggunakan mekanisme file yang sudah ada |
| OG Image | Tidak |

Tidak boleh membuat jenis pencatatan atau kolom baru khusus untuk OG Image.

### 8.3. Identitas Path OG Image

Path OG Image harus dibangun menggunakan identitas Item yang stabil, misalnya Item ID.

Jangan menggunakan judul atau slug sebagai identitas utama file karena keduanya dapat berubah.

OG Image tidak perlu memiliki riwayat atau catatan permanen di database.

## 9. Siklus Hidup dan Regenerasi

### Thumbnail

Thumbnail perlu diperbarui apabila sumber gambar asli yang digunakan berubah atau diganti.

### Cover Manual

- Cover baru menggantikan cover lama hanya setelah upload berhasil.
- Penghapusan cover manual mengaktifkan thumbnail otomatis jika tersedia.

### OG Image

OG Image diperlakukan sebagai cache yang dapat dibuat ulang.

Kondisi regenerasi:

- Thumbnail atau cover representatif berubah.
- Judul atau metadata yang ditampilkan berubah.
- Branding global berubah.
- Theme atau layout OG berubah.
- File OG Image belum tersedia.

Jika Item dihapus, file OG Image terkait juga harus dibersihkan.

Jika file OG Image hilang, sistem dapat membuatnya kembali ketika diperlukan.

Tidak diperlukan pencatatan riwayat OG Image di database.

## 10. Kompatibilitas Shared Hosting

Shared hosting menjadi lingkungan acuan utama.

### Persyaratan

- PHP GD sebagai image processor utama.
- Deteksi dukungan format dan fungsi GD saat runtime.
- WebP digunakan hanya jika tersedia.
- JPEG menjadi fallback.
- Tidak mewajibkan Imagick.
- Tidak mewajibkan FFmpeg.
- Tidak mewajibkan aplikasi sistem tambahan untuk fitur tahap pertama.

Jika kemampuan server tidak mencukupi, Emun tetap harus dapat menjalankan fungsi inti repository.

Pemrosesan gambar merupakan fitur tambahan yang boleh gagal secara terkontrol tanpa mengganggu upload file asli dan penyimpanan Item.

## 11. Keamanan dan Akses File

Implementasi harus mempertahankan aturan akses Emun.

- File asli tidak boleh menjadi dapat diakses publik hanya karena thumbnail atau OG Image tersedia.
- Endpoint thumbnail dan OG Image harus memeriksa hak akses terhadap Item dan Collection.
- Item publik hanya dapat ditampilkan sesuai aturan visibilitas yang sudah berlaku.
- Item draft atau privat tidak boleh membocorkan gambar melalui endpoint publik.
- Preview dashboard untuk Item yang belum dipublikasikan harus tetap melalui mekanisme autentikasi yang sesuai.
- File turunan tidak boleh membuka akses langsung ke direktori penyimpanan internal.

## 12. Ruang Lingkup yang Tidak Termasuk

Hal-hal berikut tidak termasuk implementasi tahap pertama:

- Penambahan kolom atau tabel database.
- Pengembangan Metadata Schema Manager.
- Sistem pengolahan gambar berbasis Imagick.
- Pembuatan thumbnail PDF.
- Pembuatan preview video.
- Integrasi FFmpeg.
- Sistem riwayat atau versi OG Image.
- Perombakan sistem penyimpanan file secara keseluruhan.
- Perubahan arsitektur utama Emun.

## 13. Tahapan Implementasi

Pengerjaan dilakukan secara bertahap.

### Tahap 1 — Audit Kode

Memeriksa:

- ItemModel.
- ItemFileModel.
- ItemController.
- FileController.
- DownloadController.
- Routes.
- Form Item Create dan Edit.
- Sistem penyimpanan file.
- Theme helper dan struktur aset theme.
- Settings dan pengelolaan upload gambar.

Hasilnya berupa pemetaan integrasi berdasarkan kode aktual.

### Tahap 2 — Infrastruktur Thumbnail

Mengembangkan proses pembuatan thumbnail GD, penyimpanan, pencatatan melalui mekanisme yang sudah ada, dan fallback.

### Tahap 3 — Cover Manual

Mengintegrasikan upload, penggantian, penghapusan, dan prioritas cover pada Item Create/Edit.

### Tahap 4 — Ikon Item

Mengintegrasikan SVG sprite berdasarkan Item Type.

### Tahap 5 — OG Branding dan OG Image

Mengembangkan pengaturan branding global, generator OG Image, cache, serta integrasi metadata pada theme.

### Tahap 6 — Pengujian

Memastikan seluruh fungsi bekerja pada kondisi shared hosting yang menjadi acuan, termasuk fallback ketika fitur pemrosesan gambar tidak tersedia.

## 14. Kriteria Penerimaan

Pengembangan dinyatakan sesuai kontrak apabila:

- [ ] Tidak ada perubahan skema database.
- [ ] File asli tidak pernah dimodifikasi oleh proses thumbnail.
- [ ] Thumbnail memiliki batas maksimum 480 × 480 px dan mempertahankan rasio.
- [ ] WebP dan JPEG fallback bekerja sesuai kemampuan GD.
- [ ] Kegagalan thumbnail tidak menggagalkan upload file asli.
- [ ] Cover manual tersedia pada form Create dan Edit.
- [ ] Cover manual memiliki prioritas di atas thumbnail otomatis.
- [ ] Penggantian cover gagal tidak menghapus cover lama.
- [ ] Penghapusan cover manual mengaktifkan thumbnail otomatis jika tersedia.
- [ ] Ikon mengikuti Item Type, bukan Metadata Schema.
- [ ] OG Image berukuran 1280 × 720 px.
- [ ] Cover vertikal tidak dipotong dalam komposisi OG Image.
- [ ] Branding dikelola melalui Settings.
- [ ] Layout OG Image dikelola oleh theme aktif.
- [ ] OG Image tidak dicatat dalam database.
- [ ] OG Image dapat dibuat ulang ketika cache tidak tersedia atau sudah tidak sesuai.
- [ ] Akses thumbnail dan OG Image mengikuti aturan visibilitas Item dan Collection.
- [ ] Fungsi inti Emun tetap berjalan ketika pemrosesan gambar tidak tersedia.

---

## 15. Ketentuan Perubahan Kontrak

Dokumen ini menjadi acuan implementasi.

Setiap kebutuhan baru atau perubahan keputusan yang berdampak pada:

- Database.
- Struktur penyimpanan.
- Arsitektur.
- Kompatibilitas shared hosting.
- Mekanisme akses file.

harus dibahas dan disepakati terlebih dahulu sebelum diterapkan.

**Prinsip akhir: Emun harus tetap sederhana, kompatibel dengan shared hosting, dan tidak menambah kompleksitas yang tidak diperlukan.**