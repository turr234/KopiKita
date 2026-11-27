import { test, expect } from '@playwright/test';
import crypto from 'crypto';
import jsQR from 'jsqr';
import { PNG } from 'pngjs';

function decodeQrFromPngBuffer(buffer) {
  const png = PNG.sync.read(buffer);
  const code = jsQR(new Uint8ClampedArray(png.data), png.width, png.height);
  return code ? code.data : null;
}

function parseEmvTlv(str) {
  const tags = {};
  let i = 0;
  while (i < str.length) {
    if (i + 4 > str.length) {
      throw new Error(`Truncated TLV header at offset ${i}`);
    }
    const tag = str.slice(i, i + 2);
    const lenStr = str.slice(i + 2, i + 4);
    if (!/^\d{2}$/.test(tag) || !/^\d{2}$/.test(lenStr)) {
      throw new Error(`Invalid TLV tag/length "${tag}${lenStr}" at offset ${i}`);
    }
    const len = parseInt(lenStr, 10);
    const valStart = i + 4;
    const valEnd = valStart + len;
    if (valEnd > str.length) {
      throw new Error(`TLV tag ${tag} length ${len} exceeds payload end (${valEnd} > ${str.length})`);
    }
    tags[tag] = str.slice(valStart, valEnd);
    i = valEnd;
  }
  return tags;
}

function calculateCrc16CcittFalse(input) {
  let crc = 0xffff;
  for (let i = 0; i < input.length; i++) {
    crc ^= input.charCodeAt(i) << 8;
    for (let bit = 0; bit < 8; bit++) {
      if ((crc & 0x8000) !== 0) {
        crc = ((crc << 1) ^ 0x1021) & 0xffff;
      } else {
        crc = (crc << 1) & 0xffff;
      }
    }
  }
  return crc.toString(16).toUpperCase().padStart(4, '0');
}

function assertValidQrisPayload(qrData, expectedOrderNumber) {
  expect(qrData, 'QR image failed to decode').toBeTruthy();

  const tags = parseEmvTlv(qrData);
  expect(tags['00']).toBe('01');
  expect(tags['53']).toBe('360');
  expect(tags['58']).toBe('ID');
  expect(tags['59']).toBeTruthy();
  expect(tags['60']).toBeTruthy();
  expect(tags['63']).toMatch(/^[0-9A-F]{4}$/);

  const expectedCrc = calculateCrc16CcittFalse(qrData.slice(0, -4));
  expect(tags['63']).toBe(expectedCrc);

  // Verify nested merchant & additional data templates parse cleanly
  if (tags['26']) parseEmvTlv(tags['26']);
  if (tags['51']) parseEmvTlv(tags['51']);
  if (tags['62']) {
    const addData = parseEmvTlv(tags['62']);
    if (expectedOrderNumber && addData['05']) {
      expect(addData['05']).toBe(expectedOrderNumber);
    }
  }

  return tags;
}

test.describe('Baiyar Payment Gateway Integration UAT Tests', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto('/login');
    await page.fill('#email', 'e2e_buyer@kopikita.test');
    await page.fill('#password', 'password123');
    await page.click('button[type="submit"]');
    await page.waitForURL((url) => !url.pathname.includes('/login'), { timeout: 15000 });
  });

  test('UAT Flow 1: Checkout Baiyar QRIS renders scannable valid QRIS on success & detail pages and completes payment', async ({ page }) => {
    // 1. Buy Now directly from landing page
    await page.goto('/');
    await page.waitForFunction(() => typeof window.handleBuyNow === 'function');
    await page.evaluate(() => window.handleBuyNow(1));

    await page.waitForURL(/\/checkout/, { timeout: 15000 });

    // 2. Fill shipping details
    await page.fill('#recipient_name', 'UAT Tester Baiyar QRIS');
    await page.fill('#recipient_phone', '081298765432');
    await page.fill('#province', 'Jawa Barat');
    await page.fill('#city', 'Bandung');
    await page.fill('#district', 'Coblong');
    await page.fill('#shipping_address', 'Jl. Dipati Ukur No. 20');

    // 3. Select Baiyar QRIS
    const qrisRadio = page.locator('input[name="payment_method"][value="baiyar_qris"]');
    await qrisRadio.check({ force: true });
    await expect(qrisRadio).toBeChecked();

    await page.locator('#submit-order-btn').click();
    await page.waitForURL(/\/pesanan-berhasil\//, { timeout: 20000 });

    const orderNumber = page.url().split('/').pop().split('?')[0];

    // 4. Verify QRIS section & check actual gateway source badge (honest reporting)
    const qrisSection = page.locator('#qris-payment-section');
    await expect(qrisSection).toBeVisible();

    const sourceBadge = page.locator('#baiyar-source-badge');
    await expect(sourceBadge).toBeVisible();
    const gatewaySource = await sourceBadge.getAttribute('data-source');
    console.log(`[UAT] Order ${orderNumber} Baiyar gateway source: ${gatewaySource} (${await sourceBadge.innerText()})`);

    // 5. Verify #qris-image actually finished loading as a real bitmap
    const qrisImg = page.locator('#qris-image');
    await expect(qrisImg).toBeVisible();
    const imgMetrics = await qrisImg.evaluate((img) => ({
      complete: img.complete,
      naturalWidth: img.naturalWidth,
      naturalHeight: img.naturalHeight,
      src: img.getAttribute('src'),
    }));
    expect(imgMetrics.complete).toBe(true);
    expect(imgMetrics.naturalWidth).toBeGreaterThanOrEqual(200);
    expect(imgMetrics.naturalHeight).toBeGreaterThanOrEqual(200);
    expect(imgMetrics.src).toContain(`/baiyar/qr-image/${orderNumber}`);

    // 6. Real UAT scan check #1: Fetch raw PNG from image src and decode with jsQR
    const imgRes = await page.request.get(imgMetrics.src);
    expect(imgRes.status()).toBe(200);
    expect(imgRes.headers()['content-type']).toContain('image/png');
    const fetchedPngBuf = await imgRes.body();
    const decodedFromEndpoint = decodeQrFromPngBuffer(fetchedPngBuf);
    const parsedTags = assertValidQrisPayload(decodedFromEndpoint, orderNumber);
    expect(Number(parsedTags['54'])).toBeGreaterThan(0);

    // 7. Real UAT scan check #2: Screenshot the actual rendered #qris-image element in Chromium & decode pixels!
    const screenshotBuf = await qrisImg.screenshot();
    const decodedFromScreen = decodeQrFromPngBuffer(screenshotBuf);
    expect(decodedFromScreen, 'Rendered #qris-image pixels in Chromium could not be decoded as a QR code').toBeTruthy();
    expect(decodedFromScreen).toBe(decodedFromEndpoint);
    console.log(`[UAT] Decoded QRIS payload (${decodedFromScreen.length} chars), CRC=${parsedTags['63']}, Amount=Rp${parsedTags['54']}`);

    // 8. Verify Fullscreen QR modal also renders a decodable QR image
    await page.getByRole('button', { name: /Perbesar/i }).click();
    const modal = page.locator('#qr-modal');
    await expect(modal).toBeVisible();
    const modalImg = modal.locator('img');
    await expect(modalImg).toBeVisible();
    const modalShot = await modalImg.screenshot();
    const decodedFromModal = decodeQrFromPngBuffer(modalShot);
    expect(decodedFromModal).toBe(decodedFromEndpoint);
    await modal.getByRole('button', { name: /Tutup/i }).click();
    await expect(modal).not.toBeVisible();

    // 9. Navigate to My Orders -> Order Detail while unpaid and verify QRIS also renders and scans there
    await page.goto('/pesanan-saya');
    await expect(page.locator(`text=#${orderNumber}`)).toBeVisible();
    await page.goto(`/pesanan-saya/${orderNumber}`);
    const detailQrImg = page.locator('#qris-image');
    await expect(detailQrImg).toBeVisible();
    const detailShot = await detailQrImg.screenshot();
    const decodedFromDetail = decodeQrFromPngBuffer(detailShot);
    expect(decodedFromDetail, 'QRIS image on my_order_detail page could not be decoded').toBe(decodedFromEndpoint);

    // 10. Return to order_success and simulate instant payment success
    await page.goto(`/pesanan-berhasil/${orderNumber}`);
    const simulateBtn = page.locator('#simulate-baiyar-payment-btn');
    await expect(simulateBtn).toBeVisible();
    await simulateBtn.click();

    await page.waitForLoadState('networkidle');
    await expect(page.locator('text=PAID')).toBeVisible();
    await expect(page.locator('#qris-payment-section')).not.toBeVisible();
  });

  test('UAT Flow 2: Checkout using Baiyar Virtual Account (BCA) and simulate payment', async ({ page }) => {
    await page.goto('/');
    await page.waitForFunction(() => typeof window.handleBuyNow === 'function');
    await page.evaluate(() => window.handleBuyNow(1));

    await page.waitForURL(/\/checkout/, { timeout: 15000 });
    await page.fill('#recipient_name', 'UAT Tester VA');
    await page.fill('#recipient_phone', '081298765432');
    await page.fill('#province', 'DKI Jakarta');
    await page.fill('#city', 'Jakarta Selatan');
    await page.fill('#district', 'Kebayoran Baru');
    await page.fill('#shipping_address', 'Jl. Senopati No. 12');

    const vaRadio = page.locator('input[name="payment_method"][value="baiyar_va_bca"]');
    await vaRadio.check({ force: true });
    await expect(vaRadio).toBeChecked();

    await page.locator('#submit-order-btn').click();
    await page.waitForURL(/\/pesanan-berhasil\//, { timeout: 20000 });

    const vaSection = page.locator('#baiyar-va-section');
    await expect(vaSection).toBeVisible();
    await expect(page.locator('#baiyar-va-display')).toBeVisible();
    await expect(page.locator('text=BCA Virtual Account')).toBeVisible();

    const vaText = await page.locator('#baiyar-va-display').innerText();
    expect(vaText.trim()).toMatch(/^\d{10,}$/);

    const simulateBtn = page.locator('#simulate-baiyar-payment-btn');
    await expect(simulateBtn).toBeVisible();
    await simulateBtn.click();

    await page.waitForLoadState('networkidle');
    await expect(page.locator('text=PAID')).toBeVisible();
    await expect(page.locator('#baiyar-va-section')).not.toBeVisible();
  });

  test('UAT Flow 3: Live Polling auto-updates UI when Baiyar Webhook arrives', async ({ page }) => {
    await page.goto('/');
    await page.waitForFunction(() => typeof window.handleBuyNow === 'function');
    await page.evaluate(() => window.handleBuyNow(1));

    await page.waitForURL(/\/checkout/, { timeout: 15000 });
    await page.fill('#recipient_name', 'Webhook Test Buyer');
    await page.fill('#recipient_phone', '081211112222');
    await page.fill('#province', 'Jawa Barat');
    await page.fill('#city', 'Bandung');
    await page.fill('#district', 'Coblong');
    await page.fill('#shipping_address', 'Jl. Coblong No. 5');

    const qrisRadio = page.locator('input[name="payment_method"][value="baiyar_qris"]');
    await qrisRadio.check({ force: true });

    await page.locator('#submit-order-btn').click();
    await page.waitForURL(/\/pesanan-berhasil\//, { timeout: 20000 });
    const orderNumber = page.url().split('/').pop().split('?')[0];

    const checkResBefore = await page.request.get(`/baiyar/check-status/${orderNumber}`);
    const checkDataBefore = await checkResBefore.json();
    expect(checkDataBefore.is_paid).toBe(false);

    const webhookSecret = process.env.BAIYAR_WEBHOOK_SECRET || 'whsec_FHXRrBBZwPYVtWZG1oySobNGmmX-_qg_vElstMaPom4';
    const timestamp = Math.floor(Date.now() / 1000);
    const webhookPayload = {
      type: 'payment.succeeded',
      data: {
        id: 'pay_test_e2e_webhook_' + Date.now(),
        merchant_reference: orderNumber,
        status: 'paid',
        amount: 110000,
        payment_method: 'payment.qris',
      },
    };

    const rawBody = JSON.stringify(webhookPayload);
    const signedString = `${timestamp}.${rawBody}`;
    const hmac = crypto.createHmac('sha256', webhookSecret).update(signedString).digest('hex');
    const signatureHeader = `t=${timestamp},v1=${hmac}`;

    const webhookRes = await page.request.post('/baiyar/webhook', {
      data: rawBody,
      headers: {
        'Content-Type': 'application/json',
        'Baiyar-Signature': signatureHeader,
      },
    });
    expect(webhookRes.status()).toBe(200);

    // Wait for live polling in browser to detect payment and auto-reload into PAID state
    await expect(page.locator('text=PAID')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#qris-payment-section')).not.toBeVisible();
  });
});
