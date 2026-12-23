<?php
// Recettes et dépenses du résultat, douze mois, une seule échelle. Le tableau en dessous donne les mêmes chiffres.
$max = max(1, ...array_values(array_map(static fn($m) => max($m["in"], $m["out"]), $months)));
$step = 10 ** max(0, (int) floor(log10($max)));
$top = (int) (ceil($max / $step) * $step);
[$w, $h, $left, $base] = [720, 232, 8, 196];
$slot = ($w - $left) / 12;
$bar = min(18, ($slot - 14) / 2);
$y = static fn(int $v) => $base - $v / $top * ($base - 28);
$path = static function (float $x, float $yv, float $bw) use ($base): string {
    $r = min(4, $bw / 2, max(0, $base - $yv));
    return sprintf('M%.1f %dV%.1fq0 -%.1f %.1f -%.1fh%.1fq%.1f 0 %.1f %.1fV%dz', $x, $base, $yv + $r, $r, $r, $r, $bw - 2 * $r, $r, $r, $r, $base);
};
?>
<section class="card chart-card" aria-labelledby="ch-<?= e($cur) ?>">
<header class="card-head"><h2 id="ch-<?= e($cur) ?>"><?= e(t('Douze derniers mois, en %s', $cur)) ?></h2><ul class="legend"><li><span class="key is-in"></span><?= t('Recettes') ?></li><li><span class="key is-out"></span><?= t('Dépenses') ?></li></ul></header>
<svg class="chart" viewBox="0 0 <?= $w ?> <?= $h ?>" role="img" aria-label="<?= e(t('Recettes et dépenses par mois, en %s. Le détail est dans le tableau qui suit.', $cur)) ?>">
<line class="grid" x1="0" x2="<?= $w ?>" y1="<?= round($y($top), 1) ?>" y2="<?= round($y($top), 1) ?>"/><text class="scale" x="<?= $w ?>" y="<?= round($y($top), 1) - 4 ?>" text-anchor="end"><?= e(money($top, $country)) ?></text>
<?php $i = 0; foreach ($months as $m => $v): $x = $left + $i * $slot + ($slot - 2 * $bar - 2) / 2; ?>
<g class="slot" tabindex="0"><title><?= e(fmonth($m . '-01') . ' : ' . t('recettes %s, dépenses %s', money($v['in'], $country), money($v['out'], $country))) ?></title><rect class="hit" x="<?= round($left + $i * $slot, 1) ?>" y="0" width="<?= round($slot, 1) ?>" height="<?= $h ?>"/>
<?php if ($v['in']): ?><path class="column is-in" d="<?= $path($x, $y($v['in']), $bar) ?>"/><?php endif ?><?php if ($v['out']): ?><path class="column is-out" d="<?= $path($x + $bar + 2, $y($v['out']), $bar) ?>"/><?php endif ?>
<text class="scale" x="<?= round($left + ($i + .5) * $slot, 1) ?>" y="<?= $h - 8 ?>" text-anchor="middle"><?= e(mb_substr(fmonth($m . '-01'), 0, 3)) ?></text></g>
<?php $i++; endforeach ?>
<line class="axis" x1="0" x2="<?= $w ?>" y1="<?= $base ?>" y2="<?= $base ?>"/>
</svg>
<details class="chart-table"><summary><?= t('Voir les chiffres') ?></summary><div class="table-wrap" tabindex="0" role="region" aria-label="<?= e(t('Recettes et dépenses par mois, en %s', $cur)) ?>"><table class="report"><thead><tr><th scope="col"><?= t('Mois') ?></th><th scope="col"><?= t('Recettes') ?></th><th scope="col"><?= t('Dépenses') ?></th><th scope="col"><?= t('Résultat') ?></th></tr></thead><tbody><?php foreach ($months as $m => $v): ?><tr><th scope="row"><?= e(fmonth($m . '-01')) ?></th><td><?= money($v['in'], $country) ?></td><td><?= money($v['out'], $country) ?></td><td><?= money($v['in'] - $v['out'], $country) ?></td></tr><?php endforeach ?></tbody></table></div></details>
</section>
