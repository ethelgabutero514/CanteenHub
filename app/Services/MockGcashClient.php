<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class MockGcashClient
{
    /**
     * Creates a payment at the gateway and saves it.
     * Returns ['reference' => ..., 'checkout_url' => ...]. Throws on any failure.
     */
    public function createPayment(Order $order): array
    {
        $cfg = config('services.mock_gcash');

        if (empty($cfg['api_key']) || empty($cfg['url'])) {
            throw new RuntimeException('Mock GCash is not configured (check .env).');
        }

        $base = rtrim($cfg['url'], '/');

        $response = Http::withHeaders(['X-Api-Key' => $cfg['api_key']])
            ->acceptJson()
            ->timeout(5)
            ->retry(2, 300, throw: false)
            ->post($base . '/payments', [
                // The same reference always returns the same payment, so a retry cannot double-charge.
                'reference' => 'ORDER-' . $order->id,
                'amount'    => number_format((float) $order->total_amount, 2, '.', ''),
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Gateway returned HTTP ' . $response->status());
        }

        $ref = $response->json('reference');
        $url = $response->json('checkout_url');

        // Never trust external data.
        if (! is_string($ref) || ! preg_match('/^MOCKGC-[A-F0-9]{8}$/', $ref)
            || ! is_string($url) || ! str_starts_with($url, $base . '/')) {
            throw new RuntimeException('Gateway sent an invalid response.');
        }

        $payment = new Payment([
            'order_id'     => $order->id,
            'provider'     => 'mock_gcash',
            'provider_ref' => $ref,
            'amount'       => $order->total_amount,
        ]);
        $payment->save();

        return ['reference' => $ref, 'checkout_url' => $url];
    }
}