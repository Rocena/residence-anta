<?php
declare(strict_types=1);

/**
 * Le guide complet en PDF, fabriqué à la demande : chapitres (app/help/manual-<langue>.php), articles de l'aide, droits réels
 * et nouveautés. Rien n'est figé : modifier l'aide ou ajouter une nouveauté met le guide à jour. Chacun reçoit ce que son rôle peut lire.
 */
final class Manual
{
    private const X = 56.0, WIDE = 483.28, TOP = 64.0, END = 780.0;
    private Pdf $p;
    private float $y = 0;
    private array $text;

    private function __construct(private readonly array $toc) { $this->p = new Pdf(); $this->text = self::text(); }

    private static function text(): array { static $c = []; return $c[locale()] ??= require ROOT . '/app/help/manual-' . locale() . '.php'; }

    /** Le fichier PDF, pour la personne connectée. */
    public static function pdf(): string
    {
        // Un premier passage trouve les numéros de page, le second les écrit dans le sommaire.
        $draft = new self([]);
        $toc = $draft->build();
        for ($i = 0; $i < 3; $i++) {
            $m = new self($toc);
            $again = $m->build();
            if ($again === $toc) break;
            $toc = $again;
        }
        return $m->p->render('ANTA immo · ' . $m->text['title'], locale());
    }

    /** Chapitres visibles, chacun avec ses articles ; un sujet d'aide sans chapitre arrive à la fin. */
    public static function chapters(): array
    {
        $t = self::text();
        $articles = Guide::articles(true);
        $out = [];
        $used = [];
        foreach ($t['chapters'] as $c) {
            if (!Guide::allowed($c['roles']) || (isset($c['can']) && !Access::can($c['can']))) continue;
            $c['articles'] = isset($c['topic']) ? array_filter($articles, static fn($a) => $a['topic'] === $c['topic']) : [];
            $used += $c['articles'];
            $out[] = $c;
        }
        if ($rest = array_diff_key($articles, $used)) array_splice($out, -2, 0, [['title' => $t['more'], 'art' => 'folder', 'body' => '', 'articles' => $rest]]);
        return $out;
    }

    private function build(): array
    {
        $found = [];
        $this->cover();
        $this->contents();
        foreach (self::chapters() as $i => $c) {
            $this->chapter($i + 1, $c['title'], $c['art']);
            $found[] = [$c['title'], $this->p->count(), 0];
            $this->body($c['body']);
            if (isset($c['table'])) $this->{$c['table']}();
            foreach ($c['articles'] as $a) {
                $this->article($a);
                $found[] = [$a['title'], $this->p->count(), 1];
            }
        }
        $this->footers();
        return $found;
    }

    // ── Pages ──────────────────────────────────────────────────────────────
    private function cover(): void
    {
        $p = $this->p;
        $p->page();
        $p->mark($this->text['title'], 0);
        $p->rect(0, 0, Pdf::W, Pdf::H, Pdf::ENAMEL);
        $p->shape(LOGO_WORD, null, Pdf::WHITE, 9, [.42, .42, self::X, 52]);
        $p->text(self::X + 121, 92, 'immo', 24, false, Pdf::WHITE);
        $y = 188;
        foreach (Pdf::wrap($this->text['title'], 440, 52, true) as $l) { $p->text(self::X, $y, $l, 52, true, Pdf::WHITE, -1.4); $y += 56; }
        $u = Auth::user();
        $p->text(self::X, $y - 14, Auth::isTenant() ? t('Pour les locataires') : ($u['role'] === 'admin' ? t('Toute la plateforme, page par page') : t('Pour votre rôle : %s', self::names()[$u['role']] ?? '')), 15, false, Pdf::WHITE);
        // La façade, sous une arche, posée sur le bas de la page.
        $p->shape('M' . self::X . ' 842V' . 531 . 'a241.640 241.640 0 0 1 483.280 0V842z', Pdf::DEEP);
        $p->drawing(scene('facade'), 97, 491, 401);
        $v = Guide::updates()[0] ?? null;
        $p->text(self::X, $y + 10, t('Version %s, à jour au %s', Guide::version(), fdate($v['date'] ?? date('Y-m-d'))), 11, false, Pdf::PALE);
    }
    private static function names(): array
    {
        return ['admin' => t('Administrateur'), 'owner' => t('Propriétaire'), 'manager' => t('Gestionnaire'), 'accountant' => t('Comptable'), 'caretaker' => t('Intendant'), 'technician' => t('Technicien')];
    }
    private function contents(): void
    {
        $this->fresh();
        $this->p->text(self::X, $this->y + 16, t('Sommaire'), 30, true, Pdf::INK, -.6);
        $this->y += 44;
        $n = 0;
        foreach ($this->toc as [$title, $page, $level]) {
            $this->room($level ? 15 : 23);
            if (!$level) $this->y += 6;
            $x = self::X + ($level ? 24 : 0);
            if (!$level) $this->p->text(self::X, $this->y + 10, (string) ++$n, 11, true, Pdf::ENAMEL);
            $this->p->text(self::X + 24, $this->y + 10, $title, $level ? 10 : 11.5, !$level, $level ? Pdf::SOFT : Pdf::INK);
            $no = (string) $page;
            $this->p->text(self::X + self::WIDE - Pdf::width($no, 10.5, !$level), $this->y + 10, $no, 10.5, !$level, $level ? Pdf::SOFT : Pdf::INK);
            $this->p->jump($x, $this->y - 3, self::WIDE - ($level ? 24 : 0), 17, $page);
            $this->y += $level ? 14.5 : 17;
        }
    }
    /** Ouverture d'un chapitre : bandeau bleu, numéro, titre et dessin sous une arche. */
    private function chapter(int $n, string $title, string $art): void
    {
        $p = $this->p;
        $p->page();
        $p->mark("$n. $title", 0);
        $p->rect(0, 0, Pdf::W, 172, Pdf::ENAMEL);
        $p->shape('M394 172V102.640a72.640 72.640 0 0 1 145.280 0V172z', Pdf::DEEP);
        $p->drawing(scene($art), 406.640, 67, 120);
        $lines = Pdf::wrap($title, 320, 28, true);
        $y = 142 - (count($lines) - 1) * 32;
        $p->text(self::X, $y - 40, (string) $n, 15, true, Pdf::PALE);
        foreach ($lines as $l) { $p->text(self::X, $y, $l, 28, true, Pdf::WHITE, -.6); $y += 32; }
        $this->y = 192;
    }
    private function fresh(): void { $this->p->page(); $this->y = self::TOP; }
    private function room(float $h): void { if ($this->y + $h > self::END) $this->fresh(); }
    private function footers(): void
    {
        for ($i = 2; $i <= $this->p->count(); $i++) {
            $this->p->go($i);
            $this->p->rule(self::X, 794, self::WIDE);
            $this->p->text(self::X, 811, 'ANTA immo · ' . $this->text['title'] . ' · ' . t('Version %s', Guide::version()), 8.5, false, Pdf::SOFT);
            $this->p->text(self::X + self::WIDE - Pdf::width((string) $i, 9.5, true), 811, (string) $i, 9.5, true, Pdf::INK);
        }
    }

    // ── Texte de l'aide : « ## » pour une partie, « - » pour une liste ─────
    private function lines(string $s, float $x, float $w, float $size = 10.5, string $color = Pdf::INK, bool $bold = false): void
    {
        $step = $size * 1.5;
        foreach (Pdf::wrap($s, $w, $size, $bold) as $l) {
            $this->room($step);
            $this->p->text($x, $this->y + $size, $l, $size, $bold, $color);
            $this->y += $step;
        }
    }
    private function height(string $s, float $w, float $size = 10.5, bool $bold = false): float { return count(Pdf::wrap($s, $w, $size, $bold)) * $size * 1.5; }
    private function body(string $body): void
    {
        $numbered = $list = false;
        $step = 0;
        foreach (explode("\n", trim($body)) as $line) {
            if ($line === '') { $step = 0; continue; }
            $after = $list;
            $list = str_starts_with($line, '- ');
            if (str_starts_with($line, '## ')) {
                $this->room(58);
                $this->y += 10;
                $this->lines(substr($line, 3), self::X, self::WIDE, 13, Pdf::INK, true);
                $this->y += 3;
                $numbered = in_array(substr($line, 3), $this->text['numbered'], true);
                $step = 0;
            } elseif ($list) {
                $item = substr($line, 2);
                $this->room(min(48, $this->height($item, self::WIDE - 22)));
                if ($numbered) $this->p->text(self::X, $this->y + 10.5, ++$step . '.', 10.5, true, Pdf::ENAMEL);
                else $this->p->rect(self::X + 2, $this->y + 5.500, 4, 4, Pdf::ENAMEL);
                $this->lines($item, self::X + 22, self::WIDE - 22);
                $this->y += 3;
            } else {
                if ($after) $this->y += 5;
                $this->room(min(32, $this->height($line, self::WIDE)));
                $this->lines($line, self::X, self::WIDE);
                $this->y += 6;
            }
        }
        $this->y += 6;
    }
    private function article(array $a): void
    {
        $this->room(150);
        $this->y += 12;
        $this->p->rule(self::X, $this->y, self::WIDE, Pdf::ENAMEL, 1.4);
        $this->y += 14;
        $this->p->mark($a['title'], $this->y - 20, 1);
        $this->lines($a['title'], self::X, self::WIDE, 16, Pdf::ENAMEL, true);
        $other = $a['roles'] === ['tenant'] && !Auth::isTenant(); // l'administrateur lit aussi ce que voient les locataires
        $this->lines(($other ? t('Pour les locataires') . ' · ' : '') . $a['summary'], self::X, self::WIDE, 10.5, Pdf::SOFT);
        $this->y += 4;
        $this->body($a['body']);
        if (!empty($a['link']) && !$other) {
            $this->room(30);
            $w = Pdf::width($a['link'][1], 10, true) + 24;
            $this->p->frame(self::X, $this->y, $w, 25, 7, Pdf::ENAMEL, 1);
            $this->p->text(self::X + 12, $this->y + 16, $a['link'][1], 10, true, Pdf::ENAMEL);
            $this->p->url(self::X, $this->y, $w, 25, url($a['link'][0]));
            $this->y += 35;
        }
    }

    // ── Tableaux calculés ──────────────────────────────────────────────────
    /** $cols : largeurs. La première ligne sert de titre, répété en haut de chaque page. */
    private function table(array $cols, array $head, array $rows, bool $center = false, float $size = 9.5): void
    {
        $line = function (array $cells, bool $title) use ($cols, $center, $size): void {
            $x = self::X;
            $lines = [];
            foreach ($cells as $i => $c) $lines[$i] = Pdf::wrap($c, $cols[$i] - 12, $size, $title || $i === 0);
            $h = max(array_map('count', $lines)) * $size * 1.4 + 9;
            if ($title) $this->p->rect(self::X, $this->y, array_sum($cols), $h, Pdf::TINT);
            foreach ($lines as $i => $ls) {
                foreach ($ls as $j => $l) $this->p->text($center && $i ? $x + ($cols[$i] - Pdf::width($l, $size, $title)) / 2 : $x + 6, $this->y + 5 + $size + $j * $size * 1.4, $l, $size, $title || $i === 0);
                $x += $cols[$i];
            }
            $this->y += $h;
            $this->p->rule(self::X, $this->y, array_sum($cols));
        };
        $this->room(90);
        $line($head, true);
        foreach ($rows as $r) {
            $h = max(array_map(static fn($c, $w, $i) => count(Pdf::wrap($c, $w - 12, $size, $i === 0)), $r, $cols, array_keys($r))) * $size * 1.4 + 9;
            if ($this->y + $h > self::END) { $this->fresh(); $line($head, true); }
            $line($r, false);
        }
        $this->y += 16;
    }
    /** Lu dans Access : le tableau dit toujours la vérité du code. */
    private function roles(): void
    {
        $rows = [];
        foreach ($this->text['access'] as $what => $permission) $rows[] = [$what, ...array_map(static fn($r) => Access::roleCan($r, $permission) ? t('Oui') : '–', Access::ROLES)];
        $this->table([141.28, 57, 57, 57, 57, 57, 57], ['', ...array_map(static fn($r) => self::names()[$r], Access::ROLES)], $rows, true, 8);
    }
    private function countries(): void
    {
        $this->table([80, 60, 343.28], $this->text['countries'], array_map(static fn($c) => [Countries::name($c), Countries::get($c)['symbol'], Countries::note($c)], Countries::codes()));
    }
    private function documents(): void
    {
        $this->table([200, 283.28], $this->text['documents'], array_values(array_map(static fn($m) => [$m[0], $m[1]], LegalTemplates::types())));
    }
    private function updates(): void
    {
        foreach (Guide::updates() as $v) {
            $this->room(100);
            $this->y += 10;
            $this->p->rule(self::X, $this->y, self::WIDE, Pdf::ENAMEL, 1.4);
            $this->y += 12;
            $this->lines(t('Version %s', $v['version']) . ' · ' . fdate($v['date']), self::X, self::WIDE, 13, Pdf::ENAMEL, true);
            $this->y += 4;
            foreach ($v['items'] as $i) {
                $this->room(20 + $this->height($i['text'], self::WIDE));
                $this->lines($i['title'], self::X, self::WIDE, 10.5, Pdf::INK, true);
                $this->lines($i['text'], self::X, self::WIDE, 10.5, Pdf::SOFT);
                $this->y += 7;
            }
        }
    }
    private function contact(): void
    {
        $who = array_filter([setting('company_name'), setting('company_phone'), setting('company_email')]);
        $rows = [...array_map(static fn($w) => [$w, false], $who), [url('/aide'), true]];
        $this->room(40 + 18 * count($rows));
        $h = 20 + 18 * count($rows);
        $this->p->rect(self::X, $this->y, self::WIDE, $h, Pdf::PAGE, 10);
        $y = $this->y + 24;
        foreach ($rows as $i => [$s, $link]) {
            $this->p->text(self::X + 16, $y, $s, 11, $i === 0 || $link, $link ? Pdf::ENAMEL : Pdf::INK);
            if ($link) $this->p->url(self::X + 16, $y - 12, Pdf::width($s, 11, true), 18, $s);
            $y += 18;
        }
        $this->y += $h + 12;
    }
}
