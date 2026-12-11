<?php

namespace App\Services;

/**
 * Makes and checks the text stored in each ticket's QR code:
 *
 *     BOL1.<26-character ticket code>.<22-character signature>
 *
 * The signature is an HMAC-SHA256 of the code, keyed from APP_KEY and cut
 * to 128 bits. A code typed or printed by someone else fails the signature
 * check before the database is touched.
 */
class TicketCodes
{
    private const PREFIX = 'BOL1';

    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ'; // Crockford base 32

    private string $key;

    public function __construct(string $appKey)
    {
        $raw = str_starts_with($appKey, 'base64:') ? base64_decode(substr($appKey, 7), true) : $appKey;
        if ($raw === false || $raw === '') {
            throw new \RuntimeException('APP_KEY is not set.');
        }
        $this->key = hash_hmac('sha256', 'boleteria ticket codes v1', $raw, true);
    }

    /** A new random ticket code: 26 characters, 130 random bits. */
    public function newCode(): string
    {
        $bytes = random_bytes(26);
        $code = '';
        for ($i = 0; $i < 26; $i++) {
            $code .= self::ALPHABET[ord($bytes[$i]) & 31];
        }

        return $code;
    }

    public function payload(string $code): string
    {
        return self::PREFIX.'.'.$code.'.'.$this->sign($code);
    }

    /** Returns the ticket code when the payload is genuine, otherwise null. */
    public function parse(string $payload): ?string
    {
        $parts = explode('.', trim($payload));
        if (count($parts) !== 3 || $parts[0] !== self::PREFIX) {
            return null;
        }
        [, $code, $signature] = $parts;
        if (strlen($code) !== 26 || strspn($code, self::ALPHABET) !== 26) {
            return null;
        }

        return hash_equals($this->sign($code), $signature) ? $code : null;
    }

    /**
     * The code printed under the QR code, typed by door staff when the camera cannot read it: 26 characters,
     * case and spaces or dashes ignored. Returns null when it cannot be a ticket code. It has no signature, so
     * the database decides; the code itself is 130 random bits and cannot be guessed.
     */
    public function typed(string $text): ?string
    {
        $code = strtoupper(str_replace([' ', '-'], '', trim($text)));

        return strlen($code) === 26 && strspn($code, self::ALPHABET) === 26 ? $code : null;
    }

    private function sign(string $code): string
    {
        $mac = substr(hash_hmac('sha256', $code, $this->key, true), 0, 16);

        return rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
    }
}
