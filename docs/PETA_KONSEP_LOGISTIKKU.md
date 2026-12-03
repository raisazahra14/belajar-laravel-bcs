# Peta Konsep LogistikKu

Dokumen ini menjelaskan tujuan dan cara kerja seluruh fitur LogistikKu. Detail kebutuhan formal berada di [SRS](./srs.md), sedangkan struktur data berada di [ERD](./database/erd.md) dan [Data Dictionary](./data_dictionary.md).

## 1. Arsitektur aplikasi

```mermaid
flowchart LR
    U[Admin, Manager, Staff] --> UI[Blade, Bootstrap, JavaScript]
    UI --> MW[Route, Auth, Middleware, Gate]
    MW --> C[Controller dan Form Request]
    C --> S[Service Laravel]
    S --> DB[(Database)]
    S --> PUB[(Storage foto publik)]
    S --> PRI[(Storage dokumen privat)]
    S --> Q[(Queue database)]
    Q --> J[Job Laravel]
    J --> PY[Python OCR/Prediksi]
    PY --> J
    DB --> UI
```

Browser tidak mengakses database atau Python secara langsung. Laravel memeriksa autentikasi, hak akses, dan input; service menjalankan aturan bisnis; queue memproses pekerjaan berat; hasil disimpan lalu ditampilkan melalui Blade atau endpoint JSON internal.

## 2. Login dan hak akses

| Bagian | Kegunaan |
|---|---|
| Login | Membuat session pengguna dengan email dan password. |
| Normalisasi | Email dipangkas dan diubah menjadi huruf kecil. |
| Perlindungan | Maksimal lima kegagalan per kombinasi email/IP selama 60 detik. |
| Remember-me | Mempertahankan login pada perangkat pengguna bila dipilih. |
| Logout | Menghapus session dan mengganti token CSRF. |
| Reset sesi | Command `php artisan auth:reset-sessions` mengosongkan `remember_token` seluruh user dan membersihkan sesi aktif (via `AuthSessionResetService`). |
| Role | Admin, Manager, dan Staff menentukan fitur yang dapat dijalankan melalui Gate (`manage-barang`, `view-business-analytics`, `view-financials`, `view-all-verifications`, `update-stock`, `view-stock-reports`, `reverse-stock`, `run-stock-prediction`, `approve-restock`) dan Policy (`PurchaseOrderPolicy`, `DocumentVerificationPolicy`). |

Kredensial demo tidak ditampilkan pada halaman login. Middleware `auth`, middleware `role`, Laravel Gate, Form Request, dan pemeriksaan kepemilikan dokumen tetap menegakkan akses di server. Staff dibatasi dengan mode *blind receiving* sehingga kolom finansial (`harga_beli`, `harga_satuan`, `total_biaya`, `unit_cost`) disembunyikan di UI maupun API Resource.

## 3. Master barang, supplier, dan gudang

```mermaid
flowchart TD
    S[Supplier] -->|supplier utama| B[Barang]
    B --> WS[Saldo per Gudang]
    W[Gudang] --> WS
    B --> T[Transaksi Stok]
    WS --> T
    S -->|snapshot supplier| T
```

### Barang

- Menyimpan kode otomatis `BRG-######`, nama, kategori, satuan, lokasi, stok total, harga beli, foto (disimpan ke disk `public` lewat tautan `public/storage` → `storage/app/public`), estimasi pemakaian harian, dan lead time.
- Semua role dapat melihat, mencari, memfilter, dan membuka detail.
- Admin dapat menambah, mengubah, soft delete, restore, dan menghapus permanen jika tidak memiliki dependensi.
- Penggantian foto saat edit maupun penghapusan permanen di Tong Sampah memakai `Barang::deletePhotoIfUnreferenced()` agar file fisik tidak terhapus bila masih dipakai SKU lain.
- Stok tidak diubah dari form edit barang; perubahan harus melalui transaksi stok.

### Supplier

- Menyimpan kode, nama, narahubung, telepon, email, alamat, dan status aktif.
- Dapat menjadi supplier utama barang dan snapshot supplier transaksi.
- Semua role dapat melihat daftar/detail; Admin dapat CRUD.
- Soft delete mempertahankan histori. Force delete mengosongkan FK nullable.

### Gudang

- Menyimpan kode, nama, hierarki operasional (`tipe_gudang`: `central_warehouse`, `regional_hub`, `operational_branch`), alamat, keterangan fungsi operasional, status aktif, dan soft delete.
- Jaringan operasional standar mencakup 10 gudang aktif lintas 3 tier (2 *Central Warehouse*: `GDG-UTAMA`, `GDG-CKR-01`; 3 *Regional Distribution Hub*: `GDG-MRD-02`, `GDG-TNG-03`, `GDG-SBY-04`; 5 *Gudang Operasional / Cabang*: `GDG-A`, `GDG-B`, `GDG-C`, `GDG-CAB-1`, `GDG-CAB-2`), dengan pengurutan daftar otomatis berdasarkan tier hierarki dan filter per `tipe_gudang`.
- `warehouse_stocks` menyimpan saldo unik setiap pasangan barang-gudang beserta metadata lokasi fisik rak (`zone`, `rack_location`, `bin_code`) dan `stok_minimum` per gudang yang dapat diperbarui melalui `PATCH /barang/{barang}/warehouses/{warehouse}/settings`.
- Query indeks dan detail gudang mengecualikan barang soft-deleted (`whereHas('barang')`) sehingga perhitungan Jenis Barang (SKU) dan Total Kuantitas tetap akurat; halaman detail juga menampilkan ringkasan serta 10 riwayat transaksi/mutasi terakhir gudang tersebut.
- Semua role dapat melihat daftar/detail saldo, lokasi rak, dan mutasi gudang; Admin & Manager dapat memperbarui konfigurasi rak/stok minimum gudang; Admin dapat CRUD master gudang.

## 4. Stok masuk dan keluar

```mermaid
flowchart TD
    F[Form stok] --> V{Input dan akses valid?}
    V -- Tidak --> E[Pesan error]
    V -- Ya --> L[Kunci barang dan saldo gudang]
    L --> C{Stok keluar mencukupi?}
    C -- Tidak --> R[Rollback]
    C -- Ya --> U[Ubah saldo gudang dan total barang]
    U --> T[Simpan transaksi dan snapshot]
    T --> A[Simpan pelaku transaksi]
    A --> P[Jadwalkan prediksi setelah commit]
    P --> H[Riwayat, laporan, dan notifikasi]
```

Input dapat mencakup jenis masuk/keluar, jumlah, gudang, supplier, harga satuan, keterangan, tipe/nomor/tanggal referensi, dan dokumen pendukung. Proses memakai transaksi database dan `lockForUpdate()` untuk mencegah kehilangan pembaruan.

Data penting yang dicatat:

- barang dan saldo gudang terkait;
- jenis dan jumlah mutasi;
- supplier saat transaksi;
- stok sebelum/sesudah;
- harga satuan dan sumber harga;
- referensi dokumen dan file;
- pengguna yang menjalankan transaksi;
- waktu pembuatan.

## 5. Transfer antargudang

Transfer memindahkan stok barang dari satu gudang ke gudang lain tanpa mengubah total `barang.stok`.

```mermaid
flowchart LR
    A[Saldo Gudang Asal] -->|Transaksi keluar| G[Transfer Group UUID]
    G -->|Transaksi masuk| B[Saldo Gudang Tujuan]
```

Aturan utama:

- gudang asal dan tujuan harus berbeda dan aktif;
- jumlah harus positif dan tidak melebihi saldo asal;
- dua transaksi dibuat secara atomik dengan `transfer_group_uuid` yang sama;
- jika salah satu langkah gagal, seluruh transfer dibatalkan;
- semua role dapat melakukan transfer karena termasuk kemampuan memperbarui stok.

## 6. Reversal transaksi

Reversal membalik efek transaksi yang salah tanpa menghapus histori.

- Hanya Admin dan Manager.
- Transaksi yang sudah direversal tidak dapat dibalik lagi.
- Sistem membuat transaksi lawan dan menghubungkannya melalui `reversal_of_id`.
- Transaksi asli mencatat `reversed_at` serta `reversed_by`.
- Alasan reversal wajib dicatat.
- Reversal transfer mempertahankan jejak pasangan transfer dan integritas saldo.

## 7. Riwayat dan audit stok

Halaman riwayat menyediakan timeline, tabel berhalaman, grafik snapshot, gudang, supplier, jenis mutasi, pelaku, referensi, serta status reversal. `stok_transactions` adalah ledger utama; `stok_histories` hanya tabel legacy.

`stok_transaction_actors` memisahkan identitas pelaku dari ledger agar akun yang dihapus tidak menghapus transaksi. FK pengguna memakai `SET NULL`, sedangkan record aktor ikut terhapus jika transaksi induknya dihapus.

## 8. Import dan export inventaris

### Import

- Format: XLSX, XLS, atau CSV maksimum 5 MiB.
- Kolom: `kode_barang`, `nama_barang`, `kategori`, `stok`, `satuan`, `lokasi`.
- Semua baris dinormalisasi dan divalidasi sebelum commit.
- Kode baru membuat barang; kode aktif yang sudah ada memperbarui data.
- Target stok diterapkan melalui service transaksi agar ledger dan saldo tetap konsisten.
- Satu kesalahan membatalkan seluruh batch.

### Export

Admin dapat mengekspor inventaris aktif ke CSV, XLSX, atau PDF. Barang dalam Tong Sampah tidak ikut diekspor.

## 9. Dashboard, analitik, dan laporan

### Dashboard operasional

- jumlah barang, stok, kategori, dan stok menipis;
- aktivitas masuk/keluar 7 atau 30 hari;
- grafik dengan alternatif tabel;
- pusat perhatian untuk kondisi yang perlu ditindaklanjuti;
- status prediksi terbaru.

### Analitik bisnis & pengadaan

Dapat diakses oleh **Admin dan Manager** (`/analytics`, melalui Gate `view-business-analytics` & `view-financials`; **Staff** dibatasi mode *blind receiving* tanpa akses modul analitik maupun nilai finansial):

- **Tab 1 — Analitik Inventaris & Mutasi**:
  - mutasi periodik;
  - Fast-Moving, Slow-Moving, dan Dead Stock;
  - valuasi persediaan berdasarkan `harga_beli`;
  - ringkasan per kategori dan gudang;
  - rekonsiliasi total barang dengan jumlah saldo gudang;
  - ringkasan otomatis yang deterministik;
  - export CSV hasil terfilter.
- **Tab 2 — Analitik Pengadaan & Utilisasi Anggaran (`/analytics?tab=procurement`)**:
  - visualisasi tren pengeluaran PO dan realisasi tagihan invoice secara **Bulanan** dan **Kuartalan** (toggle interaktif);
  - komparasi **Total Anggaran Pesanan (PO) vs Realisasi Tagihan Invoice** hasil *Three-Way Matching* (memisahkan status *Cocok Sempurna*, *Selisih/Overbilling*, dan *Belum Ditagih*);
  - distribusi nilai dan volume pengadaan per **Gudang Tujuan** dan per **Kategori Barang**.

Filter supplier, gudang, dan kategori berlaku pada dataset yang relevan. Filter tanggal membatasi mutasi dan periode pengadaan, bukan snapshot valuasi persediaan saat ini.

### Laporan mutasi

Admin dan Manager dapat memfilter laporan berdasarkan tanggal, supplier, gudang, dan kategori, lalu mengekspornya ke CSV, XLSX, atau PDF. Identitas saldo mengikuti rumus:

```text
saldo awal + total masuk - total keluar = saldo akhir
```

## 10. Verifikasi dokumen Laravel-Python

```mermaid
sequenceDiagram
    participant U as Pengguna
    participant L as Laravel
    participant Q as Queue default
    participant P as Python/Tesseract
    participant D as Database/Storage
    U->>L: Upload dokumen dan pilih jenis
    L->>D: Simpan privat, status menunggu
    L->>Q: Dispatch job
    Q->>D: Status diproses
    Q->>P: Path file dan jenis dokumen
    P-->>Q: JSON OCR, metadata, skor, temuan
    Q->>D: Simpan hasil, audit, notifikasi
    L-->>U: Poll status dan tampilkan hasil
```

Kegunaan fitur:

- membantu membaca Surat Jalan, Invoice, dan Bukti Fisik;
- mengekstrak nomor/tanggal dokumen, nomor PO/DO, supplier, nominal, dan metadata lain;
- menghitung readability, completeness, authenticity, overall, dan confidence;
- menyimpan temuan pemeriksaan visual/manipulasi;
- menyediakan **Self-Healing Inline Execution** berbasis *atomic cache lock* apabila dokumen tertahan di antrean $\ge 4$ detik;
- menyediakan antarmuka **Dual-Pane AI Review Workspace** (`/verifications/{id}`) dengan *Sticky Document Inspector* (zoom interaktif) dan kartu KPI *Three-Way Matching* PO;
- menyediakan koreksi metadata, retry, reprocess, download, audit, dan notifikasi.

File PDF/JPG/JPEG/PNG maksimum 10 MiB disimpan privat. Melalui `DocumentVerificationPolicy`, **Staff** hanya dapat mengakses dokumen miliknya sendiri, **Manager** dapat melihat seluruh dokumen verifikasi lintas pengguna (*read-only* via `view-all-verifications`), dan **Admin** atau pemilik dokumen dapat menjalankan aksi mutasi (proses OCR, retry, reprocess, koreksi metadata). Hasil OCR bukan keputusan hukum dan tetap perlu pemeriksaan manusia.

## 11. Prediksi stok & Smart Restock berbasis SLA Vendor

```mermaid
flowchart TD
    S[Transaksi atau analisis manual] --> SC[Scheduler]
    SC --> Q[(Queue stock-predictions)]
    Q --> J[ProcessStockPrediction]
    J --> I[Stok, histori OUT, estimasi, lead time]
    I --> M{Data tersedia}
    M -- Belum ada --> C[Cold-start]
    M -- Terbatas --> A[Simple average]
    M -- Cukup --> ML[Machine learning]
    C --> O[Hasil dan rekomendasi]
    A --> O
    ML --> O
    J -- Python gagal --> F[Fallback Laravel]
    F --> O
    O --> SLA[Evaluasi SLA Vendor Terbaik]
    SLA --> N[1-Click Create PO & Notifikasi]
```

Prediksi menghasilkan status Aman, Waspada, Perlu Restock, Mendesak, atau Perlu Ditinjau beserta kebutuhan, tanggal minimum/habis, safety stock, jumlah restock, metode, confidence, dan alasan. Perhitungan memfilter mutasi operasional efektif (`StokTransaction::effectiveOperational()`), menjumlahkan stok pesanan terbuka (`incoming_po_stock` dari PO `approved`/`partially_received`), dan memakai ambang minimum dinamis `Barang::effectiveMinimumStock()` (`max(5, SUM(warehouse_stocks.stok_minimum))`). Selain itu, `python/stock_predictor.py` menjalankan **Backtesting Kandidat Model** (*train/holdout* untuk `simple_average`, `linear_regression`, dan `seasonal_exponential_smoothing` bila histori $\ge 14$ hari dan $\ge 4$ hari transaksi keluar) untuk menghitung metrik **`MAPE` (`window_mape`, `daily_mape`)**, **`sMAPE`**, **`RMSE`**, **`MAE`**, serta **`accuracy_grade`** (`Tinggi` $\le 15\%$, `Sedang` $\le 35\%$, `Rendah` $> 35\%$) yang ditampilkan pada tabel perbandingan kandidat di `/prediksi-stok`.

Semua role dapat melihat hasil. Admin/Manager dapat menjalankan analisis, melihat proses, menerapkan rekomendasi ke form stok masuk, atau menekan tombol **`1-Click Create PO`** yang secara otomatis memilih vendor dengan skor kepatuhan SLA tertinggi (`COMPLIANT`, *On-Time Delivery* terbaik) dan mengisi form PO (`/purchase-orders/create?from_prediction={id}`). Perubahan `stok_minimum` gudang atau status PO juga otomatis memicu penjadwalan ulang prediksi. Prediksi tidak pernah mengubah stok secara otomatis.

## 12. Pengadaan barang (Purchase Order, Goods Receipt, Three-Way Matching & SLA Vendor)

- **Purchase Order (`PO-YYYYMMDD-XXXX`)**: Dikelola melalui state machine 7 status (`Draft`, `Pending Approval`, `Approved`, `Rejected`, `Partially Received`, `Completed`, `Cancelled`) dengan prinsip *Separation of Duty* (*Maker-Checker*). Kolom finansial (`harga_satuan`, `total_biaya`, `unit_cost`, belanja bulanan) dijaga dengan *Blind Receiving* (`view-financials`) sehingga tidak ditampilkan kepada Staff gudang.
- **Goods Receipt Note (`GRN-YYYYMMDD-XXXX`) & Scanner Barcode/QR**: Penerimaan fisik bertahap atau penuh yang atomik menambah saldo `warehouse_stocks` dan membukukan `stok_transactions`. Dilengkapi **Pemindai Barcode / QR Code (`BRG-######`)** di dalam modal `#goodsReceiptModal` (via kamera `BarcodeDetector` maupun *USB/Bluetooth Scanner*) untuk menaikkan kuantitas tiba secara otomatis sesuai *step increment* tanpa risiko salah input.
- **Three-Way Matching**: Mencocokkan PO, penerimaan fisik GRN, dan tagihan Invoice/Surat Jalan hasil OCR untuk mendeteksi selisih kuantitas atau harga satuan.
- **Vendor Performance & SLA Governance (`/suppliers/performance`)**: Menghitung *On-Time Delivery Rate*, *Fulfillment Rate*, *Discrepancy Rate*, distribusi keterlambatan, dan status kepatuhan SLA (`COMPLIANT`, `WARNING`, `BREACHED`), lengkap dengan ekspor ke Excel (`.xlsx`), CSV, dan PDF Landscape.

## 13. Pusat notifikasi

Pusat notifikasi menggabungkan:

- hasil verifikasi dokumen;
- perubahan risiko prediksi;
- pengajuan, persetujuan, penolakan, penerimaan, dan keterlambatan Purchase Order;
- kondisi stok yang memerlukan perhatian.

Badge diperbarui melalui polling endpoint internal. Pengguna dapat membuka sumber notifikasi serta menandai satu atau semua notifikasi telah dibaca. Status baca prediksi disimpan per pengguna sehingga tidak saling memengaruhi.

## 14. Data aktif

| Kelompok | Tabel utama |
|---|---|
| Identitas | `users`, `sessions`, `password_reset_tokens` |
| Master | `barang`, `suppliers`, `warehouses`, `warehouse_stocks` |
| Transaksi | `stok_transactions`, `stok_transaction_actors`, `stok_histories` |
| Pengadaan | `purchase_orders`, `purchase_order_items`, `purchase_order_status_histories`, `goods_receipts`, `goods_receipt_items` |
| Integrasi & Webhook | `webhook_endpoints`, `webhook_deliveries` |
| OCR | `document_verifications`, `document_verification_audits`, `notifications` |
| Prediksi | `stock_predictions`, `stock_prediction_processes`, `stock_prediction_notifications`, `stock_prediction_notification_reads` |
| Infrastruktur | `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations`, `personal_access_tokens` |

## 14b. RESTful API v1 (`/api/v1/*`), Pusat Integrasi (`/admin/integrations`), System Health & E2E

- **RESTful API v1**: Menyediakan 19 path / 26 operasi (24 rute Laravel) berotentikasi Laravel Sanctum (`auth:sanctum` + `ability:<scope>`) untuk cek status, login/logout/profil token, CRUD master barang & cek stok real-time POS, mutasi/transfer/reversal stok, serta siklus penuh Purchase Order & penerimaan fisik GRN barcode. Dilengkapi spesifikasi OpenAPI 3.0.3 (`/docs/openapi.yaml`), portal Swagger UI (`/docs/api`), dan header deprekasi (`Deprecation`, `Sunset`, `Link`) pada rute legacy `/api/*`.
- **Pusat Integrasi Admin (`/admin/integrations`) & Async Webhook Queue**: Admin dapat mengelola endpoint webhook (`webhook_endpoints`), menguji ping (`webhook.test`), memantau log & mengulang pengiriman gagal (`webhook_deliveries`), serta menerbitkan/mencabut/membersihkan token Sanctum melalui UI. Notifikasi transisi PO dikirim secara asinkron setelah commit via `SendPurchaseOrderWebhook` dengan *exponential backoff* `[10, 60, 300]` detik dan tanda tangan `HMAC-SHA256`.
- **System Health (`/admin/system-health`)**: Memantau kesehatan database (termasuk pendeteksian selisih `barang.stok != SUM(warehouse_stocks.stok)`), heartbeat scheduler (`system:heartbeat`) & queue worker, ketersediaan runtime Python & Tesseract OCR, serta ruang penyimpanan disk secara lintas platform.
- **E2E Browser Testing (Playwright)**: Pengujian end-to-end otomatis (`npm run test:e2e`, `tests/e2e/critical-procurement-flow.spec.mjs`) memverifikasi alur kritis pengadaan di browser secara deterministik.

## 15. Prinsip operasional

1. Ubah stok melalui transaksi, transfer, reversal, atau import resmi—bukan edit langsung database.
2. Jumlah seluruh `warehouse_stocks.stok` harus konsisten dengan `barang.stok`.
3. Jalankan worker `default` untuk OCR dan `stock-predictions` untuk prediksi.
4. Jangan menganggap hasil OCR atau confidence prediksi sebagai kepastian.
5. Pertahankan dokumen verifikasi pada storage privat.
6. Jangan menjalankan `migrate:fresh` pada database yang datanya harus dipertahankan.
7. Setelah perubahan kode worker, jalankan `php artisan queue:restart`.
8. Jangan commit `.env`, database lokal, dokumen pengguna, log, atau backup.
