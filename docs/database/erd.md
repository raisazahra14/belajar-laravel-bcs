# ERD Database LogistikKu

Dokumen ini menggambarkan **skema akhir repository** setelah seluruh **44 migration** dijalankan berurutan, termasuk supplier, multi-gudang berhierarki (`warehouses.tipe_gudang`), pengadaan (Purchase Order & Goods Receipt Note dengan `receipt_token` & jejak audit reversal), manajemen outbound webhook (`webhook_endpoints` & `webhook_deliveries`), pelaku transaksi, harga beli, transfer, reversal, biaya, dan referensi dokumen. Audit **1 Desember 2026** menjalankan seluruh 44 migration pada SQLite kosong dan mencocokkan hasilnya dengan model Eloquent, skema MySQL lokal `db_logistik`, serta [Data Dictionary](../data_dictionary.md).

## ERD

Keterangan atribut: `PK` = primary key, `FK` = foreign key, `UK` = unique key. Kolom tanpa keterangan `nullable` bersifat wajib (`NOT NULL`). Tipe dibuat ringkas agar valid dan terbaca di Mermaid.

```mermaid
erDiagram
    USERS {
        bigint id PK
        varchar name
        varchar email UK
        varchar role "default staff"
        timestamp email_verified_at "nullable"
        varchar password
        varchar remember_token "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }

    SUPPLIERS {
        bigint id PK
        varchar kode_supplier UK
        varchar nama_supplier
        varchar contact_person "nullable"
        varchar telepon "nullable"
        varchar email "nullable"
        text alamat "nullable"
        boolean is_active "default true"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
        timestamp deleted_at "nullable; soft delete"
    }

    WAREHOUSES {
        bigint id PK
        varchar kode_gudang UK
        varchar nama_gudang
        varchar_50 tipe_gudang "nullable; indexed"
        text alamat "nullable"
        text keterangan "nullable"
        boolean is_active "default true"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
        timestamp deleted_at "nullable; soft delete"
    }

    BARANG {
        bigint id PK
        bigint supplier_id FK "nullable"
        varchar kode_barang UK
        varchar nama_barang
        varchar kategori
        uint stok "default 0; CHECK >= 0"
        decimal_18_2 harga_beli "nullable; CHECK >= 0"
        decimal_10_2 daily_usage_estimate "nullable"
        ushort lead_time_days "nullable"
        varchar satuan
        varchar lokasi
        varchar foto_barang "nullable"
        timestamp created_at "nullable"
        timestamp deleted_at "nullable; soft delete"
    }

    STOK_TRANSACTIONS {
        bigint id PK
        bigint barang_id FK "wajib; delete RESTRICT"
        bigint supplier_id FK "nullable"
        bigint warehouse_stock_id FK "nullable; delete RESTRICT"
        enum jenis "masuk atau keluar"
        varchar_24 mutation_type "default operational"
        uuid transfer_group_uuid "nullable"
        bigint reversal_of_id FK "nullable; self reference"
        timestamp reversed_at "nullable"
        bigint reversed_by FK "nullable"
        int jumlah "CHECK > 0"
        decimal_18_2 unit_cost "nullable"
        varchar_32 unit_cost_source "nullable"
        uint stok_sebelum "nullable; berpasangan"
        uint stok_sesudah "nullable; berpasangan"
        text keterangan "nullable"
        varchar_40 reference_type "nullable"
        varchar_120 reference_number "nullable"
        date document_date "nullable"
        varchar document_path "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }

    STOK_TRANSACTION_ACTORS {
        bigint id PK
        bigint stok_transaction_id FK,UK
        bigint user_id FK "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }

    WAREHOUSE_STOCKS {
        bigint id PK
        bigint barang_id FK "composite UK"
        bigint warehouse_id FK "composite UK"
        uint stok "default 0"
        uint stok_minimum "default 0"
        varchar_50 zone "nullable"
        varchar_100 rack_location "nullable"
        varchar_50 bin_code "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }

    STOK_HISTORIES {
        bigint id PK
        bigint barang_id FK
        enum jenis "masuk atau keluar"
        int jumlah
        varchar keterangan "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }

    DOCUMENT_VERIFICATIONS {
        bigint id PK
        bigint user_id FK
        bigint ocr_corrected_by FK "nullable"
        varchar_30 document_type
        varchar original_filename
        varchar file_path
        varchar_20 process_status "default menunggu"
        varchar_20 authenticity_status "nullable"
        tinyint readability_score "default 0"
        tinyint completeness_score "default 0"
        tinyint authenticity_score "default 50"
        tinyint overall_score "default 0"
        varchar document_number "nullable"
        date document_date "nullable"
        varchar purchase_order_number "nullable"
        varchar do_number "nullable"
        varchar sender "nullable"
        varchar recipient "nullable"
        varchar_30 vehicle_number "nullable"
        uint total_items "nullable"
        longtext ocr_raw_text "nullable"
        timestamp ocr_corrected_at "nullable"
        text message
        json analysis_details
        json extracted_metadata "nullable"
        text error_message "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }

    DOCUMENT_VERIFICATION_AUDITS {
        bigint id PK
        bigint document_verification_id FK
        bigint user_id FK "nullable"
        varchar_60 event
        varchar_20 source
        json before_values "nullable"
        json after_values "nullable"
        json changed_fields "nullable"
        json confidence "nullable"
        json extraction_status "nullable"
        json technical_metadata "nullable"
        varchar_191 idempotency_key UK
        timestamp created_at "default current"
    }

    NOTIFICATIONS {
        char_36 id PK "UUID"
        varchar type
        varchar notifiable_type "polymorphic"
        bigint notifiable_id "polymorphic"
        text data "JSON payload by Laravel cast"
        timestamp read_at "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }

    STOCK_PREDICTIONS {
        bigint id PK
        bigint barang_id FK
        bigint analyzed_by FK "nullable"
        bigint process_generation "nullable; composite UK"
        uint current_stock
        decimal_12_2 predicted_30_day_need "nullable"
        date predicted_minimum_date "nullable"
        date predicted_depletion_date "nullable"
        uint safety_stock "nullable"
        uint recommended_restock "default 0"
        varchar_30 status
        varchar_30 method "nullable"
        varchar_40 analysis_status "default completed"
        json metrics "nullable"
        json input_summary "nullable"
        timestamp analyzed_at
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }

    STOCK_PREDICTION_NOTIFICATIONS {
        bigint id PK
        bigint stock_prediction_id FK "composite UK"
        bigint barang_id FK "composite UK"
        varchar_30 status "composite UK"
        timestamp read_at "nullable; legacy/global"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }

    STOCK_PREDICTION_NOTIFICATION_READS {
        bigint id PK
        bigint stock_prediction_notification_id FK "composite UK"
        bigint user_id FK "composite UK"
        timestamp read_at "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }

    STOCK_PREDICTION_PROCESSES {
        bigint id PK
        bigint barang_id FK,UK
        bigint requested_by FK "nullable"
        varchar_20 status "default waiting"
        bigint generation "default 1"
        bigint source_transaction_id "nullable; bukan FK"
        bigint stock_prediction_id FK "nullable"
        varchar_255 error_message "nullable"
        timestamp started_at "nullable"
        timestamp completed_at "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }

    PURCHASE_ORDERS {
        bigint id PK
        varchar_30 nomor_po UK
        bigint supplier_id FK "delete RESTRICT"
        bigint warehouse_id FK "delete RESTRICT"
        varchar_30 status "default draft"
        date tanggal_pesan
        date estimasi_tiba "nullable"
        decimal_15_2 total_biaya "default 0.00"
        text catatan "nullable"
        bigint created_by FK "delete RESTRICT"
        bigint approved_by FK "nullable; delete SET NULL"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }

    PURCHASE_ORDER_ITEMS {
        bigint id PK
        bigint purchase_order_id FK "delete CASCADE"
        bigint barang_id FK "delete RESTRICT"
        uint jumlah_pesan
        uint jumlah_diterima "default 0"
        decimal_15_2 harga_satuan "default 0.00"
        decimal_15_2 subtotal "default 0.00"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }

    PURCHASE_ORDER_STATUS_HISTORIES {
        bigint id PK
        bigint purchase_order_id FK "delete CASCADE"
        varchar_30 from_status "nullable"
        varchar_30 to_status
        bigint user_id FK "nullable; delete SET NULL"
        text reason "nullable"
        json metadata "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }

    GOODS_RECEIPTS {
        bigint id PK
        varchar_30 nomor_grn UK
        bigint purchase_order_id FK "delete CASCADE"
        bigint warehouse_id FK "delete RESTRICT"
        date tanggal_terima
        varchar_100 nomor_surat_jalan "nullable"
        varchar_64 receipt_token UK "nullable"
        varchar_255 foto_surat_jalan "nullable"
        text catatan "nullable"
        bigint received_by FK "delete RESTRICT"
        timestamp reversed_at "nullable"
        bigint reversed_by FK "nullable; delete SET NULL"
        varchar_255 reversal_reason "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
        timestamp deleted_at "nullable; soft delete"
    }

    GOODS_RECEIPT_ITEMS {
        bigint id PK
        bigint goods_receipt_id FK "delete CASCADE"
        bigint purchase_order_item_id FK "delete CASCADE"
        bigint barang_id FK "delete RESTRICT"
        uint jumlah_diterima
        varchar_255 catatan_kondisi "nullable"
        timestamp reversed_at "nullable"
        bigint reversed_by FK "nullable; delete SET NULL"
        varchar_255 reversal_reason "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
        timestamp deleted_at "nullable; soft delete"
    }

    WEBHOOK_ENDPOINTS {
        bigint id PK
        varchar_120 name
        varchar_2048 url
        text secret "nullable"
        longtext_json events
        smallint timeout_seconds "default 5"
        tinyint max_attempts "default 4"
        boolean is_active "default true"
        varchar_500 description "nullable"
        bigint created_by FK "nullable; delete SET NULL"
        timestamp last_triggered_at "nullable"
        smallint last_status_code "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }

    WEBHOOK_DELIVERIES {
        bigint id PK
        char_36 delivery_uuid UK
        bigint webhook_endpoint_id FK "nullable; delete SET NULL"
        bigint purchase_order_id FK "nullable; delete SET NULL"
        varchar_100 event
        varchar_2048 target_url
        varchar_20 status "default pending"
        tinyint attempts "default 0"
        tinyint max_attempts "default 4"
        smallint http_status "nullable"
        int duration_ms "nullable"
        longtext_json payload
        text response_body "nullable"
        text error_message "nullable"
        timestamp last_attempted_at "nullable"
        timestamp next_retry_at "nullable"
        timestamp delivered_at "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }

    USERS ||--o{ DOCUMENT_VERIFICATIONS : "mengunggah (user_id)"
    USERS o|--o{ DOCUMENT_VERIFICATIONS : "mengoreksi OCR (ocr_corrected_by)"
    DOCUMENT_VERIFICATIONS ||--o{ DOCUMENT_VERIFICATION_AUDITS : "memiliki audit"
    USERS o|--o{ DOCUMENT_VERIFICATION_AUDITS : "menjadi aktor"
    USERS o|--o{ NOTIFICATIONS : "menerima; polymorphic tanpa FK"

    BARANG ||--o{ STOK_TRANSACTIONS : "memiliki transaksi"
    SUPPLIERS o|--o{ BARANG : "menjadi supplier utama"
    SUPPLIERS o|--o{ STOK_TRANSACTIONS : "menjadi supplier asal"
    BARANG ||--o{ WAREHOUSE_STOCKS : "memiliki saldo gudang"
    WAREHOUSES ||--o{ WAREHOUSE_STOCKS : "menyimpan saldo"
    WAREHOUSE_STOCKS o|--o{ STOK_TRANSACTIONS : "menjadi asal saldo"
    STOK_TRANSACTIONS o|--o| STOK_TRANSACTIONS : "membalikkan transaksi"
    STOK_TRANSACTIONS ||--o| STOK_TRANSACTION_ACTORS : "memiliki pelaku"
    USERS o|--o{ STOK_TRANSACTION_ACTORS : "menjalankan transaksi"
    USERS o|--o{ STOK_TRANSACTIONS : "menjalankan reversal"
    BARANG ||--o{ STOK_HISTORIES : "memiliki histori"
    BARANG ||--o{ STOCK_PREDICTIONS : "diprediksi"
    USERS o|--o{ STOCK_PREDICTIONS : "menganalisis"
    STOCK_PREDICTIONS ||--o{ STOCK_PREDICTION_NOTIFICATIONS : "menghasilkan"
    BARANG ||--o{ STOCK_PREDICTION_NOTIFICATIONS : "menjadi subjek"
    STOCK_PREDICTION_NOTIFICATIONS ||--o{ STOCK_PREDICTION_NOTIFICATION_READS : "memiliki status baca"
    USERS ||--o{ STOCK_PREDICTION_NOTIFICATION_READS : "menerima"
    BARANG ||--o| STOCK_PREDICTION_PROCESSES : "memiliki proses aktif"
    USERS o|--o{ STOCK_PREDICTION_PROCESSES : "meminta proses"
    STOCK_PREDICTIONS o|--o{ STOCK_PREDICTION_PROCESSES : "hasil proses menurut DB"

    SUPPLIERS ||--o{ PURCHASE_ORDERS : "menerima pesanan"
    WAREHOUSES ||--o{ PURCHASE_ORDERS : "menjadi gudang tujuan"
    USERS ||--o{ PURCHASE_ORDERS : "membuat PO (created_by)"
    USERS o|--o{ PURCHASE_ORDERS : "menyetujui PO (approved_by)"
    PURCHASE_ORDERS ||--o{ PURCHASE_ORDER_ITEMS : "memiliki baris item"
    BARANG ||--o{ PURCHASE_ORDER_ITEMS : "dipesan dalam PO"
    PURCHASE_ORDERS ||--o{ PURCHASE_ORDER_STATUS_HISTORIES : "memiliki riwayat status"
    USERS o|--o{ PURCHASE_ORDER_STATUS_HISTORIES : "mengubah status"
    PURCHASE_ORDERS ||--o{ GOODS_RECEIPTS : "memiliki penerimaan GRN"
    WAREHOUSES ||--o{ GOODS_RECEIPTS : "menerima fisik GRN"
    USERS ||--o{ GOODS_RECEIPTS : "menerima barang (received_by)"
    GOODS_RECEIPTS ||--o{ GOODS_RECEIPT_ITEMS : "memiliki rincian tiba"
    PURCHASE_ORDER_ITEMS ||--o{ GOODS_RECEIPT_ITEMS : "dipenuhi oleh GRN"
    BARANG ||--o{ GOODS_RECEIPT_ITEMS : "diterima secara fisik"
    USERS o|--o{ GOODS_RECEIPTS : "mereversal GRN (reversed_by)"
    USERS o|--o{ GOODS_RECEIPT_ITEMS : "mereversal item GRN (reversed_by)"
    USERS o|--o{ WEBHOOK_ENDPOINTS : "membuat endpoint (created_by)"
    WEBHOOK_ENDPOINTS o|--o{ WEBHOOK_DELIVERIES : "memiliki log pengiriman"
    PURCHASE_ORDERS o|--o{ WEBHOOK_DELIVERIES : "memicu webhook PO"
```

[Buka render SVG ERD](../images/database-erd.svg). SVG ini diselaraskan dengan source Mermaid pada audit 5 Oktober 2026.

Catatan kardinalitas: relasi yang memakai `o|` pada sisi induk berarti FK pada anak nullable (nol atau satu induk). `barang_id` pada `stock_prediction_processes` unik, sehingga satu barang hanya dapat memiliki nol atau satu baris proses. Sebaliknya, `stock_prediction_id` pada tabel tersebut **tidak unik**; database mengizinkan satu prediksi dirujuk banyak proses walaupun model `StockPrediction::process()` mendeklarasikan `hasOne`.

Tidak dibuat garis dari `STOK_TRANSACTIONS` ke `STOCK_PREDICTION_PROCESSES`: `source_transaction_id` memang menyerupai referensi transaksi, tetapi migration tidak membuat FK dan model tidak mendeklarasikan relasi. Demikian pula ID verifikasi di `notifications.data` hanya berada dalam payload, bukan kolom/FK relasional.

## Fungsi tabel dan alur bisnis

| Tabel | Fungsi |
|---|---|
| `users` | Akun pengguna, peran aplikasi, pemilik dokumen, analis/peminta prediksi, aktor audit, dan penerima notifikasi. |
| `suppliers` | Master supplier aktif/nonaktif; dapat menjadi supplier utama barang dan supplier asal transaksi stok. Soft delete aktif. |
| `warehouses` | Master gudang aktif/nonaktif dengan klasifikasi hierarki WMS 3-tier (`tipe_gudang`: `central_warehouse`, `regional_hub`, `operational_branch`). Soft delete aktif. |
| `warehouse_stocks` | Saldo, lokasi rak (`zone`, `rack_location`, `bin_code`), dan stok minimum satu barang pada satu gudang; pasangan barang/gudang unik. |
| `barang` | Master barang, stok total, harga beli, input estimasi konsumsi, dan lead time. Soft delete aktif. |
| `stok_transactions` | Ledger mutasi, transfer, reversal, snapshot stok/biaya/supplier, dan referensi dokumen. |
| `stok_transaction_actors` | Identitas pengguna yang menjalankan setiap transaksi; satu record per transaksi. |
| `stok_histories` | Histori stok lama/alternatif yang juga terhubung ke barang; masih memiliki model dan FK aktual. |
| `document_verifications` | Dokumen yang diproses OCR, metadata hasil ekstraksi, skor, status proses, dan hasil keaslian. |
| `document_verification_audits` | Jejak append-only perubahan/proses verifikasi dengan kunci idempotensi unik. |
| `notifications` | Notifikasi database polymorphic Laravel yang secara aktual dipakai untuk hasil verifikasi dokumen. |
| `stock_predictions` | Snapshot hasil analisis kebutuhan/restock suatu barang pada waktu tertentu. |
| `stock_prediction_notifications` | Notifikasi bisnis yang dihasilkan dari prediksi untuk barang/status tertentu. |
| `stock_prediction_notification_reads` | Status baca notifikasi prediksi per pengguna. |
| `stock_prediction_processes` | Satu state proses prediksi aktif per barang, termasuk generasi, peminta, hasil, dan informasi kegagalan. |
| `purchase_orders` | Header dokumen pemesanan barang (PO) ke supplier dengan 7 status siklus hidup dan alokasi gudang tujuan. |
| `purchase_order_items` | Rincian baris item barang yang dipesan pada PO beserta progres kumulatif kuantitas diterima. |
| `purchase_order_status_histories` | Jejak audit kronologis perpindahan status PO, aktor, dan alasan penolakan/pembatalan. |
| `goods_receipts` | Dokumen Berita Acara Penerimaan Barang fisik (`GRN-YYYYMMDD-XXXX`) di gudang tujuan, dilengkapi `receipt_token` dan jejak audit reversal. |
| `goods_receipt_items` | Rincian kuantitas barang fisik yang diterima pada tiap sesi Goods Receipt beserta jejak audit reversal per baris. |
| `webhook_endpoints` | Target endpoint HTTP outbound webhook Purchase Order (`url`, `secret` terenkripsi, `events`, `timeout_seconds`, `max_attempts`, `is_active`). |
| `webhook_deliveries` | Log pengiriman asinkron outbound webhook (`delivery_uuid`, `status`, `attempts`, `http_status`, `duration_ms`, `payload`, `next_retry_at`). |

Alur stok: supplier dapat menjadi master barang dan snapshot transaksi. Setiap pasangan barang/gudang memiliki satu saldo. Operasi masuk/keluar memperbarui saldo gudang serta total barang; transfer membuat transaksi keluar dan masuk ber-UUID sama tanpa mengubah total; reversal membuat transaksi lawan dan menandai transaksi asli. Harga satuan, referensi, dan pelaku disimpan untuk audit. Transaksi keluar menjadi masukan prediksi.

Alur dokumen: pengguna mengunggah `document_verifications`. Pengguna lain atau pengguna yang sama dapat menjadi korektor OCR melalui `ocr_corrected_by`. Semua kejadian penting dicatat di `document_verification_audits`; selesai/gagalnya proses dikirim melalui `notifications` kepada pemilik dokumen. Hubungan notifikasi ke dokumen disimpan dalam payload `data`, bukan FK.

## Aturan FK dan integritas

- `CASCADE DELETE`: relasi lama tetap berlaku, ditambah transaksi ke `stok_transaction_actors`.
- `SET NULL`: relasi lama tetap berlaku, ditambah `stok_transaction_actors.user_id`, `stok_transactions.reversal_of_id`, dan `stok_transactions.reversed_by`.
- `SET NULL` juga berlaku dari `suppliers` ke `barang.supplier_id` dan `stok_transactions.supplier_id`. Soft delete supplier tidak memicu FK; force delete mempertahankan kedua record anak dan mengosongkan referensinya.
- `RESTRICT DELETE/UPDATE` melindungi rantai histori utama: `stok_transactions.barang_id`, `stok_transactions.warehouse_stock_id`, `warehouse_stocks.barang_id`, dan `warehouse_stocks.warehouse_id`. Barang, gudang, atau saldo yang masih dipakai tidak dapat dihapus permanen. `stok_transactions.barang_id` wajib terisi (`NOT NULL`).
- `BarangTrashController` menolak force delete sebelum menyentuh file/data bila barang masih memiliki transaksi, saldo gudang, histori stok legacy, prediksi, notifikasi prediksi, atau proses prediksi. Soft delete tetap menjadi jalur penghapusan normal dan tidak memengaruhi histori.
- Seluruh **43 FK pada skema migration bersih** memakai `ON UPDATE RESTRICT`.
- `notifications.notifiable_type/notifiable_id` adalah pasangan polymorphic berindeks, tetapi tidak mempunyai FK database.
- `stock_prediction_processes.source_transaction_id` tidak mempunyai FK. Penghapusan transaksi tidak dijaga database terhadap nilai ini.
- Check constraint stok memastikan `barang.stok >= 0`, `barang.harga_beli >= 0`, jumlah transaksi positif, pasangan snapshot sama-sama null atau terisi, snapshot nonnegatif, dan persamaan stok sesuai jenis mutasi.
- Unique yang didefinisikan migration dan terverifikasi pada migration bersih: `users.email`, `suppliers.kode_supplier`, `warehouses.kode_gudang`, pasangan (`warehouse_stocks.barang_id`, `warehouse_stocks.warehouse_id`), `barang.kode_barang`, `purchase_orders.nomor_po`, `goods_receipts.nomor_grn`, `goods_receipts.receipt_token` (`uq_grn_receipt_token`), `webhook_deliveries.delivery_uuid` (`uq_webhook_deliveries_uuid`), `document_verification_audits.idempotency_key`, pasangan (`barang_id`, `process_generation`) pada prediksi, tripel (`stock_prediction_id`, `barang_id`, `status`) pada notifikasi prediksi, pasangan (`stock_prediction_notification_id`, `user_id`) pada status baca, serta `stock_prediction_processes.barang_id`.
- `warehouse_stocks.stok` dan `stok_minimum` nonnegatif: MySQL/MariaDB menegakkannya melalui tipe unsigned, sedangkan jalur SQLite migration memakai check constraint eksplisit.
- Nilai status dokumen divalidasi oleh event model, bukan check constraint database: proses `menunggu/diproses/selesai/gagal`; hasil keaslian hanya boleh terisi ketika selesai dan bernilai `asli/mencurigakan/palsu`.

## Audit migration versus model

Yang selaras:

- `Barang` menetapkan tabel nonstandar `barang`, memakai `SoftDeletes`, dan mematikan `UPDATED_AT`, sesuai kolom migration yang tidak memiliki `updated_at`.
- `DocumentVerification` sudah memakai `process_status` dan `authenticity_status`; kolom lama `status` telah dihapus oleh migration terakhir.
- Cast array/JSON, tanggal, datetime, dan decimal pada model-model bisnis sesuai tipe kolom migration.
- Semua `belongsTo` yang dideklarasikan pada model mempunyai kolom dan FK yang sesuai.

Ketidaksesuaian atau relasi yang hanya tersedia di satu lapisan:

- `StokHistory::barang()` ada, tetapi `Barang` tidak memiliki inverse `stokHistories()`.
- Sejumlah FK mempunyai relasi database tetapi tidak mempunyai method Eloquent pada sisi terkait: aktor audit pada `User`, korektor OCR pada `User`, analis prediksi pada `User`, penerima notifikasi prediksi pada `User`, dan peminta proses prediksi pada kedua model terkait.
- `StockPrediction::process()` adalah `hasOne`, tetapi `stock_prediction_processes.stock_prediction_id` tidak unik. Database memungkinkan banyak baris proses merujuk prediksi yang sama.
- `StockPredictionProcess` tidak memiliki relasi balik ke `StockPrediction` untuk FK `stock_prediction_id` dan tidak memiliki relasi peminta untuk FK `requested_by`.
- `source_transaction_id` dicast sebagai integer pada `StockPredictionProcess`, tetapi tidak mempunyai FK ke `stok_transactions` maupun relasi Eloquent. Karena itu ERD menampilkannya sebagai atribut biasa.
- `User` memperoleh relasi `notifications()` dari trait Laravel `Notifiable`; tabel memakai relasi polymorphic tanpa FK. Referensi ke verifikasi dokumen berada dalam `data`, sehingga integritasnya tidak dijamin database.
- `stock_prediction_notifications.read_at` masih ada sebagai status baca lama/global, sementara implementasi kini juga memiliki status baca per pengguna pada `stock_prediction_notification_reads`.
- Relasi multi-gudang tersedia pada kedua lapisan: `Barang` dan `Warehouse` menuju saldo/transaksi, `WarehouseStock` menuju induk/transaksi, serta `Supplier` menuju saldo melalui `Barang`. Relasi langsung lama `Barang::stokTransactions()` tetap dipertahankan bersama relasi through baru `Barang::warehouseStokTransactions()`.
- Migration koreksi `2026_09_16_030000_enforce_stock_history_item_integrity` menggantikan aturan nullable/`SET NULL` sementara dari migration Multi-Gudang tanpa mengedit migration yang telah dijalankan. `down()` mengembalikan kontrak migration sebelumnya tanpa menghapus baris.
- Migration `stock_prediction_notification_reads` mendefinisikan unique pasangan notifikasi/pengguna dan index (`user_id`, `read_at`); keduanya terbentuk pada migration bersih SQLite. Keberadaannya pada database deployment tetap harus diperiksa sebelum rilis.
- `stock_predictions.analyzed_at` tidak memiliki default eksplisit pada source migration. Perilaku fisik `TIMESTAMP` dan representasi kolom JSON dapat berbeda menurut versi/configuration MySQL/MariaDB, sehingga harus diverifikasi pada database target dan tidak diasumsikan dari audit lama.
- ERD memakai tipe ringkas `longtext_json` agar tetap dapat dirender; tipe logis pada migration adalah `json`.
- `stok_histories` dan `stok_transactions` sama-sama merekam mutasi stok, tetapi hanya `stok_transactions` yang memiliki snapshot dan check constraint integritas. Keduanya tetap didokumentasikan karena keduanya memiliki model dan FK aktual ke `barang`.

## Inventaris seluruh tabel migration

| Tabel | Keputusan | Alasan |
|---|---|---|
| `users` | Masuk ERD | Tabel utama dan induk banyak relasi bisnis. |
| `suppliers` | Masuk ERD | Master supplier dan induk langsung barang/transaksi stok. |
| `warehouses` | Masuk ERD | Master gudang dan induk saldo per gudang. |
| `warehouse_stocks` | Masuk ERD | Penghubung langsung barang, gudang, dan transaksi stok. |
| `password_reset_tokens` | Tidak masuk | Infrastruktur autentikasi; tidak ada FK/relasi bisnis. |
| `sessions` | Tidak masuk | Infrastruktur sesi. `user_id` hanya nullable dan berindeks, bukan FK. |
| `cache` | Tidak masuk | Infrastruktur cache. |
| `cache_locks` | Tidak masuk | Infrastruktur lock cache. |
| `jobs` | Tidak masuk | Infrastruktur antrean; payload tidak membentuk relasi database. |
| `job_batches` | Tidak masuk | Infrastruktur batch antrean. |
| `failed_jobs` | Tidak masuk | Infrastruktur kegagalan antrean. |
| `barang` | Masuk ERD | Tabel utama persediaan. |
| `stok_histories` | Masuk ERD | Relasi bisnis langsung ke `barang`; mempunyai model aktual. |
| `stok_transactions` | Masuk ERD | Tabel utama ledger stok. |
| `stok_transaction_actors` | Masuk ERD | Pelaku transaksi dengan relasi langsung ke transaksi dan pengguna. |
| `document_verifications` | Masuk ERD | Tabel utama verifikasi dokumen. |
| `stock_predictions` | Masuk ERD | Tabel utama prediksi stok. |
| `stock_prediction_notifications` | Masuk ERD | Turunan langsung prediksi dan barang. |
| `notifications` | Masuk ERD | Walau merupakan tabel Laravel, dipakai langsung oleh alur notifikasi hasil verifikasi dokumen. |
| `document_verification_audits` | Masuk ERD | Audit langsung verifikasi dokumen dan aktor pengguna. |
| `stock_prediction_notification_reads` | Masuk ERD | Penghubung langsung notifikasi prediksi dengan pengguna. |
| `stock_prediction_processes` | Masuk ERD | State proses langsung untuk barang, pengguna, dan hasil prediksi. |
| `purchase_orders` | Masuk ERD | Header utama modul pengadaan barang (PO). |
| `purchase_order_items` | Masuk ERD | Rincian item barang yang dipesan dalam PO. |
| `purchase_order_status_histories` | Masuk ERD | Riwayat audit transisi status PO. |
| `goods_receipts` | Masuk ERD | Dokumen penerimaan barang fisik (GRN). |
| `goods_receipt_items` | Masuk ERD | Rincian item barang yang diterima pada GRN. |
| `webhook_endpoints` | Masuk ERD | Master endpoint target outbound webhook PO (`/admin/integrations`). |
| `webhook_deliveries` | Masuk ERD | Log pengiriman dan status retry asinkron outbound webhook PO. |
| `personal_access_tokens` | Tidak masuk | Infrastruktur token Bearer Laravel Sanctum untuk autentikasi RESTful API v1. |
| `migrations` | Tidak masuk | Tabel internal Laravel untuk status migration; dibuat oleh migrator, bukan `Schema::create` project. |

Source migration dan tabel internal membentuk **31 tabel** setelah menyertakan `migrations` dan `personal_access_tokens`: **22 tabel bisnis/aplikasi** dimasukkan ke ERD dan **9 tabel framework/internal** dikecualikan.

## Validasi

- Audit statis mencakup seluruh **44 file migration** dan model di repository.
- Seluruh **44 migration** berhasil dijalankan dari nol pada SQLite bersih; hasilnya **31 tabel, 324 kolom, dan 43 FK** (terdiri dari 22 tabel bisnis dengan 272 kolom dan 9 tabel framework dengan 52 kolom), serta kolom baru `warehouses.tipe_gudang`, `webhook_endpoints`, dan `webhook_deliveries` terverifikasi pada MySQL lokal `db_logistik`.
- Migration bersih membuat `GDG-UTAMA`, `GDG-A`, `GDG-B`, dan `GDG-C`, sementara `RealisticLogisticsScenarioSeeder` dan lingkungan operasional lokal menata 10 gudang aktif lintas 3 tier WMS.
- Engine/collation, representasi JSON/timestamp, perilaku constraint, isi backfill, dan drift database target produksi tetap berstatus **Perlu Uji Produksi**.
- Skema akhir memperhitungkan migration lanjutan: penambahan soft delete/foto/input prediksi/snapshot stok/nomor DO, pemisahan skor, penggantian `document_verifications.status` menjadi dua kolom status, `receipt_token` + jejak reversal GRN, `webhook_endpoints`/`webhook_deliveries`, dan `warehouses.tipe_gudang`.
- Setiap garis relasi ber-FK pada ERD dicocokkan dengan deklarasi `foreignId()->constrained()` atau `foreign()->references()`; relasi polymorphic tanpa FK diberi label eksplisit.
- Kardinalitas nullable dan unique dicocokkan dengan migration, bukan diasumsikan dari nama kolom.
- Render fallback SVG sebelumnya tersedia pada [`docs/images/database-erd.svg`](../images/database-erd.svg) (untuk skema terbaru hingga `webhook_endpoints`, `webhook_deliveries`, dan `warehouses.tipe_gudang`, rujuk diagram Mermaid pada dokumen ini).
- Source migration, skema SQLite bersih, model, dan test struktural konsisten untuk jumlah tabel/kolom/FK. Perbandingan drift terhadap database target produksi tetap harus dijalankan sebelum rilis.
