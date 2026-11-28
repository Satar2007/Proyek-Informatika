<?php

namespace App\Http\Controllers;

use App\Support\SecurityEvent;
use App\Support\SecurityEventLogger;

use App\Models\Payment;
use App\Services\PaymentStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

class MidtransWebhookController extends Controller
{
    public function handle(
        Request $request,
        PaymentStatusService $statusService
    ): JsonResponse {
        $orderId = (string) $request->input('order_id', '');
        $statusCode = (string) $request->input('status_code', '');
        $grossAmount = (string) $request->input('gross_amount', '');
        $signature = (string) $request->input('signature_key', '');

        if (
            $orderId === ''
            || $statusCode === ''
            || $grossAmount === ''
            || $signature === ''
        ) {
            SecurityEventLogger::record(SecurityEvent::WebhookIncomplete, $request);
            return response()->json([
                'received' => false,
                'message' => 'Payload notifikasi tidak lengkap.',
            ], 422);
        }

        $signatureSecret = (string) config('midtrans.signature_secret_key');

        if ($signatureSecret === '') {
            SecurityEventLogger::record(SecurityEvent::WebhookConfigMissing, $request);

            return response()->json([
                'received' => false,
                'message' => 'Konfigurasi pembayaran tidak tersedia.',
            ], 500);
        }

        $expectedSignature = hash(
            'sha512',
            $orderId
            . $statusCode
            . $grossAmount
            . $signatureSecret
        );

        if (
            !hash_equals(
                strtolower($expectedSignature),
                strtolower($signature)
            )
        ) {
            SecurityEventLogger::record(SecurityEvent::WebhookInvalidSignature, $request);
            return response()->json([
                'received' => false,
                'message' => 'Signature notifikasi tidak valid.',
            ], 403);
        }

        $payment = Payment::query()
            ->where('external_id', $orderId)
            ->where('metode', 'qris')
            ->first();

        if (!$payment) {
            SecurityEventLogger::record(SecurityEvent::WebhookRejected, $request);
            return response()->json([
                'received' => false,
                'message' => 'Pembayaran tidak ditemukan.',
            ], 404);
        }

        try {
            $status = $statusService->applyRemoteStatus(
                (int) $payment->id,
                $request->all()
            );

            return response()->json([
                'received' => true,
                'status' => $status,
            ]);
        } catch (RuntimeException $e) {
            SecurityEventLogger::record(SecurityEvent::WebhookRejected, $request);

            return response()->json([
                'received' => false,
                'message' => 'Notifikasi tidak dapat diterapkan.',
            ], 422);
        } catch (Throwable $e) {
            SecurityEventLogger::record(SecurityEvent::WebhookFailed, $request);

            return response()->json([
                'received' => false,
                'message' => 'Terjadi kesalahan saat memproses notifikasi.',
            ], 500);
        }
    }
}