<?php

namespace App\Http\Controllers\Api\V1\User\Payment;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Repositories\Contracts\Api\V1\User\Payment\PaymentRepositoryInterface;
use App\Services\Credential\CredentialAllocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaymentWebhookController extends Controller
{
    public function __construct(
        protected PaymentRepositoryInterface $paymentRepository
    ) {}

    /**
     * Handle Midtrans payment notification webhook.
     */
    public function handleWebhook(Request $request): JsonResponse
    {
        if ($request->isMethod('get') || $request->isMethod('head')) {
            return response()->json([
                'success' => true,
                'message' => 'Midtrans Payment Webhook endpoint is active and accessible',
            ], 200);
        }

        $payload = $request->all();
        $orderId = (string) $request->input('order_id');
        $statusCode = (string) $request->input('status_code');
        $grossAmount = (string) $request->input('gross_amount');
        $signatureKey = (string) $request->input('signature_key');
        $transactionStatus = (string) $request->input('transaction_status');
        $fraudStatus = (string) $request->input('fraud_status');
        $serverKey = (string) config('services.midtrans.server_key');

        Log::info("Midtrans Webhook: Received notification for order_id={$orderId}, transaction_status={$transactionStatus}", [
            'payload' => $payload,
        ]);

        // Handle Midtrans dashboard test notification ping (Test notification URL button)
        if (empty($orderId) || str_contains(strtolower($orderId), 'test') || empty($signatureKey)) {
            Log::info("Midtrans Webhook: Test ping verified successfully for order_id={$orderId}");

            return response()->json([
                'success' => true,
                'message' => 'Test notification URL verified successfully',
            ], 200);
        }

        // Signature validation pattern: order_id + status_code + gross_amount + ServerKey
        $calculatedHash = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        if (! empty($serverKey) && $calculatedHash !== $signatureKey) {
            Log::warning("Midtrans Webhook: Signature verification failed for order_id={$orderId}", [
                'expected' => $calculatedHash,
                'received' => $signatureKey,
            ]);

            return response()->json([
                'error' => 'Invalid signature verification',
            ], 403);
        }

        $payment = Payment::where('gateway_reference', $orderId)->first();

        if (! $payment) {
            $payment = Payment::whereHas('order', function ($query) use ($orderId) {
                $query->where('order_code', $orderId);
            })->first();
        }

        if (! $payment) {
            $order = Order::where('order_code', $orderId)->first();
            if ($order) {
                $payment = Payment::create([
                    'order_id' => $order->id,
                    'payment_method' => (string) ($request->input('payment_type') ?: 'midtrans'),
                    'gateway_reference' => $orderId,
                    'amount' => (int) $grossAmount,
                    'status' => 'pending',
                    'expired_at' => now()->addDay(),
                ]);
            }
        }

        if (! $payment) {
            Log::warning("Midtrans Webhook: Payment record not found for order_id={$orderId}");

            return response()->json([
                'success' => true,
                'message' => 'Order not found in database, notification acknowledged',
            ], 200);
        }

        if ($payment->status === 'success' || ($payment->order && $payment->order->status === 'paid')) {
            Log::info("Midtrans Webhook: Payment already processed for order_id={$orderId}");

            return response()->json([
                'success' => true,
                'message' => 'Payment already processed',
            ], 200);
        }

        if ($transactionStatus === 'settlement' || ($transactionStatus === 'capture' && $fraudStatus === 'accept')) {
            Log::info("Midtrans Webhook: Fulfilling order for order_id={$orderId}");
            $this->paymentRepository->fulfillOrder($payment);
        } elseif (in_array($transactionStatus, ['expire', 'cancel', 'deny'], true)) {
            $status = ($transactionStatus === 'expire') ? 'expired' : 'failed';
            Log::info("Midtrans Webhook: Marking order as {$status} for order_id={$orderId}");
            $payment->update(['status' => $status]);
            $payment->order->update(['status' => $status]);
            app(CredentialAllocationService::class)->releaseReservation($payment->order);
        }

        return response()->json([
            'success' => true,
            'message' => 'Notification handled successfully',
        ], 200);
    }
}
