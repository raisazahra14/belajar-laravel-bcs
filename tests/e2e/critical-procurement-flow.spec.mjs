import { expect, test } from '@playwright/test';

async function loginAs(page, email, password = 'password') {
  await page.goto('/login');
  await page.fill('input[name="email"]', email);
  await page.fill('input[name="password"]', password);
  await Promise.all([
    page.waitForURL('**/barang'),
    page.click('button.login-submit[type="submit"]'),
  ]);
}

async function logout(page) {
  await page.click('.user-menu-trigger');
  const logoutBtn = page.locator('form[action="/logout"] button[type="submit"]');
  await expect(logoutBtn).toBeVisible();
  await Promise.all([
    page.waitForURL('**/login'),
    logoutBtn.click(),
  ]);
}

test.describe('LogistikKu Critical Procurement & Integration Flows', () => {
  test('Login -> buat PO -> Approve -> terima barang via Barcode Modal -> cek Dashboard Analitik', async ({ page }) => {
    const pageErrors = [];
    page.on('pageerror', (err) => pageErrors.push(err.message));

    // 1. Login sebagai Staff dan buat Purchase Order
    await loginAs(page, 'staff@e2e.test');
    await page.goto('/purchase-orders/create');

    await page.selectOption('#supplier_id', { label: 'SUP-E2E-01 — PT Mitra Logistik E2E' });
    await page.selectOption('#warehouse_id', { label: 'GDG-E2E-01 — Gudang Utama E2E' });

    const firstRow = page.locator('.po-item-row').first();
    const barangOptionValue = await firstRow.locator('.po-barang-select option', { hasText: 'BRG-E2E-001' }).getAttribute('value');
    expect(barangOptionValue).toBeTruthy();

    await firstRow.locator('.po-barang-select').selectOption(barangOptionValue);
    await firstRow.locator('.po-qty-input').fill('5');
    await firstRow.locator('.po-qty-input').dispatchEvent('input');

    await expect(page.locator('#po-grand-total')).toContainText('1.250.000');

    await Promise.all([
      page.waitForURL(/\/purchase-orders\/\d+$/),
      page.click('#po-form button[type="submit"]'),
    ]);

    const poUrl = page.url();
    await expect(page.locator('[data-po-status="draft"]')).toBeVisible();

    // Ajukan Persetujuan (Draft -> Pending Approval)
    await page.click('form[action$="/submit"] button[type="submit"]');
    await expect(page.locator('[data-po-status="pending_approval"]')).toBeVisible();

    await logout(page);

    // 2. Login sebagai Manager dan Approve PO (Maker-Checker)
    await loginAs(page, 'manager@e2e.test');
    await page.goto(poUrl);
    await page.click('button[data-bs-target="#approvePoModal"]');
    await expect(page.locator('#approvePoModal')).toBeVisible();

    await page.click('#approvePoModal button[type="submit"]');
    await expect(page.locator('[data-po-status="approved"]')).toBeVisible();

    await logout(page);

    // 3. Login kembali sebagai Staff dan terima barang via Barcode Modal
    await loginAs(page, 'staff@e2e.test');
    await page.goto(poUrl);

    await page.click('button[data-bs-target="#goodsReceiptModal"]');
    await expect(page.locator('#goodsReceiptModal')).toBeVisible();

    await page.fill('#nomor_surat_jalan', 'SJ-E2E-2026-001');
    await page.fill('#grn-scanner-step', '5');
    await page.fill('#grn-scanner-input', 'BRG-E2E-001');
    await page.click('#grn-scanner-add-btn');

    await expect(page.locator('#grn-scanner-feedback')).toContainText('Scan berhasil: BRG-E2E-001');
    await expect(page.locator('#grn-scan-total-badge')).toContainText('5 unit siap diterima');

    await page.click('#btn-submit-receipt');
    await expect(page.locator('[data-po-status="completed"]')).toBeVisible();
    await expect(page.locator('body')).toContainText('SJ-E2E-2026-001');

    await logout(page);

    // 4. Login sebagai Admin dan verifikasi Dashboard Analitik (Inventaris + Pengadaan)
    await loginAs(page, 'admin@e2e.test');
    await page.goto('/analytics');

    await expect(page.locator('#analytics-tab-inventory')).toBeVisible();
    await expect(page.locator('#analytics-mutation-chart')).toBeVisible();
    await expect(page.locator('body')).toContainText('Barcode Scanner Industri E2E');

    await Promise.all([
      page.waitForURL(/\/analytics\?.*tab=procurement/),
      page.click('[data-analytics-tab-trigger="procurement"]'),
    ]);

    await expect(page.locator('#analytics-tab-procurement')).toBeVisible();
    await expect(page.locator('#analytics-tab-procurement')).toContainText('1.250.000');

    expect(pageErrors).toEqual([]);
  });

  test('Admin melihat evaluasi backtesting ML dan mengelola Webhook serta API Token', async ({ page }) => {
    const pageErrors = [];
    page.on('pageerror', (err) => pageErrors.push(err.message));

    await loginAs(page, 'admin@e2e.test');

    // 1. Cek halaman Prediksi Stok & panel backtesting ML
    await page.goto('/prediksi-stok');
    await expect(page.locator('body')).toContainText('Barcode Scanner Industri E2E');

    const detailToggle = page.locator('.prediction-detail-toggle').first();
    await detailToggle.click();

    const backtestingPanel = page.locator('[data-backtesting-panel]').first();
    await expect(backtestingPanel).toBeVisible();
    await expect(backtestingPanel).toContainText('MAPE');
    await expect(backtestingPanel).toContainText('RMSE');

    // 2. Cek Pusat Integrasi & API: Tambah & Toggle Webhook Endpoint
    await page.goto('/admin/integrations');
    await page.fill('#webhook-name', 'ERP Mitra E2E');
    await page.fill('#webhook-url', 'https://erp-mitra.e2e.test/hooks/po');
    await page.fill('#webhook-secret', 'e2e-webhook-secret-123');

    await page.click('#webhook-create-form button[type="submit"]');

    const endpointRow = page.locator('#webhook-endpoints-table tbody tr', { hasText: 'ERP Mitra E2E' });
    await expect(endpointRow).toBeVisible();
    await expect(endpointRow).toContainText('Aktif');

    await endpointRow.locator('form[action$="/toggle"] button[type="submit"]').click();
    await expect(page.locator('#webhook-endpoints-table tbody tr', { hasText: 'ERP Mitra E2E' })).toContainText('Nonaktif');

    // 3. Cek Tab API Token Manager: Terbitkan & Cabut Sanctum Scoped Token
    await Promise.all([
      page.waitForURL(/\/admin\/integrations\?tab=tokens/),
      page.click('[data-integration-tab="tokens"]'),
    ]);

    await page.fill('#token-name', 'e2e-scanner-device');
    await page.click('#api-token-create-form button[type="submit"]');

    await expect(page.locator('#generated-api-token-banner')).toBeVisible();
    await expect(page.locator('#generated-token-value')).toContainText('|');

    const tokenRow = page.locator('#api-tokens-table tbody tr', { hasText: 'e2e-scanner-device' });
    await expect(tokenRow).toBeVisible();

    await tokenRow.locator('form button[type="submit"]').click();
    await expect(page.locator('#api-tokens-table tbody tr', { hasText: 'e2e-scanner-device' })).toHaveCount(0);

    expect(pageErrors).toEqual([]);
  });
});
