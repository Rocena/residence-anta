<?php
declare(strict_types=1);

/** Lecteur CBOR minimal (RFC 8949) : ce qu'utilisent les clés d'accès, rien de plus. */
final class Cbor
{
    /** $prefix : accepte des octets après l'élément (la clé publique est suivie d'éventuelles extensions). */
    public static function decode(string $data, bool $prefix = false): mixed
    {
        $pos = 0;
        $v = self::item($data, $pos, 0);
        if (!$prefix && $pos !== strlen($data)) throw new UserError(t('La clé d’accès n’a pas répondu correctement. Réessayez.'));
        return $v;
    }
    private static function item(string $d, int &$p, int $depth): mixed
    {
        if ($depth > 16 || $p >= strlen($d)) self::bad();
        $b = ord($d[$p++]);
        $major = $b >> 5;
        $info = $b & 0x1f;
        if ($major === 7) {
            return match ($info) { 20 => false, 21 => true, 22 => null, default => self::bad() };
        }
        $n = self::arg($d, $p, $info);
        switch ($major) {
            case 0: return $n;
            case 1: return -1 - $n;
            case 2: case 3:
                if ($n > strlen($d) - $p) self::bad();
                $s = substr($d, $p, $n); $p += $n; return $s;
            case 4:
                if ($n > 1000) self::bad();
                $a = []; for ($i = 0; $i < $n; $i++) $a[] = self::item($d, $p, $depth + 1); return $a;
            case 5:
                if ($n > 1000) self::bad();
                $m = [];
                for ($i = 0; $i < $n; $i++) {
                    $k = self::item($d, $p, $depth + 1);
                    if (!is_int($k) && !is_string($k)) self::bad();
                    $m[$k] = self::item($d, $p, $depth + 1);
                }
                return $m;
            default: self::bad();
        }
    }
    private static function arg(string $d, int &$p, int $info): int
    {
        if ($info < 24) return $info;
        $size = match ($info) { 24 => 1, 25 => 2, 26 => 4, 27 => 8, default => self::bad() };
        if ($p + $size > strlen($d)) self::bad();
        $v = 0;
        for ($i = 0; $i < $size; $i++) $v = ($v << 8) | ord($d[$p++]);
        if ($v < 0) self::bad();
        return $v;
    }
    private static function bad(): never { throw new UserError(t('La clé d’accès n’a pas répondu correctement. Réessayez.')); }
}
