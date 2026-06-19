# MySQL, MariaDB, dan Pelajaran Penting untuk RFC Multi-Driver Emun

## Latar Belakang

Selama pengembangan Emun, seluruh pengujian dilakukan menggunakan:

```text
MySQL 8.0.36 Community Server
```

Setelah fase MVP selesai, dilakukan pengujian kompatibilitas dengan lingkungan yang lebih umum digunakan pengguna, yaitu shared hosting berbasis:

```text
MariaDB 10.6.x
```

Tujuan pengujian ini adalah memastikan bahwa Emun dapat berjalan pada berbagai jenis hosting tanpa perubahan kode aplikasi.

---

## Masalah Pertama: Unknown Collation

Saat mengimpor database hasil ekspor dari MySQL 8 ke MariaDB 10.6, muncul error:

```sql
#1273 - Unknown collation: 'utf8mb4_0900_ai_ci'
```

Contoh struktur tabel hasil dump:

```sql
CREATE TABLE `activity_logs` (
    ...
) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_0900_ai_ci;
```

### Penyebab

Collation:

```text
utf8mb4_0900_ai_ci
```

merupakan collation khusus MySQL 8 yang tidak tersedia pada MariaDB.

Masalah ini bukan berasal dari kode Emun, melainkan dari metadata yang dihasilkan oleh proses export database MySQL.

### Solusi

Ganti seluruh:

```text
utf8mb4_0900_ai_ci
```

menjadi:

```text
utf8mb4_unicode_ci
```

atau:

```text
utf8mb4_general_ci
```

sebelum melakukan import ke MariaDB.

---

## Masalah Kedua: Foreign Key Gagal Dibuat

Setelah proses import berhasil, muncul error saat membuat foreign key:

```sql
ALTER TABLE item_counters
ADD CONSTRAINT fk_item_counters_item
FOREIGN KEY (item_id)
REFERENCES items(id)
ON DELETE CASCADE
ON UPDATE CASCADE;
```

### Investigasi

Pemeriksaan melalui phpMyAdmin menunjukkan bahwa engine tabel tidak konsisten.

Contoh:

```text
items            MyISAM
collections      MyISAM
item_files       MyISAM
item_events      MyISAM

item_counters    InnoDB
item_likes       InnoDB
item_permissions InnoDB
```

### Penyebab

MySQL dan MariaDB hanya mengizinkan foreign key jika:

```text
Parent Table  = InnoDB
Child Table   = InnoDB
```

Karena tabel `items` menggunakan MyISAM sementara `item_counters` menggunakan InnoDB, maka foreign key tidak dapat dibuat.

### Solusi

Ubah seluruh tabel yang berelasi menjadi InnoDB:

```sql
ALTER TABLE collections ENGINE=InnoDB;
ALTER TABLE items ENGINE=InnoDB;
ALTER TABLE item_events ENGINE=InnoDB;
ALTER TABLE item_files ENGINE=InnoDB;
```

Kemudian jalankan kembali perintah foreign key.

---

## Apakah Ini Bug Emun?

Tidak.

Masalah ini tidak berasal dari:

* Controller
* Model
* Theme System
* Search Engine
* Business Logic

Masalah terjadi pada level:

```text
Database Engine
Database Dump
Database Import
```

atau dengan kata lain:

```text
Infrastructure Layer
```

bukan:

```text
Application Layer
```

---

## Pelajaran untuk Pengembangan Emun

Pengujian ini menghasilkan beberapa kesimpulan penting.

### 1. Migration Harus Tetap Menjaga Integritas Relasi

Emun menggunakan:

* Foreign Key
* Cascade Delete
* Relasi antar tabel

Karena itu penggunaan InnoDB tetap diperlukan pada lingkungan MySQL/MariaDB.

### 2. Database Dump Tidak Selalu Portabel

Database yang berjalan sempurna di:

```text
MySQL 8
```

belum tentu dapat langsung diimpor ke:

```text
MariaDB 10.x
```

tanpa penyesuaian collation dan engine.

### 3. Pengujian Terbaik Adalah Instalasi Bersih

Daripada menguji hasil export/import database, lebih baik melakukan:

```text
Install Baru
↓
Migration
↓
Seeder
↓
Testing Fitur
```

karena itulah proses yang akan dialami pengguna Emun.

---

## Dampak Terhadap RFC Multi-Driver

Pengujian ini memperkuat kebutuhan akan dukungan multi-driver database.

Target yang diusulkan:

### Stable

```text
MySQL 8.0+
MariaDB 10.6+
```

### Experimental

```text
PostgreSQL 15+
```

Untuk mencapai tujuan tersebut, migration Emun perlu diaudit agar:

* Mengurangi ketergantungan pada fitur khusus MySQL
* Meminimalkan penggunaan sintaks vendor-specific
* Tetap menjaga kompatibilitas foreign key dan relasi data

---

## Kesimpulan

Hasil pengujian menunjukkan bahwa fondasi aplikasi Emun relatif portabel dan tidak memiliki ketergantungan kuat pada MySQL pada level business logic.

Masalah yang ditemukan berasal dari:

* Collation MySQL 8
* Perbedaan engine tabel
* Karakteristik proses export/import database

Temuan ini menjadi salah satu dasar kuat untuk melanjutkan RFC Multi-Driver Database Support pada roadmap Emun.
