<?php

namespace App\Http\Controllers;

use App\Models\order;
use App\Services\BaiyarService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class BaiyarPaymentController extends Controller
{
    protected BaiyarService $baiyarService;

    public function __construct(BaiyarService $baiyarService)
    {
        $this->baiyarService = $baiyarService;
    }

    /**
     * Start or Resume Payment via Baiyar
     */
    public function pay($order_number)
    {
        $userId = Auth::id();

        $order = order::where('order_number', $order_number)
            ->where('user_id', $userId)
            ->firstOrFail();

        if ($order->payment_status === 'paid') {
            return redirect()->route('checkout.success', $order->order_number)
                ->with('success', 'Pesanan ini sudah berhasil dibayar.');
        }

        // If not yet generated (or QRIS payload missing/corrupt), create payment on Baiyar
        if (empty($order->baiyar_payment_id) || ($order->payment_method === 'baiyar_qris' && !$this->baiyarService->isValidQrisPayload($order->baiyar_qr_content))) {
            $this->baiyarService->createPayment($order, $order->payment_method, [
                'name' => $order->recipient_name,
                'email' => Auth::user()->email ?? 'customer@kopikita.id',
                'phone' => $order->recipient_phone,
            ]);
        }

        return redirect()->route('checkout.success', $order->order_number);
    }

    /**
     * Serve locally rendered PNG image for Baiyar QRIS
     */
    public function qrImage($order_number)
    {
        $order = order::where('order_number', $order_number)
            ->where('user_id', Auth::id())
            ->firstOrFail();

        $qrContent = $this->baiyarService->getQrisDataString($order);
        $png = $this->baiyarService->renderQrPng($qrContent);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ]);
    }

    /**
     * Live Polling Endpoint: Check whether the order is paid
     */
    public function checkStatus($order_number)
    {
        $userId = Auth::id();

        $order = order::where('order_number', $order_number)
            ->where('user_id', $userId)
            ->first();

        if (!$order) {
            return response()->json(['error' => 'Order not found'], 404);
        }

        // If still unpaid and has Baiyar Payment ID, try querying Baiyar API once in a while
        if ($order->payment_status !== 'paid' && !empty($order->baiyar_payment_id)) {
            $remote = $this->baiyarService->getPayment($order->baiyar_payment_id);
            if ($remote && isset($remote['status']) && in_array(strtolower($remote['status']), ['paid', 'succeeded', 'settled'])) {
                $this->baiyarService->processWebhook([
                    'type' => 'payment.succeeded',
                    'data' => $remote,
                ]);
                $order->refresh();
            }
        }

        return response()->json([
            'order_number' => $order->order_number,
            'is_paid' => $order->payment_status === 'paid',
            'payment_status' => $order->payment_status,
            'status' => $order->status,
            'baiyar_va_number' => $order->baiyar_va_number,
            'baiyar_status' => $order->baiyar_status,
        ]);
    }

    /**
     * Baiyar Webhook Endpoint
     */
    public function webhook(Request $request)
    {
        $signatureHeader = $request->header('Baiyar-Signature');
        $rawBody = $request->getContent();

        Log::info("Menerima webhook dari Baiyar", [
            'signature' => $signatureHeader,
            'body_length' => strlen($rawBody),
        ]);

        $isValid = $this->baiyarService->verifyWebhookSignature($signatureHeader, $rawBody);

        if (!$isValid) {
            // Check if running in testing/local environment with header 'X-Baiyar-Testing: true'
            $allowTestBypass = app()->environment('local', 'testing') && $request->header('X-Baiyar-Testing') === 'true';
            if (!$allowTestBypass) {
                Log::warning("Signature webhook Baiyar tidak valid!");
                return response()->json(['message' => 'Invalid signature'], 400);
            }
        }

        $payload = json_decode($rawBody, true) ?: $request->all();
        $result = $this->baiyarService->processWebhook($payload);

        return response()->json([
            'status' => 'ok',
            'result' => $result,
        ], 200);
    }

    /**
     * Sandbox Simulation: Simulate instant payment success
     */
    public function simulateSuccess(Request $request, $order_number)
    {
        $order = order::where('order_number', $order_number)
            ->where('user_id', Auth::id())
            ->firstOrFail();

        if (!empty($order->baiyar_payment_id) && ($order->baiyar_instruction['source'] ?? null) === 'baiyar_api') {
            $this->baiyarService->simulateSandboxPayment($order->baiyar_payment_id, 'paid');
        }

        $this->baiyarService->processWebhook([
            'type' => 'payment.succeeded',
            'data' => [
                'id' => $order->baiyar_payment_id ?: ('pay_sim_' . time()),
                'merchant_reference' => $order->order_number,
                'status' => 'paid',
                'amount' => (int) round((float) $order->total),
                'payment_method' => $order->payment_method ?: 'payment.qris',
            ],
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Payment simulated as paid successfully',
            ]);
        }

        return redirect()->route('checkout.success', $order->order_number)
            ->with('success', 'Simulasi pembayaran Baiyar berhasil! Pesanan telah lunas.');
    }
}
