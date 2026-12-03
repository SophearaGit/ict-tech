<?php

namespace App\Support;

use App\Models\Order;

/**
 * What a customer needs to pay an order by bank transfer: the shop's own account (from .env, see
 * config/shop.php), the amount, and the order number to write as the transfer note. The admin checks
 * the bank app and marks the order paid by hand; nothing here takes or confirms a payment.
 *
 * Only an unpaid bank-transfer order has instructions: cash on delivery, and an order that is already
 * paid, delivered or cancelled, get null.
 */
class PaymentInstructions
{
    /** A picture of the shop's own QR code may only be a png, jpg or webp file that really exists inside public/. */
    private const QR_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp'];

    public static function for(Order $order): ?array
    {
        if ($order->payment_method !== 'aba' || $order->status !== Order::STATUS_PENDING) {
            return null;
        }

        $account = (array) config('shop.payment');
        $name = self::text($account['account_name'] ?? null);
        $number = self::text($account['account_number'] ?? null);

        return [
            'reference' => $order->number,
            'amount' => (float) $order->total,
            'bank' => self::text($account['bank'] ?? null),
            'account_name' => $name,
            'account_number' => $number,
            'qr_image' => self::qrImageUrl($account['qr_image'] ?? null),
            // false until the shop has filled in its account: the page then says the shop will get in touch.
            'configured' => $name !== null && $number !== null,
        ];
    }

    private static function text(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private static function qrImageUrl(mixed $path): ?string
    {
        $path = self::text($path);
        if ($path === null) {
            return null;
        }

        // A plain path inside public/ only: no address, no "..", no backslashes, and a picture file type.
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (preg_match('#^[A-Za-z0-9][A-Za-z0-9_./ -]*$#', $path) !== 1
            || str_contains($path, '..')
            || ! in_array($extension, self::QR_EXTENSIONS, true)) {
            return null;
        }

        $file = realpath(public_path($path));
        $publicRoot = realpath(public_path());
        if ($file === false || $publicRoot === false || ! str_starts_with($file, $publicRoot.DIRECTORY_SEPARATOR) || ! is_file($file)) {
            return null;
        }

        return url($path);
    }
}
