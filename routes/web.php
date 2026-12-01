<?php

use App\Http\Controllers\AdminIntegrationController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\ApiDocumentationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BarangController;
use App\Http\Controllers\BarangImportController;
use App\Http\Controllers\BarangQrCodeController;
use App\Http\Controllers\BarangReportController;
use App\Http\Controllers\BarangTrashController;
use App\Http\Controllers\DocumentToolController;
use App\Http\Controllers\DocumentVerificationController;
use App\Http\Controllers\DocumentVerificationNotificationController;
use App\Http\Controllers\GoodsReceiptController;
use App\Http\Controllers\NotificationCenterController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\PurchaseOrderNotificationController;
use App\Http\Controllers\StockMutationReportController;
use App\Http\Controllers\StockPredictionController;
use App\Http\Controllers\StockPredictionNotificationController;
use App\Http\Controllers\StockTransactionReversalController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SupplierPerformanceController;
use App\Http\Controllers\SystemHealthController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\WarehouseStockController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/barang');

Route::get('/docs/api', [ApiDocumentationController::class, 'index'])->name('docs.api');
Route::get('/docs/openapi.yaml', [ApiDocumentationController::class, 'spec'])->name('docs.openapi');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store']);
});

Route::post('/logout', [AuthController::class, 'destroy'])->middleware('auth');

Route::middleware('auth')->group(function () {
    Route::get('/verifications', [DocumentVerificationController::class, 'index'])->name('verifications.index');
    Route::post('/verifications', [DocumentVerificationController::class, 'store'])->name('verifications.store');
    Route::get('/verifications/{documentVerification}/processing', [DocumentVerificationController::class, 'processing'])->name('verifications.processing');
    Route::get('/verifications/{documentVerification}/status', [DocumentVerificationController::class, 'status'])->name('verifications.status');
    Route::post('/verifications/{documentVerification}/process-now', [DocumentVerificationController::class, 'processNow'])
        ->middleware('throttle:ocr-direct')
        ->name('verifications.process-now');
    Route::post('/verifications/{documentVerification}/retry', [DocumentVerificationController::class, 'retry'])->name('verifications.retry');
    Route::get('/verifications/{documentVerification}', [DocumentVerificationController::class, 'show'])->name('verifications.show');
    Route::get('/verifications/{documentVerification}/download', [DocumentVerificationController::class, 'download'])->name('verifications.download');
    Route::get('/verifications/{documentVerification}/preview', [DocumentVerificationController::class, 'preview'])->name('verifications.preview');
    Route::post('/verifications/{documentVerification}/reprocess', [DocumentVerificationController::class, 'reprocess'])
        ->middleware('throttle:ocr-direct')
        ->name('verifications.reprocess');
    Route::patch('/verifications/{documentVerification}/metadata', [DocumentVerificationController::class, 'updateMetadata'])->name('verifications.metadata.update');

    Route::get('/barang', [BarangController::class, 'index'])->name('barang.index');
    Route::get('/barang/scanner', [BarangController::class, 'scanner'])->name('barang.scanner');
    Route::get('/barang/scanner/cari', [BarangController::class, 'scanLookup'])->name('barang.scanner.lookup');
    Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
    Route::middleware('role:admin,manager')->group(function () {
        Route::get('/suppliers/performance', [SupplierPerformanceController::class, 'index'])->name('suppliers.performance');
        Route::get('/suppliers/performance/export/excel', [SupplierPerformanceController::class, 'exportExcel'])->name('suppliers.performance.export-excel');
        Route::get('/suppliers/performance/export/csv', [SupplierPerformanceController::class, 'exportCsv'])->name('suppliers.performance.export-csv');
        Route::get('/suppliers/performance/export/pdf', [SupplierPerformanceController::class, 'exportPdf'])->name('suppliers.performance.export-pdf');
        Route::get('/suppliers/{supplier}/performance', [SupplierPerformanceController::class, 'show'])->name('suppliers.performance.show');
    });
    Route::get('/warehouses', [WarehouseController::class, 'index'])->name('warehouses.index');
    Route::middleware('role:admin')->group(function () {
        Route::get('/suppliers/create', [SupplierController::class, 'create'])->name('suppliers.create');
        Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
        Route::get('/warehouses/create', [WarehouseController::class, 'create'])->name('warehouses.create');
        Route::post('/warehouses', [WarehouseController::class, 'store'])->name('warehouses.store');
    });
    Route::get('/suppliers/{supplier}', [SupplierController::class, 'show'])->name('suppliers.show');
    Route::get('/warehouses/{warehouse}', [WarehouseController::class, 'show'])->name('warehouses.show');

    Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
    Route::get('/purchase-orders/export', [PurchaseOrderController::class, 'export'])->name('purchase-orders.export');
    Route::get('/purchase-orders/create', [PurchaseOrderController::class, 'create'])->name('purchase-orders.create');
    Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->name('purchase-orders.store');
    Route::get('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->name('purchase-orders.show');
    Route::get('/purchase-orders/{purchaseOrder}/three-way-matching', [PurchaseOrderController::class, 'threeWayMatching'])->name('purchase-orders.three-way-matching');
    Route::get('/purchase-orders/{purchaseOrder}/pdf', [PurchaseOrderController::class, 'pdf'])->name('purchase-orders.pdf');
    Route::get('/purchase-orders/{purchaseOrder}/labels-pdf', [PurchaseOrderController::class, 'labelsPdf'])->name('purchase-orders.labels-pdf');
    Route::get('/purchase-orders/{purchaseOrder}/edit', [PurchaseOrderController::class, 'edit'])->name('purchase-orders.edit');
    Route::match(['put', 'patch'], '/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'update'])->name('purchase-orders.update');
    Route::post('/purchase-orders/{purchaseOrder}/submit', [PurchaseOrderController::class, 'submit'])->name('purchase-orders.submit');
    Route::post('/purchase-orders/{purchaseOrder}/revise', [PurchaseOrderController::class, 'revise'])->name('purchase-orders.revise');
    Route::post('/purchase-orders/{purchaseOrder}/withdraw', [PurchaseOrderController::class, 'withdraw'])->name('purchase-orders.withdraw');
    Route::post('/purchase-orders/{purchaseOrder}/approve', [PurchaseOrderController::class, 'approve'])->name('purchase-orders.approve');
    Route::post('/purchase-orders/{purchaseOrder}/reject', [PurchaseOrderController::class, 'reject'])->name('purchase-orders.reject');
    Route::post('/purchase-orders/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel'])->name('purchase-orders.cancel');
    Route::post('/purchase-orders/{purchaseOrder}/receive', [PurchaseOrderController::class, 'receive'])->name('purchase-orders.receive');
    Route::get('/goods-receipts/{goodsReceipt}', [GoodsReceiptController::class, 'show'])->name('goods-receipts.show');
    Route::get('/goods-receipts/{goodsReceipt}/pdf', [GoodsReceiptController::class, 'pdf'])->name('goods-receipts.pdf');
    Route::get('/goods-receipts/{goodsReceipt}/surat-jalan', [GoodsReceiptController::class, 'suratJalan'])->name('goods-receipts.surat-jalan');
    Route::get('/barang/results', [BarangController::class, 'inventoryResults'])->name('barang.results');
    Route::get('/barang/dashboard/activity', [BarangController::class, 'dashboardActivity'])->name('barang.dashboard.activity');
    Route::get('/barang/{barang}/qr-code', [BarangQrCodeController::class, 'show'])->name('barang.qr-code');
    Route::get('/barang/{barang}/qr-code/download', [BarangQrCodeController::class, 'download'])->name('barang.qr-code.download');
    Route::get('/barang/{barang}/label-pdf', [BarangQrCodeController::class, 'labelPdf'])->name('barang.label-pdf');
    Route::get('/barang/create', [BarangController::class, 'create'])->middleware('role:admin');
    Route::get('/barang/low-stock', [BarangController::class, 'lowStock']);
    Route::get('/barang/{id}', [BarangController::class, 'show'])->name('barang.show');
    Route::get('/barang/{id}/riwayat-stok', [BarangController::class, 'riwayatStok'])->name('barang.stock-history');
    Route::get('/barang/{id}/stok', [BarangController::class, 'stok'])->name('barang.stok');
    Route::post('/barang/{id}/stok', [BarangController::class, 'updateStok']);
    Route::get('/barang/{barang}/transfer-stok', [StockTransferController::class, 'create'])
        ->middleware('can:update-stock')->name('stock-transfers.create');
    Route::post('/barang/{barang}/transfer-stok', [StockTransferController::class, 'store'])
        ->middleware('can:update-stock')->name('stock-transfers.store');
    Route::patch('/barang/{barang}/warehouses/{warehouse}/settings', [WarehouseStockController::class, 'update'])
        ->middleware('role:admin,manager')->name('barang.warehouse-stock.update');
    Route::post('/stok-transactions/{stokTransaction}/reverse', [StockTransactionReversalController::class, 'store'])
        ->middleware('can:reverse-stock')->name('stock-transactions.reverse');
    Route::get('/prediksi-stok', [StockPredictionController::class, 'index'])->name('stock-predictions.index');
    Route::get('/prediksi-stok/processes', [StockPredictionController::class, 'processes'])->name('stock-predictions.processes');
    Route::post('/prediksi-stok/analyze-all', [StockPredictionController::class, 'analyzeAll'])->name('stock-predictions.analyze-all');
    Route::post('/prediksi-stok/barang/{barang}', [StockPredictionController::class, 'analyze'])->name('stock-predictions.analyze');
    Route::post('/prediksi-stok/{stockPrediction}/approve', [StockPredictionController::class, 'approve'])->name('stock-predictions.approve');
    Route::get('/prediksi-stok/{stockPrediction}/create-po', [StockPredictionController::class, 'createPo'])->name('stock-predictions.create-po');
    Route::get('/notifikasi', [NotificationCenterController::class, 'index'])->name('notifications.index');
    Route::get('/notifikasi/feed', [NotificationCenterController::class, 'feed'])->name('notifications.feed');
    Route::patch('/notifikasi/read-all', [NotificationCenterController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/notifikasi-prediksi/{notification}', [StockPredictionNotificationController::class, 'open'])->whereNumber('notification')->name('prediction-notifications.open');
    Route::patch('/notifikasi-prediksi/read-all', [StockPredictionNotificationController::class, 'readAll'])->name('prediction-notifications.read-all');
    Route::patch('/notifikasi-prediksi/{notification}/read', [StockPredictionNotificationController::class, 'read'])->whereNumber('notification')->name('prediction-notifications.read');
    Route::get('/notifikasi-ocr', [DocumentVerificationNotificationController::class, 'index'])->name('ocr-notifications.index');
    Route::get('/notifikasi-ocr/{notification}', [DocumentVerificationNotificationController::class, 'open'])->name('ocr-notifications.open');
    Route::patch('/notifikasi-ocr/{notification}/read', [DocumentVerificationNotificationController::class, 'read'])->name('ocr-notifications.read');
    Route::patch('/notifikasi-ocr/read-all', [DocumentVerificationNotificationController::class, 'readAll'])->name('ocr-notifications.read-all');
    Route::get('/notifikasi-po/{notification}', [PurchaseOrderNotificationController::class, 'open'])->name('po-notifications.open');
    Route::patch('/notifikasi-po/{notification}/read', [PurchaseOrderNotificationController::class, 'read'])->name('po-notifications.read');
    Route::get('/laporan-mutasi-stok', [StockMutationReportController::class, 'index'])
        ->middleware('can:view-stock-reports')
        ->name('stock-mutations.index');
    Route::middleware('can:view-stock-reports')->group(function () {
        Route::get('/laporan-mutasi-stok/csv', [StockMutationReportController::class, 'csv'])->name('stock-mutations.csv');
        Route::get('/laporan-mutasi-stok/excel', [StockMutationReportController::class, 'excel'])->name('stock-mutations.excel');
        Route::get('/laporan-mutasi-stok/pdf', [StockMutationReportController::class, 'pdf'])->name('stock-mutations.pdf');
    });

    Route::middleware('can:view-business-analytics')->group(function () {
        Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
        Route::get('/analytics/csv', [AnalyticsController::class, 'csv'])->name('analytics.csv');
        Route::get('/analytics/procurement/export/excel', [AnalyticsController::class, 'exportProcurementExcel'])->name('analytics.procurement.export-excel');
        Route::get('/analytics/procurement/export/csv', [AnalyticsController::class, 'exportProcurementCsv'])->name('analytics.procurement.export-csv');
        Route::get('/analytics/procurement/export/pdf', [AnalyticsController::class, 'exportProcurementPdf'])->name('analytics.procurement.export-pdf');
    });

    Route::middleware('role:admin')->group(function () {
        Route::get('/admin/system-health', [SystemHealthController::class, 'index'])->name('system-health.index');
        Route::get('/admin/system-health/json', [SystemHealthController::class, 'json'])->name('system-health.json');
        Route::get('/admin/integrations', [AdminIntegrationController::class, 'index'])->name('admin.integrations.index');
        Route::post('/admin/integrations/webhooks', [AdminIntegrationController::class, 'storeWebhook'])->name('admin.integrations.webhooks.store');
        Route::put('/admin/integrations/webhooks/{webhookEndpoint}', [AdminIntegrationController::class, 'updateWebhook'])->name('admin.integrations.webhooks.update');
        Route::patch('/admin/integrations/webhooks/{webhookEndpoint}/toggle', [AdminIntegrationController::class, 'toggleWebhook'])->name('admin.integrations.webhooks.toggle');
        Route::delete('/admin/integrations/webhooks/{webhookEndpoint}', [AdminIntegrationController::class, 'destroyWebhook'])->name('admin.integrations.webhooks.destroy');
        Route::post('/admin/integrations/webhooks/test-env', [AdminIntegrationController::class, 'testEnvWebhook'])->name('admin.integrations.webhooks.test-env');
        Route::post('/admin/integrations/webhooks/{webhookEndpoint}/test', [AdminIntegrationController::class, 'testWebhook'])->name('admin.integrations.webhooks.test');
        Route::post('/admin/integrations/deliveries/{webhookDelivery}/retry', [AdminIntegrationController::class, 'retryDelivery'])->name('admin.integrations.deliveries.retry');
        Route::post('/admin/integrations/tokens', [AdminIntegrationController::class, 'storeToken'])->name('admin.integrations.tokens.store');
        Route::post('/admin/integrations/tokens/prune', [AdminIntegrationController::class, 'pruneExpiredTokens'])->name('admin.integrations.tokens.prune');
        Route::delete('/admin/integrations/tokens/{token}', [AdminIntegrationController::class, 'revokeToken'])->name('admin.integrations.tokens.destroy');
        Route::get('/suppliers/{supplier}/edit', [SupplierController::class, 'edit'])->name('suppliers.edit');
        Route::match(['put', 'patch'], '/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
        Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');
        Route::get('/warehouses/{warehouse}/edit', [WarehouseController::class, 'edit'])->name('warehouses.edit');
        Route::match(['put', 'patch'], '/warehouses/{warehouse}', [WarehouseController::class, 'update'])->name('warehouses.update');
        Route::delete('/warehouses/{warehouse}', [WarehouseController::class, 'destroy'])->name('warehouses.destroy');
        Route::get('/document-tools', [DocumentToolController::class, 'index'])->name('document-tools.index');
        Route::post('/document-tools/import', [BarangImportController::class, 'store'])->name('document-tools.import');
        Route::post('/barang', [BarangController::class, 'store']);
        Route::get('/barang-report/pdf', [BarangReportController::class, 'pdf'])->name('barang.report.pdf');
        Route::get('/barang-report/excel', [BarangReportController::class, 'excel'])->name('barang.report.excel');
        Route::get('/barang-report/csv', [BarangReportController::class, 'csv'])->name('barang.report.csv');
        Route::get('/barang-trash', [BarangTrashController::class, 'index'])->name('barang.trash.index');
        Route::patch('/barang-trash/{id}', [BarangTrashController::class, 'restore'])->name('barang.trash.restore');
        Route::delete('/barang-trash/{id}', [BarangTrashController::class, 'destroy'])->name('barang.trash.destroy');
        Route::get('/barang-import/template', [BarangImportController::class, 'template'])->name('barang.import.template');
        Route::get('/barang-import/template/csv', [BarangImportController::class, 'templateCsv'])->name('barang.import.template.csv');
        Route::post('/barang-import', [BarangImportController::class, 'store'])->name('barang.import.store');
        Route::get('/barang/{id}/edit', [BarangController::class, 'edit']);
        Route::put('/barang/{id}', [BarangController::class, 'update']);
        Route::delete('/barang/{id}', [BarangController::class, 'destroy']);
        Route::post('/barang-trash/bulk-action', [BarangTrashController::class, 'bulkAction'])->name('barang.trash.bulk');
        Route::resource('users', UserController::class)->except('show');
    });
});
