<?php // Nouveautés d'une version, en images. $auto : ouverte toute seule, une fois ; la fermer suffit à la marquer comme vue. ?>
<dialog id="news-story" class="story" aria-label="<?= e(t('Nouveau dans ANTA immo %s', $v['version'])) ?>"<?= $auto ? ' data-autoshow' : '' ?>><?php if ($auto): ?><form method="post" action="/nouveautes/vues" data-seen hidden><?= csrf() ?></form><?php endif ?>
<?= partial('help/story', ['slides' => $v['items'], 'label' => t('Nouveau dans ANTA immo %s', $v['version']),
    'close' => '<button type="button" class="icon-btn" command="close" commandfor="news-story" aria-label="' . t('Fermer') . '">' . icon('close') . '</button>',
    'end' => '<button type="button" class="btn big" command="close" commandfor="news-story">' . t('J’ai compris') . '</button>']) ?></dialog>
