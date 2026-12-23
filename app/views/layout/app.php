<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$tenant = Auth::isTenant();
$groups = $tenant
    ? ['' => [['/espace', 'today', t('Accueil')], ['/espace/loyer', 'money', t('Mon loyer')], ['/espace/demandes', 'request', t('Mes demandes')], ['/espace/nouvelles', 'news', t('Nouvelles')], ['/espace/documents', 'document', t('Mes documents')], ['/aide', 'help', t('Aide et support')]]]
    : ['' => [['/aujourdhui', 'today', t('Aujourd’hui'), 'home']],
       t('Louer') => [['/biens', 'building', t('Biens'), 'properties.view'], ['/locataires', 'people', t('Locataires'), 'tenants.view'], ['/loyers', 'money', t('Loyers'), 'rents.view'], ['/versements', 'up', t('Versements'), 'remit.view'], ['/documents', 'document', t('Documents'), 'documents.view']],
       t('Entretenir') => [['/demandes', 'request', t('Demandes'), 'requests.view'], ['/chantiers', 'works', t('Chantiers'), 'projects.view'], ['/depenses', 'expense', t('Dépenses'), 'projects.view'], ['/nouvelles', 'news', t('Nouvelles'), 'news.view']],
       t('Piloter') => [['/comptabilite', 'book', t('Comptabilité'), 'books.view'], ['/rapports', 'report', t('Rapports'), 'reports.view'], ['/equipe', 'team', t('Équipe'), 'admin'], ['/reglages', 'settings', t('Réglages'), 'admin'], ['/journal', 'history', t('Journal'), 'admin']],
       t('Aide') => [['/aide', 'help', t('Aide et support')]]];
$active = static function (string $u) use ($path): bool {
    $alias = ['/baux' => '/locataires', '/logements' => '/biens', '/espace/payer' => '/espace/loyer', '/dossiers' => '/locataires', '/support' => '/aide', '/nouveautes' => '/aide', '/bienvenue' => '/aide'];
    foreach ($alias as $from => $to) if (str_starts_with($path, $from)) return $u === $to;
    return $u === '/espace' ? $path === $u : ($path === $u || str_starts_with($path, "$u/"));
};
$flat = [];
foreach ($groups as $g => $items) {
    $groups[$g] = array_filter($items, static fn($i) => !isset($i[3]) || Access::can($i[3]));
    array_push($flat, ...$groups[$g]);
}
$link = static fn(array $i): string => '<a href="' . $i[0] . '"' . ($active($i[0]) ? ' aria-current="page"' : '') . '>' . icon($i[1]) . '<span>' . e($i[2]) . '</span></a>';
$unread = Notify::unread();
$me = Auth::user();
$preferred = $tenant ? ['/espace', '/espace/loyer', '/espace/demandes', '/espace/documents'] : ['/aujourdhui', '/loyers', '/locataires', '/demandes', '/chantiers', '/depenses'];
$bar = array_slice(array_values(array_filter($flat, static fn($i) => in_array($i[0], $preferred, true))), 0, 4);
// Libellés courts : cinq boutons doivent tenir sur un petit écran.
$short = ['/espace/loyer' => t('Loyer'), '/espace/demandes' => t('Demandes'), '/espace/documents' => t('Documents')];
$bar = array_map(static fn($i) => [$i[0], $i[1], $short[$i[0]] ?? $i[2]], $bar);
// « Plus » ne montre que ce qui n'est pas déjà dans la barre : aucune entrée en double.
$inBar = array_column($bar, 0);
$rest = array_filter(array_map(static fn($items) => array_filter($items, static fn($i) => !in_array($i[0], $inBar, true)), $groups));
$elsewhere = (bool) array_filter(array_merge(...array_values($rest) ?: [[]]), static fn($i) => $active($i[0]));
?>
<?= partial('layout/head', compact('title')) ?>
<?php $pulse = Notify::pulse(); ?><body class="app" data-idle="<?= Auth::IDLE ?>" data-live="<?= $pulse['sig'] ?>" data-last="<?= $pulse['last'] ?>">
<a class="skip" href="#main"><?= t('Aller au contenu') ?></a>
<?php $initial = e(mb_strtoupper(mb_substr($me['name'], 0, 1))); ?>
<aside class="side">
  <a class="side-brand" href="/" aria-label="<?= t('ANTA immo, accueil') ?>"><?= wordmark() ?></a>
  <nav aria-label="<?= t('Menu principal') ?>"><?php foreach ($groups as $name => $items): if (!$items) continue; ?><div><?php if ($name): ?><h2><?= e($name) ?></h2><?php endif ?><?php foreach ($items as $i) echo $link($i); ?></div><?php endforeach ?></nav>
</aside>
<header class="top">
  <a class="top-brand" href="/" aria-label="<?= t('ANTA immo, accueil') ?>"><?= logo_mark() ?></a>
  <?php if (!$tenant): ?><button type="button" class="search-btn" command="show-modal" commandfor="finder"><?= icon('search') ?><span><?= t('Chercher un locataire, un logement…') ?></span></button><?php else: ?><span class="grow"></span><?php endif ?>
  <?= listen() ?>
  <a class="icon-btn" href="/notifications" aria-label="<?= $unread ? e(t('Notifications, %d non lues', $unread)) : t('Notifications') ?>"><?= icon('bell') ?><?php if ($unread): ?><b class="count"><?= min($unread, 99) ?></b><?php endif ?></a>
  <button type="button" class="me" popovertarget="me-menu" aria-label="<?= t('Mon compte') ?>"><span class="avatar" aria-hidden="true"><?= $initial ?></span><span class="me-name" aria-hidden="true"><strong><?= e(explode(' ', $me['name'])[0]) ?></strong><small><?= e(label('role', $me['role'])) ?></small></span><?= icon('right') ?></button>
</header>
<div id="me-menu" popover class="menu"><header><span class="avatar" aria-hidden="true"><?= $initial ?></span><p><strong><?= e($me['name']) ?></strong><small><?= e(label('role', $me['role'])) ?></small></p><button type="button" class="icon-btn" popovertarget="me-menu" popovertargetaction="hide" aria-label="<?= t('Fermer') ?>"><?= icon('close') ?></button></header>
  <?= partial('layout/text-size') ?><?= partial('layout/theme') ?>
  <nav aria-label="<?= t('Mon compte') ?>"><a href="/compte"><?= icon('team') . t('Mon compte') ?></a><a href="/aide"><?= icon('help') . t('Aide et support') ?></a><button type="button" data-install hidden><?= icon('phone') . t('Installer sur cet appareil') ?></button><a href="/aide#legal"><?= icon('document') . t('Informations juridiques') ?></a>
  <form method="post" action="/deconnexion" data-ajax="full" data-confirm="<?= e(t('Se déconnecter maintenant ?')) ?>"><?= csrf() ?><button class="leave"><?= icon('out') . t('Se déconnecter') ?></button></form></nav></div>
<main id="main" tabindex="-1"><?= $content ?></main>

<nav class="bar" aria-label="<?= t('Raccourcis') ?>"><?php foreach ($bar as $i) echo $link($i); ?><button type="button" command="show-modal" commandfor="more"<?= $elsewhere ? ' aria-current="true"' : '' ?>><?= icon('more') ?><span><?= t('Plus') ?></span></button></nav>
<?= dialog('more', t('Autres pages'), '<nav class="more">' . implode('', array_map(static fn($name, $items) => '<div>' . ($name && count($rest) > 1 ? '<h2>' . e($name) . '</h2>' : '') . implode('', array_map($link, $items)) . '</div>', array_keys($rest), $rest)) . '</nav>') ?>
<?php if (!$tenant): ?><dialog id="finder" class="finder" aria-label="<?= t('Recherche') ?>"><div class="finder-field"><?= icon('search') ?><input type="search" name="q" aria-label="<?= t('Chercher un locataire, un logement…') ?>" placeholder="<?= t('Nom, téléphone, numéro de logement…') ?>" autocomplete="off" spellcheck="false" autofocus><button type="button" class="icon-btn" command="close" commandfor="finder" aria-label="<?= t('Fermer') ?>"><?= icon('close') ?></button></div><div id="finder-results" aria-live="polite" data-empty="<?= t('Rien ne correspond. Essayez une partie du nom ou le numéro du logement.') ?>"></div></dialog><?php endif ?>
<?= dialog('install', t('Mettre ANTA immo sur l’écran d’accueil'), partial('layout/install')) ?>
<?= dialog('file', t('Votre fichier'), '<img alt="" hidden><p data-file-text></p><footer><button type="button" class="btn primary" data-file-share>' . icon('share') . t('Ouvrir ou enregistrer') . '</button></footer>') ?>
<?= dialog('idle', t('Vous êtes toujours là ?'), '<p>' . t('Pour protéger vos données, vous serez bientôt déconnecté.') . '</p><footer><button type="button" class="btn primary" data-stay>' . t('Rester connecté') . '</button></footer>') ?>
<?= partial('layout/confirm') ?>
<?= partial('layout/flash') ?>
</body></html>
