# Data Dictionary Database LogistikKu

Dokumen ini mencatat kontrak skema yang dibentuk oleh seluruh **44 source migration**, termasuk Supplier, Multi-Gudang berhierarki WMS 3-Tier (`warehouses.tipe_gudang`, lokasi rak `zone`, `rack_location`, `bin_code`), pelaku transaksi, harga beli, transfer, reversal, biaya, referensi dokumen, modul pengadaan (Purchase Order & Goods Receipt dengan `receipt_token` dan jejak audit reversal), manajemen outbound webhook (`webhook_endpoints` & `webhook_deliveries`), serta tabel `personal_access_tokens` Laravel Sanctum. Audit **1 Desember 2026** membandingkan seluruh migration, model Eloquent, serta [`docs/database/erd.md`](database/erd.md), menjalankan seluruh 44 migration pada SQLite kosong, dan memverifikasi skema terkait pada database MySQL lokal `db_logistik`. Kondisi fisik dan data database deployment produksi tetap harus diverifikasi terpisah.

Source migration adalah sumber utama untuk tipe logis, nullable, default, PK, FK, indeks, dan referential action. Skema SQLite bersih digunakan untuk memverifikasi bahwa urutan migration benar-benar dapat dijalankan dan menghasilkan constraint yang dinyatakan. Perbedaan model atau keterbatasan verifikasi deployment dicatat secara eksplisit.

## Daftar isi

- [Cakupan dan legenda](#cakupan-dan-legenda)
- [Ringkasan relasi utama](#ringkasan-relasi-utama)
- [Tabel bisnis dan aplikasi](#tabel-bisnis-dan-aplikasi)
  - [`users`](#users)
  - [`suppliers`](#suppliers)
  - [`warehouses`](#warehouses)
  - [`warehouse_stocks`](#warehouse_stocks)
  - [`barang`](#barang)
  - [`stok_transactions`](#stok_transactions)
  - [`stok_transaction_actors`](#stok_transaction_actors)
  - [`stok_histories`](#stok_histories)
  - [`document_verifications`](#document_verifications)
  - [`document_verification_audits`](#document_verification_audits)
  - [`notifications`](#notifications)
  - [`stock_predictions`](#stock_predictions)
  - [`stock_prediction_notifications`](#stock_prediction_notifications)
  - [`stock_prediction_notification_reads`](#stock_prediction_notification_reads)
  - [`stock_prediction_processes`](#stock_prediction_processes)
  - [`purchase_orders`](#purchase_orders)
  - [`purchase_order_items`](#purchase_order_items)
  - [`purchase_order_status_histories`](#purchase_order_status_histories)
  - [`goods_receipts`](#goods_receipts)
  - [`goods_receipt_items`](#goods_receipt_items)
  - [`webhook_endpoints`](#webhook_endpoints)
  - [`webhook_deliveries`](#webhook_deliveries)
- [Tabel framework dan internal](#tabel-framework-dan-internal)
- [Ringkasan constraint dan referential action](#ringkasan-constraint-dan-referential-action)
- [Ketidaksesuaian hasil audit](#ketidaksesuaian-hasil-audit)
- [Rekonsiliasi dengan ERD](#rekonsiliasi-dengan-erd)

## Cakupan dan legenda

Hasil **44 migration** bersih memiliki **31 tabel dan 324 kolom**: **22 tabel bisnis/aplikasi dengan 272 kolom** serta **9 tabel framework/internal dengan 52 kolom** (termasuk `personal_access_tokens`). Terdapat **43 FK aktual** (15 `CASCADE`, 17 `SET NULL`, 11 `RESTRICT`). Engine, collation, perilaku `CHECK`, dan representasi fisik JSON/timestamp pada lingkungan produksi perlu diperiksa di target masing-masing.

| Istilah | Arti |
|---|---|
| PK | Primary key. |
| FK | Foreign key yang benar-benar ada sebagai constraint database. |
| UK | Unique key/index. |
| IDX | Index non-unique. |
| AI | `AUTO_INCREMENT`. |
| NN | `NOT NULL`. |
| `NULL` | Kolom boleh kosong; default `NULL` berarti database mengisi `NULL` bila nilai tidak diberikan. |
| Soft delete | Penghapusan logis melalui `deleted_at`; tidak menjalankan referential action FK. |
| Referensi logis | Nilai menunjuk entitas lain secara konvensi/aplikasi, tetapi **tanpa FK database**. |
| `RESTRICT` | Perubahan/penghapusan induk ditolak selama record anak masih merujuknya. |
| `CASCADE` | Penghapusan induk otomatis menghapus record anak. |
| `SET NULL` | Penghapusan induk mempertahankan anak dan mengosongkan FK nullable. |
| `—` pada default | Tidak ada klausa default; berbeda dari default eksplisit `NULL`. |

Tipe di bawah memakai bentuk MySQL/MariaDB yang diharapkan dari Laravel Schema Builder agar panjang dan signedness tetap eksplisit. Tipe logis `json` dapat direpresentasikan berbeda oleh versi database target; representasi fisiknya belum diverifikasi pada deployment saat audit ini.

## Ringkasan relasi utama

- Supplier dapat menjadi supplier utama banyak barang melalui `barang.supplier_id`, serta supplier asal banyak transaksi melalui `stok_transactions.supplier_id`. Keduanya nullable dan menjadi `NULL` ketika supplier dihapus permanen.
- Satu barang dapat memiliki banyak saldo gudang dan satu gudang dapat memiliki banyak saldo barang. `warehouse_stocks` menjadi tabel penghubung, dengan UK komposit (`barang_id`, `warehouse_id`) sehingga satu pasangan barang–gudang hanya memiliki satu saldo.
- `warehouse_stocks.stok` adalah saldo per gudang. `barang.stok` dipertahankan sebagai total seluruh gudang dan input prediksi. Migration menyediakan `GDG-UTAMA`, `GDG-A`, `GDG-B`, dan `GDG-C` serta menghubungkan transaksi lama ke gudang utama.
- `stok_transactions` adalah ledger utama mutasi operasional, transfer, dan reversal. Dua baris transfer memakai `transfer_group_uuid` yang sama; reversal menunjuk transaksi awal melalui `reversal_of_id`.
- `stok_transaction_actors` mencatat satu pelaku per transaksi. Penghapusan pengguna hanya mengosongkan `user_id`, sehingga histori tetap tersedia.
- Barang menjadi induk histori lama, prediksi, notifikasi prediksi, dan state proses prediksi. Sebagian besar relasi prediksi memakai `CASCADE` saat barang dihapus permanen.
- Pengguna memiliki dokumen verifikasi; verifikasi memiliki audit. Notifikasi Laravel ke pengguna bersifat polymorphic tanpa FK.
- `stock_prediction_processes.source_transaction_id` adalah referensi logis ke transaksi sumber, bukan FK. Integritasnya tidak dijaga database.
- `purchase_orders` menyimpan komitmen pesanan pengadaan barang ke supplier untuk gudang tujuan dengan status siklus hidup 7 tahap. Rincian item pesanan disimpan di `purchase_order_items`.
- `purchase_order_status_histories` mencatat kronologis audit trail perpindahan status PO, user penanggung jawab, stempel waktu, alasan penolakan/pembatalan, serta metadata.
- Dokumen penerimaan barang fisik di gudang dicatat secara mandiri melalui Berita Acara Penerimaan Barang (`goods_receipts` dan `goods_receipt_items`), yang mengupdate `purchase_order_items.jumlah_diterima`, menambah saldo fisik `warehouse_stocks`, dan membukukan mutasi masuk pada `stok_transactions`.
- Integrasi webhook keluar dikelola lewat `webhook_endpoints` (dibuat opsional oleh `users`, `SET NULL` saat user dihapus) dan setiap percobaan pengirimannya dicatat pada `webhook_deliveries` (terhubung nullable ke `webhook_endpoints` dan `purchase_orders` dengan `ON DELETE SET NULL`).

## Tabel bisnis dan aplikasi

### `users`

Fungsi: akun pengguna, peran aplikasi, pemilik dokumen, aktor analisis/audit, peminta proses, dan penerima notifikasi.

PK: `id` (AI). UK: `users_email_unique` (`email`). Soft delete: tidak.

| Kolom | Tipe | Null | Default | Kunci/referensi | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas pengguna. |
| `name` | `varchar(255)` | Tidak | — | — | Nama pengguna. |
| `email` | `varchar(255)` | Tidak | — | UK | Alamat login unik. |
| `role` | `varchar(255)` | Tidak | `'staff'` | — | Peran aplikasi. |
| `email_verified_at` | `timestamp` | Ya | `NULL` | — | Waktu verifikasi email. |
| `password` | `varchar(255)` | Tidak | — | — | Hash kata sandi. |
| `remember_token` | `varchar(100)` | Ya | `NULL` | — | Token remember-me. |
| `created_at` | `timestamp` | Ya | `NULL` | — | Waktu dibuat. |
| `updated_at` | `timestamp` | Ya | `NULL` | — | Waktu diperbarui. |

Aturan penting: model menyembunyikan `password`/`remember_token`, mencast password sebagai hash, dan menyediakan relasi langsung hanya ke dokumen; relasi lain tetap dijamin oleh FK database walaupun inverse Eloquent tidak seluruhnya tersedia.

### `suppliers`

Fungsi: master supplier aktif/nonaktif untuk supplier utama barang dan supplier asal mutasi stok.

PK: `id` (AI). UK: `suppliers_kode_supplier_unique` (`kode_supplier`). Soft delete: ya, `deleted_at`.

| Kolom | Tipe | Null | Default | Kunci/referensi | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas supplier. |
| `kode_supplier` | `varchar(255)` | Tidak | — | UK | Kode supplier unik. |
| `nama_supplier` | `varchar(255)` | Tidak | — | — | Nama supplier. |
| `contact_person` | `varchar(255)` | Ya | `NULL` | — | Narahubung. |
| `telepon` | `varchar(255)` | Ya | `NULL` | — | Nomor telepon. |
| `email` | `varchar(255)` | Ya | `NULL` | — | Email supplier; tidak unik. |
| `alamat` | `text` | Ya | `NULL` | — | Alamat supplier. |
| `is_active` | `tinyint(1)` | Tidak | `1` | — | Status aktif boolean. |
| `created_at` | `timestamp` | Ya | `NULL` | — | Waktu dibuat. |
| `updated_at` | `timestamp` | Ya | `NULL` | — | Waktu diperbarui. |
| `deleted_at` | `timestamp` | Ya | `NULL` | Soft delete | Waktu penghapusan logis. |

Aturan penting: soft delete tidak mengubah FK anak. Force delete mengubah `barang.supplier_id` dan `stok_transactions.supplier_id` menjadi `NULL` karena `ON DELETE SET NULL`.

### `warehouses`

Fungsi: master gudang aktif/nonaktif beserta hierarki operasional WMS 3-tier untuk penempatan saldo per barang.

PK: `id` (AI). UK: `warehouses_kode_gudang_unique` (`kode_gudang`). IDX: `warehouses_tipe_gudang_index` (`tipe_gudang`). Soft delete: ya, `deleted_at`.

| Kolom | Tipe | Null | Default | Kunci/referensi | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas gudang. |
| `kode_gudang` | `varchar(255)` | Tidak | — | UK | Kode gudang unik. |
| `nama_gudang` | `varchar(255)` | Tidak | — | — | Nama gudang. |
| `tipe_gudang` | `varchar(50)` | Ya | `NULL` | IDX | Klasifikasi hierarki WMS (`central_warehouse`, `regional_hub`, `operational_branch`). Default model: `operational_branch`. |
| `alamat` | `text` | Ya | `NULL` | — | Alamat gudang. |
| `keterangan` | `text` | Ya | `NULL` | — | Catatan fungsi dan operasional gudang. |
| `is_active` | `tinyint(1)` | Tidak | `1` | — | Status aktif boolean. |
| `created_at` | `timestamp` | Ya | `NULL` | — | Waktu dibuat. |
| `updated_at` | `timestamp` | Ya | `NULL` | — | Waktu diperbarui. |
| `deleted_at` | `timestamp` | Ya | `NULL` | Soft delete | Waktu penghapusan logis. |

Aturan penting: migration membuat gudang default `GDG-UTAMA`, `GDG-A`, `GDG-B`, dan `GDG-C` secara idempotent; pada operasional/seeder WMS tersedia 10 gudang aktif (`2` Central Warehouse, `3` Regional Distribution Hub, `5` Gudang Operasional/Cabang). Force delete gudang ditolak bila masih memiliki `warehouse_stocks` karena `ON DELETE RESTRICT`.

### `warehouse_stocks`

Fungsi: saldo dan ambang minimum suatu barang pada satu gudang.

PK: `id` (AI). UK: `warehouse_stocks_barang_id_warehouse_id_unique` (`barang_id`, `warehouse_id`). IDX implisit/pendukung FK: sisi kiri UK melayani `barang_id`; `warehouse_stocks_warehouse_id_foreign` (`warehouse_id`). Soft delete: tidak.

| Kolom | Tipe | Null | Default | Kunci/referensi | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas saldo gudang. |
| `barang_id` | `bigint(20) unsigned` | Tidak | — | FK → `barang.id`; delete/update `RESTRICT` | Barang pemilik saldo; bagian UK komposit. |
| `warehouse_id` | `bigint(20) unsigned` | Tidak | — | FK → `warehouses.id`; delete/update `RESTRICT` | Gudang penyimpan; bagian UK komposit. |
| `stok` | `int(10) unsigned` | Tidak | `0` | — | Saldo aktual di gudang; nonnegatif melalui tipe unsigned. |
| `stok_minimum` | `int(10) unsigned` | Tidak | `0` | — | Ambang stok minimum gudang; nonnegatif (digunakan dalam perhitungan dinamis `Barang::effectiveMinimumStock()`). |
| `zone` | `varchar(50)` | Ya | `NULL` | — | Zona fisik gudang (contoh: `Zona A`, `Cold Storage`). |
| `rack_location` | `varchar(100)` | Ya | `NULL` | — | Lokasi rak fisik di dalam gudang (contoh: `R-01-A`). |
| `bin_code` | `varchar(50)` | Ya | `NULL` | — | Kode bin/kompartemen penyimpanan (contoh: `BIN-102`). |
| `created_at` | `timestamp` | Ya | `NULL` | — | Waktu dibuat. |
| `updated_at` | `timestamp` | Ya | `NULL` | — | Waktu diperbarui. |

Aturan penting: pasangan barang–gudang wajib unik. Penghapusan permanen barang/gudang atau saldo yang masih direferensikan transaksi ditahan dengan `RESTRICT`.

### `barang`

Fungsi: master barang, stok total/legacy, supplier utama, atribut penyimpanan lama, dan input estimasi prediksi.

PK: `id` (AI). UK: `barang_kode_barang_unique` (`kode_barang`). IDX: `barang_supplier_id_foreign` (`supplier_id`). Soft delete: ya, `deleted_at`. Model menonaktifkan `updated_at` karena kolom tersebut tidak ada.

| Kolom | Tipe | Null | Default | Kunci/referensi | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas barang. |
| `supplier_id` | `bigint(20) unsigned` | Ya | `NULL` | FK → `suppliers.id`; delete `SET NULL`, update `RESTRICT` | Supplier utama opsional. |
| `kode_barang` | `varchar(255)` | Tidak | — | UK | Kode unik; model mencegah perubahan setelah tersimpan. |
| `nama_barang` | `varchar(255)` | Tidak | — | — | Nama barang. |
| `kategori` | `varchar(255)` | Tidak | — | — | Kategori aplikasi. |
| `stok` | `int(10) unsigned` | Tidak | `0` | CHECK `ck_barang_stok_nn` | **Stok total/legacy**, bukan saldo satu gudang; wajib `>= 0`. |
| `harga_beli` | `decimal(18,2)` | Ya | `NULL` | CHECK `ck_barang_harga_beli_nn` | Harga beli saat ini untuk valuasi; wajib `>= 0` bila terisi. |
| `daily_usage_estimate` | `decimal(10,2)` | Ya | `NULL` | — | Estimasi konsumsi harian. |
| `lead_time_days` | `smallint(5) unsigned` | Ya | `NULL` | — | Lead time pemasokan dalam hari. |
| `satuan` | `varchar(255)` | Tidak | — | — | Satuan barang. |
| `lokasi` | `varchar(255)` | Tidak | — | — | Lokasi legacy/deskriptif. |
| `foto_barang` | `varchar(255)` | Ya | `NULL` | — | Path foto barang. |
| `created_at` | `timestamp` | Ya | `NULL` | — | Waktu dibuat. |
| `deleted_at` | `timestamp` | Ya | `NULL` | Soft delete | Waktu penghapusan logis. |

Aturan penting: saldo per gudang berada di `warehouse_stocks`; `barang.stok` tetap menjadi agregat/legacy. Soft delete tidak memicu FK. Force delete ditolak bila masih ada transaksi/saldo karena FK `RESTRICT`; controller juga memeriksa dependensi bisnis lain sebelum force delete. Penghapusan file fisik `foto_barang` (saat edit foto atau force delete di Tong Sampah) dijaga oleh `Barang::deletePhotoIfUnreferenced()` agar file yang masih dipakai oleh SKU lain tidak ikut terhapus.

### `stok_transactions`

Fungsi: ledger mutasi stok masuk/keluar, transfer, reversal, supplier, saldo gudang, biaya historis, referensi dokumen, dan snapshot stok sebelum/sesudah.

PK: `id` (AI). IDX utama: FK barang/supplier/saldo/reversal/pengguna reversal; kombinasi barang/supplier dengan waktu dan jenis; `mutation_type`; `transfer_group_uuid`; serta `reference_number`. Soft delete: tidak.

| Kolom | Tipe | Null | Default | Kunci/referensi | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas transaksi. |
| `barang_id` | `bigint(20) unsigned` | Tidak | — | FK → `barang.id`; delete/update `RESTRICT` | Barang wajib; histori tidak boleh menjadi yatim. |
| `supplier_id` | `bigint(20) unsigned` | Ya | `NULL` | FK → `suppliers.id`; delete `SET NULL`, update `RESTRICT` | Snapshot supplier saat transaksi dibuat; `NULL` untuk barang tanpa supplier atau transaksi lama yang belum merekam snapshot. |
| `warehouse_stock_id` | `bigint(20) unsigned` | Ya | `NULL` | FK → `warehouse_stocks.id`; delete/update `RESTRICT` | Saldo gudang terkait; nullable untuk kompatibilitas data lama. |
| `jenis` | `enum('masuk','keluar')` | Tidak | — | — | Arah mutasi. |
| `mutation_type` | `varchar(24)` | Tidak | `'operational'` | IDX | Jenis proses: operasional, transfer, atau reversal. |
| `transfer_group_uuid` | `char(36)` | Ya | `NULL` | IDX | UUID yang memasangkan sisi keluar dan masuk pada satu transfer. |
| `reversal_of_id` | `bigint(20) unsigned` | Ya | `NULL` | FK → `stok_transactions.id`; delete `SET NULL` | Transaksi asli yang dibalik oleh baris ini. |
| `reversed_at` | `timestamp` | Ya | `NULL` | — | Waktu transaksi asli dinyatakan telah direversal. |
| `reversed_by` | `bigint(20) unsigned` | Ya | `NULL` | FK → `users.id`; delete `SET NULL` | Pengguna yang menjalankan reversal. |
| `jumlah` | `int(11)` | Tidak | — | CHECK `ck_stok_jumlah_pos` | Kuantitas mutasi, wajib `> 0`. |
| `unit_cost` | `decimal(18,2)` | Ya | `NULL` | — | Harga satuan yang dibekukan saat transaksi. |
| `unit_cost_source` | `varchar(32)` | Ya | `NULL` | — | Asal harga satuan, termasuk input atau backfill harga aktif. |
| `stok_sebelum` | `int(10) unsigned` | Ya | `NULL` | CHECK snapshot | Stok total legacy sebelum mutasi. |
| `stok_sesudah` | `int(10) unsigned` | Ya | `NULL` | CHECK snapshot | Stok total legacy sesudah mutasi. |
| `keterangan` | `text` | Ya | `NULL` | — | Catatan transaksi. |
| `reference_type` | `varchar(40)` | Ya | `NULL` | — | Jenis referensi seperti PO, invoice, atau surat jalan. |
| `reference_number` | `varchar(120)` | Ya | `NULL` | IDX | Nomor referensi transaksi. |
| `document_date` | `date` | Ya | `NULL` | — | Tanggal dokumen referensi. |
| `document_path` | `varchar(255)` | Ya | `NULL` | — | Path file bukti/referensi transaksi. |
| `created_at` | `timestamp` | Ya | `NULL` | — | Waktu transaksi dibuat. |
| `updated_at` | `timestamp` | Ya | `NULL` | — | Waktu diperbarui. |

Aturan penting: kedua snapshot harus sama-sama `NULL` atau terisi, nonnegatif, dan memenuhi matematika jenis transaksi. Operasi biasa memperbarui saldo gudang dan total barang; transfer membuat dua baris dengan UUID sama tanpa mengubah total; reversal membuat transaksi lawan dan tidak menghapus histori. Supplier, biaya, pelaku, dan referensi dibekukan untuk kebutuhan audit.

### `stok_transaction_actors`

Fungsi: menyimpan pengguna yang menjalankan transaksi stok tanpa membuat ledger bergantung pada keberadaan akun.

PK: `id` (AI). UK: `stok_transaction_actors_stok_transaction_id_unique` (`stok_transaction_id`). Soft delete: tidak.

| Kolom | Tipe | Null | Default | Kunci/referensi | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas record pelaku. |
| `stok_transaction_id` | `bigint(20) unsigned` | Tidak | — | UK, FK → `stok_transactions.id`; delete `CASCADE` | Tepat satu record pelaku per transaksi. |
| `user_id` | `bigint(20) unsigned` | Ya | `NULL` | FK → `users.id`; delete `SET NULL` | Pengguna pelaksana; tetap nullable jika akun dihapus. |
| `created_at` | `timestamp` | Ya | `NULL` | — | Waktu dibuat. |
| `updated_at` | `timestamp` | Ya | `NULL` | — | Waktu diperbarui. |

Aturan penting: penghapusan transaksi menghapus record aktor, tetapi penghapusan pengguna tidak menghapus histori transaksi.

### `stok_histories`

Fungsi: histori mutasi stok lama/alternatif yang masih memiliki model dan FK aktual.

PK: `id` (AI). IDX: `stok_histories_barang_id_foreign` (`barang_id`). Soft delete: tidak.

| Kolom | Tipe | Null | Default | Kunci/referensi | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas histori. |
| `barang_id` | `bigint(20) unsigned` | Tidak | — | FK → `barang.id`; delete `CASCADE`, update `RESTRICT` | Barang terkait. |
| `jenis` | `enum('masuk','keluar')` | Tidak | — | — | Arah mutasi. |
| `jumlah` | `int(11)` | Tidak | — | — | Kuantitas; tidak memiliki CHECK positif aktual. |
| `keterangan` | `varchar(255)` | Ya | `NULL` | — | Catatan. |
| `created_at` | `timestamp` | Ya | `NULL` | — | Waktu dibuat. |
| `updated_at` | `timestamp` | Ya | `NULL` | — | Waktu diperbarui. |

Aturan penting: berbeda dari ledger utama, tabel ini tidak memiliki supplier, gudang, snapshot, atau CHECK matematika. Penghapusan permanen barang menghapus histori ini secara cascade.

### `document_verifications`

Fungsi: dokumen yang diproses OCR, metadata hasil ekstraksi, skor, status proses, status keaslian, dan koreksi OCR.

PK: `id` (AI). IDX: (`user_id`, `created_at`), (`process_status`, `created_at`), (`authenticity_status`, `created_at`), serta index tunggal pada `document_number`, `document_date`, `purchase_order_number`, `sender`, `recipient`, `vehicle_number`, dan `ocr_corrected_by`. Soft delete: tidak.

| Kolom | Tipe | Null | Default | Kunci/referensi | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas verifikasi. |
| `user_id` | `bigint(20) unsigned` | Tidak | — | FK → `users.id`; delete `CASCADE`, update `RESTRICT` | Pengunggah/pemilik. |
| `document_type` | `varchar(30)` | Tidak | — | — | Jenis dokumen. |
| `original_filename` | `varchar(255)` | Tidak | — | — | Nama file asli. |
| `file_path` | `varchar(255)` | Tidak | — | — | Path penyimpanan. |
| `process_status` | `varchar(20)` | Tidak | `'menunggu'` | IDX komposit | Status proses OCR. |
| `authenticity_status` | `varchar(20)` | Ya | `NULL` | IDX komposit | Hasil keaslian setelah proses selesai. |
| `readability_score` | `tinyint(3) unsigned` | Tidak | `0` | — | Skor keterbacaan. |
| `completeness_score` | `tinyint(3) unsigned` | Tidak | `0` | — | Skor kelengkapan. |
| `authenticity_score` | `tinyint(3) unsigned` | Tidak | `50` | — | Skor keaslian. |
| `overall_score` | `tinyint(3) unsigned` | Tidak | `0` | — | Skor keseluruhan. |
| `message` | `text` | Tidak | — | — | Ringkasan hasil. |
| `analysis_details` | `json` | Tidak | — | — | Detail analisis JSON; tipe logis migration. |
| `extracted_metadata` | `json` | Ya | `NULL` | — | Metadata JSON hasil ekstraksi. |
| `error_message` | `text` | Ya | `NULL` | — | Pesan kegagalan. |
| `created_at` | `timestamp` | Ya | `NULL` | — | Waktu dibuat. |
| `updated_at` | `timestamp` | Ya | `NULL` | — | Waktu diperbarui. |
| `document_number` | `varchar(255)` | Ya | `NULL` | IDX | Nomor dokumen. |
| `document_date` | `date` | Ya | `NULL` | IDX | Tanggal dokumen. |
| `purchase_order_number` | `varchar(255)` | Ya | `NULL` | IDX | Nomor PO. |
| `sender` | `varchar(255)` | Ya | `NULL` | IDX | Pengirim. |
| `recipient` | `varchar(255)` | Ya | `NULL` | IDX | Penerima. |
| `vehicle_number` | `varchar(30)` | Ya | `NULL` | IDX | Nomor kendaraan. |
| `total_items` | `int(10) unsigned` | Ya | `NULL` | — | Jumlah item hasil OCR. |
| `ocr_raw_text` | `longtext` | Ya | `NULL` | — | Teks OCR mentah. |
| `ocr_corrected_at` | `timestamp` | Ya | `NULL` | — | Waktu koreksi OCR. |
| `ocr_corrected_by` | `bigint(20) unsigned` | Ya | `NULL` | FK → `users.id`; delete `SET NULL`, update `RESTRICT` | Korektor OCR. |
| `do_number` | `varchar(255)` | Ya | `NULL` | — | Nomor delivery order; tidak berindeks. |

Aturan penting: model membatasi `process_status` pada `menunggu`, `diproses`, `selesai`, atau `gagal`. `authenticity_status` hanya boleh terisi ketika proses selesai dan bernilai `asli`, `mencurigakan`, atau `palsu`. Aturan status ini berada di event model, bukan CHECK database.

### `document_verification_audits`

Fungsi: jejak append-only perubahan/proses verifikasi dokumen dengan idempotency key.

PK: `id` (AI). UK: `document_verification_audits_idempotency_key_unique` (`idempotency_key`). IDX: `verification_audit_timeline` (`document_verification_id`, `created_at`), (`event`, `created_at`), (`source`, `created_at`), serta FK index `user_id`. Soft delete: tidak; `updated_at` tidak ada.

| Kolom | Tipe | Null | Default | Kunci/referensi | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas audit. |
| `document_verification_id` | `bigint(20) unsigned` | Tidak | — | FK → `document_verifications.id`; delete `CASCADE`, update `RESTRICT` | Verifikasi induk. |
| `user_id` | `bigint(20) unsigned` | Ya | `NULL` | FK → `users.id`; delete `SET NULL`, update `RESTRICT` | Aktor opsional. |
| `event` | `varchar(60)` | Tidak | — | IDX komposit | Nama kejadian. |
| `source` | `varchar(20)` | Tidak | — | IDX komposit | Sumber kejadian. |
| `before_values` | `json` | Ya | `NULL` | — | JSON nilai sebelumnya. |
| `after_values` | `json` | Ya | `NULL` | — | JSON nilai sesudah. |
| `changed_fields` | `json` | Ya | `NULL` | — | JSON daftar perubahan. |
| `confidence` | `json` | Ya | `NULL` | — | JSON confidence. |
| `extraction_status` | `json` | Ya | `NULL` | — | JSON status ekstraksi. |
| `technical_metadata` | `json` | Ya | `NULL` | — | JSON metadata teknis. |
| `idempotency_key` | `varchar(191)` | Tidak | — | UK | Pencegah pencatatan audit ganda. |
| `created_at` | `timestamp` | Tidak | `current_timestamp()` | — | Waktu audit. |

### `notifications`

Fungsi: notifikasi database Laravel yang dipakai aplikasi, termasuk hasil verifikasi dokumen.

PK: `id` (UUID, bukan AI). IDX: `notifications_notifiable_type_notifiable_id_index` (`notifiable_type`, `notifiable_id`). Tidak ada FK dan tidak ada soft delete.

| Kolom | Tipe | Null | Default | Kunci/referensi | Keterangan |
|---|---|---:|---|---|---|
| `id` | `char(36)` | Tidak | — | PK | UUID notifikasi. |
| `type` | `varchar(255)` | Tidak | — | — | Class/jenis notifikasi. |
| `notifiable_type` | `varchar(255)` | Tidak | — | Referensi polymorphic logis, IDX | Tipe penerima. |
| `notifiable_id` | `bigint(20) unsigned` | Tidak | — | Referensi polymorphic logis, IDX | ID penerima; tanpa FK. |
| `data` | `text` | Tidak | — | Referensi payload logis | Payload JSON secara konvensi/cast Laravel; ID dokumen di dalam payload bukan FK. |
| `read_at` | `timestamp` | Ya | `NULL` | — | Waktu dibaca. |
| `created_at` | `timestamp` | Ya | `NULL` | — | Waktu dibuat. |
| `updated_at` | `timestamp` | Ya | `NULL` | — | Waktu diperbarui. |

### `stock_predictions`

Fungsi: snapshot hasil prediksi kebutuhan/restock barang pada waktu analisis tertentu.

PK: `id` (AI). UK: `uq_pred_barang_generation` (`barang_id`, `process_generation`). IDX: (`barang_id`, `analyzed_at`), (`status`, `analyzed_at`), dan `analyzed_by`. Soft delete: tidak.

| Kolom | Tipe | Null | Default | Kunci/referensi | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas prediksi. |
| `barang_id` | `bigint(20) unsigned` | Tidak | — | FK → `barang.id`; delete `CASCADE`, update `RESTRICT` | Barang yang dianalisis. |
| `analyzed_by` | `bigint(20) unsigned` | Ya | `NULL` | FK → `users.id`; delete `SET NULL`, update `RESTRICT` | Pengguna analis. |
| `process_generation` | `bigint(20) unsigned` | Ya | `NULL` | UK komposit | Generasi proses; nilai `NULL` dapat berulang menurut semantik unique MySQL. |
| `current_stock` | `int(10) unsigned` | Tidak | — | — | Snapshot stok saat analisis. |
| `predicted_30_day_need` | `decimal(12,2)` | Ya | `NULL` | — | Prediksi kebutuhan 30 hari. |
| `predicted_minimum_date` | `date` | Ya | `NULL` | — | Perkiraan tanggal menyentuh minimum. |
| `predicted_depletion_date` | `date` | Ya | `NULL` | — | Perkiraan tanggal habis. |
| `safety_stock` | `int(10) unsigned` | Ya | `NULL` | — | Safety stock. |
| `recommended_restock` | `int(10) unsigned` | Tidak | `0` | — | Rekomendasi restock. |
| `status` | `varchar(30)` | Tidak | — | IDX komposit | Status prediksi. |
| `method` | `varchar(30)` | Ya | `NULL` | — | Metode prediksi. |
| `analysis_status` | `varchar(40)` | Tidak | `'completed'` | — | Status analisis. |
| `metrics` | `json` | Ya | `NULL` | — | JSON metrik. |
| `input_summary` | `json` | Ya | `NULL` | — | JSON ringkasan input. |
| `analyzed_at` | `timestamp` | Tidak | — | — | Waktu analisis; wajib diberikan aplikasi menurut source migration. |
| `created_at` | `timestamp` | Ya | `NULL` | — | Waktu dibuat. |
| `updated_at` | `timestamp` | Ya | `NULL` | — | Waktu diperbarui. |

### `stock_prediction_notifications`

Fungsi: notifikasi bisnis yang dihasilkan oleh prediksi untuk kombinasi prediksi, barang, dan status.

PK: `id` (AI). UK: `prediction_notification_unique` (`stock_prediction_id`, `barang_id`, `status`). IDX: `stock_prediction_notifications_barang_id_foreign` (`barang_id`) dan (`read_at`, `created_at`). Soft delete: tidak.

| Kolom | Tipe | Null | Default | Kunci/referensi | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas notifikasi. |
| `stock_prediction_id` | `bigint(20) unsigned` | Tidak | — | FK → `stock_predictions.id`; delete `CASCADE`, update `RESTRICT`; UK | Prediksi sumber. |
| `barang_id` | `bigint(20) unsigned` | Tidak | — | FK → `barang.id`; delete `CASCADE`, update `RESTRICT`; UK | Barang subjek. |
| `status` | `varchar(30)` | Tidak | — | UK komposit | Status pemicu. |
| `read_at` | `timestamp` | Ya | `NULL` | IDX komposit | Status baca global/legacy. |
| `created_at` | `timestamp` | Ya | `NULL` | IDX komposit | Waktu dibuat. |
| `updated_at` | `timestamp` | Ya | `NULL` | — | Waktu diperbarui. |

Aturan penting: status baca per pengguna sekarang berada di `stock_prediction_notification_reads`; `read_at` di tabel ini masih dipertahankan sebagai field legacy/global.

### `stock_prediction_notification_reads`

Fungsi: status baca notifikasi prediksi per pengguna.

PK: `id` (AI). UK: `prediction_notification_user_unique` (`stock_prediction_notification_id`, `user_id`). IDX: `prediction_read_notification_fk`, `prediction_read_user_fk`, dan (`user_id`, `read_at`). Seluruhnya didefinisikan migration dan terbentuk pada migration bersih. Soft delete: tidak.

| Kolom | Tipe | Null | Default | Kunci/referensi | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas receipt. |
| `stock_prediction_notification_id` | `bigint(20) unsigned` | Tidak | — | FK → `stock_prediction_notifications.id`; delete `CASCADE`, update `RESTRICT`; UK | Notifikasi. |
| `user_id` | `bigint(20) unsigned` | Tidak | — | FK → `users.id`; delete `CASCADE`, update `RESTRICT`; UK, IDX komposit | Penerima. |
| `read_at` | `timestamp` | Ya | `NULL` | — | Waktu dibaca. |
| `created_at` | `timestamp` | Ya | `NULL` | — | Waktu dibuat. |
| `updated_at` | `timestamp` | Ya | `NULL` | — | Waktu diperbarui. |

### `stock_prediction_processes`

Fungsi: satu state proses prediksi aktif per barang, termasuk generasi, peminta, transaksi pemicu, hasil, dan error.

PK: `id` (AI). UK: `stock_prediction_processes_barang_id_unique` (`barang_id`). IDX: `requested_by`, `stock_prediction_id`, dan `idx_pred_process_status` (`status`, `updated_at`). Soft delete: tidak.

| Kolom | Tipe | Null | Default | Kunci/referensi | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas state proses. |
| `barang_id` | `bigint(20) unsigned` | Tidak | — | FK → `barang.id`; delete `CASCADE`, update `RESTRICT`; UK | Tepat maksimal satu state per barang. |
| `requested_by` | `bigint(20) unsigned` | Ya | `NULL` | FK → `users.id`; delete `SET NULL`, update `RESTRICT` | Peminta proses. |
| `status` | `varchar(20)` | Tidak | `'waiting'` | IDX komposit | State proses. |
| `generation` | `bigint(20) unsigned` | Tidak | `1` | — | Nomor generasi proses. |
| `source_transaction_id` | `bigint(20) unsigned` | Ya | `NULL` | **Referensi logis** → `stok_transactions.id`; tanpa FK/index | Transaksi pemicu. |
| `stock_prediction_id` | `bigint(20) unsigned` | Ya | `NULL` | FK → `stock_predictions.id`; delete `SET NULL`, update `RESTRICT` | Prediksi hasil. |
| `error_message` | `varchar(255)` | Ya | `NULL` | — | Pesan kegagalan. |
| `started_at` | `timestamp` | Ya | `NULL` | — | Waktu mulai. |
| `completed_at` | `timestamp` | Ya | `NULL` | — | Waktu selesai. |
| `created_at` | `timestamp` | Ya | `NULL` | — | Waktu dibuat. |
| `updated_at` | `timestamp` | Ya | `NULL` | IDX komposit | Waktu diperbarui. |

Aturan penting: status model adalah `waiting`, `processing`, `completed`, atau `failed`, tetapi tidak ada CHECK status di database. `stock_prediction_id` tidak unik, sehingga database mengizinkan banyak process menunjuk prediksi yang sama.

### `purchase_orders`

Fungsi: header dokumen Purchase Order (PO) pengadaan barang ke supplier untuk alokasi gudang fisik.

PK: `id` (AI). UK: `purchase_orders_nomor_po_unique` (`nomor_po`). IDX: `supplier_id`, `warehouse_id`, `created_by`, `approved_by`, `status`, serta komposit (`status`, `tanggal_pesan`), `idx_po_status_estimasi` (`status`, `estimasi_tiba`), `idx_po_supplier_status_tanggal` (`supplier_id`, `status`, `tanggal_pesan`), `idx_po_warehouse_status_tanggal` (`warehouse_id`, `status`, `tanggal_pesan`), dan `idx_po_tanggal_status_biaya` (`tanggal_pesan`, `status`, `total_biaya`). Soft delete: tidak.

| Kolom | Tipe | Null | Default | Kunci/referensi | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas Purchase Order. |
| `nomor_po` | `varchar(30)` | Tidak | — | UK | Nomor unik PO (`PO-YYYYMMDD-XXXX`). |
| `supplier_id` | `bigint(20) unsigned` | Tidak | — | FK → `suppliers.id`; delete `RESTRICT`, update `RESTRICT`; IDX, IDX komposit | Rekanan supplier tujuan pemesanan. |
| `warehouse_id` | `bigint(20) unsigned` | Tidak | — | FK → `warehouses.id`; delete `RESTRICT`, update `RESTRICT`; IDX, IDX komposit | Gudang tujuan alokasi fisik barang. |
| `status` | `varchar(30)` | Tidak | `'draft'` | IDX, IDX komposit | Status siklus hidup PO. |
| `tanggal_pesan` | `date` | Tidak | — | IDX komposit | Tanggal penerbitan PO. |
| `estimasi_tiba` | `date` | Ya | `NULL` | IDX komposit | Perkiraan tanggal kedatangan barang. |
| `total_biaya` | `decimal(15,2)` | Tidak | `0.00` | IDX komposit | Total akumulasi biaya PO. |
| `catatan` | `text` | Ya | `NULL` | — | Catatan operasional PO. |
| `created_by` | `bigint(20) unsigned` | Tidak | — | FK → `users.id`; delete `RESTRICT`, update `RESTRICT`; IDX | Pembuat PO. |
| `approved_by` | `bigint(20) unsigned` | Ya | `NULL` | FK → `users.id`; delete `SET NULL`, update `RESTRICT`; IDX | Penyetuju PO (Admin/Manager). |
| `created_at` | `timestamp` | Ya | `NULL` | — | Waktu dibuat. |
| `updated_at` | `timestamp` | Ya | `NULL` | — | Waktu diperbarui. |

### `purchase_order_items`

Fungsi: rincian baris barang yang dipesan dalam Purchase Order beserta progres kuantitas fisik yang telah diterima.

PK: `id` (AI). IDX: `purchase_order_id`, `barang_id`, serta komposit `idx_poi_po_barang` (`purchase_order_id`, `barang_id`) dan `idx_poi_po_fulfillment` (`purchase_order_id`, `jumlah_pesan`, `jumlah_diterima`). Soft delete: tidak.

| Kolom | Tipe | Null | Default | Kunci/referensi | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas item pesanan. |
| `purchase_order_id` | `bigint(20) unsigned` | Tidak | — | FK → `purchase_orders.id`; delete `CASCADE`, update `RESTRICT`; IDX, IDX komposit | Induk Purchase Order. |
| `barang_id` | `bigint(20) unsigned` | Tidak | — | FK → `barang.id`; delete `RESTRICT`, update `RESTRICT`; IDX, IDX komposit | Barang yang dipesan. |
| `jumlah_pesan` | `int(10) unsigned` | Tidak | — | IDX komposit | Kuantitas barang yang dipesan (> 0). |
| `jumlah_diterima` | `int(10) unsigned` | Tidak | `0` | IDX komposit | Kuantitas kumulatif barang yang telah diterima fisik. |
| `harga_satuan` | `decimal(15,2)` | Tidak | `0.00` | — | Harga kesepakatan per unit. |
| `subtotal` | `decimal(15,2)` | Tidak | `0.00` | — | Subtotal biaya (`jumlah_pesan * harga_satuan`). |
| `created_at` | `timestamp` | Ya | `NULL` | — | Waktu dibuat. |
| `updated_at` | `timestamp` | Ya | `NULL` | — | Waktu diperbarui. |

### `purchase_order_status_histories`

Fungsi: jejak audit kronologis perpindahan status Purchase Order (audit trail).

PK: `id` (AI). IDX: `to_status`, `purchase_order_id`, `user_id`, dan komposit (`purchase_order_id`, `created_at`). Soft delete: tidak.

| Kolom | Tipe | Null | Default | Kunci/referensi | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas jejak status. |
| `purchase_order_id` | `bigint(20) unsigned` | Tidak | — | FK → `purchase_orders.id`; delete `CASCADE`, update `RESTRICT`; IDX, IDX komposit | Purchase Order terkait. |
| `from_status` | `varchar(30)` | Ya | `NULL` | — | Status asal sebelum transisi. |
| `to_status` | `varchar(30)` | Tidak | — | IDX | Status baru setelah transisi. |
| `user_id` | `bigint(20) unsigned` | Ya | `NULL` | FK → `users.id`; delete `SET NULL`, update `RESTRICT`; IDX | Aktor yang melakukan aksi transisi status. |
| `reason` | `text` | Ya | `NULL` | — | Catatan/alasan penolakan atau pembatalan. |
| `metadata` | `json` | Ya | `NULL` | — | Metadata tambahan transisi (IP, user agent, dll). |
| `created_at` | `timestamp` | Ya | `NULL` | IDX komposit | Waktu pencatatan mutasi status. |
| `updated_at` | `timestamp` | Ya | `NULL` | — | Waktu pembaruan. |

### `goods_receipts`

Fungsi: dokumen Berita Acara Penerimaan Barang fisik (Goods Receipt Note / GRN) di gudang.

PK: `id` (AI). UK: `goods_receipts_nomor_grn_unique` (`nomor_grn`), `uq_grn_receipt_token` (`receipt_token`). IDX: `purchase_order_id`, `warehouse_id`, `received_by`, `idx_grn_reversed_by` (`reversed_by`), `idx_grn_surat_jalan` (`nomor_surat_jalan`), serta komposit (`purchase_order_id`, `tanggal_terima`) dan `idx_grn_po_surat_jalan` (`purchase_order_id`, `nomor_surat_jalan`). Soft delete: ya, `deleted_at`.

| Kolom | Tipe | Null | Default | Kunci/referensi | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas dokumen penerimaan fisik. |
| `nomor_grn` | `varchar(30)` | Tidak | — | UK | Nomor unik GRN (`GRN-YYYYMMDD-XXXX`). |
| `purchase_order_id` | `bigint(20) unsigned` | Tidak | — | FK → `purchase_orders.id`; delete `CASCADE`, update `RESTRICT`; IDX, IDX komposit | Purchase Order referensi. |
| `warehouse_id` | `bigint(20) unsigned` | Tidak | — | FK → `warehouses.id`; delete `RESTRICT`, update `RESTRICT`; IDX | Gudang tempat barang dibongkar/diterima. |
| `tanggal_terima` | `date` | Tidak | — | IDX komposit | Tanggal fisik barang diterima di gudang. |
| `nomor_surat_jalan` | `varchar(100)` | Ya | `NULL` | IDX, IDX komposit | Nomor surat jalan dari vendor/ekspedisi. |
| `receipt_token` | `varchar(64)` | Ya | `NULL` | UK (`uq_grn_receipt_token`) | Token idempotensi penerimaan fisik untuk mencegah pencatatan GRN ganda. |
| `foto_surat_jalan` | `varchar(255)` | Ya | `NULL` | — | Path berkas foto fisik bukti surat jalan. |
| `catatan` | `text` | Ya | `NULL` | — | Catatan operasional penerimaan fisik. |
| `received_by` | `bigint(20) unsigned` | Tidak | — | FK → `users.id`; delete `RESTRICT`, update `RESTRICT`; IDX | Staf gudang/Admin yang menerima barang. |
| `reversed_at` | `timestamp` | Ya | `NULL` | — | Stempel waktu ketika seluruh item GRN telah dibatalkan (reversal). |
| `reversed_by` | `bigint(20) unsigned` | Ya | `NULL` | FK → `users.id`; delete `SET NULL`; IDX | Pengguna yang menjalankan reversal transaksi GRN. |
| `reversal_reason` | `varchar(255)` | Ya | `NULL` | — | Alasan pembatalan/reversal penerimaan barang. |
| `created_at` | `timestamp` | Ya | `NULL` | — | Waktu dibuat. |
| `updated_at` | `timestamp` | Ya | `NULL` | — | Waktu diperbarui. |
| `deleted_at` | `timestamp` | Ya | `NULL` | Soft delete | Waktu penghapusan logis saat GRN sepenuhnya direversal (tetap tersimpan untuk jejak audit). |

### `goods_receipt_items`

Fungsi: rincian kuantitas barang fisik yang diterima pada setiap dokumen penerimaan (GRN).

PK: `id` (AI). IDX: `goods_receipt_id`, `purchase_order_item_id`, `barang_id`, `idx_grn_items_reversed_by` (`reversed_by`). Soft delete: ya, `deleted_at`.

| Kolom | Tipe | Null | Default | Kunci/referensi | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas item penerimaan fisik. |
| `goods_receipt_id` | `bigint(20) unsigned` | Tidak | — | FK → `goods_receipts.id`; delete `CASCADE`, update `RESTRICT`; IDX | Induk dokumen Goods Receipt. |
| `purchase_order_item_id` | `bigint(20) unsigned` | Tidak | — | FK → `purchase_order_items.id`; delete `CASCADE`, update `RESTRICT`; IDX | Baris item Purchase Order yang dipenuhi. |
| `barang_id` | `bigint(20) unsigned` | Tidak | — | FK → `barang.id`; delete `RESTRICT`, update `RESTRICT`; IDX | Barang yang diterima secara fisik. |
| `jumlah_diterima` | `int(10) unsigned` | Tidak | — | — | Kuantitas fisik yang diterima pada tahap ini. |
| `catatan_kondisi` | `varchar(255)` | Ya | `NULL` | — | Catatan kondisi fisik barang saat diterima. |
| `reversed_at` | `timestamp` | Ya | `NULL` | — | Stempel waktu ketika baris penerimaan ini direversal. |
| `reversed_by` | `bigint(20) unsigned` | Ya | `NULL` | FK → `users.id`; delete `SET NULL`; IDX | Pengguna yang mereversal transaksi stok terkait. |
| `reversal_reason` | `varchar(255)` | Ya | `NULL` | — | Alasan reversal baris penerimaan fisik. |
| `created_at` | `timestamp` | Ya | `NULL` | — | Waktu dibuat. |
| `updated_at` | `timestamp` | Ya | `NULL` | — | Waktu diperbarui. |
| `deleted_at` | `timestamp` | Ya | `NULL` | Soft delete | Waktu penghapusan logis saat kuantitas diterima mencapai 0 akibat reversal. |

### `webhook_endpoints`

Fungsi: pendaftaran target endpoint HTTP eksternal yang menerima notifikasi outbound webhook Purchase Order bertanda tangan HMAC-SHA256 melalui Pusat Integrasi Admin (`/admin/integrations`).

PK: `id` (AI). IDX: `idx_webhook_endpoints_is_active` (`is_active`), `idx_webhook_endpoints_created_by` (`created_by`). Soft delete: tidak.

| Kolom | Tipe | Null | Default | Kunci/referensi | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas endpoint webhook. |
| `name` | `varchar(120)` | Tidak | — | — | Nama label integrasi endpoint. |
| `url` | `varchar(2048)` | Tidak | — | — | URL tujuan pengiriman POST JSON webhook. |
| `secret` | `text` | Ya | `NULL` | — | Rahasia penandatanganan HMAC-SHA256 (di-cast `encrypted` pada model dan disembunyikan dari JSON). |
| `events` | `json` | Tidak | — | — | Daftar status/event PO yang dilanggani (`["approved", "completed"]` atau `["*"]`). |
| `timeout_seconds` | `smallint(5) unsigned` | Tidak | `5` | — | Batas timeout HTTP per percobaan (detik). |
| `max_attempts` | `tinyint(3) unsigned` | Tidak | `4` | — | Batas maksimal percobaan pengiriman termasuk retry backoff. |
| `is_active` | `tinyint(1)` | Tidak | `1` | IDX | Status aktif/nonaktif endpoint. |
| `description` | `varchar(500)` | Ya | `NULL` | — | Deskripsi opsional integrasi klien. |
| `created_by` | `bigint(20) unsigned` | Ya | `NULL` | FK → `users.id`; delete `SET NULL`, update `RESTRICT`; IDX | Admin pembuat konfigurasi endpoint. |
| `last_triggered_at` | `timestamp` | Ya | `NULL` | — | Waktu pengiriman terakhir ke endpoint ini. |
| `last_status_code` | `smallint(5) unsigned` | Ya | `NULL` | — | HTTP status code terakhir yang diterima dari endpoint. |
| `created_at` | `timestamp` | Ya | `NULL` | — | Waktu dibuat. |
| `updated_at` | `timestamp` | Ya | `NULL` | — | Waktu diperbarui. |

### `webhook_deliveries`

Fungsi: log antrean, percobaan pengiriman, status respons HTTP, pesan error, jadwal *exponential backoff* (`next_retry_at`), dan payload arsip setiap pengiriman webhook PO maupun uji ping (`webhook.test`).

PK: `id` (AI). UK: `uq_webhook_deliveries_uuid` (`delivery_uuid`). IDX: `idx_webhook_deliveries_event` (`event`), `idx_webhook_deliveries_status` (`status`), `idx_webhook_deliveries_endpoint_id` (`webhook_endpoint_id`), `idx_webhook_deliveries_po_id` (`purchase_order_id`), `idx_webhook_deliveries_status_created` (`status`, `created_at`), `idx_webhook_deliveries_event_created` (`event`, `created_at`). Soft delete: tidak.

| Kolom | Tipe | Null | Default | Kunci/referensi | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas log pengiriman webhook. |
| `delivery_uuid` | `char(36)` | Tidak | — | UK (`uq_webhook_deliveries_uuid`) | UUID unik pengiriman (`X-LogistikKu-Delivery`). |
| `webhook_endpoint_id` | `bigint(20) unsigned` | Ya | `NULL` | FK → `webhook_endpoints.id`; delete `SET NULL`, update `RESTRICT`; IDX | Endpoint target terdaftar (`NULL` untuk target `.env` atau endpoint terhapus). |
| `purchase_order_id` | `bigint(20) unsigned` | Ya | `NULL` | FK → `purchase_orders.id`; delete `SET NULL`, update `RESTRICT`; IDX | Purchase Order pemicu event (`NULL` untuk `webhook.test`). |
| `event` | `varchar(100)` | Tidak | — | IDX, IDX komposit | Nama event (`purchase_order.approved`, `purchase_order.completed`, `webhook.test`). |
| `target_url` | `varchar(2048)` | Tidak | — | — | Snapshot URL tujuan saat delivery dibuat. |
| `status` | `varchar(20)` | Tidak | `'pending'` | IDX, IDX komposit | Status pengiriman (`pending`, `retrying`, `succeeded`, `failed`). |
| `attempts` | `tinyint(3) unsigned` | Tidak | `0` | — | Jumlah percobaan pengiriman yang sudah dijalankan. |
| `max_attempts` | `tinyint(3) unsigned` | Tidak | `4` | — | Batas maksimal percobaan untuk delivery ini. |
| `http_status` | `smallint(5) unsigned` | Ya | `NULL` | — | Kode status HTTP respons endpoint target. |
| `duration_ms` | `int(10) unsigned` | Ya | `NULL` | — | Durasi permintaan HTTP dalam milidetik. |
| `payload` | `json` | Tidak | — | — | Payload JSON kanonik yang dikirimkan. |
| `response_body` | `text` | Ya | `NULL` | — | Cuplikan respons body yang dipotong aman. |
| `error_message` | `text` | Ya | `NULL` | — | Pesan kegagalan HTTP atau koneksi jaringan. |
| `last_attempted_at` | `timestamp` | Ya | `NULL` | — | Stempel waktu percobaan terakhir. |
| `next_retry_at` | `timestamp` | Ya | `NULL` | — | Jadwal percobaan ulang berikutnya (`BACKOFF_SECONDS = [10, 60, 300]`). |
| `delivered_at` | `timestamp` | Ya | `NULL` | — | Waktu pengiriman dinyatakan berhasil (`2xx`). |
| `created_at` | `timestamp` | Ya | `NULL` | IDX komposit | Waktu dibuat. |
| `updated_at` | `timestamp` | Ya | `NULL` | — | Waktu diperbarui. |

## Tabel framework dan internal

Tabel berikut mendukung cache, queue, migration, reset password, session, dan token API Sanctum Laravel. Tidak ada soft delete atau FK database pada sembilan tabel ini. `sessions.user_id`, `password_reset_tokens.email`, dan `personal_access_tokens.tokenable_id` adalah referensi logis saja.

### `cache`

Fungsi: penyimpanan cache database. PK: `key`; tanpa AI/UK/IDX lain.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---:|---|---|---|
| `key` | `varchar(255)` | Tidak | — | PK | Kunci cache. |
| `value` | `mediumtext` | Tidak | — | — | Nilai serialisasi. |
| `expiration` | `int(11)` | Tidak | — | — | Waktu kedaluwarsa epoch. |

### `cache_locks`

Fungsi: distributed lock untuk cache database. PK: `key`; tanpa AI/UK/IDX lain.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---:|---|---|---|
| `key` | `varchar(255)` | Tidak | — | PK | Kunci lock. |
| `owner` | `varchar(255)` | Tidak | — | — | Token pemilik lock. |
| `expiration` | `int(11)` | Tidak | — | — | Waktu kedaluwarsa epoch. |

### `failed_jobs`

Fungsi: arsip job queue yang gagal. PK: `id` (AI). UK: `failed_jobs_uuid_unique` (`uuid`).

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas kegagalan. |
| `uuid` | `varchar(255)` | Tidak | — | UK | UUID job. |
| `connection` | `text` | Tidak | — | — | Nama koneksi. |
| `queue` | `text` | Tidak | — | — | Nama antrean. |
| `payload` | `longtext` | Tidak | — | — | Payload job. |
| `exception` | `longtext` | Tidak | — | — | Exception. |
| `failed_at` | `timestamp` | Tidak | `current_timestamp()` | — | Waktu gagal. |

### `jobs`

Fungsi: antrean job database. PK: `id` (AI). IDX: `jobs_queue_index` (`queue`).

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas job. |
| `queue` | `varchar(255)` | Tidak | — | IDX | Nama antrean. |
| `payload` | `longtext` | Tidak | — | — | Payload job. |
| `attempts` | `tinyint(3) unsigned` | Tidak | — | — | Jumlah percobaan. |
| `reserved_at` | `int(10) unsigned` | Ya | `NULL` | — | Waktu reservasi epoch. |
| `available_at` | `int(10) unsigned` | Tidak | — | — | Waktu tersedia epoch. |
| `created_at` | `int(10) unsigned` | Tidak | — | — | Waktu dibuat epoch. |

### `job_batches`

Fungsi: metadata batch job Laravel. PK: `id` string; tanpa AI/UK/IDX lain.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---:|---|---|---|
| `id` | `varchar(255)` | Tidak | — | PK | ID batch. |
| `name` | `varchar(255)` | Tidak | — | — | Nama batch. |
| `total_jobs` | `int(11)` | Tidak | — | — | Jumlah job. |
| `pending_jobs` | `int(11)` | Tidak | — | — | Job tertunda. |
| `failed_jobs` | `int(11)` | Tidak | — | — | Job gagal. |
| `failed_job_ids` | `longtext` | Tidak | — | — | Daftar ID job gagal. |
| `options` | `mediumtext` | Ya | `NULL` | — | Opsi batch. |
| `cancelled_at` | `int(11)` | Ya | `NULL` | — | Waktu pembatalan epoch. |
| `created_at` | `int(11)` | Tidak | — | — | Waktu dibuat epoch. |
| `finished_at` | `int(11)` | Ya | `NULL` | — | Waktu selesai epoch. |

### `migrations`

Fungsi: catatan migration Laravel yang sudah dijalankan. PK: `id` (AI); tanpa UK/IDX lain.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---:|---|---|---|
| `id` | `int(10) unsigned` | Tidak | — | PK, AI | Identitas catatan. |
| `migration` | `varchar(255)` | Tidak | — | — | Nama migration. |
| `batch` | `int(11)` | Tidak | — | — | Nomor batch. |

### `password_reset_tokens`

Fungsi: token reset kata sandi. PK: `email`; tanpa AI/UK/IDX lain dan tanpa FK.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---:|---|---|---|
| `email` | `varchar(255)` | Tidak | — | PK; referensi logis → `users.email` | Email pemilik token; tidak dijaga FK. |
| `token` | `varchar(255)` | Tidak | — | — | Token reset. |
| `created_at` | `timestamp` | Ya | `NULL` | — | Waktu dibuat. |

### `sessions`

Fungsi: penyimpanan session database. PK: `id`. IDX: `sessions_user_id_index` (`user_id`) dan `sessions_last_activity_index` (`last_activity`). Tanpa AI/FK.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---:|---|---|---|
| `id` | `varchar(255)` | Tidak | — | PK | ID session. |
| `user_id` | `bigint(20) unsigned` | Ya | `NULL` | IDX; referensi logis → `users.id` | Pengguna opsional; bukan FK. |
| `ip_address` | `varchar(45)` | Ya | `NULL` | — | IPv4/IPv6. |
| `user_agent` | `text` | Ya | `NULL` | — | User agent. |
| `payload` | `longtext` | Tidak | — | — | Payload session. |
| `last_activity` | `int(11)` | Tidak | — | IDX | Waktu aktivitas epoch. |

### `personal_access_tokens`

Fungsi: penyimpanan Bearer Token API Laravel Sanctum (`auth:sanctum`) beserta cakupan izin (*scoped abilities*) dan waktu kedaluwarsa (`expires_at`). PK: `id` (AI). UK: `personal_access_tokens_token_unique` (`token`). IDX: `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`, `tokenable_id`) dan `personal_access_tokens_expires_at_index` (`expires_at`). Tanpa FK fisik (relasi polymorphic ke `users`).

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---:|---|---|---|
| `id` | `bigint(20) unsigned` | Tidak | — | PK, AI | Identitas token akses. |
| `tokenable_type` | `varchar(255)` | Tidak | — | IDX komposit | Kelas model pemilik token (`App\Models\User`). |
| `tokenable_id` | `bigint(20) unsigned` | Tidak | — | IDX komposit | ID pengguna pemilik token. |
| `name` | `text` | Tidak | — | — | Nama perangkat / klien integrasi (`device_name`). |
| `token` | `varchar(64)` | Tidak | — | UK | Hash SHA-256 token Sanctum. |
| `abilities` | `text` | Ya | `NULL` | — | JSON array daftar ability token (`["barang:read", ...]`). |
| `last_used_at` | `timestamp` | Ya | `NULL` | — | Waktu terakhir token digunakan untuk autentikasi API. |
| `expires_at` | `timestamp` | Ya | `NULL` | IDX | Waktu kedaluwarsa token (`SANCTUM_TOKEN_EXPIRATION`). |
| `created_at` | `timestamp` | Ya | `NULL` | — | Waktu dibuat. |
| `updated_at` | `timestamp` | Ya | `NULL` | — | Waktu diperbarui. |

## Ringkasan constraint dan referential action

### Primary key, unique, dan index

- Semua 31 tabel memiliki PK: **25 PK AI** dan **6 PK non-AI** (`cache.key`, `cache_locks.key`, `job_batches.id`, `notifications.id`, `password_reset_tokens.email`, dan `sessions.id`).
- UK bisnis: `users.email`, `suppliers.kode_supplier`, `warehouses.kode_gudang`, pasangan `warehouse_stocks(barang_id, warehouse_id)`, `barang.kode_barang`, `purchase_orders.nomor_po`, `goods_receipts.nomor_grn`, `goods_receipts.receipt_token` (`uq_grn_receipt_token`), `webhook_deliveries.delivery_uuid` (`uq_webhook_deliveries_uuid`), `document_verification_audits.idempotency_key`, pasangan `stock_predictions(barang_id, process_generation)`, tripel notifikasi prediksi, pasangan receipt prediksi/pengguna, dan `stock_prediction_processes.barang_id`.
- UK internal tambahan: `failed_jobs.uuid` dan `personal_access_tokens.token`.
- Semua indeks yang tercatat didefinisikan migration dan terbentuk pada migration bersih. Pada MySQL/MariaDB, index FK dapat juga dilayani oleh sisi kiri UK komposit, seperti `warehouse_stocks.barang_id`.

### Foreign key

Terdapat **43 FK pada skema 44 migration bersih**. Semuanya memakai `ON UPDATE RESTRICT`.

| ON DELETE | Jumlah | FK |
|---|---:|---|
| `CASCADE` | 15 | `document_verifications.user_id`; `document_verification_audits.document_verification_id`; `goods_receipts.purchase_order_id`; `goods_receipt_items.goods_receipt_id`; `goods_receipt_items.purchase_order_item_id`; `purchase_order_items.purchase_order_id`; `purchase_order_status_histories.purchase_order_id`; `stock_predictions.barang_id`; kedua FK `stock_prediction_notifications`; kedua FK `stock_prediction_notification_reads`; `stock_prediction_processes.barang_id`; `stok_histories.barang_id`; `stok_transaction_actors.stok_transaction_id`. |
| `SET NULL` | 17 | `barang.supplier_id`; `document_verifications.ocr_corrected_by`; `document_verification_audits.user_id`; `goods_receipts.reversed_by`; `goods_receipt_items.reversed_by`; `purchase_orders.approved_by`; `purchase_order_status_histories.user_id`; `stock_predictions.analyzed_by`; `stock_prediction_processes.requested_by`; `stock_prediction_processes.stock_prediction_id`; `stok_transactions.supplier_id`; `stok_transactions.reversal_of_id`; `stok_transactions.reversed_by`; `stok_transaction_actors.user_id`; `webhook_endpoints.created_by`; `webhook_deliveries.webhook_endpoint_id`; `webhook_deliveries.purchase_order_id`. |
| `RESTRICT` | 11 | `goods_receipts.warehouse_id`; `goods_receipts.received_by`; `goods_receipt_items.barang_id`; `purchase_orders.supplier_id`; `purchase_orders.warehouse_id`; `purchase_orders.created_by`; `purchase_order_items.barang_id`; `stok_transactions.barang_id`; `stok_transactions.warehouse_stock_id`; `warehouse_stocks.barang_id`; `warehouse_stocks.warehouse_id`. |

### Referensi logis tanpa FK

- `stock_prediction_processes.source_transaction_id` → `stok_transactions.id`.
- `notifications.notifiable_type` + `notifications.notifiable_id` → model penerima polymorphic.
- ID verifikasi atau objek lain di `notifications.data` → entitas aplikasi di dalam payload.
- `sessions.user_id` → `users.id`.
- `password_reset_tokens.email` → `users.email`.

## Ketidaksesuaian hasil audit

1. Model `StockPrediction::process()` mendeklarasikan `hasOne`, tetapi `stock_prediction_processes.stock_prediction_id` tidak unik. Skema memungkinkan lebih dari satu proses menunjuk prediksi yang sama.
2. `StockPredictionProcess` mencast `source_transaction_id` sebagai integer, tetapi tidak mempunyai FK, index, atau relasi Eloquent ke `stok_transactions`. Referensi tersebut hanya logis.
3. Beberapa FK tidak memiliki relasi inverse Eloquent: antara lain aktor/korektor/analis/peminta pada `User`, dan `StockPredictionProcess` ke `requested_by`/`stock_prediction_id`. Sebaliknya `StokHistory::barang()` ada tetapi `Barang` tidak mempunyai inverse `stokHistories()`.
4. `stock_prediction_notifications.read_at` masih menyimpan status baca legacy/global, sementara model dan tabel receipt terbaru memakai `stock_prediction_notification_reads` untuk status per pengguna.
5. Migration awal transaksi stok memakai cascade delete dan migration Multi-Gudang sempat membuat relasi nullable/`SET NULL`; migration koreksi `2026_09_16_030000_enforce_stock_history_item_integrity.php` menghasilkan kontrak akhir wajib/`RESTRICT` untuk `stok_transactions.barang_id` serta `RESTRICT` untuk saldo gudang. Dokumentasi ini memakai keadaan setelah migration terakhir.
6. `stok_histories` dan `stok_transactions` sama-sama menyimpan mutasi, tetapi hanya `stok_transactions` memiliki supplier, gudang, snapshot, transfer, reversal, biaya, referensi, aktor, dan CHECK integritas. Keduanya tetap didokumentasikan karena masih memiliki tabel/model.
7. Database deployment MySQL lokal (`db_logistik`) sudah diverifikasi pada audit 1 Desember 2026 untuk seluruh 44 migration, kolom baru `warehouses.tipe_gudang`, serta tabel `webhook_endpoints` dan `webhook_deliveries`; lingkungan target produksi/staging tetap harus diverifikasi terpisah (**Perlu Uji Produksi**).

Hal yang selaras: `Barang` memakai nama tabel nonstandar, soft delete, dan `UPDATED_AT = null`; Supplier dan Warehouse memakai soft delete; seluruh `belongsTo` yang dideklarasikan memiliki kolom/FK yang sesuai; relasi Multi-Gudang pada Barang, Warehouse, WarehouseStock, Supplier, dan StokTransaction, serta relasi `WebhookEndpoint`/`WebhookDelivery` sesuai skema migration bersih.

## Rekonsiliasi dengan ERD

Jumlah **22 tabel bisnis**, seluruh **43 FK**, nullable, UK, aturan `RESTRICT`/`SET NULL`, stok total, pelaku transaksi, transfer, reversal, harga, manajemen outbound webhook, dan referensi logis `source_transaction_id` sesuai dengan [`docs/database/erd.md`](database/erd.md). ERD tidak menggambar **9 tabel framework/internal** agar tetap terbaca; kamus data ini melengkapinya dengan seluruh **324 kolom** hasil 44 migration bersih (272 kolom bisnis + 52 kolom framework).

ERD juga mencerminkan kardinalitas model-vs-database untuk process prediksi dan membedakan FK fisik dari referensi logis. Tidak ditemukan tabel hasil migration bersih yang hilang dari inventaris ERD.
