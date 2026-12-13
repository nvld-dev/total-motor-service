<?php
declare(strict_types=1);

namespace App\Services;

final class WhatsAppClickToChat
{
    public static function url(string $phone, string $message): string
    {
        $number = CustomerService::normalizeWhatsApp($phone);
        if ($number === null || strlen($number) > 20) {
            throw TransactionInput::invalid('no_whatsapp', 'Nomor WhatsApp tidak valid.');
        }
        if ($message === '' || strlen($message) > 65535 || !preg_match('//u', $message)) {
            throw TransactionInput::invalid('pesan', 'Pesan WhatsApp tidak dapat digunakan.');
        }

        return 'https://wa.me/' . $number . '?text=' . rawurlencode($message);
    }
}
