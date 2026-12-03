# Indeks Dokumentasi LogistikKu

Folder ini berisi dokumentasi teknis dan fungsional LogistikKu. Seluruh dokumen aktif telah diselaraskan dengan kode dan seluruh **44 migration** hingga **1 Desember 2026** (mencakup Hierarki Gudang WMS 3-Tier `warehouses.tipe_gudang` & penataan 10 gudang, Katalog Foto WebP + Guard Penghapusan Foto Bersama, Pusat Integrasi Admin `/admin/integrations`, Async Outbound Webhook Queue `SendPurchaseOrderWebhook`, ML Backtesting `MAPE/RMSE/MAE`, RBAC *Blind Receiving* Finansial & Akses Analitik/OCR Manager, command `auth:reset-sessions`, Playwright E2E `npm run test:e2e`, serta RESTful API v1 19 Path / 26 Operasi / 24 Rute dengan OpenAPI 3.0.3 & Swagger UI `/docs/api`).

Urutan membaca yang disarankan:

1. [README utama](../README.md) untuk instalasi dan cara menjalankan aplikasi.
2. [SRS](./srs.md) untuk kebutuhan, aktor, fitur, aturan bisnis, dan kriteria penerimaan.
3. [Peta Konsep](./PETA_KONSEP_LOGISTIKKU.md) untuk memahami aliran antarmodul.
4. [ERD](./database/erd.md) dan [Data Dictionary](./data_dictionary.md) untuk struktur database.

## Gambaran aplikasi

LogistikKu adalah aplikasi inventaris berbasis Laravel dengan bantuan Python untuk OCR dan prediksi stok. Aplikasi menyediakan:

- login session, pembatasan percobaan login, logout, role Admin/Manager/Staff, serta command operasional `php artisan auth:reset-sessions` untuk mereset seluruh `remember_token` dan sesi aktif;
- master barang, supplier, gudang berhierarki WMS 3-Tier (`central_warehouse`, `regional_hub`, `operational_branch` melalui `warehouses.tipe_gudang`), pengguna, katalog foto WebP ringan dengan guard foto bersama (`Barang::deletePhotoIfUnreferenced()`), harga beli, parameter prediksi, dan panel visualisasi distribusi stok per gudang;
- saldo per gudang (`warehouse_stocks`) lengkap dengan metadata lokasi fisik rak (`zone`, `rack_location`, `bin_code`) dan konfigurasi `stok_minimum` per gudang (`PATCH /barang/{barang}/warehouses/{warehouse}/settings`), serta total stok barang (`barang.stok`);
- stok masuk/keluar, supplier transaksi, referensi dokumen, biaya unit, pelaku transaksi, dan histori (termasuk tampilan ringkasan & 10 mutasi terakhir pada detail gudang);
- transfer stok antargudang dan reversal transaksi dengan jejak audit (termasuk *soft delete* & rekonsiliasi mundur item GRN/PO secara atomik);
- pencarian, filter, dashboard, stok menipis, analitik inventaris, analitik pengadaan & utilisasi anggaran (PO vs Invoice berbasis agregasi SQL & versioned cache, dapat diakses Admin & Manager), valuasi, dan rekonsiliasi;
- laporan mutasi dan export CSV/XLSX/PDF dengan sanitasi formula spreadsheet terpusat (`SpreadsheetSanitizer`);
- import barang XLSX/XLS/CSV secara atomik;
- soft delete, restore, hapus permanen aman, dan aksi massal;
- verifikasi Surat Jalan, Invoice, serta Bukti Fisik melalui OCR Python/Tesseract dengan antarmuka *Dual-Pane AI Review Workspace*, *Self-Healing OCR*, dan akses baca lintas pengguna untuk Admin/Manager (`DocumentVerificationPolicy`);
- prediksi restock melalui queue dengan metode cold-start, rata-rata, atau machine learning yang memperhitungkan mutasi operasional efektif (`effectiveOperational()`), stok pesanan terbuka (`incoming_po_stock`), ambang minimum efektif lintas gudang (`effectiveMinimumStock()`), dilengkapi **Backtesting Kandidat Model (`MAPE`, `sMAPE`, `RMSE`, `MAE`, `accuracy_grade`)**, serta terintegrasi dengan **Smart Restock AI berbasis evaluasi SLA Vendor (`1-Click Create PO`)**;
- modul pengadaan lengkap: siklus Purchase Order (PO), persetujuan *Maker-Checker*, Goods Receipt Note (GRN) dengan **Pemindai Barcode / QR Code (`BRG-######`)** & idempotensi `receipt_token`, *Blind Receiving* finansial untuk Staff (`view-financials`), *Three-Way Matching*, dan **Vendor Performance & SLA Governance** (ekspor Excel, CSV, PDF);
- integrasi **RESTful API v1 (`/api/v1/*`)** berotentikasi Laravel Sanctum dengan *scoped token abilities*, kontrak JSON seragam (`ApiResponses`), spesifikasi **OpenAPI 3.0.3** & portal interaktif **Swagger UI (`/docs/api`)**, serta header deprekasi standar (`Deprecation`, `Sunset`, `Link`) pada rute legacy `/api/*`;
- **Pusat Integrasi & API Admin (`/admin/integrations`)** dan **Async Outbound Webhook Queue (`SendPurchaseOrderWebhook`)** bertanda tangan HMAC-SHA256 lengkap dengan *exponential backoff*, log `webhook_deliveries`, uji ping endpoint, retry manual, serta manajemen token Sanctum;
- dasbor **System Health & Observability (`/admin/system-health`)** lintas platform yang memantau database, konsistensi saldo master vs gudang, heartbeat scheduler & queue worker, runtime Python/Tesseract, dan storage;
- pengujian browser end-to-end **Playwright (`npm run test:e2e`)** untuk alur kritis pengadaan di samping suite PHPUnit dan unit test Python;
- pusat notifikasi terpadu untuk aktivitas yang memerlukan perhatian.

## Dokumen aktif

| Dokumen | Kegunaan | Status |
|---|---|---|
| [SRS Markdown](./srs.md) | Spesifikasi fitur, hak akses, aturan bisnis, NFR, diagram, dan pengujian penerimaan. | Versi 1.7, baseline aktif (1 Des 2026). |
| [SRS PDF](./SRS_Sistem_Inventaris_LogistikKu.pdf) | Versi SRS yang siap dibaca atau dibagikan. | Dibangkitkan dari SRS baseline sebelumnya (v1.5). |
| [Peta Konsep](./PETA_KONSEP_LOGISTIKKU.md) | Ringkasan cara kerja setiap modul dan hubungan Laravel, database, queue, storage, REST API v1, webhook asinkron, dan Python. | Aktif (diperbarui 1 Des 2026). |
| [ERD](./database/erd.md) | Diagram relasi tabel bisnis, fungsi tabel, FK, dan integritas data. | 22 tabel bisnis/aplikasi + 9 tabel framework/Sanctum (diperbarui 1 Des 2026). |
| [Data Dictionary](./data_dictionary.md) | Definisi seluruh tabel, kolom, kunci, indeks, dan aturan data. | 31 tabel, 324 kolom, 43 FK (44 migrasi). |
| [Arsitektur Modul Purchase Order](./arsitektur_modul_purchase_order.md) | Alur bisnis, status, matriks transisi, hak akses, skema database, GRN + Barcode Scanner + `receipt_token`, Blind Receiving, Three-Way Matching, Smart Restock SLA, dan Procurement Analytics. | Modul Pengadaan & GRN (v1.9.0). |
| [Arsitektur RESTful API v1](./arsitektur_rest_api.md) | Konvensi endpoint `/api/v1`, standar HTTP status code, Unified JSON Envelope (`ApiResponses`), Global Exception Handler, peta 19 path / 26 operasi (24 rute Laravel) `/api/v1/*`, matriks Sanctum Token Abilities, arsitektur Async Outbound Webhook HMAC & `/admin/integrations`, dan kebijakan deprekasi `/api/*`. | Periode 4 & Ekspansi Integrasi, aktif. |
| [Spesifikasi OpenAPI 3.0.3 (Swagger)](./openapi.yaml) | Spesifikasi resmi machine-readable seluruh 19 path / 26 operasi `/api/v1`, parameter query/path/body, skema `JsonResource`, BearerAuth, dan contoh respon `200`/`201`/`400`/`401`/`403`/`404`/`409`/`422`/`429`. | Periode 4 & Ekspansi API, aktif & tervalidasi. |
| [Panduan Integrasi Pengembang API](./api_integration_guide.md) | Panduan memperoleh & mengelola Sanctum Bearer Token (via API maupun `/admin/integrations`), *scoped abilities*, siklus penuh PO & reversal stok via API v1, setup & verifikasi signature HMAC-SHA256 Outbound Webhook, serta contoh kode cURL, Python, dan JavaScript. | Periode 4 & Fase Integrasi, aktif. |
| [Laporan Kegiatan Periode 4 MagangHub](./LAPORAN_KEGIATAN_PERIODE_4_MAGANGHUB.md) | Landasan teori RESTful API (Materi 1), realisasi endpoint internal Minggu 2, keamanan Sanctum/OWASP & Postman Collection Minggu 3, dokumentasi OpenAPI 3.0.3 & portal `/docs/api` Minggu 4, penguatan paritas penuh Fase 4–6, parameter penilaian kesehatan sistem (`/admin/system-health`), serta hardening OWASP API7 SSRF Webhook & auto-pruning log. | Arsip Laporan Periode 4 (Diperbarui 2 Des 2026). |
| [Portofolio Penutupan Magang](./PORTOFOLIO_PENUTUPAN_MAGANG.md) | Rekapitulasi komprehensif pencapaian rekayasa perangkat lunak Periode 1–4, milestone WMS 3-tier & kalibrasi System Health 100%, metrik pengujian regresi (`603` PHPUnit, `64` Python, `2` Playwright E2E), dan kontribusi bisnis. | Arsip Laporan Akhir Magang (Diperbarui 1 Des 2026). |
| [Cheat-Sheet Engineering LogistikKu](./CHEAT_SHEET_ENGINEERING_LOGISTIKKU.md) | Panduan pola desain State Machine, Anti N+1 Query $O(1)$, jembatan subprocess Python, konkurensi `DatabaseConcurrency`, sanitasi spreadsheet `SpreadsheetSanitizer`, Async Webhook, MySQL `ONLY_FULL_GROUP_BY` pada `HasManyThrough`, dan Shared Asset Guard. | Referensi Teknis Tim. |

## Peta fitur dan dokumentasinya

| Area | Fitur yang tersedia | Dokumen utama |
|---|---|---|
| Akses | Login, remember-me, rate limit, session, logout, tiga role, reset sesi massal (`auth:reset-sessions`) | [SRS 4.1](./srs.md#41-autentikasi-dan-pengguna) |
| Barang | CRUD, katalog foto WebP + guard foto bersama (`deletePhotoIfUnreferenced()`), kode otomatis, filter, distribusi stok per gudang, stok menipis, trash | [SRS 4.2](./srs.md#42-master-dan-inventaris) |
| Supplier | Daftar/detail semua role, CRUD Admin, Vendor Performance & SLA Governance + ekspor Excel/CSV/PDF | [Peta Konsep 3](./PETA_KONSEP_LOGISTIKKU.md#3-master-barang-supplier-dan-gudang) |
| Gudang | 10 gudang berhierarki WMS 3-Tier (`tipe_gudang`), filter & urutan hierarki, saldo per gudang, lokasi rak (`zone`/`rack_location`/`bin_code`), stok minimum per gudang, riwayat mutasi pada detail gudang, CRUD Admin | [ERD](./database/erd.md) |
| Stok | Masuk/keluar, transfer, reversal (web & API v1), histori, audit pelaku dan referensi | [SRS 4.3](./srs.md#43-transaksi-transfer-reversal-dan-riwayat-stok) |
| Import/export | Import atomik XLSX/XLS/CSV dan export inventaris CSV/XLSX/PDF (dilindungi `SpreadsheetSanitizer`) | [SRS 4.4](./srs.md#44-import-dan-export) |
| Laporan | Mutasi terfilter dan export CSV/XLSX/PDF | [SRS 4.5](./srs.md#45-dashboard-analitik-laporan-dan-notifikasi) |
| Analitik | Akses Admin & Manager: Tab Inventaris (Fast/Slow/Dead Stock, valuasi, rekonsiliasi) & Tab Pengadaan (`?tab=procurement`: Tren PO Bulanan/Kuartalan, Anggaran PO vs Invoice, Distribusi Gudang/Kategori berbasis SQL `GROUP BY`) | [SRS 4.5](./srs.md#45-dashboard-analitik-laporan-dan-notifikasi) |
| OCR | Upload privat, Self-Healing OCR, Dual-Pane AI Review Workspace, akses baca lintas user (Admin & Manager), koreksi metadata (Admin/pemilik), skor, audit, retry/reprocess | [SRS 4.6](./srs.md#46-verifikasi-dokumen-ocr) |
| Prediksi | Analisis satu/semua barang (`effectiveOperational` + `incoming_po_stock` + `effectiveMinimumStock`), Backtesting kandidat model (`MAPE`, `sMAPE`, `RMSE`, `MAE`), fallback, proses, Smart Restock AI + Best Vendor SLA (`1-Click Create PO`), notifikasi | [SRS 4.7](./srs.md#47-prediksi-stok--smart-restock-sla) |
| Pengadaan | Siklus Purchase Order (PO), approval Maker-Checker, Goods Receipt Note (GRN) + Pemindai Barcode/QR (`BRG-######`) + `receipt_token`, *Blind Receiving* finansial Staff, Three-Way Matching OCR, Vendor Performance & SLA Dashboard, dan cetak PDF resmi | [Arsitektur Modul Purchase Order](./arsitektur_modul_purchase_order.md) |
| RESTful API v1 | 19 path / 26 operasi / 24 rute (`/api/v1/*`: Status, Auth Sanctum, CRUD Master Barang & Cek Stok, Adjust/Transfer/Reverse Stok, Siklus Penuh PO & GRN Barcode), OpenAPI 3.0.3, Swagger UI `/docs/api`, Newman CI, dan deprekasi `/api/*` | [Arsitektur RESTful API v1](./arsitektur_rest_api.md) |
| Integrasi & Webhook | Pusat Integrasi Admin (`/admin/integrations`): manajemen endpoint `webhook_endpoints`, antrean asinkron `SendPurchaseOrderWebhook` bertanda tangan HMAC-SHA256 + log `webhook_deliveries` & retry manual, serta manajemen Sanctum API Token | [Panduan Integrasi API](./api_integration_guide.md#6-mengelola-api-token--outbound-webhook-pusat-integrasi-admin--hmac-sha256) |
| System Health | Dasbor kesehatan infrastruktur `/admin/system-health` (Database + Konsistensi Saldo Master vs Gudang, Heartbeat Queue Worker & Scheduler, Python/Tesseract OCR, Storage) | [SRS 5](./srs.md#5-kebutuhan-nonfungsional) · [Laporan Periode 4 §5](./LAPORAN_KEGIATAN_PERIODE_4_MAGANGHUB.md#5-observabilitas--parameter-penilaian-kesehatan-sistem-adminsystem-health) |
| E2E Testing | Pengujian browser end-to-end Playwright (`npm run test:e2e`, `tests/e2e/critical-procurement-flow.spec.mjs`) untuk alur kritis pengadaan & integrasi UI | [SRS 12.3](./srs.md#123-bukti-eksekusi-audit-1-desember-2026) |

## Hak akses ringkas

| Kemampuan | Admin | Manager | Staff |
|---|:---:|:---:|:---:|
| Melihat inventaris, supplier, gudang, histori, prediksi tersimpan | Ya | Ya | Ya |
| Stok masuk/keluar dan transfer gudang | Ya | Ya | Ya |
| Reversal, laporan mutasi, menjalankan prediksi & Smart Restock | Ya | Ya | Tidak |
| Mengakses Analitik Inventaris & Pengadaan (`/analytics`) | Ya | Ya | Tidak |
| Melihat nilai finansial (`harga_beli`, `total_biaya` PO — *blind receiving* Staff) | Ya | Ya | Tidak |
| Upload dan kelola dokumen OCR sendiri | Ya | Ya | Ya |
| Melihat seluruh dokumen OCR lintas pengguna (`view-all-verifications`) | Ya | Ya (baca) | Tidak |
| CRUD master, import/export, trash, pengguna | Ya | Tidak | Tidak |
| Pusat Integrasi (`/admin/integrations`) & System Health (`/admin/system-health`) | Ya | Tidak | Tidak |
| Membuat dan mengajukan Purchase Order | Ya* | Ya* | Ya* |
| Menyetujui/menolak Purchase Order (*Maker-Checker*) | Ya* | Ya* | Tidak |
| Mencatat penerimaan fisik barang (Goods Receipt / GRN) | Ya | Tidak | Ya |
| Three-Way Matching (PO/GRN/OCR) & Vendor Performance | Ya | Ya | Ya |

`*` Catatan *Maker-Checker* (`PurchaseOrderPolicy`): Admin, Manager, dan Staff dapat membuat draft PO, tetapi Admin/Manager hanya boleh menyetujui/menolak PO yang dibuat oleh pengguna lain (`approver_id !== created_by`); submit/revise/withdraw hanya boleh dilakukan Admin atau pembuat PO.

## Dokumentasi database

Seluruh **44 migration** membentuk:

- **31 tabel dan 324 kolom**;
- **22 tabel bisnis/aplikasi** dengan 272 kolom (termasuk kolom `warehouses.tipe_gudang`, lokasi rak `warehouse_stocks`, `receipt_token` & kolom audit reversal/`SoftDeletes` pada `goods_receipts` dan `goods_receipt_items`, serta `webhook_endpoints` dan `webhook_deliveries`);
- **9 tabel framework/internal** dengan 52 kolom (termasuk `personal_access_tokens` Laravel Sanctum);
- **43 foreign key**: 15 `CASCADE`, 17 `SET NULL`, dan 11 `RESTRICT` pada penghapusan;
- saldo unik per pasangan barang-gudang, token unik penerimaan `uq_grn_receipt_token`, dan UUID pengiriman unik `uq_webhook_deliveries_uuid`;
- satu record pelaku per transaksi melalui `stok_transaction_actors`;
- relasi reversal transaksi, pengelompok transfer, snapshot biaya, dan referensi dokumen.

Skema tersebut diverifikasi dengan menjalankan seluruh **44 migration** pada SQLite kosong dan membandingkan skema terkait pada database MySQL lokal `db_logistik`. Perbedaan engine, collation, perilaku `CHECK`, JSON, dan timestamp pada database produksi tetap harus diuji di lingkungan target.

## Diagram aktif

| Aset | Isi |
|---|---|
| [Use Case](./images/tugas-1-2-use-case.svg) | Aktor dan fitur utama berdasarkan role. |
| [Activity Stok](./images/tugas-1-2-activity-stok.svg) | Stok masuk/keluar, transfer, reversal, dan pencatatan audit. |
| [Activity Verifikasi](./images/tugas-1-2-activity-verifikasi.svg) | Upload, queue, Python/Tesseract, hasil, dan notifikasi. |
| [ERD Database](./images/database-erd.svg) | Relasi inti seluruh tabel bisnis. |
| [Alur RESTful API v1](./images/periode-4-restful-api-flow.png) | Alur kerja integrasi `/api/v1` dari klien eksternal, gerbang keamanan, endpoint inti, hingga dokumentasi OpenAPI/Postman. |
| [Infografis Teori RESTful API Minggu 1](./images/teori-arsitektur-restful-api-minggu-1.png) | Rangkuman visual 4 pilar Materi 1: Stateless & RMM Level 2–3, Semantik HTTP (RFC 9110), Unified JSON Contract, dan Exception Gate & RBAC. |
| [Animasi Alur Endpoint API Minggu 2](./images/alur-endpoint-api-minggu-2.gif) | Animasi alur kerja 4 tugas Minggu 2 (`/api/v1`): Cek Stok Real-Time POS, Transfer Stok Atomik, Barcode GRN PO, dan JsonResource + HATEOAS. |
| [Animasi Alur Keamanan & Postman Minggu 3](./images/alur-keamanan-postman-minggu-3.gif) | Animasi alur kerja 4 pilar & inovasi Minggu 3 (`/api/v1`): Scoped Sanctum Token Abilities (`abilities[]`), OWASP Security Headers (`nosniff`, `DENY`), Rate Limiting (`60/m`) + CORS + Data Masking, serta Postman Folder 06 OWASP & `ApiEndpointsSecurityTest`. |
| [Animasi Problem Solving Inovasi Minggu 3](./images/inovasi-problem-solving-minggu-3.gif) | Animasi alur Masalah (Before) -> Mekanisme & Tech Stack -> Solusi & Kelebihan (After) untuk 4 inovasi Minggu 3 (Scoped Token, Idempotency Guard 409, OWASP Headers, & Postman Folder 06 Attack QA). |
| [Arsitektur Integrasi End-to-End (RESTful API & Outbound Webhook)](./images/arsitektur-integrasi-rest-api-dan-webhook-end-to-end.png) | Diagram komunikasi 2 arah HTTP/JSON LogistikKu: jalur *Inbound Pull* (`/api/v1/*`) bertemu jalur *Outbound Push* (`Async Webhook + OWASP API7 SSRF Guard + Pruning Log`). |
| [Alur Proteksi SSRF Webhook & Pruning Log](./images/alur-ssrf-webhook-dan-pruning.png) | Infografis 4 tahap pertahanan berlapis OWASP API7 (Validasi Form, Queue + HMAC, Guard Runtime DNS/Redirect, dan Pruning Log Harian). |

Source diagram formal berada dalam blok Mermaid pada [SRS](./srs.md) dan [ERD](./database/erd.md). SVG disediakan sebagai fallback untuk renderer yang tidak mendukung Mermaid.

## Cara melihat dokumentasi

Pada Visual Studio Code, buka file Markdown lalu tekan `Ctrl+Shift+V`. Pada GitHub, tabel, tautan relatif, gambar, dan Mermaid dapat ditampilkan langsung. Gunakan PDF jika dokumentasi perlu dibaca tanpa renderer Markdown.

## Memperbarui PDF SRS

Builder berada di [`docs/tools/build_srs_pdf.py`](./tools/build_srs_pdf.py). Builder membutuhkan Python, Mistune, PyMuPDF, dan Chrome/Edge headless yang sudah tersedia pada mesin.

```powershell
python docs/tools/build_srs_pdf.py --output storage/SRS_LogistikKu_v1.7.candidate.pdf
```

Periksa versi, jumlah halaman, tabel, diagram, tautan, dan keterbacaan kandidat sebelum mengganti PDF aktif. Builder tidak menimpa file output yang sudah ada.

## Arsip

[`archive/SRS_Sistem_Inventaris_LogistikKu_v1.1.pdf`](./archive/SRS_Sistem_Inventaris_LogistikKu_v1.1.pdf) adalah rekaman historis sebelum supplier, multi-gudang, analitik, transfer, dan audit transaksi diselesaikan. File arsip tidak menggambarkan aplikasi saat ini dan sengaja tidak diperbarui.

## Prinsip pemeliharaan dokumentasi

- Kode, migration, dan test adalah bukti perilaku aktual.
- Perubahan fitur harus memperbarui SRS, Peta Konsep, ERD/Data Dictionary bila relevan, serta README utama.
- Jangan menyatakan fitur tersedia jika route, otorisasi, proses, dan penyimpanannya belum dapat dibuktikan.
- Jangan memasukkan `.env`, password produksi, dokumen pengguna, database, atau log ke dokumentasi.
