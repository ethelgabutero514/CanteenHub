<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Payment;
use App\Services\ClaimCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PaymentWebhookController extends Controller
{
    public function mockGcash(Request $request): JsonResponse
    {
        $secret = (string) config('services.mock_gcash.webhook_secret');
        $body   = $request->getContent();
        $ts     = (string) $request->header('X-Gateway-Timestamp', '');
        $sig    = (string) $request->header('X-Gateway-Signature', '');

        // The timestamp is part of the signed text, so an old captured request cannot be replayed later.
        $fresh = ctype_digit($ts) && abs(time() - (int) $ts) <= 300;
        $good  = $secret !== ''
            && $fresh
            && hash_equals(hash_hmac('sha256', $ts . '.' . $body, $secret), $sig);

        if (! $good) {
            AuditLog::create([
                'action'     => 'WEBHOOK_REJECTED',
                'ip_address' => $request->ip(),
                'details'    => $fresh ? 'bad signature' : 'stale or missing timestamp',
            ]);

            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $payload   = json_decode($body, true);
        $validator = Validator::make(is_array($payload) ? $payload : [], [
            'reference' => ['required', 'string', 'max:60'],
            'status'    => ['required', 'in:paid,declined'],
            'amount'    => ['required', 'numeric'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Invalid payload.'], 422);
        }

        return DB::transaction(function () use ($payload, $sig) {
            $payment = Payment::where('provider_ref', $payload['reference'])->lockForUpdate()->first();

            if (! $payment) {
                return response()->json(['message' => 'Unknown payment.'], 404);
            }

            // Webhooks can arrive twice. The second one changes nothing.
            if ($payment->status !== 'created') {
                return response()->json(['message' => 'Already processed.']);
            }

            if (abs((float) $payment->amount - (float) $payload['amount']) > 0.001) {
                AuditLog::create([
                    'action'      => 'WEBHOOK_AMOUNT_MISMATCH',
                    'entity_type' => 'payment',
                    'entity_id'   => $payment->id,
                ]);

                return response()->json(['message' => 'Amount mismatch.'], 422);
            }

            $order = Order::with('items')->lockForUpdate()->findOrFail($payment->order_id);

            if ($order->status !== 'pending') {
                AuditLog::create([
                    'action'      => 'WEBHOOK_ORDER_NOT_PENDING',
                    'entity_type' => 'order',
                    'entity_id'   => $order->id,
                ]);

                return response()->json(['message' => 'Order is not waiting for payment.'], 409);
            }

            $payment->webhook_signature = $sig;
            $payment->signature_valid   = true;

            if ($payload['status'] === 'paid') {
                $payment->status  = 'paid';
                $payment->paid_at = now();
                $payment->save();

                $order->status         = 'paid';
                $order->payment_status = 'paid';
                $order->qr_token       = ClaimCode::token($order);
                $order->save();
            } else {
                $payment->status = 'declined';
                $payment->save();

                $order->cancelAndRestock('failed');
            }

            AuditLog::create([
                'user_id'     => $order->user_id,
                'action'      => 'PAYMENT_' . strtoupper($payment->status),
                'entity_type' => 'order',
                'entity_id'   => $order->id,
                'details'     => $payment->provider_ref,
            ]);

            return response()->json(['message' => 'OK']);
        });
    }
}