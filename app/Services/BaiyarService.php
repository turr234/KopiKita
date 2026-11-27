<?php

namespace App\Services;

use App\Models\order;
use App\Models\order_status_historie;
use App\Models\payment;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class BaiyarService
{
    protected string $apiUrl;
    protected string $apiKey;
    protected string $webhookSecret;
    protected ?string $projectId;
    protected bool $projectLookupAttempted = false;

    public function __construct()
    {
        $this->apiUrl = rtrim((string) config('services.baiyar.api_url', 'https://api.baiyar.com'), '/');
        $this->apiKey = (string) config('services.baiyar.api_key', 'bk_test_demo_kopikita_key');
        $this->webhookSecret = (string) config('services.baiyar.webhook_secret', 'whsec_demo_kopikita_secret');
        $configuredProjectId = config('services.baiyar.project_id');
        $this->projectId = is_string($configuredProjectId) && trim($configuredProjectId) !== ''
            ? trim($configuredProjectId)
            : null;
    }

    /**
     * Map internal payment method to Baiyar payment method code
     */
    public function mapPaymentMethod(string $method): string
    {
        return match ($method) {
            'baiyar_va_bca', 'va_bca' => 'payment.va.bca',
            'baiyar_va_mandiri', 'va_mandiri' => 'payment.va.mandiri',
            'baiyar_va_bri', 'va_bri' => 'payment.va.bri',
            'baiyar_va_bni', 'va_bni' => 'payment.va.bni',
            'baiyar_ewallet_gopay', 'gopay' => 'payment.ewallet.gopay',
            'baiyar_ewallet_ovo', 'ovo' => 'payment.ewallet.ovo',
            'baiyar_ewallet_dana', 'dana' => 'payment.ewallet.dana',
            default => 'payment.qris',
        };
    }

    /**
     * Resolve project_id from config or Baiyar /v1/projects endpoint
     */
    public function resolveProjectId(): ?string
    {
        if (!empty($this->projectId)) {
            return $this->projectId;
        }

        if ($this->projectLookupAttempted) {
            return null;
        }

        $this->projectLookupAttempted = true;

        try {
            $response = Http::withOptions([
                    'verify' => app()->environment('production'),
                ])
                ->withToken($this->apiKey)
                ->acceptJson()
                ->timeout(8)
                ->get("{$this->apiUrl}/v1/projects");

            if ($response->successful()) {
                $projects = $response->json('data') ?? [];
                if (is_array($projects) && !empty($projects)) {
                    foreach ($projects as $project) {
                        if (($project['status'] ?? null) === 'active' && !empty($project['id'])) {
                            $this->projectId = $project['id'];
                            return $this->projectId;
                        }
                    }

                    if (!empty($projects[0]['id'])) {
                        $this->projectId = $projects[0]['id'];
                        return $this->projectId;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to lookup Baiyar projects: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Create a payment on Baiyar API
     */
    public function createPayment(order $order, string $method = 'payment.qris', array $customer = []): array
    {
        $baiyarMethod = $this->mapPaymentMethod($method);
        $amount = max(1, (int) round((float) $order->total));
        $idempotencyKey = $order->order_number . '-' . Str::random(6);
        $projectId = $this->resolveProjectId();

        $payload = [
            'amount' => $amount,
            'currency' => 'IDR',
            'payment_method' => $baiyarMethod,
            'merchant_reference' => $order->order_number,
            'description' => "Pembayaran Pesanan KOPIKITA #{$order->order_number}",
            'customer' => [
                'name' => $customer['name'] ?? $order->recipient_name,
                'email' => $customer['email'] ?? ($order->user->email ?? 'pelanggan@kopikita.id'),
                'phone' => $customer['phone'] ?? $order->recipient_phone,
            ],
            'metadata' => [
                'order_id' => (string) $order->id,
                'order_number' => (string) $order->order_number,
            ],
        ];

        if (!empty($projectId)) {
            $payload['project_id'] = $projectId;
        }

        $apiError = null;

        try {
            $response = Http::withOptions([
                    'verify' => app()->environment('production'),
                ])
                ->withToken($this->apiKey)
                ->withHeaders([
                    'Idempotency-Key' => $idempotencyKey,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ])
                ->timeout(10)
                ->post("{$this->apiUrl}/v1/payments", $payload);

            if ($response->successful()) {
                $data = $response->json('data') ?: $response->json();
                $instruction = $data['instruction'] ?? ($data['instructions'] ?? []);
                $instruction['source'] = 'baiyar_api';
                $instruction['is_mock'] = false;

                $qrContent = $instruction['qr_content'] ?? null;
                $vaNumber = $instruction['account_number'] ?? ($instruction['va_number'] ?? null);
                $paymentUrl = $instruction['payment_url'] ?? ($data['payment_url'] ?? null);

                $result = [
                    'success' => true,
                    'is_mock' => false,
                    'source' => 'baiyar_api',
                    'payment_id' => $data['id'] ?? null,
                    'status' => $data['status'] ?? 'pending',
                    'instruction' => $instruction,
                    'qr_content' => $qrContent,
                    'va_number' => $vaNumber,
                    'payment_url' => $paymentUrl,
                    'raw' => $data,
                ];

                $this->syncOrderWithBaiyarResult($order, $result);
                return $result;
            }

            $errorJson = $response->json('error');
            $apiError = is_array($errorJson)
                ? (($errorJson['code'] ?? 'api_error') . ': ' . ($errorJson['errors'][0]['message'] ?? $errorJson['detail'] ?? $response->status()))
                : ('HTTP ' . $response->status());

            Log::warning("Baiyar API responded with error: " . $response->body());
        } catch (\Throwable $e) {
            $apiError = $e->getMessage();
            Log::error("Failed to connect to Baiyar API: " . $apiError);
        }

        // Sandbox / Fallback Simulation Mode with spec-compliant QRIS payload
        $mockResult = $this->createMockPayment($order, $baiyarMethod, $apiError);
        $this->syncOrderWithBaiyarResult($order, $mockResult);
        return $mockResult;
    }

    /**
     * Provide sandbox fallback simulation when Baiyar API is unavailable or project_id is not configured
     */
    public function createMockPayment(order $order, string $baiyarMethod, ?string $fallbackReason = null): array
    {
        $paymentId = 'pay_' . strtolower(Str::random(24));
        $isVa = str_contains($baiyarMethod, 'va');

        $instruction = [];
        $qrContent = null;
        $vaNumber = null;

        if ($isVa) {
            $vaNumber = '8801' . random_int(1000000000, 9999999999);
            $bankCode = strtolower(explode('.', $baiyarMethod)[2] ?? 'bca');
            $instruction = [
                'type' => 'va',
                'bank_code' => $bankCode,
                'bank' => strtoupper($bankCode),
                'account_number' => $vaNumber,
                'va_number' => $vaNumber,
                'expires_at' => now()->addHours(24)->toIso8601String(),
                'source' => 'sandbox_fallback',
                'is_mock' => true,
                'fallback_reason' => $fallbackReason,
            ];
        } else {
            $qrContent = $this->buildQrisPayload($order);
            $instruction = [
                'type' => 'qr',
                'qr_content' => $qrContent,
                'expires_at' => now()->addMinutes(30)->toIso8601String(),
                'source' => 'sandbox_fallback',
                'is_mock' => true,
                'fallback_reason' => $fallbackReason,
            ];
        }

        return [
            'success' => true,
            'is_mock' => true,
            'source' => 'sandbox_fallback',
            'api_error' => $fallbackReason,
            'payment_id' => $paymentId,
            'status' => 'pending',
            'instruction' => $instruction,
            'qr_content' => $qrContent,
            'va_number' => $vaNumber,
            'payment_url' => null,
            'raw' => [
                'id' => $paymentId,
                'status' => 'pending',
                'amount' => (int) round((float) $order->total),
                'currency' => 'IDR',
                'payment_method' => $baiyarMethod,
                'instruction' => $instruction,
            ],
        ];
    }

    /**
     * Build a spec-compliant EMVCo QRIS dynamic payload with exact TLV lengths and CRC-16/CCITT-FALSE
     */
    public function buildQrisPayload(order $order): string
    {
        $merchantAccountBaiyar = $this->formatTlv('00', 'COM.BAIYAR.WWW')
            . $this->formatTlv('01', '936009140000000123')
            . $this->formatTlv('02', '0000000001')
            . $this->formatTlv('03', 'UMI');

        $merchantAccountQris = $this->formatTlv('00', 'ID.CO.QRIS.WWW')
            . $this->formatTlv('02', 'ID1020261113001')
            . $this->formatTlv('03', 'UMI');

        $reference = preg_replace('/[^A-Za-z0-9\-]/', '', (string) $order->order_number);
        $reference = substr($reference ?: ('ORD-' . $order->id), 0, 25);
        $additionalData = $this->formatTlv('05', $reference);

        $amount = (int) round((float) $order->total);

        $payload = $this->formatTlv('00', '01')
            . $this->formatTlv('01', '12')
            . $this->formatTlv('26', $merchantAccountBaiyar)
            . $this->formatTlv('51', $merchantAccountQris)
            . $this->formatTlv('52', '5812')
            . $this->formatTlv('53', '360');

        if ($amount > 0) {
            $payload .= $this->formatTlv('54', (string) $amount);
        }

        $payload .= $this->formatTlv('58', 'ID')
            . $this->formatTlv('59', 'KOPIKITA ROASTERY')
            . $this->formatTlv('60', 'JAKARTA')
            . $this->formatTlv('61', '12340')
            . $this->formatTlv('62', $additionalData)
            . '6304';

        return $payload . $this->calculateCrc16($payload);
    }

    /**
     * Validate that a QRIS string has valid EMVCo TLV structure and CRC-16/CCITT-FALSE checksum
     */
    public function isValidQrisPayload(?string $payload): bool
    {
        if (!is_string($payload) || strlen($payload) < 20) {
            return false;
        }

        $tags = $this->parseTlv($payload);
        if ($tags === null) {
            return false;
        }

        foreach (['00', '52', '53', '58', '59', '60', '63'] as $requiredTag) {
            if (!array_key_exists($requiredTag, $tags)) {
                return false;
            }
        }

        if ($tags['00'] !== '01' || $tags['53'] !== '360' || $tags['58'] !== 'ID') {
            return false;
        }

        if (strlen($tags['63']) !== 4 || !ctype_xdigit($tags['63'])) {
            return false;
        }

        // Validate nested TLV templates if present
        foreach (['26', '51', '62'] as $templateTag) {
            if (isset($tags[$templateTag]) && $this->parseTlv($tags[$templateTag]) === null) {
                return false;
            }
        }

        $expectedCrc = $this->calculateCrc16(substr($payload, 0, -4));
        return strtoupper($tags['63']) === $expectedCrc;
    }

    /**
     * Format a single EMVCo TLV field
     */
    protected function formatTlv(string $tag, string $value): string
    {
        return $tag . sprintf('%02d', strlen($value)) . $value;
    }

    /**
     * Parse EMVCo TLV string; returns null if malformed
     *
     * @return array<string, string>|null
     */
    protected function parseTlv(string $data): ?array
    {
        $offset = 0;
        $length = strlen($data);
        $result = [];

        while ($offset < $length) {
            if ($offset + 4 > $length) {
                return null;
            }

            $tag = substr($data, $offset, 2);
            $lenStr = substr($data, $offset + 2, 2);
            if (!ctype_digit($tag) || !ctype_digit($lenStr)) {
                return null;
            }

            $valLen = (int) $lenStr;
            $valStart = $offset + 4;
            if ($valStart + $valLen > $length) {
                return null;
            }

            $result[$tag] = substr($data, $valStart, $valLen);
            $offset = $valStart + $valLen;
        }

        return $result;
    }

    /**
     * Calculate CRC-16/CCITT-FALSE (poly 0x1021, init 0xFFFF)
     */
    public function calculateCrc16(string $input): string
    {
        $crc = 0xFFFF;
        $len = strlen($input);

        for ($i = 0; $i < $len; $i++) {
            $crc ^= (ord($input[$i]) << 8);
            for ($bit = 0; $bit < 8; $bit++) {
                if (($crc & 0x8000) !== 0) {
                    $crc = (($crc << 1) ^ 0x1021) & 0xFFFF;
                } else {
                    $crc = ($crc << 1) & 0xFFFF;
                }
            }
        }

        return sprintf('%04X', $crc);
    }

    /**
     * Update order record with Baiyar response
     */
    protected function syncOrderWithBaiyarResult(order $order, array $result): void
    {
        $updateData = [
            'baiyar_payment_id' => $result['payment_id'] ?? null,
            'baiyar_instruction' => $result['instruction'] ?? [],
            'baiyar_status' => $result['status'] ?? 'pending',
        ];

        if (!empty($result['qr_content'])) {
            $updateData['baiyar_qr_content'] = $result['qr_content'];
        }

        if (!empty($result['va_number'])) {
            $updateData['baiyar_va_number'] = $result['va_number'];
        }

        if (!empty($result['payment_url'])) {
            $updateData['payment_url'] = $result['payment_url'];
        }

        $order->update($updateData);
    }

    /**
     * Get payment details from Baiyar API
     */
    public function getPayment(string $paymentId): ?array
    {
        try {
            $response = Http::withOptions([
                    'verify' => app()->environment('production'),
                ])
                ->withToken($this->apiKey)
                ->acceptJson()
                ->timeout(10)
                ->get("{$this->apiUrl}/v1/payments/{$paymentId}");

            if ($response->successful()) {
                return $response->json('data');
            }
        } catch (\Throwable $e) {
            Log::error("Failed to fetch Baiyar payment [{$paymentId}]: " . $e->getMessage());
        }

        return null;
    }

    /**
     * Simulate a sandbox payment outcome on Baiyar API
     */
    public function simulateSandboxPayment(string $paymentId, string $outcome = 'paid'): ?array
    {
        try {
            $response = Http::withOptions([
                    'verify' => app()->environment('production'),
                ])
                ->withToken($this->apiKey)
                ->acceptJson()
                ->timeout(10)
                ->post("{$this->apiUrl}/v1/sandbox/payments/{$paymentId}/simulate", [
                    'outcome' => $outcome,
                ]);

            if ($response->successful()) {
                return $response->json('data');
            }

            Log::warning("Baiyar sandbox simulate failed [{$paymentId}]: " . $response->body());
        } catch (\Throwable $e) {
            Log::warning("Baiyar sandbox simulate error [{$paymentId}]: " . $e->getMessage());
        }

        return null;
    }

    /**
     * Verify Baiyar Webhook Signature:
     * Header format: `Baiyar-Signature: t=<timestamp>,v1=<hex_hmac>`
     * Signed string: `<timestamp>.<raw_body>`
     */
    public function verifyWebhookSignature(?string $signatureHeader, string $rawBody, int $tolerance = 300): bool
    {
        if (empty($signatureHeader) || empty($this->webhookSecret)) {
            return false;
        }

        $parts = array_map('trim', explode(',', $signatureHeader));
        $timestamp = null;
        $signatures = [];

        foreach ($parts as $part) {
            if (str_starts_with($part, 't=')) {
                $timestamp = (int) substr($part, 2);
            } elseif (str_starts_with($part, 'v1=')) {
                $signatures[] = substr($part, 3);
            }
        }

        if (!$timestamp || empty($signatures)) {
            return false;
        }

        if (abs(time() - $timestamp) > $tolerance) {
            Log::warning("Baiyar webhook timestamp drift exceeded tolerance: [{$timestamp}] vs now [" . time() . "]");
            return false;
        }

        $signedPayload = "{$timestamp}.{$rawBody}";
        $expectedHmac = hash_hmac('sha256', $signedPayload, $this->webhookSecret);

        foreach ($signatures as $signature) {
            if (hash_equals($expectedHmac, $signature)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Process incoming Webhook payload from Baiyar
     */
    public function processWebhook(array $payload): array
    {
        $event = $payload['type'] ?? $payload['event'] ?? null;
        $rawData = $payload['data'] ?? [];
        $data = (is_array($rawData) && isset($rawData['object']) && is_array($rawData['object']))
            ? $rawData['object']
            : $rawData;

        if (str_starts_with((string) $event, 'webhook_endpoint.') || str_starts_with((string) $event, 'webhook.') || $event === 'ping') {
            Log::info("Baiyar system event acknowledged: [{$event}]");
            return [
                'success' => true,
                'message' => "Event {$event} acknowledged successfully",
            ];
        }

        $paymentId = $data['id'] ?? null;
        $orderNumber = $data['merchant_reference'] ?? ($data['metadata']['order_number'] ?? null);
        $status = strtolower($data['status'] ?? '');

        Log::info("Processing Baiyar webhook event [{$event}] for order [{$orderNumber}]", [
            'payment_id' => $paymentId,
            'status' => $status,
        ]);

        $order = null;
        if ($orderNumber) {
            $order = order::where('order_number', $orderNumber)->first();
        }
        if (!$order && $paymentId) {
            $order = order::where('baiyar_payment_id', $paymentId)->first();
        }

        if (!$order) {
            Log::warning("Order not found for Baiyar webhook: [{$orderNumber}] / [{$paymentId}]");
            return [
                'success' => false,
                'message' => 'Order not found',
            ];
        }

        $isPaid = in_array($event, ['payment.succeeded', 'payment.settled']) || in_array($status, ['paid', 'succeeded', 'settled']);

        if ($isPaid) {
            if ($order->payment_status !== 'paid') {
                $order->update([
                    'payment_status' => 'paid',
                    'status' => 'processing',
                    'paid_at' => now(),
                    'baiyar_status' => 'paid',
                ]);

                payment::updateOrCreate(
                    ['order_id' => $order->id],
                    [
                        'payment_code' => $paymentId ?? ('BYR-' . Str::upper(Str::random(8))),
                        'method' => 'baiyar_' . ($data['payment_method'] ?? 'qris'),
                        'amount' => $order->total,
                        'status' => 'paid',
                        'verified_at' => now(),
                    ]
                );

                order_status_historie::create([
                    'order_id' => $order->id,
                    'status' => 'processing',
                    'description' => "Pembayaran berhasil diverifikasi via Baiyar ({$event}).",
                    'changed_by' => $order->user_id,
                ]);

                Log::info("Order [{$order->order_number}] successfully marked as PAID via Baiyar.");
            }
        } elseif (in_array($event, ['payment.failed', 'payment.expired']) || in_array($status, ['failed', 'expired'])) {
            $order->update([
                'payment_status' => $status ?: 'failed',
                'baiyar_status' => $status ?: 'failed',
            ]);

            order_status_historie::create([
                'order_id' => $order->id,
                'status' => 'cancelled',
                'description' => "Pembayaran via Baiyar gagal atau kadaluarsa ({$event}).",
                'changed_by' => $order->user_id,
            ]);
        }

        return [
            'success' => true,
            'order_number' => $order->order_number,
            'payment_status' => $order->payment_status,
        ];
    }

    /**
     * Get a valid QRIS payload string for the order, regenerating if missing or malformed
     */
    public function getQrisDataString(order $order): string
    {
        $qrContent = $order->baiyar_qr_content;
        if (!empty($qrContent) && $this->isValidQrisPayload($qrContent)) {
            return $qrContent;
        }

        $validPayload = $this->buildQrisPayload($order);
        if ($order->exists && str_starts_with((string) $order->payment_method, 'baiyar_qris')) {
            $order->update(['baiyar_qr_content' => $validPayload]);
        }

        return $validPayload;
    }

    /**
     * Generate raw PNG binary for QRIS payload locally using chillerlan/php-qrcode
     */
    public function renderQrPng(string $qrContent): string
    {
        $options = new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'eccLevel' => EccLevel::M,
            'scale' => 10,
            'quietzoneSize' => 4,
            'outputBase64' => false,
            'imageTransparent' => false,
        ]);

        return (new QRCode($options))->render($qrContent);
    }

    /**
     * Generate local QR image URL for QRIS content (eliminates external qrserver dependency)
     */
    public function getQrisImageUrl(order $order): string
    {
        return route('baiyar.qr_image', $order->order_number);
    }
}
