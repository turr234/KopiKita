<?php

namespace Tests\Feature;

use App\Models\order;
use App\Models\Order_items;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Services\BaiyarService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BaiyarPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected BaiyarService $baiyarService;
    protected string $webhookSecret = 'whsec_test_secret_key_12345';

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.baiyar.api_url', 'https://api.baiyar.com');
        Config::set('services.baiyar.api_key', 'by_test_dummy_key_12345');
        Config::set('services.baiyar.webhook_secret', $this->webhookSecret);

        $this->baiyarService = app(BaiyarService::class);

        $this->user = User::factory()->create([
            'email' => 'buyer@kopikita.test',
        ]);
    }

    /**
     * Helper to create a dummy order
     */
    protected function createDummyOrder(string $paymentMethod = 'baiyar_qris', float $total = 75000): order
    {
        return order::create([
            'user_id' => $this->user->id,
            'order_number' => 'ORD-' . strtoupper(uniqid()),
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'payment_method' => $paymentMethod,
            'shipping_method' => 'Reguler',
            'shipping_cost' => 15000,
            'total' => $total,
            'recipient_name' => 'Budi Santoso',
            'recipient_phone' => '081234567890',
            'shipping_address' => 'Jl. Kopi No. 10',
            'province' => 'Jawa Barat',
            'city' => 'Bandung',
            'district' => 'Coblong',
            'postal_code' => '40135',
        ]);
    }

    public function test_payment_method_mapping()
    {
        $this->assertEquals('payment.qris', $this->baiyarService->mapPaymentMethod('baiyar_qris'));
        $this->assertEquals('payment.va.bca', $this->baiyarService->mapPaymentMethod('baiyar_va_bca'));
        $this->assertEquals('payment.va.mandiri', $this->baiyarService->mapPaymentMethod('baiyar_va_mandiri'));
        $this->assertEquals('payment.va.bri', $this->baiyarService->mapPaymentMethod('baiyar_va_bri'));
        $this->assertEquals('payment.va.bni', $this->baiyarService->mapPaymentMethod('baiyar_va_bni'));
        $this->assertEquals('payment.qris', $this->baiyarService->mapPaymentMethod('unknown_method'));
    }

    public function test_create_payment_with_successful_remote_api()
    {
        $order = $this->createDummyOrder('baiyar_qris', 85000);

        Http::fake([
            'https://api.baiyar.com/v1/payments' => Http::response([
                'id' => 'pay_remote_123456',
                'status' => 'pending',
                'payment_url' => 'https://checkout.baiyar.com/pay/pay_remote_123456',
                'instructions' => [
                    'qr_content' => '00020101021226670016ID.CO.BAIYAR.WWW011893600523000001000102151234567890123455204581253033605802ID5916KOPIKITA ROASTERY6007BANDUNG61054013562070703A016304ABCD',
                ],
            ], 201),
        ]);

        $result = $this->baiyarService->createPayment($order, 'baiyar_qris');

        $this->assertTrue($result['success']);
        $this->assertEquals('pay_remote_123456', $result['payment_id']);

        $order->refresh();
        $this->assertEquals('pay_remote_123456', $order->baiyar_payment_id);
        $this->assertEquals('pending', $order->baiyar_status);
        $this->assertNotEmpty($order->baiyar_qr_content);
        $this->assertEquals('https://checkout.baiyar.com/pay/pay_remote_123456', $order->payment_url);
    }

    public function test_create_payment_fallback_in_sandbox()
    {
        $order = $this->createDummyOrder('baiyar_va_bca', 120000);

        // Simulate API failure (e.g. 500 error or network outage)
        Http::fake([
            'https://api.baiyar.com/v1/payments' => Http::response(['error' => 'Server error'], 500),
        ]);

        $result = $this->baiyarService->createPayment($order, 'baiyar_va_bca');

        $this->assertTrue($result['success']);
        $order->refresh();
        $this->assertNotNull($order->baiyar_payment_id);
        $this->assertStringStartsWith('pay_', $order->baiyar_payment_id);
        $this->assertNotNull($order->baiyar_va_number);
    }

    public function test_verify_webhook_signature_valid()
    {
        $payload = json_encode(['type' => 'payment.succeeded', 'data' => ['id' => 'pay_123']]);
        $timestamp = time();
        $signedString = "{$timestamp}.{$payload}";
        $hmac = hash_hmac('sha256', $signedString, $this->webhookSecret);
        $header = "t={$timestamp},v1={$hmac}";

        $isValid = $this->baiyarService->verifyWebhookSignature($header, $payload);
        $this->assertTrue($isValid);
    }

    public function test_verify_webhook_signature_tampered_payload()
    {
        $payload = json_encode(['type' => 'payment.succeeded', 'data' => ['id' => 'pay_123']]);
        $timestamp = time();
        $signedString = "{$timestamp}.{$payload}";
        $hmac = hash_hmac('sha256', $signedString, $this->webhookSecret);
        $header = "t={$timestamp},v1={$hmac}";

        // Tamper with payload
        $tamperedPayload = json_encode(['type' => 'payment.succeeded', 'data' => ['id' => 'pay_tampered']]);

        $isValid = $this->baiyarService->verifyWebhookSignature($header, $tamperedPayload);
        $this->assertFalse($isValid);
    }

    public function test_verify_webhook_signature_expired_timestamp()
    {
        $payload = json_encode(['type' => 'payment.succeeded', 'data' => ['id' => 'pay_123']]);
        $timestamp = time() - 301; // Older than 300s tolerance
        $signedString = "{$timestamp}.{$payload}";
        $hmac = hash_hmac('sha256', $signedString, $this->webhookSecret);
        $header = "t={$timestamp},v1={$hmac}";

        $isValid = $this->baiyarService->verifyWebhookSignature($header, $payload);
        $this->assertFalse($isValid);
    }

    public function test_process_webhook_payment_succeeded()
    {
        $order = $this->createDummyOrder('baiyar_qris', 50000);
        $order->update(['baiyar_payment_id' => 'pay_hook_test_123']);

        $webhookPayload = [
            'type' => 'payment.succeeded',
            'data' => [
                'id' => 'pay_hook_test_123',
                'merchant_reference' => $order->order_number,
                'status' => 'paid',
                'amount' => 50000,
                'payment_method' => 'payment.qris',
            ],
        ];

        $result = $this->baiyarService->processWebhook($webhookPayload);

        $this->assertTrue($result['success']);
        $order->refresh();
        $this->assertEquals('paid', $order->payment_status);
        $this->assertEquals('processing', $order->status);
        $this->assertEquals('paid', $order->baiyar_status);

        // Verify Payment table record created
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'status' => 'paid',
            'amount' => 50000,
        ]);
    }

    public function test_check_status_json_endpoint()
    {
        $order = $this->createDummyOrder('baiyar_qris', 65000);

        $response = $this->actingAs($this->user)
            ->getJson(route('baiyar.check_status', $order->order_number));

        $response->assertStatus(200)
            ->assertJson([
                'order_number' => $order->order_number,
                'is_paid' => false,
                'payment_status' => 'unpaid',
            ]);

        // Mark as paid and verify endpoint reflects update
        $order->update(['payment_status' => 'paid']);

        $responsePaid = $this->actingAs($this->user)
            ->getJson(route('baiyar.check_status', $order->order_number));

        $responsePaid->assertStatus(200)
            ->assertJson([
                'order_number' => $order->order_number,
                'is_paid' => true,
                'payment_status' => 'paid',
            ]);
    }

    public function test_webhook_endpoint_with_valid_signature_updates_order()
    {
        $order = $this->createDummyOrder('baiyar_qris', 90000);
        $order->update(['baiyar_payment_id' => 'pay_endpoint_test_999']);

        $payload = [
            'type' => 'payment.succeeded',
            'data' => [
                'id' => 'pay_endpoint_test_999',
                'merchant_reference' => $order->order_number,
                'status' => 'paid',
                'amount' => 90000,
                'payment_method' => 'payment.qris',
            ],
        ];

        $rawBody = json_encode($payload);
        $timestamp = time();
        $signedString = "{$timestamp}.{$rawBody}";
        $hmac = hash_hmac('sha256', $signedString, $this->webhookSecret);
        $header = "t={$timestamp},v1={$hmac}";

        $response = $this->postJson(route('baiyar.webhook'), $payload, [
            'Baiyar-Signature' => $header,
        ]);

        $response->assertStatus(200)
            ->assertJson(['status' => 'ok']);

        $order->refresh();
        $this->assertEquals('paid', $order->payment_status);
    }

    public function test_simulate_success_endpoint()
    {
        $order = $this->createDummyOrder('baiyar_qris', 110000);

        $response = $this->actingAs($this->user)
            ->post(route('baiyar.simulate_success', $order->order_number));

        $response->assertRedirect(route('checkout.success', $order->order_number));

        $order->refresh();
        $this->assertEquals('paid', $order->payment_status);
        $this->assertEquals('processing', $order->status);
    }

    public function test_crc16_and_mock_qris_payload_follow_emvco_spec()
    {
        // Standard EMVCo CRC-16/CCITT-FALSE check value for "123456789"
        $this->assertEquals('29B1', $this->baiyarService->calculateCrc16('123456789'));

        $order = $this->createDummyOrder('baiyar_qris', 110000);
        $qrPayload = $this->baiyarService->buildQrisPayload($order);

        $this->assertTrue($this->baiyarService->isValidQrisPayload($qrPayload));
        $this->assertStringContainsString('5406110000', $qrPayload);
        $this->assertStringContainsString('5917KOPIKITA ROASTERY', $qrPayload);
        $this->assertStringContainsString($order->order_number, $qrPayload);
    }

    public function test_corrupt_legacy_qris_payload_is_rejected_and_repaired()
    {
        $order = $this->createDummyOrder('baiyar_qris', 95000);
        $corruptLegacy = '00020101021226590014ID.BAIYAR.WWW01189360091100213031020215ID10202611999995204581253033605802ID5916KOPIKITA ROASTERY6007JAKARTA6105123406200' . $order->order_number . '6304DEAD';

        $this->assertFalse($this->baiyarService->isValidQrisPayload($corruptLegacy));

        $order->update(['baiyar_qr_content' => $corruptLegacy]);

        $response = $this->actingAs($this->user)
            ->get(route('baiyar.qr_image', $order->order_number));

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'image/png');
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($response->getContent(), 0, 8));

        $order->refresh();
        $this->assertTrue($this->baiyarService->isValidQrisPayload($order->baiyar_qr_content));
    }

    public function test_create_payment_auto_resolves_project_id_and_parses_account_number()
    {
        $order = $this->createDummyOrder('baiyar_va_bca', 150000);

        Http::fake([
            'https://api.baiyar.com/v1/projects' => Http::response([
                'data' => [
                    ['id' => 'prj_auto_resolved_001', 'status' => 'active'],
                ],
            ], 200),
            'https://api.baiyar.com/v1/payments' => Http::response([
                'data' => [
                    'id' => 'pay_va_live_001',
                    'status' => 'pending',
                    'project_id' => 'prj_auto_resolved_001',
                    'instruction' => [
                        'type' => 'va',
                        'bank_code' => 'bca',
                        'account_number' => '8277012345678901',
                    ],
                ],
            ], 201),
        ]);

        $result = $this->baiyarService->createPayment($order, 'baiyar_va_bca');

        $this->assertTrue($result['success']);
        $this->assertFalse($result['is_mock']);
        $this->assertEquals('8277012345678901', $result['va_number']);

        $order->refresh();
        $this->assertEquals('8277012345678901', $order->baiyar_va_number);
        $this->assertEquals('baiyar_api', $order->baiyar_instruction['source'] ?? null);
    }

    public function test_official_baiyar_webhook_data_object_envelope_and_test_event()
    {
        $pingResult = $this->baiyarService->processWebhook(['type' => 'webhook.test', 'data' => []]);
        $this->assertTrue($pingResult['success']);

        $order = $this->createDummyOrder('baiyar_qris', 95000);
        $order->update(['baiyar_payment_id' => 'pay_official_env_001']);

        $officialPayload = [
            'id' => 'wev_01k7test',
            'type' => 'payment.succeeded',
            'livemode' => false,
            'created' => time(),
            'project_id' => 'prj_01k7test',
            'data' => [
                'object' => [
                    'id' => 'pay_official_env_001',
                    'status' => 'paid',
                    'amount' => 95000,
                    'currency' => 'IDR',
                    'payment_method' => 'payment.qris',
                    'merchant_reference' => $order->order_number,
                ],
            ],
        ];

        $rawBody = json_encode($officialPayload);
        $timestamp = time();
        $hmac = hash_hmac('sha256', "{$timestamp}.{$rawBody}", $this->webhookSecret);

        $response = $this->postJson(route('baiyar.webhook'), $officialPayload, [
            'Baiyar-Signature' => "t={$timestamp},v1={$hmac}",
        ]);

        $response->assertStatus(200)->assertJson(['status' => 'ok']);
        $order->refresh();
        $this->assertEquals('paid', $order->payment_status);
    }
}
