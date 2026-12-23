<?php
declare(strict_types=1);

/** Codes à six chiffres (RFC 6238), compatibles avec les applications d'authentification courantes. */
final class Totp
{
    private const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function newSecret(): string
    {
        $s = '';
        foreach (str_split(random_bytes(32)) as $b) $s .= self::B32[ord($b) & 31];
        return $s;
    }

    public static function code(string $secret, int $step): string
    {
        $bits = '';
        foreach (str_split($secret) as $c) $bits .= str_pad(decbin(strpos(self::B32, $c)), 5, '0', STR_PAD_LEFT);
        $key = '';
        foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $key .= chr(bindec($byte));
        $h = hash_hmac('sha1', pack('J', $step), $key, true);
        $n = unpack('N', substr($h, ord($h[19]) & 15, 4))[1] & 0x7fffffff;
        return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Numéro de période accepté, ou null. Un code déjà utilisé est refusé. */
    public static function check(string $secret, string $code, int $lastStep = 0): ?int
    {
        $now = intdiv(time(), 30);
        for ($step = $now - 1; $step <= $now + 1; $step++) {
            if ($step > $lastStep && hash_equals(self::code($secret, $step), $code)) return $step;
        }
        return null;
    }
}
