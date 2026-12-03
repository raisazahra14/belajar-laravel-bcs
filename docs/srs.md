<a id="srs-logistikku"></a>

# Software Requirements Specification (SRS)

## Sistem Inventaris LogistikKu

| Informasi | Nilai |
|---|---|
| ID dokumen | SRS-LOGISTIKKU-1.7 |
| Versi | 1.7 |
| Tanggal pembaruan | 1 Desember 2026 |
| Status | Baseline as-built terverifikasi lokal |
| Teknologi utama | Laravel 12, PHP 8.2/8.3+, Laravel Sanctum 4, OpenAPI 3.0.3 / Swagger UI, SQLite/MySQL, Python, Tesseract OCR, Playwright |
| Sumber implementasi | Route, controller, request, service, job, model, migration, view, dan test repository |

Dokumen ini menjelaskan fitur dan kegunaan yang benar-benar tersedia dalam aplikasi. Jika uraian berbeda dari implementasi, kode, migration, dan pengujian pada baseline repository menjadi bukti perilaku aktual.

### Daftar isi

1. [Informasi dan riwayat dokumen](#1-informasi-dan-riwayat-dokumen)
2. [Pendahuluan](#2-pendahuluan)
3. [Gambaran umum](#3-gambaran-umum-sistem)
4. [Kebutuhan fungsional](#4-kebutuhan-fungsional)
5. [Kebutuhan nonfungsional](#5-kebutuhan-nonfungsional)
6. [Hak akses](#6-hak-akses-pengguna)
7. [Aturan bisnis](#7-aturan-bisnis)
8. [Antarmuka dan dependensi](#8-antarmuka-dan-dependensi)
9. [Deployment dan keamanan](#9-deployment-batasan-dan-keamanan)
10. [Diagram](#10-use-case-dan-activity-diagram)
11. [Kriteria penerimaan](#11-kriteria-penerimaan)
12. [Ketertelusuran](#12-matriks-ketertelusuran-kebutuhan)
13. [Batasan pengembangan](#13-bagian-yang-masih-perlu-dipastikan)

---

## 1. Informasi dan Riwayat Dokumen

### 1.1 Riwayat revisi

| Versi | Tanggal | Perubahan |
|---|---|---|
| 1.0 | 15 September 2026 | Konsolidasi SRS awal. |
| 1.1 | 15 September 2026 | Audit persona, upload, dan diagram. |
| 1.2 | 17 September 2026 | Supplier, Multi-Gudang, ERD, dan Data Dictionary. |
| 1.3 | 21 September 2026 | CRUD supplier/gudang dan audit migration bersih. |
| 1.4 | 5 Oktober 2026 | Login baru, gudang A/B/C, transfer, reversal, audit pelaku, referensi transaksi, laporan mutasi, analitik, valuasi, rekonsiliasi, dan pusat notifikasi. |
| 1.5 | 5 November 2026 | Modul Pengadaan (PO & GRN), Pemindai Barcode/QR Code Penerimaan Fisik (`BRG-######`), Three-Way Matching OCR, Dual-Pane AI Review Workspace & Self-Healing OCR, Vendor Performance & SLA Governance (ekspor Excel/CSV/PDF), Smart Restock AI + Best Vendor SLA (`1-Click Create PO`), dan Procurement Analytics & Budget Utilization Dashboard (`/analytics?tab=procurement`). |
| 1.6 | 23 November 2026 | RESTful API v1 Paritas Penuh (20 path / 21 operasi: Sanctum Scoped Token Abilities, Barang & Cek Stok POS, Adjust/Transfer/Reverse Stok, Siklus Penuh PO & GRN Barcode), Dokumentasi OpenAPI 3.0.3 & Portal Swagger UI (`/docs/api`), Deprekasi Rute Legacy `/api/*` (`Deprecation`/`Sunset`/`Link`), Lokasi Rak Fisik & Stok Minimum per Gudang (`effectiveMinimumStock()`), Prediksi Stok dengan `incoming_po_stock` & `effectiveOperational()`, Idempotensi `receipt_token` & SoftDeletes Audit Reversal GRN, serta Dasbor System Health & Observability (`/admin/system-health`: Heartbeat Scheduler/Queue Worker & Konsistensi Saldo Master vs Gudang). |
| 1.7 | 1 Desember 2026 | Hierarki Gudang WMS 3-Tier (`warehouses.tipe_gudang`, penataan 10 gudang, filter & urutan hierarki, lokasi rak/zona/bin lengkap, eksklusi barang soft-deleted & riwayat mutasi di detail gudang, fix MySQL `ONLY_FULL_GROUP_BY`), Katalog Foto WebP & Guard Penghapusan Foto Bersama (`Barang::deletePhotoIfUnreferenced()`), Pusat Integrasi Admin (`/admin/integrations`), Async Outbound Webhook Queue (`SendPurchaseOrderWebhook` + tabel `webhook_endpoints` & `webhook_deliveries`), ML Backtesting (`MAPE`, `sMAPE`, `RMSE`, `MAE`, `accuracy_grade`), Penyelarasan RBAC (*Blind Receiving* finansial Staff, akses Analitik & baca OCR lintas pengguna untuk Manager), command `auth:reset-sessions`, perbaikan KPI `monthly_spend` & subquery `GROUP BY`, serta Playwright E2E (`npm run test:e2e`). |

### 1.2 Status kebutuhan

| Status | Arti |
|---|---|
| Sudah Tersedia | Implementasi dan bukti pengujian ditemukan. |
| Tersedia Sebagian | Implementasi tersedia tetapi cakupan atau bukti tertentu belum lengkap. |
| Perlu Uji Produksi | Berhasil diverifikasi lokal tetapi belum dibuktikan pada infrastruktur produksi. |
| Di Luar Cakupan | Sengaja tidak menjadi fitur baseline. |

### 1.3 Sumber normatif

- [ERD](./database/erd.md) dan [Data Dictionary](./data_dictionary.md).
- Seluruh source code dan pengujian dalam repository.
- [README utama](../README.md) untuk prosedur instalasi dan operasi.

---

## 2. Pendahuluan

### 2.1 Tujuan

LogistikKu menyediakan satu sistem untuk mencatat persediaan, menjaga integritas saldo setiap gudang, menelusuri transaksi, mengelola dokumen, dan membantu perencanaan restock.

### 2.2 Ruang lingkup

Sistem mencakup:

- autentikasi session, hak akses berbasis role, dan reset sesi massal (`auth:reset-sessions`);
- master barang (lengkap dengan katalog foto WebP & guard foto bersama), supplier, gudang berhierarki WMS 3-Tier (`tipe_gudang`), serta pengguna;
- stok masuk/keluar, transfer gudang, reversal, dan histori audit;
- pengadaan barang (Purchase Order, Goods Receipt Note + Pemindai Barcode/QR, *Blind Receiving* finansial Staff, Three-Way Matching OCR, dan Vendor Performance SLA);
- import/export inventaris dan laporan mutasi;
- dashboard, stok menipis, analitik inventaris, analitik pengadaan & utilisasi anggaran (Admin & Manager), valuasi, dan rekonsiliasi;
- OCR Surat Jalan, Invoice, serta Bukti Fisik dengan Dual-Pane AI Review Workspace, Self-Healing OCR, serta akses baca lintas pengguna untuk Admin/Manager;
- prediksi restock (`effectiveOperational` + `incoming_po_stock` + `effectiveMinimumStock`) + Backtesting model (`MAPE`, `sMAPE`, `RMSE`, `MAE`), Smart Restock AI berbasis evaluasi SLA vendor (`1-Click Create PO`), dan pusat notifikasi;
- integrasi RESTful API v1 (`/api/v1/*`) dengan Laravel Sanctum (`abilities[]`), OpenAPI 3.0.3 (`/docs/openapi.yaml`), Swagger UI (`/docs/api`), deprekasi bertahap rute legacy `/api/*`, Pusat Integrasi Admin (`/admin/integrations`), serta Async Outbound Webhook Queue (`SendPurchaseOrderWebhook` + HMAC-SHA256);
- dasbor pemantauan kesehatan infrastruktur & observabilitas (`/admin/system-health`: database, konsistensi saldo master vs gudang, heartbeat queue worker & scheduler, Python/Tesseract, storage) dan pengujian browser E2E Playwright (`npm run test:e2e`).

Di luar baseline:

- permission dinamis di luar tiga role tetap (`admin`, `manager`, `staff`);
- perubahan stok otomatis tanpa tindakan pengguna;
- keputusan hukum final tentang keaslian dokumen;
- jaminan kapasitas/performa produksi tanpa uji lingkungan target.

### 2.3 Istilah

| Istilah | Definisi |
|---|---|
| Stok total | `barang.stok`, jumlah saldo barang di seluruh gudang. |
| Saldo gudang | `warehouse_stocks.stok` untuk satu pasangan barang-gudang. |
| Ledger | `stok_transactions`, catatan utama seluruh mutasi stok. |
| Transfer | Pasangan transaksi keluar/masuk antargudang dengan satu UUID. |
| Reversal | Transaksi lawan yang membatalkan dampak transaksi salah tanpa menghapus histori. |
| Snapshot | Nilai stok, supplier, harga, atau referensi yang dibekukan saat transaksi. |
| Purchase Order (PO) | Dokumen pemesanan barang resmi ke supplier dengan 7 status siklus hidup. |
| Goods Receipt Note (GRN) | Berita Acara Penerimaan Barang fisik di gudang (`GRN-YYYYMMDD-XXXX`). |
| Three-Way Matching | Rekonsiliasi tiga arah antara dokumen PO, penerimaan fisik GRN, dan Invoice/Surat Jalan hasil OCR. |
| SLA Vendor | Kepatuhan kontrak rekanan berdasarkan ketepatan waktu (*On-Time Rate*), rasio pemenuhan (*Fulfillment Rate*), dan selisih (*Discrepancy Rate*). |
| OCR | Ekstraksi teks/metadata dari dokumen gambar atau PDF. |
| Cold-start | Prediksi berdasarkan estimasi karena histori belum cukup. |
| Confidence | Ukuran keyakinan perhitungan, bukan kepastian. |

---

## 3. Gambaran Umum Sistem

### 3.1 Perspektif

LogistikKu adalah aplikasi web Laravel. Blade/JavaScript menjadi antarmuka; middleware, Gate, dan Form Request menangani akses/validasi; service menjalankan aturan bisnis; database menyimpan state; queue dan Python menangani OCR/prediksi.

| Lapisan | Tanggung jawab |
|---|---|
| UI | Form, tabel, grafik, pemindai Barcode/QR, Dual-Pane OCR Inspector, status, notifikasi, dan respons pengguna. |
| Laravel HTTP | Route web & `/api/v1/*`, autentikasi (session & Sanctum), otorisasi Gate/Policy/abilities, validasi FormRequest, serta respon HTML/JSON. |
| Service | Stok atomik, transfer, reversal, pengadaan (PO/GRN), Three-Way Matching, evaluasi SLA vendor, analitik inventaris & pengadaan, outbound webhook HMAC, import, laporan, notifikasi, reset sesi. |
| Queue/job | OCR (`ProcessDocumentVerification`), prediksi (`ProcessStockPrediction`), dan pengiriman outbound webhook (`SendPurchaseOrderWebhook`) di background (dilengkapi *self-healing inline execution* untuk OCR). |
| Database | Master, saldo & lokasi rak gudang, ledger, pengadaan (PO/GRN), endpoint & log pengiriman webhook, audit, session, cache, token Sanctum, dan queue. |
| Storage | Foto barang publik (`public/storage` → `storage/app/public`) dan dokumen verifikasi privat. |
| Python | OCR/analisis citra serta kalkulasi prediksi dan backtesting (`MAPE`, `sMAPE`, `RMSE`, `MAE`). |

### 3.2 Aktor

| Aktor | Tujuan |
|---|---|
| Admin | Mengelola master, akun, analitik inventaris & pengadaan, Pusat Integrasi (`/admin/integrations`), System Health (`/admin/system-health`), import/export, pengadaan PO/GRN, dan seluruh proses inventaris. |
| Manager | Memantau/mengoreksi operasi, mengakses Analitik Inventaris & Pengadaan, menyetujui/menolak atau membuat PO (*Maker-Checker*), laporan, reversal, prediksi & Smart Restock PO, kinerja vendor, dan melihat seluruh verifikasi dokumen OCR. |
| Staff | Menjalankan operasi gudang, membuat/mengajukan PO, menerima barang fisik (GRN + scan Barcode/QR dalam mode *blind receiving* tanpa kolom finansial), dan mengelola dokumen OCR sendiri. |
| Worker | Menyelesaikan OCR, prediksi stok, dan pengiriman outbound webhook asinkron (`SendPurchaseOrderWebhook`) serta memperbarui status/notifikasi. |
| Operator | Menyediakan database, worker, storage, Python, Tesseract, backup, dan monitoring. |

### 3.3 Data utama

Migration bersih membentuk **31 tabel, 324 kolom, dan 43 FK**. Dua puluh dua tabel bisnis/aplikasi (272 kolom) menangani inventaris, multi-gudang berhierarki, pengadaan (PO & GRN), outbound webhook (`webhook_endpoints`, `webhook_deliveries`), verifikasi OCR, dan prediksi stok; sembilan tabel framework/internal (52 kolom) menangani session, cache, queue, token Sanctum (`personal_access_tokens`), dan migration.

---

## 4. Kebutuhan Fungsional

### 4.1 Autentikasi dan pengguna

| ID | Kebutuhan dan kegunaan | Status |
|---|---|---|
| FR-AUTH-001 | Pengguna dapat login dengan email/password; email dinormalisasi dan session diregenerasi. | Sudah Tersedia |
| FR-AUTH-002 | Pengguna dapat memilih remember-me dan logout dengan invalidasi session/token CSRF. | Sudah Tersedia |
| FR-AUTH-003 | Login gagal dibatasi lima kali per email/IP selama 60 detik dan menampilkan pesan aman. | Sudah Tersedia |
| FR-AUTH-004 | Guest yang membuka fitur terlindungi diarahkan ke `/login`; pengguna aktif tidak kembali ke form login. | Sudah Tersedia |
| FR-AUTH-005 | Admin dapat CRUD pengguna; aplikasi memakai role `admin`, `manager`, dan `staff`. | Sudah Tersedia |
| FR-AUTH-006 | Kredensial akun demo tidak boleh ditampilkan pada halaman login; dokumentasi lokal menjadi sumber kredensial pengembangan. | Sudah Tersedia |
| FR-AUTH-007 | Operator dapat menjalankan `php artisan auth:reset-sessions` untuk mengosongkan `remember_token` seluruh pengguna dan membersihkan sesi login aktif melalui `AuthSessionResetService`. | Sudah Tersedia |

### 4.2 Master dan inventaris

| ID | Kebutuhan dan kegunaan | Status |
|---|---|---|
| FR-INV-001 | Semua role dapat melihat, mencari kode/nama/lokasi, memfilter kategori/status, mengurutkan, dan membuka detail barang aktif beserta panel visualisasi distribusi stok per gudang. | Sudah Tersedia |
| FR-INV-002 | Admin dapat membuat barang dengan kode `BRG-######`, supplier, kategori, satuan, harga beli, lokasi, foto, estimasi penggunaan, dan lead time. | Sudah Tersedia |
| FR-INV-003 | Admin dapat mengubah master barang tanpa mengubah kode/stok langsung. | Sudah Tersedia |
| FR-INV-004 | Admin dapat soft delete, restore, hapus permanen aman, dan aksi massal di Tong Sampah. | Sudah Tersedia |
| FR-INV-005 | Sistem menampilkan stok menipis ketika total stok `<= 5`. | Sudah Tersedia |
| FR-INV-006 | Semua role dapat melihat supplier; Admin dapat CRUD supplier aktif/nonaktif. | Sudah Tersedia |
| FR-INV-007 | Semua role dapat melihat daftar & detail gudang beserta saldo dan mutasi aktif; Admin dapat CRUD gudang aktif/nonaktif dengan klasifikasi hierarki WMS 3-Tier (`tipe_gudang`: `central_warehouse`, `regional_hub`, `operational_branch`). | Sudah Tersedia |
| FR-INV-008 | Gudang standar `GDG-UTAMA`, `GDG-A`, `GDG-B`, dan `GDG-C` dibuat migration secara idempoten; `RealisticLogisticsScenarioSeeder` dan konfigurasi operasional mendukung 10 gudang aktif berhierarki lengkap dengan alamat, keterangan, serta lokasi rak `zone`, `rack_location`, dan `bin_code`. | Sudah Tersedia |
| FR-INV-009 | Satu pasangan barang-gudang hanya mempunyai satu record saldo. | Sudah Tersedia |
| FR-INV-010 | Halaman gudang (`/warehouses` & `/warehouses/{warehouse}`) mengecualikan barang soft-deleted (`whereHas('barang')`) dari hitung Jenis Barang (SKU) dan Total Kuantitas, mengurutkan serta memfilter berdasarkan `tipe_gudang`, dan menampilkan ringkasan serta 10 mutasi terakhir (kompatibel MySQL `ONLY_FULL_GROUP_BY`). | Sudah Tersedia |
| FR-INV-011 | Penggantian foto saat edit barang atau penghapusan permanen di Tong Sampah menjaga file foto bersama melalui `Barang::deletePhotoIfUnreferenced()` dan menyajikan file lewat tautan `public/storage` → `storage/app/public`. | Sudah Tersedia |

### 4.3 Transaksi, transfer, reversal, dan riwayat stok

| ID | Kebutuhan dan kegunaan | Status |
|---|---|---|
| FR-STK-001 | Semua role dapat mencatat stok masuk/keluar dengan jumlah positif, gudang, supplier, harga, keterangan, serta referensi opsional. | Sudah Tersedia |
| FR-STK-002 | Sistem menolak stok keluar yang melebihi saldo gudang atau total stok. | Sudah Tersedia |
| FR-STK-003 | Perubahan saldo, total barang, transaksi, dan pelaku berlangsung atomik dengan penguncian data. | Sudah Tersedia |
| FR-STK-004 | Ledger menyimpan jenis mutasi, stok sebelum/sesudah, supplier, unit cost/sumber, dokumen referensi, dan pelaku. | Sudah Tersedia |
| FR-STK-005 | Semua role dapat mentransfer barang antar gudang aktif; asal dan tujuan harus berbeda dan saldo asal cukup. | Sudah Tersedia |
| FR-STK-006 | Transfer membuat pasangan transaksi keluar/masuk dengan `transfer_group_uuid` sama dan tidak mengubah total barang. | Sudah Tersedia |
| FR-STK-007 | Admin/Manager dapat melakukan reversal beralasan; transaksi asli tetap ada dan ditandai. | Sudah Tersedia |
| FR-STK-008 | Transaksi yang telah direversal tidak dapat direversal ulang. | Sudah Tersedia |
| FR-STK-009 | Riwayat menampilkan timeline, tabel, grafik, gudang, supplier, pelaku, referensi, transfer, dan reversal. | Sudah Tersedia |
| FR-STK-010 | Prediksi baru dijadwalkan setelah transaksi berhasil di-commit. | Sudah Tersedia |

### 4.4 Import dan export

| ID | Kebutuhan dan kegunaan | Status |
|---|---|---|
| FR-IO-001 | Admin dapat mengunduh template XLSX/CSV. | Sudah Tersedia |
| FR-IO-002 | Admin dapat mengimpor XLSX/XLS/CSV maksimum 5 MiB dengan enam kolom wajib. | Sudah Tersedia |
| FR-IO-003 | Seluruh batch divalidasi sebelum commit; satu kegagalan membatalkan semua perubahan. | Sudah Tersedia |
| FR-IO-004 | Stok target hasil import diterapkan melalui service transaksi agar ledger/saldo konsisten. | Sudah Tersedia |
| FR-IO-005 | Admin dapat mengekspor inventaris aktif ke CSV, XLSX, atau PDF. | Sudah Tersedia |

### 4.5 Dashboard, analitik, laporan, dan notifikasi

| ID | Kebutuhan dan kegunaan | Status |
|---|---|---|
| FR-AN-001 | Dashboard menampilkan jumlah barang/stok/kategori, stok menipis, aktivitas 7/30 hari, dan pusat perhatian. | Sudah Tersedia |
| FR-AN-002 | Admin dan Manager (`view-business-analytics`) dapat melihat mutasi, Fast/Slow/Dead Stock, valuasi, distribusi kategori/gudang, dan rekonsiliasi saldo pada Tab Analitik Inventaris. | Sudah Tersedia |
| FR-AN-003 | Valuasi menggunakan saldo terkini dikali harga beli dan membedakan harga kosong dari nol. | Sudah Tersedia |
| FR-AN-004 | Filter supplier/gudang/kategori diterapkan pada dataset relevan; tanggal hanya membatasi mutasi. | Sudah Tersedia |
| FR-AN-005 | Ringkasan otomatis analitik bersifat deterministik dan menyatakan keterbatasan data. | Sudah Tersedia |
| FR-AN-006 | Admin/Manager dapat melihat laporan mutasi dengan identitas saldo awal + masuk - keluar = akhir. | Sudah Tersedia |
| FR-AN-007 | Laporan mutasi dapat diekspor ke CSV, XLSX, PDF; analitik dapat diekspor CSV. | Sudah Tersedia |
| FR-AN-008 | Pusat notifikasi menggabungkan OCR, prediksi, siklus hidup PO, dan perhatian operasional; pengguna dapat membuka serta menandai dibaca. | Sudah Tersedia |
| FR-AN-009 | Admin dan Manager dapat membuka Tab Analitik Pengadaan & Utilisasi Anggaran (`/analytics?tab=procurement`) untuk memantau tren pengeluaran PO Bulanan/Kuartalan (dengan subquery `GROUP BY` kompatibel MySQL strict mode), komparasi Anggaran PO vs Realisasi Tagihan Invoice hasil Three-Way Matching, distribusi per gudang/kategori, serta KPI `monthly_spend` berbatas `[startOfMonth, nextMonthStart)`. | Sudah Tersedia |

### 4.6 Verifikasi dokumen OCR

| ID | Kebutuhan dan kegunaan | Status |
|---|---|---|
| FR-OCR-001 | Semua role dapat upload Surat Jalan, Invoice, atau Bukti Fisik berformat PDF/JPG/JPEG/PNG maksimum 10 MiB. | Sudah Tersedia |
| FR-OCR-002 | File disimpan privat per pengguna; upload membuat status `menunggu` dan job queue `default`. | Sudah Tersedia |
| FR-OCR-003 | Python/Tesseract mengekstrak teks/metadata serta skor readability, completeness, authenticity, overall, confidence, dan temuan. | Sudah Tersedia |
| FR-OCR-004 | Status proses `menunggu/diproses/selesai/gagal` terpisah dari hasil `asli/mencurigakan/palsu`. | Sudah Tersedia |
| FR-OCR-005 | Admin dan Manager dapat melihat seluruh dokumen lintas pengguna (`DocumentVerificationPolicy::viewAll` / Gate `view-all-verifications`); Staff hanya dokumen sendiri; mutasi OCR terbatas pada Admin atau pemilik dokumen. | Sudah Tersedia |
| FR-OCR-006 | Pemilik/Admin dapat mengoreksi metadata dan memperoleh jejak audit before/after pada antarmuka Dual-Pane AI Review Workspace (`/verifications/{id}`). | Sudah Tersedia |
| FR-OCR-007 | Pengguna berhak dapat retry proses gagal, reprocess hasil, memantau status, dan mengunduh file. | Sudah Tersedia |
| FR-OCR-008 | Hasil selesai/gagal menghasilkan notifikasi idempoten untuk pemilik. | Sudah Tersedia |
| FR-OCR-009 | Sistem menjalankan mekanisme *Self-Healing Inline Execution* berbasis *atomic cache lock* apabila dokumen mengendap di antrean $\ge 4$ detik, disertai tombol eksekusi instan. | Sudah Tersedia |

### 4.7 Prediksi stok & Smart Restock SLA

| ID | Kebutuhan dan kegunaan | Status |
|---|---|---|
| FR-ML-001 | Semua role dapat melihat hasil; Admin/Manager dapat menganalisis satu/semua barang. | Sudah Tersedia |
| FR-ML-002 | Analisis berjalan di queue `stock-predictions` dengan state waiting/processing/completed/failed. | Sudah Tersedia |
| FR-ML-003 | Input mencakup stok, histori keluar, minimum, estimasi harian, lead time, horizon, dan kecukupan histori. | Sudah Tersedia |
| FR-ML-004 | Engine memilih `cold_start`, `simple_average`, atau `machine_learning` sesuai data. | Sudah Tersedia |
| FR-ML-005 | Hasil mencakup risiko, kebutuhan, tanggal minimum/habis, safety stock, restock, metode, confidence, dan alasan. | Sudah Tersedia |
| FR-ML-006 | Laravel memakai fallback lokal bila Python timeout/gagal/JSON invalid. | Sudah Tersedia |
| FR-ML-007 | Scheduler menjaga satu proses aktif per barang dan generation terbaru. | Sudah Tersedia |
| FR-ML-008 | Admin/Manager dapat menerapkan rekomendasi ke form stok masuk; stok tidak berubah otomatis. | Sudah Tersedia |
| FR-ML-009 | Perubahan risiko ke Perlu Restock/Mendesak membuat notifikasi dengan status baca per pengguna. | Sudah Tersedia |
| FR-ML-010 | Sistem menghubungkan rekomendasi restock (`/prediksi-stok`) dengan evaluasi SLA vendor (`SupplierPerformanceService`), otomatis menyarankan supplier aktif berstatus SLA tertinggi (`COMPLIANT`, On-Time Delivery terbaik) dan menyediakan tombol `1-Click Create PO` (`/purchase-orders/create?from_prediction={id}`). | Sudah Tersedia |
| FR-ML-011 | `python/stock_predictor.py` menjalankan evaluasi *backtesting* *train/holdout* kandidat model (`simple_average`, `linear_regression`, `seasonal_exponential_smoothing`) dengan metrik `MAPE` (`window_mape`, `daily_mape`), `sMAPE`, `RMSE`, `MAE`, serta `accuracy_grade` (`Tinggi`, `Sedang`, `Rendah`) bila histori $\ge 14$ hari dan $\ge 4$ hari transaksi keluar, lalu menampilkannya di `/prediksi-stok`. | Sudah Tersedia |

### 4.8 Pengadaan barang (Purchase Order, Goods Receipt, Three-Way Matching & SLA Vendor)

| ID | Kebutuhan dan kegunaan | Status |
|---|---|---|
| FR-PO-001 | Admin, Manager, dan Staff dapat membuat draft Purchase Order multi-item dengan nomor otomatis `PO-YYYYMMDD-XXXX`; edit/submit/revise/withdraw terbatas pada Admin atau pembuat PO. | Sudah Tersedia |
| FR-PO-002 | Siklus hidup 7 status PO (`Draft`, `Pending Approval`, `Approved`, `Rejected`, `Partially Received`, `Completed`, `Cancelled`) dikendalikan oleh `PurchaseOrderStateMachine` dan dicatat pada `purchase_order_status_histories`. | Sudah Tersedia |
| FR-PO-003 | Manager dan Admin dapat menyetujui atau menolak PO berstatus `Pending Approval` dengan aturan *Separation of Duty* (`approver_id !== created_by`). | Sudah Tersedia |
| FR-PO-004 | Admin dan Staff dapat mencatat penerimaan fisik barang (*Goods Receipt Note* / `GRN-YYYYMMDD-XXXX`) secara bertahap atau penuh yang atomik menambah `warehouse_stocks` dan `stok_transactions` dengan validasi *anti-over-receipt*. | Sudah Tersedia |
| FR-PO-005 | Modal penerimaan barang fisik (`#goodsReceiptModal`) menyediakan pemindai Barcode / QR Code (`BRG-######`) via kamera (`BarcodeDetector` API) maupun *USB/Bluetooth Scanner* untuk menaikkan kuantitas tiba secara otomatis sesuai *step increment*. | Sudah Tersedia |
| FR-PO-006 | Semua role dapat melihat dan mengunduh PDF resmi Purchase Order dan Berita Acara Penerimaan Barang (GRN), serta mengekspor rekap PO ke CSV. | Sudah Tersedia |
| FR-PO-007 | Sistem mendeteksi PO aktif yang melewati `estimasi_tiba` (*overdue*) dan mengirimkan pengingat melalui command `po:check-overdue`. | Sudah Tersedia |
| FR-PO-008 | Sistem menjalankan *Three-Way Matching* otomatis antara PO, GRN, dan dokumen Invoice/Surat Jalan hasil OCR untuk mendeteksi selisih kuantitas maupun harga satuan (*overbilling*). | Sudah Tersedia |
| FR-PO-009 | Dashboard & detail kinerja vendor (`/suppliers/performance`) menampilkan *On-Time Delivery Rate*, *Fulfillment Rate*, *Discrepancy Rate*, distribusi keterlambatan, klasifikasi kepatuhan SLA (`COMPLIANT`, `WARNING`, `BREACHED`), filter tanggal, serta ekspor ke Excel (`.xlsx`), CSV, dan PDF Landscape. | Sudah Tersedia |
| FR-PO-010 | Sistem menerapkan *Blind Receiving* finansial melalui Gate `view-financials` (`Admin` & `Manager` melihat harga beli, harga satuan, total biaya PO, unit cost, dan belanja bulanan; kolom finansial disembunyikan dari `Staff` di UI dan API Resource). | Sudah Tersedia |

### 4.9 Integrasi API, Async Outbound Webhook & Pusat Integrasi Admin

| ID | Kebutuhan dan kegunaan | Status |
|---|---|---|
| FR-INT-001 | Sistem menyediakan RESTful API v1 (`/api/v1/*`, 19 path / 26 operasi) berotentikasi Laravel Sanctum dengan *scoped token abilities*, paginasi HATEOAS, OpenAPI 3.0.3 (`/docs/openapi.yaml`), Swagger UI (`/docs/api`), dan deprekasi rute legacy `/api/*`. | Sudah Tersedia |
| FR-INT-002 | Admin dapat mengelola endpoint outbound webhook PO (`webhook_endpoints`: tambah, ubah, toggle aktif/nonaktif, hapus, uji ping `webhook.test`) melalui Pusat Integrasi (`/admin/integrations`). | Sudah Tersedia |
| FR-INT-003 | Transisi status PO memicu pembuatan log `webhook_deliveries` setelah transaksi commit dan mendispatch job asinkron `SendPurchaseOrderWebhook` pada antrean `WEBHOOK_PO_QUEUE` dengan *exponential backoff* (`[10, 60, 300]` detik), tanda tangan HMAC-SHA256 (`X-LogistikKu-Signature`), serta tombol retry manual dari `/admin/integrations`. | Sudah Tersedia |
| FR-INT-004 | Admin dapat menerbitkan token Sanctum ber-ability dan masa berlaku, mencabut token spesifik, serta membersihkan token kedaluwarsa (`prune`) melalui tab API Token di `/admin/integrations`. | Sudah Tersedia |

---

## 5. Kebutuhan Nonfungsional

### 5.1 Keamanan

| ID | Kebutuhan | Status |
|---|---|---|
| NFR-SEC-001 | Semua form perubahan memakai CSRF dan route sensitif memakai autentikasi/otorisasi server. | Sudah Tersedia |
| NFR-SEC-002 | Session diregenerasi saat login dan diinvalidasi saat logout. | Sudah Tersedia |
| NFR-SEC-003 | Password disimpan dalam bentuk hash dan tidak diserialisasikan. | Sudah Tersedia |
| NFR-SEC-004 | Dokumen OCR berada di storage privat dan download memeriksa kepemilikan. | Sudah Tersedia |
| NFR-SEC-005 | Error pengguna tidak membuka kredensial, stack trace, atau detail internal. | Sudah Tersedia pada konfigurasi aplikasi; produksi wajib `APP_DEBUG=false`. |

### 5.2 Integritas dan reliabilitas

- Perubahan stok memakai database transaction dan row lock.
- Constraint menolak jumlah/saldo/harga negatif serta snapshot yang tidak konsisten.
- FK `RESTRICT` melindungi histori utama.
- Transfer dan reversal tidak menghapus histori.
- Queue menyimpan status proses dan kegagalan dapat diperiksa melalui `failed_jobs`.
- Prediksi gagal tidak membatalkan transaksi stok yang sah.

### 5.3 Performa

- Daftar menggunakan pagination dan eager loading yang relevan.
- Filter dashboard menyediakan endpoint JSON internal untuk pembaruan parsial.
- Grafik histori membatasi data terbaru.
- OCR dan prediksi dijalankan melalui queue agar request utama tidak menunggu pekerjaan berat.
- Target kapasitas produksi harus diuji pada data dan infrastruktur target.

### 5.4 Usability dan aksesibilitas

- Antarmuka responsif pada desktop, tablet, dan ponsel.
- Form utama memiliki label, error, fokus, state loading, dan kondisi kosong.
- Grafik penting memiliki alternatif tabel atau ringkasan teks.
- Halaman login menyediakan show/hide password tanpa menampilkan kredensial akun demo.
- Warna bukan satu-satunya pembeda status; teks/badge digunakan.

### 5.5 Kompatibilitas dan observabilitas

- PHP 8.2+, Laravel 12, Node 18/20/22+, dan Python 3.10+.
- Database mendukung SQLite serta konfigurasi MySQL/MariaDB (termasuk kepatuhan mode `ONLY_FULL_GROUP_BY`).
- Log Laravel, `queue:failed`, status proses OCR, proses prediksi, dan log pengiriman webhook (`webhook_deliveries`) menjadi sarana diagnosis.
- Dasbor `/admin/system-health` memantau kesehatan database, konsistensi saldo master vs gudang, heartbeat scheduler & queue worker (`system:heartbeat`), runtime Python/Tesseract OCR, dan kapasitas storage.

---

## 6. Hak Akses Pengguna

| Fitur | Admin | Manager | Staff |
|---|:---:|:---:|:---:|
| Dashboard, barang, supplier, gudang | Ya | Ya | Ya |
| Stok masuk/keluar dan transfer | Ya | Ya | Ya |
| Reversal transaksi | Ya | Ya | Tidak |
| Laporan mutasi/export | Ya | Ya | Tidak |
| Lihat prediksi tersimpan | Ya | Ya | Ya |
| Jalankan prediksi/terapkan restock & `1-Click Create PO` | Ya | Ya | Tidak |
| Buat, ubah, dan ajukan (submit) Purchase Order | Ya* | Ya* | Ya* |
| Setujui/tolak Purchase Order (*Maker-Checker*) | Ya* | Ya* | Tidak |
| Terima barang fisik (Goods Receipt / GRN + Scan Barcode/QR) | Ya | Tidak | Ya |
| Lihat nilai finansial (`harga_beli`, `total_biaya` PO — *blind receiving* Staff) | Ya | Ya | Tidak |
| Three-Way Matching (PO/GRN/OCR) & Vendor Performance SLA | Ya | Ya | Ya |
| Upload dan kelola dokumen sendiri | Ya | Ya | Ya |
| Lihat semua dokumen OCR lintas pengguna (`view-all-verifications`) | Ya | Ya (baca) | Tidak |
| CRUD barang/supplier/gudang | Ya | Tidak | Tidak |
| Import/export inventaris | Ya | Tidak | Tidak |
| Analitik inventaris & analitik pengadaan (`/analytics`) | Ya | Ya | Tidak |
| Tong Sampah, pengguna, Pusat Integrasi (`/admin/integrations`), System Health (`/admin/system-health`) | Ya | Tidak | Tidak |

`*` Catatan *Separation of Duty*: Admin, Manager, dan Staff dapat membuat draft PO, tetapi Admin/Manager hanya dapat menyetujui atau menolak PO yang dibuat oleh pengguna lain (`approver_id !== created_by`), sedangkan submit/revise/withdraw draft hanya dapat dilakukan oleh Admin atau pembuat PO. Akses yang ditolak menghasilkan `403`. Guest diarahkan ke halaman login. Menyembunyikan tombol di UI tidak menggantikan pemeriksaan server.

---

## 7. Aturan Bisnis

1. Kode barang otomatis dan tidak dapat diubah setelah tersimpan.
2. Stok dan harga beli tidak boleh negatif.
3. Total `barang.stok` harus sama dengan jumlah saldo seluruh gudang.
4. Stok keluar/transfer tidak boleh melebihi saldo asal.
5. Transfer harus memakai gudang asal dan tujuan berbeda.
6. Dua sisi transfer harus berhasil/gagal bersama.
7. Reversal hanya untuk Admin/Manager, memerlukan alasan, dan hanya sekali per transaksi.
8. Histori tidak dihapus untuk memperbaiki kesalahan; gunakan reversal.
9. Supplier/harga/referensi transaksi disimpan sebagai snapshot audit.
10. Barang dengan stok `<= 5` termasuk stok menipis.
11. Import bersifat all-or-nothing.
12. Hasil OCR bukan keputusan keaslian hukum.
13. Prediksi tidak mengubah stok otomatis.
14. Status baca notifikasi prediksi adalah milik masing-masing pengguna.
15. Soft delete mempertahankan histori; force delete tunduk pada FK dan pemeriksaan dependensi.
16. Purchase Order wajib memiliki minimal 1 item barang untuk diajukan, dan pembuat PO dilarang menyetujui/menolak pesanannya sendiri (*Maker-Checker*).
17. Penerimaan barang fisik (GRN) tidak boleh melebihi sisa kuantitas pesanan (*anti-over-receipt*) dan diamankan dengan *atomic cache lock* serta *pessimistic locking* deterministik.
18. Smart Restock AI otomatis memilih supplier aktif dengan peringkat kepatuhan SLA tertinggi (`COMPLIANT` > `WARNING` > `NO_DATA` > `BREACHED`).

---

## 8. Antarmuka dan Dependensi

### 8.1 Route dan UI

Antarmuka web berada pada `routes/web.php` dengan autentikasi session (endpoint JSON untuk dashboard, notifikasi, dan status proses menjadi kontrak internal UI), sedangkan RESTful API v1 berada pada `routes/api.php` (`/api/v1/*`) dengan autentikasi Sanctum Bearer Token dan *scoped token abilities*. Rute dokumentasi interaktif Swagger UI tersedia pada `/docs/api` dan `/docs/openapi.yaml`.

### 8.2 Database dan storage

- SQLite menjadi konfigurasi development sederhana; MySQL/MariaDB dapat digunakan.
- Foto barang berada pada disk `public` dan membutuhkan `storage:link`.
- Dokumen verifikasi berada pada disk `local` privat.
- File referensi transaksi mengikuti path yang dicatat oleh service terkait.

### 8.3 Queue dan Python

| Queue | Job | Kegunaan |
|---|---|---|
| `default` | `ProcessDocumentVerification` | OCR dan analisis dokumen. |
| `default` *(atau `WEBHOOK_PO_QUEUE`)* | `SendPurchaseOrderWebhook` | Pengiriman asinkron outbound webhook PO + retry *exponential backoff*. |
| `stock-predictions` | `ProcessStockPrediction` | Prediksi stok satu barang/generation. |

Python dijalankan melalui Symfony Process, bukan server HTTP. Tesseract harus tersedia untuk OCR. Kontrak komunikasi menggunakan JSON.

### 8.4 Format file

| Proses | Format | Batas |
|---|---|---:|
| Import barang | XLSX, XLS, CSV | 5 MiB |
| Dokumen OCR | PDF, JPG, JPEG, PNG | 10 MiB |
| Export inventaris | CSV, XLSX, PDF | Dihasilkan server |
| Export laporan | CSV, XLSX, PDF | Dihasilkan server |
| Export PO / GRN / Vendor SLA | CSV, XLSX, PDF | Dihasilkan server |

---

## 9. Deployment, Batasan, dan Keamanan

### 9.1 Kebutuhan deployment

- `APP_KEY` terisi, `APP_DEBUG=false`, dan HTTPS pada produksi.
- Database, session, cache, dan queue dapat diakses aplikasi/worker.
- Worker `default` dan `stock-predictions` dikelola process supervisor.
- `PYTHON_EXECUTABLE`, dependency Python, dan Tesseract valid.
- Storage publik/private memiliki permission yang tepat.
- Backup database/storage, rotasi log, monitoring, dan prosedur recovery tersedia.

### 9.2 Batasan

- Tabel `stok_histories` masih dipertahankan sebagai legacy.
- Valuasi adalah snapshot sekarang, bukan valuasi historis.
- Data supplier tidak dipisahkan per lot kepemilikan stok.
- Akurasi OCR/prediksi bergantung pada kualitas dokumen dan histori.
- Rute API legacy `/api/*` dipertahankan hanya untuk masa transisi dengan header `Deprecation`/`Sunset`/`Link` hingga digantikan penuh oleh `/api/v1/*`.

### 9.3 Keamanan repository

Jangan commit `.env`, database lokal, dokumen pengguna, backup, token, log, atau profil browser. Akun demo harus diganti/dihapus sebelum akses publik.

---

## 10. Use Case dan Activity Diagram

### 10.1 Use Case Diagram Sistem

```mermaid
flowchart LR
    A[Admin]
    M[Manager]
    S[Staff]

    UC1((Login dan logout))
    UC2((Lihat dashboard dan inventaris))
    UC3((Lihat supplier dan gudang))
    UC4((Stok masuk/keluar))
    UC5((Transfer antargudang))
    UC6((Riwayat stok))
    UC7((Upload/verifikasi dokumen sendiri))
    UC8((Lihat prediksi))
    UC9((Reversal transaksi))
    UC10((Laporan mutasi))
    UC11((Jalankan prediksi/restock))
    UC12((CRUD master dan pengguna))
    UC13((Import/export dan trash))
    UC14((Analitik bisnis))
    UC15((Lihat semua dokumen))

    A --> UC1 & UC2 & UC3 & UC4 & UC5 & UC6 & UC7 & UC8 & UC9 & UC10 & UC11 & UC12 & UC13 & UC14 & UC15
    M --> UC1 & UC2 & UC3 & UC4 & UC5 & UC6 & UC7 & UC8 & UC9 & UC10 & UC11
    S --> UC1 & UC2 & UC3 & UC4 & UC5 & UC6 & UC7 & UC8
```

[Buka render SVG Use Case](./images/tugas-1-2-use-case.svg).

### 10.2 Activity Diagram Stok

```mermaid
flowchart TD
    A[Pengguna membuka barang] --> B{Pilih aksi}
    B -->|Masuk/keluar| C[Isi jumlah, gudang, supplier/referensi]
    B -->|Transfer| D[Isi gudang asal, tujuan, jumlah]
    B -->|Reversal| E[Isi alasan reversal]
    C --> V{Valid dan saldo cukup?}
    D --> V
    E --> V
    V -->|Tidak| X[Tampilkan error, tanpa perubahan]
    V -->|Ya| L[Kunci record dan mulai transaction]
    L --> U[Ubah saldo yang relevan]
    U --> T[Simpan ledger, snapshot, grup/reversal]
    T --> P[Simpan pelaku transaksi]
    P --> K{Commit berhasil?}
    K -->|Tidak| R[Rollback]
    K -->|Ya| Q[Jadwalkan prediksi]
    Q --> H[Tampilkan saldo dan riwayat terbaru]
```

[Buka render SVG Activity Stok](./images/tugas-1-2-activity-stok.svg).

### 10.3 Activity Diagram Verifikasi Dokumen

```mermaid
flowchart TD
    A[Pengguna memilih jenis dan file] --> V{Format, ukuran, akses valid?}
    V -->|Tidak| E[Tampilkan error]
    V -->|Ya| S[Simpan file privat dan status menunggu]
    S --> Q[Dispatch queue default]
    Q --> P[Status diproses]
    P --> Y[Python/Tesseract OCR dan analisis]
    Y --> J{JSON hasil valid?}
    J -->|Tidak| G[Status gagal, audit, notifikasi]
    J -->|Ya| H[Simpan metadata, skor, temuan]
    H --> F[Status selesai, audit, notifikasi]
    F --> O[Tampilkan hasil dan opsi koreksi/reprocess]
    G --> R[Tampilkan error aman dan opsi retry]
```

[Buka render SVG Activity Verifikasi](./images/tugas-1-2-activity-verifikasi.svg).

---

## 11. Kriteria Penerimaan

### 11.1 Umum

- Route hanya dapat diakses oleh role yang sesuai.
- Input invalid tidak mengubah database atau file secara parsial.
- Operasi stok menjaga total dan saldo gudang konsisten.
- Pesan keberhasilan/kegagalan dapat dipahami pengguna.
- Kondisi kosong/loading/error tampil jelas.
- Test relevan lulus pada database terisolasi.

### 11.2 Checklist modul

| Modul | Penerimaan utama |
|---|---|
| Login | Halaman tampil, kredensial valid berhasil, gagal dibatasi, logout menghapus session. |
| Master | Filter/detail/hierarki gudang 3-tier benar; CRUD hanya Admin; soft delete, guard foto bersama, dan FK aman; visualisasi distribusi gudang akurat. |
| Stok | Saldo/ledger/pelaku konsisten; stok tidak negatif. |
| Transfer | Dua sisi atomik, total tidak berubah, UUID sama. |
| Reversal | Akses benar, alasan tersimpan, transaksi lawan dibuat, tidak dapat diulang. |
| Import/export | Format/isi benar dan import rollback penuh saat invalid. |
| Laporan/analitik | Filter, perhitungan, pagination, rekonsiliasi, tab analitik pengadaan (PO vs Invoice), dan export konsisten tanpa N+1 query (dapat diakses Admin & Manager). |
| OCR | File privat, self-healing OCR, Dual-Pane Review Workspace, status/ownership benar (Manager baca lintas pengguna), kontrak JSON/audit/notifikasi konsisten. |
| Prediksi & Smart Restock | Queue/state/metode/fallback/rekomendasi & backtesting (MAPE/sMAPE/RMSE/MAE) sesuai input; otomatis menyarankan vendor SLA terbaik (`1-Click Create PO`). |
| Pengadaan (PO/GRN/SLA) | State machine 7 status, Maker-Checker approval, *Blind Receiving* finansial Staff, GRN atomik + scan Barcode/QR (`BRG-######`), Three-Way Matching, dan Vendor SLA Dashboard + ekspor multi-format berjalan konsisten. |
| Integrasi & API | RESTful API v1 (`/api/v1/*`), OpenAPI 3.0.3 & `/docs/api`, Pusat Integrasi (`/admin/integrations`), Async Webhook Queue (`SendPurchaseOrderWebhook`), serta System Health (`/admin/system-health`) berjalan konsisten. |

---

## 12. Matriks Ketertelusuran Kebutuhan

### 12.1 Kebutuhan fungsional

| Kelompok | Implementasi utama | Bukti |
|---|---|---|
| FR-AUTH | `AuthController`, `ResetAuthSessionsCommand`, `AuthSessionResetService`, route guest/auth, login Blade | `LoginPageTest`, `AuthRateLimitTest`, `CsrfSessionTest`, `ResetAuthSessionsCommandTest` |
| FR-INV | `BarangController`, `BarangPersistenceService`, `SupplierController`, `WarehouseController`, model/request/view | `BarangPhotoTest`, `WarehouseCrudTest`, test barang, supplier, warehouse, dashboard |
| FR-STK | `StockAdjustmentService`, transfer/reversal controller/service | Test integritas, transfer/reversal, laporan |
| FR-IO | Importer, report controller, CSV/PDF/Excel service | `BarangImportTest`, `BarangCsvTest`, fitur export |
| FR-AN | `InventoryAnalyticsService`, `ProcurementAnalyticsService`, `AnalyticsController`, report/notification service | `AnalyticsPageTest`, `ProcurementAnalyticsDashboardTest`, test dashboard, report, notification |
| FR-OCR | `DocumentVerificationController`, `DocumentVerificationPolicy`, job, verification/audit/result service, Python checker | `DocumentVerificationTest`, test status, audit, ownership, Python |
| FR-ML | Scheduler, job, `StockPredictionService`, `StockPredictionPresenter`, `SupplierPerformanceService`, Python predictor | `StockPresentationUiTest`, `StockPredictionBacktestingTest`, `PurchaseOrderSmartRestockIntegrationTest`, test prediksi, queue |
| FR-PO | `PurchaseOrderService`, `PurchaseOrderStateMachine`, `ThreeWayMatchingService`, `SupplierPerformanceService`, `SupplierPerformanceExportService`, `grn-barcode-scanner.js` | `PurchaseOrderLogicTest`, `PurchaseOrderUiTest`, `PurchaseOrderExportAndKpiTest`, `ThreeWayMatchingAndSupplierPerformanceTest`, `PurchaseOrderPerformanceAndNPlusOneTest`, Playwright E2E `critical-procurement-flow.spec.mjs` |
| FR-INT | `routes/api.php`, `AdminIntegrationController`, `PurchaseOrderWebhookService`, `SendPurchaseOrderWebhook`, `WebhookEndpoint`, `WebhookDelivery`, `SystemHealthService` | `ApiDocumentationTest`, `ApiEndpointsSecurityTest`, `ApiAuthTest`, `AdminIntegrationCenterTest`, `AsyncWebhookQueueTest`, `RbacHardeningTest` |

### 12.2 Kebutuhan nonfungsional

| Kelompok | Bukti |
|---|---|
| Keamanan | Middleware, Gate, CSRF, rate limiter, Maker-Checker guard, ownership test |
| Integritas | Transaction, `lockForUpdate`, atomic cache lock, FK/check/unique, migration dan integration test |
| Performa | Batch eager loading $O(1)$, composite indexes pengadaan & mutasi, `PurchaseOrderPerformanceAndNPlusOneTest`, `AnalyticsPageTest` |
| Usability | Komponen Blade, Dual-Pane OCR, Barcode/QR Scanner GRN, CSS responsif, state kosong/loading/error |
| Reliabilitas | Queue state, self-healing OCR, retry/fallback, failed jobs, audit trail |
| Kompatibilitas | PHPUnit SQLite in-memory, konfigurasi SQLite/MySQL, unit test Python |

### 12.3 Bukti eksekusi audit 1 Desember 2026

- Seluruh **44 migration** berhasil dijalankan dari database SQLite kosong, serta diverifikasi skema dan datanya pada MySQL lokal `db_logistik`.
- Skema hasil audit: **31 tabel, 324 kolom, dan 43 FK** (22 tabel bisnis dengan 272 kolom + 9 tabel framework dengan 52 kolom, meliputi composite indexes performa pengadaan, `personal_access_tokens` Sanctum, lokasi rak `warehouse_stocks`, `receipt_token` & audit reversal GRN, `webhook_endpoints`, `webhook_deliveries`, dan `warehouses.tipe_gudang`).
- Cakupan test repository: **556 test methods PHPUnit** (`tests/**/*.php`), **64 Python unit tests** (`python/tests/*.py`), serta **2 skenario E2E Playwright** (`tests/e2e/critical-procurement-flow.spec.mjs` via `npm run test:e2e`), dengan pengujian fitur terkait (`WarehouseCrudTest`, `Warehouse*`, `InventoryAnalyticsTest`, `BarangPhotoTest`, `InventoryDashboardUiTest`) lulus 100% setelah pembaruan terakhir.
- Validasi database produksi tetap **Perlu Uji Produksi**.

---

## 13. Bagian yang Masih Perlu Dipastikan

1. Uji beban dan target response time pada data/infrastruktur produksi.
2. Verifikasi skema, engine, collation, constraint, serta backfill pada MySQL/MariaDB target produksi.
3. Kebijakan retensi dokumen privat, log `webhook_deliveries`, audit, dan backup.
4. Dataset evaluasi OCR dan monitoring akurasi prediksi/backtesting di produksi yang lebih luas.
5. Perluasan cakupan skenario E2E Playwright lintas browser (Firefox/WebKit) selain alur kritis pengadaan saat ini.
