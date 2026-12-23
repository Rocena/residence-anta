<?php $go = static fn(string $class, string $label): string => '<form method="post" action="/bienvenue" data-ajax="full">' . csrf() . '<button class="' . $class . '">' . $label . '</button></form>'; ?>
<h1 class="sr"><?= t('Bienvenue') ?></h1>
<?= partial('help/story', ['slides' => $slides, 'label' => t('Bienvenue, %s', explode(' ', Auth::user()['name'])[0]), 'close' => $go('story-skip', t('Passer')), 'end' => $go('btn big', t('C’est parti'))]) ?>
