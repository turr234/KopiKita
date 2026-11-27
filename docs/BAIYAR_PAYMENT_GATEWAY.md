# Dokumentasi Integrasi Payment Gateway Baiyar — KOPIKITA

Dokumentasi ini menjelaskan arsitektur, konfigurasi, alur transaksi, spesifikasi QRIS, webhook, serta panduan pengujian (PHPUnit & UAT Playwright) untuk integrasi **Baiyar Payment Gateway** pada aplikasi **KOPIKITA**.

---

## 1. Gambaran Umum & Arsitektur File

Komponen utama integrasi Baiyar berada di file-file berikut:

| Komponen | Lokasi File | Peran |
| :--- | :--- | :--- |
| Konfigurasi Layanan | [`config/services.php`](../config/services.php) | Memetakan variabel `.env` ke `services.baiyar.*` |
| Service Gateway | [`app/Services/BaiyarService.php`](../app/Services/BaiyarService.php) | Komunikasi HTTP ke API Baiyar, auto-resolve `project_id`, fallback sandbox, generator & validator EMVCo QRIS, render PNG lokal, dan verifikasi webhook HMAC |
| Controller | [`app/Http/Controllers/BaiyarPaymentController.php`](../app/Http/Controllers/BaiyarPaymentController.php) | Endpoint `/baiyar/pay`, `/baiyar/qr-image`, `/baiyar/check-status`, `/baiyar/simulate-success`, dan `/baiyar/webhook` |
| Checkout Integration | [`app/Http/Controllers/CheckoutController.php`](../app/Http/Controllers/CheckoutController.php) | Menginisiasi `BaiyarService::createPayment()` saat checkout dan menyiapkan URL QRIS pada halaman sukses/detail |
| Routing & CSRF | [`routes/web.php`](../routes/web.php), [`bootstrap/app.php`](../bootstrap/app.php) | Mendefinisikan route Baiyar serta mengecualikan endpoint webhook dari validasi CSRF |
| Migrasi & Model | [`database/migrations/2026_11_20_084814_add_baiyar_columns_to_orders_table.php`](../database/migrations/2026_11_20_084814_add_baiyar_columns_to_orders_table.php), [`app/Models/order.php`](../app/Models/order.php) | Menambahkan kolom `baiyar_payment_id`, `baiyar_instruction`, `baiyar_qr_content`, `baiyar_va_number`, `baiyar_status` pada tabel `orders` |
| Tampilan (Blade) | `resources/views/landing_pages/` (`checkout.blade.php`, `order_success.blade.php`, `my_orders.blade.php`, `my_order_detail.blade.php`) | UI pemilihan metode bayar, kartu QRIS/VA, badge sumber gateway, timer, live polling, dan tombol simulasi |
| Pengujian | [`tests/Feature/BaiyarPaymentTest.php`](../tests/Feature/BaiyarPaymentTest.php), [`tests/e2e/baiyar-payment.spec.js`](../tests/e2e/baiyar-payment.spec.js) | Pengujian unit/fitur Laravel dan UAT E2E Playwright (termasuk dekode gambar QR) |

---

## 2. Konfigurasi Lingkungan (`.env`)

Tambahkan konfigurasi berikut di file `.env` (referensi tersedia di [`.env.example`](../.env.example)):

```env
BAIYAR_API_URL=https://api.baiyar.com
BAIYAR_API_KEY=bk_test_...
BAIYAR_WEBHOOK_SECRET=whsec_...
BAIYAR_PROJECT_ID=prj_...
```

### Catatan Penting Terkait `BAIYAR_PROJECT_ID`
- API Baiyar (`POST /v1/payments`) **mewajibkan** field `project_id` (`prj_...`). Jika tidak dikirim, server Baiyar menolak request dengan HTTP `400`:
  ```json
  {
    "error": {
      "type": "request_error",
      "code": "invalid_field",
      "errors": [{ "field": "project_id", "message": "must have required property 'project_id'" }]
    }
  }
  ```
- Jika `BAIYAR_PROJECT_ID` di `.env` kosong, `BaiyarService::resolveProjectId()` akan memanggil `GET /v1/projects` secara otomatis untuk memilih project berstatus `active` pertama pada akun Anda.
- Apabila akun Baiyar belum memiliki project sama sekali (membuat project dilakukan lewat Dashboard Baiyar di menu **Projects → Create project**), request ke API Baiyar tidak dapat membuat transaksi di server Baiyar dan aplikasi akan beralih ke **Mode Sandbox Lokal (Fallback)** dengan mencatat `fallback_reason` di kolom `baiyar_instruction` serta menampilkan badge status jujur pada UI.

---

## 3. Pemetaan Metode Pembayaran

`BaiyarService::mapPaymentMethod()` memetakan kode internal aplikasi ke kode resmi API Baiyar:

| Nilai Form Checkout (`payment_method`) | Kode API Baiyar | Tipe Instruksi |
| :--- | :--- | :--- |
| `baiyar_qris` (default) | `payment.qris` | `qr` (`instruction.qr_content`) |
| `baiyar_va_bca` / `va_bca` | `payment.va.bca` | `va` (`instruction.account_number`) |
| `baiyar_va_mandiri` / `va_mandiri` | `payment.va.mandiri` | `va` (`instruction.account_number`) |
| `baiyar_va_bri` / `va_bri` | `payment.va.bri` | `va` (`instruction.account_number`) |
| `baiyar_va_bni` / `va_bni` | `payment.va.bni` | `va` (`instruction.account_number`) |
| `baiyar_ewallet_gopay` / `gopay` | `payment.ewallet.gopay` | `ewallet_link` / `ewallet_push` |
| `baiyar_ewallet_ovo` / `ovo` | `payment.ewallet.ovo` | `ewallet_push` |
| `baiyar_ewallet_dana` / `dana` | `payment.ewallet.dana` | `ewallet_link` |

---

## 4. Alur Pembayaran (End-to-End Flow)

```mermaid
sequenceDiagram
    actor User as Pembeli
    participant App as Laravel (Checkout & BaiyarController)
    participant Svc as BaiyarService
    participant API as Baiyar API (api.baiyar.com)

    User->>App: Submit POST /checkout (baiyar_qris / baiyar_va_bca)
    App->>Svc: createPayment(order, method, customer)
    Svc->>API: GET /v1/projects (jika BAIYAR_PROJECT_ID kosong)
    Svc->>API: POST /v1/payments (Idempotency-Key, project_id, amount IDR)
    alt API Baiyar 201 Created
        API-->>Svc: id (pay_...), status, instruction (qr_content / account_number)
        Svc-->>App: Simpan data dengan source = "baiyar_api"
    else API Baiyar Gagal / Tidak Terhubung
        API-->>Svc: 4xx/5xx atau Exception
        Svc-->>App: createMockPayment() dengan source = "sandbox_fallback" & fallback_reason
    end
    App-->>User: Redirect ke /pesanan-berhasil/{order_number}
    User->>App: Muat gambar <img src="/baiyar/qr-image/{order_number}">
    App->>Svc: getQrisDataString() + renderQrPng() (chillerlan/php-qrcode)
    App-->>User: PNG QRIS lokal + Live Polling GET /baiyar/check-status/{order_number}
    API->>App: POST /baiyar/webhook (Baiyar-Signature HMAC-SHA256)
    App->>Svc: verifyWebhookSignature() & processWebhook()
    App-->>User: Polling mendeteksi is_paid = true -> reload status PAID
```

---

## 5. Spesifikasi QRIS & Rendering Gambar Lokal

### A. Standar Payload EMVCo QRIS
Saat berada pada mode fallback lokal (atau jika payload QRIS lama di database terdeteksi rusak), `BaiyarService::buildQrisPayload(order $order)` menyusun string QRIS dinamis sesuai standar EMVCo dengan panjang TLV yang dihitung akurat per tag:

- **Tag `00`**: `01` (Payload Format Indicator)
- **Tag `01`**: `12` (Dynamic QR)
- **Tag `26`**: Merchant Account Information Baiyar (`COM.BAIYAR.WWW`, PAN/NNS, Merchant ID, Criteria `UMI`)
- **Tag `51`**: Domestic QRIS (`ID.CO.QRIS.WWW`, NMID, Criteria `UMI`)
- **Tag `52`**: `5812` (Merchant Category Code)
- **Tag `53`**: `360` (Mata uang IDR)
- **Tag `54`**: Nominal tagihan bulat dalam Rupiah (contoh: `120000`)
- **Tag `58`**: `ID` (Country Code)
- **Tag `59`**: `KOPIKITA ROASTERY` (17 karakter)
- **Tag `60`**: `JAKARTA` (7 karakter)
- **Tag `61`**: `12340` (Kode pos)
- **Tag `62` (`05`)**: Reference Label berisi `order_number` (contoh: `KPK-20261127-GGINF`)
- **Tag `63`**: Checksum 4 digit heksadesimal menggunakan **CRC-16/CCITT-FALSE** (polinomial `0x1021`, nilai awal `0xFFFF`).

Validasi dapat dilakukan dengan `BaiyarService::isValidQrisPayload(?string $payload)`, yang memeriksa kelengkapan tag wajib, integritas nested TLV (`26`, `51`, `62`), serta kecocokan CRC-16. Jika `baiyar_qr_content` di database bernilai kosong atau korup, `BaiyarService::getQrisDataString()` otomatis meregenerasi payload yang valid.

### B. Rendering PNG Lokal
Gambar QR tidak lagi bergantung pada layanan eksternal (`api.qrserver.com`), melainkan dibuat langsung di server melalui endpoint:
- **Route**: `GET /baiyar/qr-image/{order_number}` (`name: baiyar.qr_image`, dilindungi middleware `auth` & verifikasi `user_id`)
- **Library**: `chillerlan/php-qrcode` (`QRGdImagePNG`) dengan `EccLevel::M`, `scale = 10`, `quietzoneSize = 4`, dan latar belakang putih solid (`imageTransparent = false`) agar kontras optimal dan tombol *Unduh QR* bekerja pada origin yang sama.

---

## 6. Endpoint Aplikasi & Webhook

### Endpoint Terautentikasi (`auth` middleware)
- `GET /baiyar/pay/{order_number}` (`baiyar.pay`) — Memastikan pembayaran Baiyar sudah diinisiasi (atau meregenerasi QRIS bila korup), lalu mengarahkan ke halaman sukses pesanan.
- `GET /baiyar/qr-image/{order_number}` (`baiyar.qr_image`) — Menghasilkan gambar `image/png` QRIS untuk pesanan milik user yang login.
- `GET /baiyar/check-status/{order_number}` (`baiyar.check_status`) — Endpoint JSON untuk live polling status pembayaran (`is_paid`, `payment_status`, `status`, `baiyar_va_number`, `baiyar_status`). Jika belum lunas dan memiliki `baiyar_payment_id`, ikut memeriksa `GET /v1/payments/{id}` ke API Baiyar.
- `POST /baiyar/simulate-success/{order_number}` (`baiyar.simulate_success`) — Simulasi pelunasan di environment pengujian. Jika transaksi berasal dari `baiyar_api`, memanggil `POST /v1/sandbox/payments/{id}/simulate` terlebih dahulu sebelum menyinkronkan status lokal.

### Endpoint Webhook Publik (Bypass CSRF)
- `POST /baiyar/webhook` (`baiyar.webhook`)
- `POST /api/baiyar/webhook`

**Verifikasi Signature Webhook (`Baiyar-Signature`)**:
1. Format header: `Baiyar-Signature: t=<unix_timestamp>,v1=<hex_hmac_sha256>`
2. Toleransi waktu default: `300` detik (`abs(time() - $timestamp) <= 300`).
3. String yang ditandatangani: `"{$timestamp}.{$rawBody}"`.
4. Dihitung menggunakan `hash_hmac('sha256', $signedPayload, $webhookSecret)` dan dibandingkan dengan `hash_equals()`.
5. Pada environment `local` atau `testing`, header `X-Baiyar-Testing: true` dapat melewati pengecekan signature untuk kebutuhan uji lokal.

**Event yang Ditangani `BaiyarService::processWebhook()`** (sesuai format resmi `data.object` maupun payload flat lokal):
- `webhook.test` / `webhook_endpoint.*` / `ping` → Mengembalikan acknowledgment `200 OK`.
- `payment.succeeded` / `payment.settled` (atau status `paid` / `succeeded` / `settled`) → Memperbarui `orders` (`payment_status = 'paid'`, `status = 'processing'`, `paid_at`, `baiyar_status = 'paid'`), membuat/memperbarui tabel `payments`, dan mencatat `order_status_histories`.
- `payment.failed` / `payment.expired` → Memperbarui `payment_status` & `baiyar_status` dan mencatat riwayat pembatalan.

---

## 7. Referensi Dokumentasi Resmi Baiyar (`docs.baiyar.com`)

Berdasarkan penelusuran dokumentasi resmi Baiyar:
- **Introduction & Environments**: https://docs.baiyar.com/guides/introduction/ (Host tunggal `https://api.baiyar.com`, dibedakan oleh key `bk_test_...` untuk Sandbox dan `bk_live_...` untuk Live)
- **Quickstart & Create Payment (`POST /v1/payments`)**: https://docs.baiyar.com/guides/quickstart/ & https://docs.baiyar.com/api-reference/payments/create-a-payment/
- **Projects & API Keys**: https://docs.baiyar.com/guides/projects/ & https://docs.baiyar.com/guides/api-keys/ (`project_id` wajib; project dibuat di Dashboard Baiyar)
- **Payment Methods (`GET /v1/payment-methods`)**: https://docs.baiyar.com/api-reference/payment-methods/list-payment-methods/
- **Custom Checkout & JS Client**: https://docs.baiyar.com/guides/custom-checkout/ (menegaskan bahwa untuk `type: "qr"`, Baiyar mengembalikan string `qr_content` dan merchant me-render QR sendiri)
- **Test Payments (`POST /v1/sandbox/payments/{id}/simulate`)**: https://docs.baiyar.com/guides/test-payments/
- **Webhooks Overview, Signature & Events**: https://docs.baiyar.com/webhooks/overview/, https://docs.baiyar.com/webhooks/verify-signatures/, https://docs.baiyar.com/webhooks/events/ (envelope `data.object`, header `Baiyar-Signature: t=...,v1=...`, alamat endpoint wajib HTTPS publik)
- **Errors Reference**: https://docs.baiyar.com/resources/errors/ (tangani berdasarkan `error.code` seperti `invalid_field`, `payment_method_not_enabled`, `project_not_active`, `idempotency_key_reused`)

---

## 8. Pengujian (PHPUnit & UAT Playwright)

### 1. Pengujian Fitur Laravel (PHPUnit)
Menjalankan test di [`tests/Feature/BaiyarPaymentTest.php`](../tests/Feature/BaiyarPaymentTest.php):
```bash
php artisan test tests/Feature/BaiyarPaymentTest.php
```
Mencakup:
- Pemetaan metode bayar Baiyar
- Integrasi `createPayment()` sukses (mock HTTP `201`) & fallback sandbox (`500`)
- Auto-resolve `project_id` dari `/v1/projects` dan pembacaan `instruction.account_number` untuk VA
- Validasi checksum CRC-16/CCITT-FALSE dan struktur EMVCo QRIS
- Penolakan & perbaikan otomatis payload QRIS korup melalui endpoint `/baiyar/qr-image/{order_number}`
- Verifikasi HMAC signature webhook (valid, payload dimodifikasi, timestamp kedaluwarsa)
- Endpoint `check-status`, `webhook`, dan `simulate-success`

### 2. Pengujian UAT End-to-End (Playwright)
Pastikan server aplikasi berjalan di `http://127.0.0.1:8000` (mis. `php artisan serve`), akun uji `e2e_buyer@kopikita.test` tersedia, lalu jalankan:
```bash
npx playwright test --reporter=list
```
Skenario UAT di [`tests/e2e/baiyar-payment.spec.js`](../tests/e2e/baiyar-payment.spec.js):
1. **UAT Flow 1 (Baiyar QRIS)**: Checkout produk → cek badge sumber (`#baiyar-source-badge`) → verifikasi gambar `#qris-image` benar-benar ter-load (`complete && naturalWidth >= 200`) → ambil **screenshot elemen QR langsung dari Chromium**, dekode piksel QR dengan `jsqr` + `pngjs`, dan validasi struktur EMVCo TLV, nominal tag `54`, `order_number` tag `62.05`, serta CRC-16 tag `63` (pada halaman sukses, modal *Perbesar*, dan `/pesanan-saya/{order_number}`) → klik simulasi bayar hingga status `PAID`.
2. **UAT Flow 2 (Baiyar Virtual Account BCA)**: Checkout VA BCA → verifikasi nomor VA terbentuk → simulasi bayar hingga `PAID`.
3. **UAT Flow 3 (Live Polling & Webhook HMAC)**: Checkout QRIS → kirim webhook bertanda tangan `Baiyar-Signature` → pastikan UI browser otomatis reload ke status `PAID` melalui polling.
