<?php

namespace App\Services;

use App\Models\Order;
use RuntimeException;

class ClaimCode
{
    /** Signed token (64 hex chars). Cannot be forged without QR_SECRET. */
    public static function token(Order $order): string
    {
        $secret = (string) config('services.canteen.qr_secret');

        if ($secret === '') {
            throw new RuntimeException('QR_SECRET is not set in .env');
        }

        return hash_hmac('sha256', "order:{$order->id}:user:{$order->user_id}", $secret);
    }

    /** The text that goes inside the QR code. */
    public static function make(Order $order): ?string
    {
        return $order->qr_token ? "CNT-{$order->id}-{$order->qr_token}" : null;
    }

    /** Returns [orderId, token] or null if the format is wrong. */
    public static function parse(string $code): ?array
    {
        if (preg_match('/^CNT-(\d{1,12})-([a-f0-9]{64})$/', $code, $m)) {
            return [(int) $m[1], $m[2]];
        }

        return null;
    }

    public static function valid(Order $order, string $token): bool
    {
        return hash_equals(self::token($order), $token);
    }
}