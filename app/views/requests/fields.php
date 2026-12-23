<?= tiles(t('De quoi s’agit-il ?'), 'category', labels('category'), CATEGORY_ICONS) ?>
<?= voice_field() ?>
<?= file_field(t('Photo'), 'file') ?>
<?= field(t('Explication'), 'body', '', ['type' => 'textarea', 'rows' => 3, 'hint' => t('Depuis quand ? Dans quelle pièce ? La voix ou une photo suffisent.')]) ?>
<?= Auth::isTenant() ? '' : field(t('Sujet'), 'title', '', ['hint' => t('Par exemple : fuite sous l’évier de la cuisine.')]) ?>
<?= checkbox(t('C’est urgent : danger, inondation, plus d’eau ou d’électricité'), 'is_urgent') ?>
