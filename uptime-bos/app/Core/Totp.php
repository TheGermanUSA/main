<?php

declare(strict_types=1);

namespace App\Core;

/**
 * RFC 6238 TOTP (SHA-1, 30 second step, 6 digits).
 * Login calls Totp::verify only when user_mfa.enabled = 1.
 * MFA is optional per user and is not enforced for accounts that have not enrolled.
 */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public static function verify(string $secret, string $code, int $window = 1, ?int $timestamp = null): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (!preg_match('/^\d{6}$/', $code)) {
            return false;
        }
        $timestamp ??= time();
        $slice = intdiv($timestamp, 30);
        for ($offset = -$window; $offset <= $window; $offset++) {
            if (hash_equals(self::codeForSlice($secret, $slice + $offset), $code)) {
                return true;
            }
        }
        return false;
    }

    public static function codeAt(string $secret, int $timestamp): string
    {
        return self::codeForSlice($secret, intdiv($timestamp, 30));
    }

    public static function provisioningUri(string $secret, string $email): string
    {
        $label = rawurlencode('Uptime USA BOS') . ':' . rawurlencode($email);
        return 'otpauth://totp/' . $label
            . '?secret=' . rawurlencode($secret)
            . '&issuer=' . rawurlencode('Uptime USA BOS')
            . '&algorithm=SHA1&digits=6&period=30';
    }

    private static function codeForSlice(string $secret, int $slice): string
    {
        $key = self::base32Decode($secret);
        if ($key === '') {
            return '000000';
        }
        $binary = pack('N', 0) . pack('N', $slice);
        $hash = hash_hmac('sha1', $binary, $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $value = (
            ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff)
        ) % 1000000;
        return str_pad((string) $value, 6, '0', STR_PAD_LEFT);
    }

    public static function base32Encode(string $raw): string
    {
        $bits = '';
        $length = strlen($raw);
        for ($i = 0; $i < $length; $i++) {
            $bits .= str_pad(decbin(ord($raw[$i])), 8, '0', STR_PAD_LEFT);
        }
        $encoded = '';
        foreach (str_split($bits, 5) as $chunk) {
            if (strlen($chunk) < 5) {
                $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            }
            $encoded .= self::ALPHABET[bindec($chunk)];
        }
        return $encoded;
    }

    public static function base32Decode(string $input): string
    {
        $input = strtoupper((string) preg_replace('/[^A-Za-z2-7]/', '', $input));
        if ($input === '') {
            return '';
        }
        $bits = '';
        $length = strlen($input);
        for ($i = 0; $i < $length; $i++) {
            $pos = strpos(self::ALPHABET, $input[$i]);
            if ($pos === false) {
                continue;
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $output = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $output .= chr(bindec($byte));
            }
        }
        return $output;
    }
}
