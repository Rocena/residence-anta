<?php
declare(strict_types=1);

/** Liste les textes français sans traduction anglaise. Code de sortie 1 s'il en manque. */
if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
$keys = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/app", FilesystemIterator::SKIP_DOTS)) as $f) {
    if ($f->getExtension() !== 'php' || str_contains($f->getPathname(), 'lang')) continue;
    $tokens = array_values(array_filter(token_get_all(file_get_contents($f->getPathname())), static fn($t) => !is_array($t) || $t[0] !== T_WHITESPACE));
    foreach ($tokens as $i => $tk) {
        $isT = is_array($tk) && $tk[0] === T_STRING && $tk[1] === 't' && ($tokens[$i + 1] ?? '') === '(';
        $isNotify = is_array($tk) && $tk[1] === 'Notify' && in_array($tokens[$i + 2][1] ?? '', ['user', 'staff', 'nudge'], true);
        if (!$isT && !$isNotify) continue;
        // t('…') ou t($x ? '…' : '…') ; pour Notify, le message est le premier texte commençant par une majuscule.
        $depth = 0;
        for ($j = $i + ($isT ? 1 : 3); isset($tokens[$j]); $j++) {
            $x = $tokens[$j];
            if ($x === '(' || $x === '[') $depth++;
            if ($x === ')' || $x === ']') $depth--;
            if ($depth === 0 || ($isT && $depth === 1 && $x === ',')) break;
            if (is_array($x) && $x[0] === T_CONSTANT_ENCAPSED_STRING && $depth === 1) {
                $s = stripslashes(substr($x[1], 1, -1));
                if ($isT || preg_match('/^\p{Lu}/u', $s)) $keys[$s] = true;
            }
        }
    }
}
$en = require "$root/app/lang/en.php";
$missing = array_diff(array_keys($keys), array_keys($en));
$unused = array_diff(array_keys($en), array_keys($keys));
$bad = array_filter(array_keys($en), static fn($k) => preg_match_all('/%[sd]/', $k) !== preg_match_all('/%[sd]/', $en[$k]));
foreach ($missing as $m) echo $m, "\n";
fwrite(STDERR, sprintf("%d textes, %d sans traduction, %d inutiles, %d avec un nombre de variables différent\n", count($keys), count($missing), count($unused), count($bad)));
foreach ([...$unused, ...$bad] as $u) fwrite(STDERR, "  ? $u\n");
exit($missing || $bad ? 1 : 0);
