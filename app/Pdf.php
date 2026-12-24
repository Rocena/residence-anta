<?php
declare(strict_types=1);

/**
 * Petit fabricant de PDF, sans dépendance : texte, traits, dessins du guide (app/scenes.php), liens et signets.
 * Page A4 en points, origine en haut à gauche. Police Helvetica, présente dans tous les lecteurs.
 */
final class Pdf
{
    public const W = 595.28;
    public const H = 841.89;
    /** Les couleurs claires de l'identité (app.css), en rouge vert bleu. */
    public const INK = '.098 .131 .198', SOFT = '.32 .358 .424', LINE = '.839 .859 .89', PAGE = '.943 .96 .983', ENAMEL = '.097 .222 .524', DEEP = '.064 .153 .401',
        WHITE = '.979 .988 .998', PALE = '.648 .747 .924', MID = '.231 .389 .746', TINT = '.861 .898 .964', LAMP = '.949 .812 .416', LATE = '.77 .252 .214';
    // Largeur des lettres 32 à 255 (Windows-1252), pour 1000 : normal puis gras.
    private const WIDTHS = [
        '278 278 355 556 556 889 667 191 333 333 389 584 278 333 278 278 556 556 556 556 556 556 556 556 556 556 278 278 584 584 584 556 1015 667 667 722 722 667 611 778 722 278 500 667 556 833 722 778 667 778 722 667 611 722 667 944 667 667 611 278 278 278 469 556 333 556 556 500 556 556 278 556 556 222 222 500 222 833 556 556 556 556 333 500 278 556 500 722 500 500 500 334 260 334 584 750 556 750 222 556 333 1000 556 556 333 1000 667 333 1000 750 611 750 750 222 222 333 333 350 556 1000 333 1000 500 333 944 750 500 667 278 333 556 556 556 556 260 556 333 737 370 556 584 333 737 552 400 549 333 333 333 576 537 333 333 333 365 556 834 834 834 611 667 667 667 667 667 667 1000 722 667 667 667 667 278 278 278 278 722 722 778 778 778 778 778 584 778 722 722 722 722 667 667 611 556 556 556 556 556 556 889 500 556 556 556 556 278 278 278 278 556 556 556 556 556 556 556 549 611 556 556 556 556 500 556 500',
        '278 333 474 556 556 889 722 238 333 333 389 584 278 333 278 278 556 556 556 556 556 556 556 556 556 556 333 333 584 584 584 611 975 722 722 722 722 667 611 778 722 278 556 722 611 833 722 778 667 778 722 667 611 722 667 944 667 667 611 333 278 333 584 556 333 556 611 556 611 556 333 611 611 278 278 556 278 889 611 611 611 611 389 556 333 611 556 778 556 556 500 389 280 389 584 750 556 750 278 556 500 1000 556 556 333 1000 667 333 1000 750 611 750 750 278 278 500 500 350 556 1000 333 1000 556 333 944 750 500 667 278 333 556 556 556 556 280 556 333 737 370 556 584 333 737 552 400 549 333 333 333 576 556 333 333 333 365 556 834 834 834 611 722 722 722 722 722 722 1000 722 667 667 667 667 278 278 278 278 722 722 778 778 778 778 778 584 778 722 722 722 722 667 667 611 556 556 556 556 556 556 889 556 556 556 556 556 278 278 278 278 611 611 611 611 611 611 611 549 611 611 611 611 611 556 611 556',
    ];
    private array $pages = [];
    private array $links = [];
    private array $marks = [];
    private int $at = -1;

    public function page(): int { $this->pages[++$this->at] = ''; $this->links[$this->at] = []; return $this->at + 1; }
    public function count(): int { return count($this->pages); }
    /** Revenir sur une page déjà faite (numéro à partir de 1), par exemple pour le pied de page. */
    public function go(int $page): void { $this->at = $page - 1; }
    public function mark(string $title, float $y, int $level = 0): void { $this->marks[] = [$title, $this->at, $y, $level]; }

    // ── Texte ──────────────────────────────────────────────────────────────
    private static function encode(string $s): string
    {
        return (string) iconv('UTF-8', 'Windows-1252//TRANSLIT', strtr($s, ["\u{202F}" => "\u{A0}", "\u{2009}" => ' ', '→' => '>', '−' => '-']));
    }
    public static function width(string $s, float $size, bool $bold = false): float
    {
        static $w = [];
        $t = $w[(int) $bold] ??= array_map('intval', explode(' ', self::WIDTHS[(int) $bold]));
        $sum = 0;
        foreach (unpack('C*', self::encode($s)) as $c) $sum += $t[$c - 32] ?? 0;
        return $sum * $size / 1000;
    }
    /** Coupe un texte en lignes ; une ponctuation double ne commence jamais une ligne. */
    public static function wrap(string $s, float $max, float $size, bool $bold = false): array
    {
        $s = preg_replace(['/ ([:;?!»%])/u', '/« /u', '/(?<=\d) (?=\d)/'], ["\u{A0}$1", "«\u{A0}", "\u{A0}"], trim($s));
        $lines = [];
        $line = '';
        foreach (preg_split('/[ \n]+/', $s) as $word) {
            $try = $line === '' ? $word : "$line $word";
            if ($line !== '' && self::width($try, $size, $bold) > $max) { $lines[] = $line; $line = $word; } else $line = $try;
        }
        $lines[] = $line;
        return $lines;
    }
    /** Écrit une ligne ; $y est la ligne de base. */
    public function text(float $x, float $y, string $s, float $size = 10.5, bool $bold = false, string $color = self::INK, float $spacing = 0): void
    {
        $this->out(sprintf('BT %s rg /F%d %.2F Tf %.3F Tc %.2F %.2F Td (%s) Tj ET', $color, $bold ? 2 : 1, $size, $spacing, $x, self::H - $y, addcslashes(self::encode($s), '\\()')));
    }

    // ── Formes ─────────────────────────────────────────────────────────────
    public function rect(float $x, float $y, float $w, float $h, string $color, float $r = 0): void
    {
        $this->shape($r > 0 ? self::round($x, $y, $w, $h, $r) : sprintf('M%F %Fh%Fv%Fh%Fz', $x, $y, $w, $h, -$w), $color);
    }
    /** Contour arrondi, en trait fin. */
    public function frame(float $x, float $y, float $w, float $h, float $r, string $color = self::LINE, float $width = .8): void { $this->shape(self::round($x, $y, $w, $h, $r), null, $color, $width); }
    public function rule(float $x, float $y, float $w, string $color = self::LINE, float $width = .8): void { $this->shape(sprintf('M%F %Fh%F', $x, $y, $w), null, $color, $width); }
    private static function round(float $x, float $y, float $w, float $h, float $r): string
    {
        $r = min($r, $w / 2, $h / 2);
        return sprintf('M%F %Fh%Fa%F %F 0 0 1 %F %Fv%Fa%F %F 0 0 1 %F %Fh%Fa%F %F 0 0 1 %F %Fv%Fa%F %F 0 0 1 %F %Fz',
            $x + $r, $y, $w - 2 * $r, $r, $r, $r, $r, $h - 2 * $r, $r, $r, -$r, $r, 2 * $r - $w, $r, $r, -$r, -$r, 2 * $r - $h, $r, $r, $r, -$r);
    }
    /** Tracé écrit comme en SVG. $m : échelle x, échelle y, décalage x, décalage y. */
    public function shape(string $d, ?string $fill, ?string $stroke = null, float $width = 1, array $m = [1, 1, 0, 0], bool $round = false): void
    {
        $path = self::path($d, $m);
        if ($fill === null && $stroke === null) return;
        $this->out('q ' . ($fill !== null ? "$fill rg " : '') . ($stroke !== null ? sprintf('%s RG %.3F w %d J %d j 10 M ', $stroke, $width * abs($m[0]), $round ? 1 : 0, $round ? 1 : 0) : '')
            . $path . ($fill !== null ? ($stroke !== null ? 'B' : 'f') : 'S') . ' Q');
    }
    public function url(float $x, float $y, float $w, float $h, string $url): void { $this->links[$this->at][] = [$x, $y, $w, $h, $url]; }
    public function jump(float $x, float $y, float $w, float $h, int $page): void { $this->links[$this->at][] = [$x, $y, $w, $h, $page]; }

    private static function path(string $d, array $m): string
    {
        preg_match_all('/[MLHVCSQAZ]|-?(?:\d+\.?\d*|\.\d+)(?:e-?\d+)?/i', $d, $t);
        $t = $t[0];
        $o = '';
        $x = $y = $sx = $sy = $cx = $cy = 0.0;
        $p = static fn(float $a, float $b): string => sprintf('%.2F %.2F ', $a * $m[0] + $m[2], self::H - ($b * $m[1] + $m[3]));
        $curve = static function (float $a, float $b, float $c, float $e, float $f, float $g) use (&$o, &$x, &$y, &$cx, &$cy, $p): void {
            $o .= $p($a, $b) . $p($c, $e) . $p($f, $g) . 'c ';
            [$cx, $cy, $x, $y] = [$c, $e, $f, $g];
        };
        $cmd = '';
        for ($i = 0, $n = count($t); $i < $n;) {
            if (ctype_alpha($t[$i])) $cmd = $t[$i++];
            $up = strtoupper($cmd);
            if ($up === 'Z') { $o .= 'h '; [$x, $y] = [$sx, $sy]; $cmd = ''; continue; }
            $size = ['M' => 2, 'L' => 2, 'H' => 1, 'V' => 1, 'C' => 6, 'S' => 4, 'Q' => 4, 'A' => 7][$up] ?? throw new RuntimeException('Tracé illisible.');
            $v = [];
            for ($k = 0; $k < $size; $k++) {
                $s = $t[$i] ?? '0';
                // Les deux drapeaux d'un arc peuvent être collés au nombre suivant.
                if ($up === 'A' && ($k === 3 || $k === 4) && strlen($s) > 1) { $v[] = (float) $s[0]; $t[$i] = substr($s, 1); continue; }
                $v[] = (float) $s;
                $i++;
            }
            $rel = $cmd !== $up;
            $dx = $rel ? $x : 0; $dy = $rel ? $y : 0;
            switch ($up) {
                case 'M': [$x, $y] = [$v[0] + $dx, $v[1] + $dy]; [$sx, $sy] = [$x, $y]; $o .= $p($x, $y) . 'm '; $cmd = $rel ? 'l' : 'L'; break;
                case 'L': [$x, $y] = [$v[0] + $dx, $v[1] + $dy]; $o .= $p($x, $y) . 'l '; break;
                case 'H': $x = $v[0] + $dx; $o .= $p($x, $y) . 'l '; break;
                case 'V': $y = $v[0] + $dy; $o .= $p($x, $y) . 'l '; break;
                case 'C': $curve($v[0] + $dx, $v[1] + $dy, $v[2] + $dx, $v[3] + $dy, $v[4] + $dx, $v[5] + $dy); break;
                case 'S': $curve(2 * $x - $cx, 2 * $y - $cy, $v[0] + $dx, $v[1] + $dy, $v[2] + $dx, $v[3] + $dy); break;
                case 'Q':
                    [$a, $b, $f, $g] = [$v[0] + $dx, $v[1] + $dy, $v[2] + $dx, $v[3] + $dy];
                    $curve($x + 2 / 3 * ($a - $x), $y + 2 / 3 * ($b - $y), $f + 2 / 3 * ($a - $f), $g + 2 / 3 * ($b - $g), $f, $g); break;
                case 'A': foreach (self::arc($x, $y, $v[0], $v[1], $v[2], (bool) $v[3], (bool) $v[4], $v[5] + $dx, $v[6] + $dy) as $c) $curve(...$c); break;
            }
            if ($up !== 'C' && $up !== 'S') [$cx, $cy] = [$x, $y];
        }
        return $o;
    }
    /** Arc SVG changé en courbes de Bézier. */
    private static function arc(float $x1, float $y1, float $rx, float $ry, float $rot, bool $large, bool $sweep, float $x2, float $y2): array
    {
        if (!$rx || !$ry || ($x1 === $x2 && $y1 === $y2)) return [[$x1, $y1, $x2, $y2, $x2, $y2]];
        $f = deg2rad($rot); $cos = cos($f); $sin = sin($f);
        $a = $cos * ($x1 - $x2) / 2 + $sin * ($y1 - $y2) / 2;
        $b = -$sin * ($x1 - $x2) / 2 + $cos * ($y1 - $y2) / 2;
        $over = $a ** 2 / $rx ** 2 + $b ** 2 / $ry ** 2;
        if ($over > 1) { $rx *= sqrt($over); $ry *= sqrt($over); }
        $k = sqrt(max(0, ($rx ** 2 * $ry ** 2 - $rx ** 2 * $b ** 2 - $ry ** 2 * $a ** 2) / ($rx ** 2 * $b ** 2 + $ry ** 2 * $a ** 2))) * ($large === $sweep ? -1 : 1);
        $u = $k * $rx * $b / $ry; $w = -$k * $ry * $a / $rx;
        $cx = $cos * $u - $sin * $w + ($x1 + $x2) / 2; $cy = $sin * $u + $cos * $w + ($y1 + $y2) / 2;
        $from = atan2(($b - $w) / $ry, ($a - $u) / $rx);
        $turn = atan2((-$b - $w) / $ry, (-$a - $u) / $rx) - $from;
        if ($sweep && $turn < 0) $turn += 2 * M_PI;
        if (!$sweep && $turn > 0) $turn -= 2 * M_PI;
        $n = max(1, (int) ceil(abs($turn) / (M_PI / 2) - 1e-6));
        $step = $turn / $n; $h = 4 / 3 * tan($step / 4);
        $at = static fn(float $p, float $q): array => [$cx + $cos * $rx * $p - $sin * $ry * $q, $cy + $sin * $rx * $p + $cos * $ry * $q];
        $out = [];
        for ($i = 0; $i < $n; $i++, $from += $step) {
            $to = $from + $step;
            $out[] = [...$at(cos($from) - $h * sin($from), sin($from) + $h * cos($from)), ...$at(cos($to) + $h * sin($to), sin($to) - $h * cos($to)), ...$at(cos($to), sin($to))];
        }
        return $out;
    }

    // ── Dessins du guide ───────────────────────────────────────────────────
    /** Pose un dessin SVG de l'application (scene, icon) dans un cadre. $pen : couleur des traits sans classe. */
    public function drawing(string $svg, float $x, float $y, float $w, string $pen = self::WHITE): void
    {
        $fills = ['w' => self::WHITE, 'l' => self::PALE, 'm' => self::MID, 'on' => self::LAMP, 'tint' => self::TINT, 'late' => self::LATE, 'free' => self::MID];
        preg_match_all('/<(\/?)(svg|g|rect|circle|path)\b([^>]*?)(\/?)>/', $svg, $tags, PREG_SET_ORDER);
        $stack = [];
        $now = null;
        foreach ($tags as [, $end, $name, $raw, $alone]) {
            if ($end) { $now = array_pop($stack); continue; }
            preg_match_all('/([\w-]+)="([^"]*)"/', $raw, $a);
            $a = array_combine($a[1], $a[2]);
            $class = explode(' ', $a['class'] ?? '');
            $new = $now ?? ['m' => null, 'fill' => null, 'pen' => null, 'width' => 4, 'round' => true];
            foreach ($class as $c) {
                if (isset($fills[$c])) { $new['fill'] = $fills[$c]; $new['pen'] = null; }
                if ($c === 's' || $c === 'ink') { $new['pen'] = $c === 's' ? self::WHITE : self::MID; $new['fill'] = null; $new['width'] = $name === 'svg' ? 1.4 : 4; $new['round'] = true; }
                if ($c === 'waves') { $new['pen'] = self::WHITE; $new['fill'] = null; $new['width'] = 8; }
                if ($c === 'big' || $c === 'draw') { $new['pen'] = self::WHITE; $new['fill'] = null; $new['width'] = 8; $new['round'] = false; }
            }
            if ($name === 'svg') {
                [$vx, $vy, $vw, $vh] = array_map('floatval', explode(' ', $a['viewBox']));
                if ($new['m'] === null) {
                    $new['m'] = [$w / $vw, $w / $vw, $x - $vx * $w / $vw, $y - $vy * $w / $vw];
                    if (!str_contains($a['class'] ?? '', 'scene')) { $new['pen'] = $pen; $new['width'] = (float) ($a['stroke-width'] ?? 1.7); }
                } else {
                    [$s, , $ox, $oy] = $new['m'];
                    $k = min((float) $a['width'] / $vw, (float) $a['height'] / $vh);
                    $new['m'] = [$s * $k, $s * $k, $ox + $s * ((float) $a['x'] - $vx * $k), $oy + $s * ((float) $a['y'] - $vy * $k)];
                }
            } elseif ($name !== 'g') {
                $n = array_map('floatval', $a);
                $d = match ($name) {
                    'path' => $a['d'],
                    'rect' => self::round($n['x'] ?? 0, $n['y'] ?? 0, $n['width'], $n['height'], $n['rx'] ?? 0),
                    'circle' => sprintf('M%F %Fa%F %F 0 1 1 %F 0a%F %F 0 1 1 %F 0z', $n['cx'] - $n['r'], $n['cy'], $n['r'], $n['r'], 2 * $n['r'], $n['r'], $n['r'], -2 * $n['r']),
                };
                $this->shape($d, $new['fill'], $new['pen'], $new['width'], $new['m'], $new['round']);
            }
            if (!$alone && in_array($name, ['svg', 'g'], true)) { $stack[] = $now; $now = $new; }
        }
    }

    // ── Fichier ────────────────────────────────────────────────────────────
    private function out(string $s): void { $this->pages[$this->at] .= $s . "\n"; }
    private static function str(string $s): string { return '<FEFF' . strtoupper(bin2hex((string) iconv('UTF-8', 'UTF-16BE', $s))) . '>'; }
    public function render(string $title, string $lang): string
    {
        // 1 catalogue, 2 pages, 3 et 4 polices, 5 informations, puis chaque page (contenu, page), puis les signets.
        $o = [];
        $n = count($this->pages);
        $page = static fn(int $i): int => 7 + 2 * $i;
        $first = 6 + 2 * $n;
        $o[2] = '<</Type/Pages/Count ' . $n . '/Kids[' . implode(' ', array_map(static fn($i) => $page($i) . ' 0 R', range(0, $n - 1))) . ']>>';
        foreach ([3 => 'Helvetica', 4 => 'Helvetica-Bold'] as $id => $f) $o[$id] = "<</Type/Font/Subtype/Type1/BaseFont/$f/Encoding/WinAnsiEncoding>>";
        $o[5] = '<</Title' . self::str($title) . '/Author' . self::str('ANTA immo') . '/CreationDate(D:' . date('YmdHis') . ')>>';
        foreach ($this->pages as $i => $s) {
            $z = gzcompress($s, 6);
            $o[$page($i) - 1] = '<</Length ' . strlen($z) . "/Filter/FlateDecode>>stream\n$z\nendstream";
            $notes = '';
            foreach ($this->links[$i] as [$x, $y, $w, $h, $to]) $notes .= sprintf('<</Type/Annot/Subtype/Link/Border[0 0 0]/Rect[%.2F %.2F %.2F %.2F]%s>>', $x, self::H - $y - $h, $x + $w, self::H - $y,
                is_int($to) ? '/Dest[' . $page($to - 1) . ' 0 R/Fit]' : '/A<</S/URI/URI(' . addcslashes($to, '\\()') . ')>>');
            $o[$page($i)] = sprintf('<</Type/Page/Parent 2 0 R/MediaBox[0 0 %.2F %.2F]/Resources<</Font<</F1 3 0 R/F2 4 0 R>>>>/Contents %d 0 R/Annots[%s]>>', self::W, self::H, $page($i) - 1, $notes);
        }
        // Signets sur deux niveaux.
        $kids = [-1 => []];
        $top = -1;
        foreach ($this->marks as $k => $m) { if ($m[3] === 0) { $kids[-1][] = $k; $top = $k; } else $kids[$top][] = $k; }
        foreach ($kids as $up => $list) foreach ($list as $j => $k) {
            [$text, $p, $y] = $this->marks[$k];
            $under = $kids[$k] ?? [];
            $o[$first + 1 + $k] = '<</Title' . self::str($text) . '/Parent ' . ($first + 1 + $up) . ' 0 R/Dest[' . $page($p) . sprintf(' 0 R/XYZ 0 %.2F 0]', self::H - $y)
                . ($j ? '/Prev ' . ($first + 1 + $list[$j - 1]) . ' 0 R' : '') . (isset($list[$j + 1]) ? '/Next ' . ($first + 1 + $list[$j + 1]) . ' 0 R' : '')
                . ($under ? '/First ' . ($first + 1 + $under[0]) . ' 0 R/Last ' . ($first + 1 + end($under)) . ' 0 R/Count -' . count($under) : '') . '>>';
        }
        $roots = $kids[-1];
        $o[$first] = '<</Type/Outlines' . ($roots ? '/First ' . ($first + 1 + $roots[0]) . ' 0 R/Last ' . ($first + 1 + end($roots)) . ' 0 R/Count ' . count($roots) : '') . '>>';
        $o[1] = "<</Type/Catalog/Pages 2 0 R/Outlines $first 0 R/PageMode/UseOutlines/Lang($lang)/ViewerPreferences<</DisplayDocTitle true>>>>";
        ksort($o);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $pos = [];
        foreach ($o as $id => $s) { $pos[] = strlen($pdf); $pdf .= "$id 0 obj\n$s\nendobj\n"; }
        $at = strlen($pdf);
        $pdf .= 'xref' . "\n0 " . (count($o) + 1) . "\n0000000000 65535 f \n" . implode('', array_map(static fn($p) => sprintf("%010d 00000 n \n", $p), $pos));
        return $pdf . 'trailer<</Size ' . (count($o) + 1) . "/Root 1 0 R/Info 5 0 R>>\nstartxref\n$at\n%%EOF\n";
    }
}
