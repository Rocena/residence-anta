<?= heading(t('Aide et support'), t('Ce qui change dans ANTA immo, à chaque mise à jour.')) ?>
<?= tabs(['/aide' => ['help', t('Aide')], '/support' => ['support', t('Mes messages')], '/nouveautes' => ['news', t('Nouveautés')]], 'news') ?>
<?php if ($versions): $v = $versions[0]; ?>
<section class="news-top" aria-labelledby="news-t"><div><p><?= fdate($v['date']) ?></p><h2 id="news-t"><?= e(t('Nouveau dans ANTA immo %s', $v['version'])) ?></h2><button type="button" class="btn big" command="show-modal" commandfor="news-story"><?= t('Voir en images') ?></button></div><?= scene($v['items'][0]['art']) ?></section>
<?= partial('help/story-new', ['v' => $v, 'auto' => false]) ?>
<?php endif ?>
<?php foreach ($versions as $k => $v): ?><details class="release"<?= $k ? '' : ' open' ?>><summary><h2><?= e(t('Version %s', $v['version'])) ?></h2><small><?= fdate($v['date']) ?></small><?= icon('down') ?></summary><ul class="rows"><?php foreach ($v['items'] as $i): ?><li><a class="row-link" href="<?= e($i['link']) ?>"><span class="news-ico"><?= icon($i['icon']) ?></span><span><strong><?= e($i['title']) ?></strong><small><?= e($i['text']) ?></small></span><?= icon('right') ?></a></li><?php endforeach ?></ul></details><?php endforeach ?>
