<?php
declare(strict_types=1);

/**
 * Dessins du guide et des nouveautés, sur fond bleu. Grille de 320 × 280, sol à 280.
 * w blanc · l bleu clair · m bleu moyen · on lumière · s trait blanc. a1 à a5 : ordre d'arrivée à l'écran.
 */
function scene(string $name): string
{
    $line = static fn(int $x, int $y, int $w, string $c = 'l', int $h = 8): string => '<rect class="' . $c . '" x="' . $x . '" y="' . $y . '" width="' . $w . '" height="' . $h . '" rx="' . ($h / 2) . '"/>';
    $tick = static fn(int $x, int $y, string $c = 'm'): string => '<circle class="' . $c . '" cx="' . $x . '" cy="' . $y . '" r="15"/><path class="s" d="m' . ($x - 6) . ' ' . $y . ' 4.500 5 8-9.500"/>';
    $art = [
        'brand' => static fn() => '<svg x="28" y="150" width="264" height="83.200" viewBox="-1 1 273 86" class="draw"><path pathLength="1" d="' . LOGO_WORD . '"/></svg>' . $line(28, 252, 264, 'm', 4),
        'listen' => static fn() => '<g class="a1"><rect class="w" x="52" y="70" width="150" height="210" rx="16"/>' . $line(74, 98, 84, 'm', 12) . $line(74, 130, 104) . $line(74, 150, 88) . '</g><g class="a2"><rect class="on" x="66" y="172" width="122" height="44" rx="10"/>' . $line(76, 182, 100, 'm') . $line(76, 198, 72, 'm') . '</g><g class="a1">' . $line(74, 232, 104) . $line(74, 252, 60) . '</g><g class="s waves"><path class="a3" d="M222 176a26 26 0 0 1 0 36"/><path class="a4" d="M240 158a52 52 0 0 1 0 72"/><path class="a5" d="M258 140a78 78 0 0 1 0 108"/></g>',
        'text' => static fn() => implode('', array_map(static fn($i, $x, $w) => '<svg class="a' . $i . ' big" x="' . $x . '" y="' . (268 - $w * 57 / 64) . '" width="' . $w . '" height="' . ($w * 57 / 64) . '" viewBox="4 5 64 57"><path d="' . LOGO_SIGN . '"/></svg>', [1, 2, 3], [24, 82, 166], [48, 76, 134])) . $line(20, 268, 284, 'm', 4),
        'voice' => static fn() => '<g class="a1"><path class="w" d="M36 92a18 18 0 0 1 18-18h152a18 18 0 0 1 18 18v52a18 18 0 0 1-18 18H64l-28 22z"/><circle class="m" cx="66" cy="118" r="17"/><path class="w" d="m61 109 14 9-14 9z"/></g><g class="bars">' . implode('', array_map(static fn($i, $h) => '<rect class="m a' . ($i % 3 + 2) . '" x="' . (96 + $i * 11) . '" y="' . (118 - $h / 2) . '" width="5" height="' . $h . '" rx="2.500"/>', array_keys([12, 26, 40, 22, 34, 48, 28, 16, 30, 12]), [12, 26, 40, 22, 34, 48, 28, 16, 30, 12])) . '</g><g class="a4"><path class="l" d="M284 214a16 16 0 0 0-16-16H150a16 16 0 0 0-16 16v30a16 16 0 0 0 16 16h108l26 18z"/>' . $line(154, 218, 92, 'm') . $line(154, 234, 58, 'm') . '</g>',
        'today' => static fn() => implode('', array_map(static fn($i) => '<g class="a' . ($i + 1) . '"><rect class="' . ($i ? 'w' : 'l') . '" x="44" y="' . (76 + $i * 66) . '" width="232" height="54" rx="14"/>' . $tick(74, 103 + $i * 66) . $line(104, 91 + $i * 66, 112, 'm') . $line(104, 107 + $i * 66, 76, $i ? 'l' : 'm') . '</g>', [0, 1, 2])),
        'facade' => static function (): string {
            $h = '<path class="w a1" d="M66 280V84l94-44 94 44v196z"/>';
            foreach ([0, 1, 2] as $r) foreach ([0, 1, 2] as $c) {
                $x = 88 + $c * 54; $y = 100 + $r * 60; $free = $r === 0 && $c === 2; $late = $r === 1 && $c === 0;
                $h .= '<path class="' . ($free ? 'free' : ($late ? 'late' : 'on')) . ' a' . (2 + ($r + $c) % 4) . '" d="M' . $x . ' ' . ($y + 42) . 'V' . ($y + 18) . 'a18 18 0 0 1 36 0v24z"/>';
            }
            return $h;
        },
        'link' => static fn() => '<g class="a1"><rect class="w" x="96" y="42" width="128" height="238" rx="22"/><rect class="l" x="142" y="54" width="36" height="6" rx="3"/>' . $line(114, 82, 62, 'm', 10) . '</g><g class="a2"><rect class="tint" x="114" y="106" width="92" height="26" rx="8"/><rect class="tint" x="114" y="140" width="92" height="26" rx="8"/></g><path class="ink a3" d="M118 206c10-22 20-22 18-4s12 8 18-4 10 10 18 2 12-6 26-4"/><g class="a4"><rect class="m" x="114" y="228" width="92" height="30" rx="10"/><path class="s" d="m153 243 5 5 9-10"/></g>',
        'money' => static fn() => '<g class="a1"><rect class="l" x="30" y="84" width="168" height="92" rx="14"/><circle class="w" cx="114" cy="130" r="24"/><circle class="w" cx="52" cy="130" r="6"/><circle class="w" cx="176" cy="130" r="6"/></g><g class="a3"><path class="w" d="M150 122a12 12 0 0 1 12-12h108a12 12 0 0 1 12 12v158l-16.500-12-16.500 12-16.500-12-16.500 12-16.500-12-16.500 12-16.500-12-16.500 12z"/>' . $line(170, 134, 62, 'm', 10) . $line(170, 160, 92) . $line(170, 178, 76) . '</g><g class="a4">' . $tick(248, 222) . '</g>',
        'rent' => static fn() => '<g class="a1"><path class="w" d="M92 280V136a68 68 0 0 1 136 0v144z"/><path class="m" d="M104 280V136a56 56 0 0 1 112 0v144z"/></g><circle class="on a2" cx="200" cy="206" r="6"/><g class="a3"><rect class="w" x="124" y="122" width="72" height="40" rx="8"/>' . $line(138, 138, 44, 'm') . '</g><g class="a4"><circle class="w" cx="236" cy="110" r="30"/><path class="ink" d="m223 110 9 10 17-20"/></g>',
        'receipt' => static fn() => '<g class="a1"><path class="w" d="M82 74a16 16 0 0 1 16-16h124a16 16 0 0 1 16 16v206l-19.500-14-19.500 14-19.500-14-19.500 14-19.500-14-19.500 14-19.500-14L82 280z"/>' . $line(106, 86, 74, 'm', 12) . '</g><g class="a2">' . $line(106, 122, 108) . $line(106, 142, 90) . $line(106, 162, 108) . '</g><g class="a4"><circle class="m" cx="200" cy="216" r="26"/><path class="s" d="m189 216 8 9 14-17"/></g>',
        'repair' => static fn() => '<path class="w a1" d="M112 60s58 66 58 106a58 58 0 0 1-116 0c0-40 58-106 58-106z"/><path class="m a2" d="M80 168a32 32 0 0 0 32 32v-12a20 20 0 0 1-20-20z"/><g class="a3"><path class="l" d="M290 186a16 16 0 0 0-16-16h-92a16 16 0 0 0-16 16v42a16 16 0 0 0 16 16h82l26 22z"/>' . $line(184, 192, 82, 'm') . $line(184, 210, 54, 'm') . '</g>',
        'install' => static function (): string {
            $h = '<g class="a1"><rect class="w" x="86" y="36" width="148" height="244" rx="26"/><rect class="l" x="140" y="50" width="40" height="6" rx="3"/></g>';
            foreach ([0, 1, 2, 3] as $r) foreach ([0, 1, 2] as $c) if ($r !== 2 && !($r === 1 && $c > 0) || ($r === 2 && $c === 0)) $h .= '<rect class="tint a2" x="' . (104 + $c * 40) . '" y="' . (76 + $r * 44) . '" width="32" height="32" rx="9"/>';
            return $h . '<g class="a4"><rect class="m" x="142" y="118" width="76" height="80" rx="20"/><svg class="big" x="154" y="134" width="52" height="46.300" viewBox="4 5 64 57"><path d="' . LOGO_SIGN . '"/></svg></g>';
        },
        'offline' => static fn() => '<g class="s waves"><path class="a4" d="M62 148a140 140 0 0 1 196 0"/><path class="a3" d="M94 182a94 94 0 0 1 132 0"/><path class="a2" d="M126 216a48 48 0 0 1 68 0"/></g><circle class="w a1" cx="160" cy="250" r="11"/><g class="a5"><circle class="on" cx="236" cy="222" r="34"/><path class="ink" d="M236 204v20M236 236v.01"/></g>',
        'folder' => static fn() => '<g class="a3"><rect class="l" x="90" y="70" width="120" height="150" rx="12"/></g><g class="a2"><rect class="w" x="112" y="92" width="120" height="150" rx="12"/>' . $line(130, 114, 60, 'm', 10) . $line(130, 138, 84) . $line(130, 156, 70) . '</g><path class="m a1" d="M50 166a14 14 0 0 1 14-14h54l18 20h120a14 14 0 0 1 14 14v94H50z"/>',
    ];
    $body = isset($art[$name]) ? $art[$name]() : '<svg class="s a1" x="90" y="110" width="140" height="140" viewBox="0 0 24 24">' . preg_replace('/^<svg[^>]*>|<\/svg>$/', '', icon($name)) . '</svg>';
    return '<svg class="scene" viewBox="0 0 320 280" aria-hidden="true">' . $body . '</svg>';
}
