<?php
declare(strict_types=1);

// ── Vues ──────────────────────────────────────────────────────────────────
function partial(string $view, array $data = []): string
{
    extract($data, EXTR_SKIP);
    ob_start();
    try { require __DIR__ . "/views/$view.php"; } catch (Throwable $e) { ob_end_clean(); throw $e; }
    return (string) ob_get_clean();
}
/** Affiche une page complète. $layout : app, door (connexion), public ou paper (documents à imprimer). */
function page(string $view, string $title, array $data = [], string $layout = 'app'): never
{
    $content = partial($view, $data);
    echo partial("layout/$layout", ['title' => $title, 'content' => $content, 'nav' => explode('/', $view)[0]]);
    exit;
}
function asset(string $path): string { return "/assets/$path?v=" . substr((string) filemtime(ROOT . "/public/assets/$path"), -7); }

// ── Marque ────────────────────────────────────────────────────────────────
// « Le trait » : le mot ANTA d'une même épaisseur. Le N, le T et le dernier A se tiennent par une seule ligne, comme des toits.
// Les pieds dépassent du cadre : c'est lui qui les coupe à plat.
const LOGO_WORD = 'M-.3 95 36 10l36.3 85M88 95V12l56 66V6.500h90L270.500 95M186 6.500V95M197.500 95 234 9';
const LOGO_SIGN = 'M4.600 70 36 14l31.400 56M36 40v30'; // le A seul, un trait debout au milieu : un toit et sa porte

/** Version courte : le signe blanc sur la plaque bleue, comme l'icône du téléphone. */
function logo_mark(string $class = ''): string
{
    return '<svg class="mark ' . $class . '" viewBox="0 0 40 40" aria-hidden="true"><rect class="mark-plate" width="40" height="40" rx="10"/><svg class="trait" x="8" y="9" width="24" height="21.375" viewBox="4 5 64 57" stroke-width="8"><path d="' . LOGO_SIGN . '"/></svg></svg>';
}
/** Le mot seul, de la couleur du texte. */
function logo_word(string $class = '', float $width = 8): string
{
    return '<svg class="trait ' . $class . '" viewBox="-1 1 273 86" stroke-width="' . $width . '" aria-hidden="true"><path d="' . LOGO_WORD . '"/></svg>';
}
/** Version longue : ANTA suivi de « immo », en Geist. */
function wordmark(string $class = ''): string
{
    return '<span class="wordmark ' . $class . '" role="img" aria-label="ANTA immo">' . logo_word('', 10) . '<span>immo</span></span>';
}
/** Le mot en grand, posé au bas des bandeaux bleus. */
function street(): string { return logo_word('street', 7); }
/** Le signe en très grand, pour la page d'entrée. */
function logo_roof(): string
{
    return '<svg class="trait big-sign" viewBox="4 5 64 57" stroke-width="5" aria-hidden="true"><path d="' . LOGO_SIGN . '"/></svg>';
}
/** Plaque émaillée : le numéro d'un logement. */
function plate(string $label, string $class = ''): string { return '<span class="plate ' . $class . '">' . e($label) . '</span>'; }

function icon(string $name): string
{
    static $paths = [
        'today' => '<path d="M4 11.5 12 5l8 6.5V19a1 1 0 0 1-1 1h-4v-5.5h-6V20H5a1 1 0 0 1-1-1z"/>',
        'building' => '<path d="M5 20V5.5A1.5 1.5 0 0 1 6.5 4h7A1.5 1.5 0 0 1 15 5.5V20M15 10h3a1 1 0 0 1 1 1v9M3 20h18M8.500 8h3M8.500 12h3M8.500 16h3"/>',
        'people' => '<circle cx="9" cy="8.500" r="3.500"/><path d="M3 19.500c.4-3.300 2.800-5 6-5s5.600 1.700 6 5M15.500 5.300a3.500 3.500 0 0 1 0 6.400M17.500 14.900c2 .6 3.200 2.200 3.500 4.600"/>',
        'money' => '<rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.600"/><path d="M6.500 9.500v5M17.500 9.500v5"/>',
        'request' => '<path d="M5 5h14a1 1 0 0 1 1 1v9.500a1 1 0 0 1-1 1h-7.500L7 20.500v-4H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1zM12 8.200v3.300M12 13.900v.1"/>',
        'works' => '<path d="M14.500 6.500a4 4 0 0 1 5-1.200l-2.700 2.700 1.200 2 2.700-.9a4 4 0 0 1-5.300 4L9 19.500A2.100 2.100 0 0 1 6 16.500l6.400-6.400a4 4 0 0 1 2.100-3.600z"/>',
        'expense' => '<path d="M6 3.500h12v17l-2.400-1.600L13.200 20.500 12 19.600l-1.200.9-2.400-1.600L6 20.500zM9 8.500h6M9 12.500h6"/>',
        'document' => '<path d="M6 4a1 1 0 0 1 1-1h7l4 4v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1zM14 3v4h4M9 12h6M9 16h6"/>',
        'news' => '<path d="M4 10v4h3l8 4.500v-13L7 10zM18 9.500a4 4 0 0 1 0 5M7.500 14l1 5.500h2.300l-.8-4"/>',
        'report' => '<path d="M4 20h16M6.500 20v-7M12 20V5M17.500 20v-10"/>',
        'team' => '<circle cx="12" cy="8" r="3.500"/><path d="M5 20c.5-4 3.200-6 7-6s6.500 2 7 6"/>',
        'settings' => '<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>',
        'history' => '<circle cx="12" cy="12" r="8"/><path d="M12 7.500V12l3 2"/>',
        'bell' => '<path d="M6.500 16.500V11a5.500 5.500 0 0 1 11 0v5.500l1.500 1.500H5zM10 20.500h4"/>',
        'search' => '<circle cx="11" cy="11" r="6"/><path d="m15.500 15.500 4.500 4.500"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'check' => '<path d="m5 12.500 4.500 4.500L19 7.500"/>',
        'close' => '<path d="m6 6 12 12M18 6 6 18"/>',
        'right' => '<path d="m9.500 5.500 6.500 6.500-6.500 6.500"/>',
        'left' => '<path d="M14.500 5.500 8 12l6.500 6.500"/>',
        'clock' => '<circle cx="12" cy="12" r="8"/><path d="M12 8v4.500h3.500"/>',
        'alert' => '<path d="M12 4 3 19.500h18zM12 10v4.500M12 17v.1"/>',
        'file' => '<path d="m8 12.500 5.500-5.500a3 3 0 0 1 4.300 4.300l-7.300 7.200a4.600 4.600 0 0 1-6.500-6.500L11 5"/>',
        'print' => '<path d="M7 9V4h10v5M7 17H4.500v-7a1 1 0 0 1 1-1h13a1 1 0 0 1 1 1v7H17M7 14h10v6H7z"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 3v2M12 19v2M3 12h2M19 12h2M5.6 5.6 7 7M17 17l1.4 1.4M5.6 18.4 7 17M17 7l1.4-1.4"/>',
        'moon' => '<path d="M19.5 14.5A8 8 0 0 1 9.500 4.500a8 8 0 1 0 10 10z"/>',
        'auto' => '<circle cx="12" cy="12" r="8"/><path d="M12 4a8 8 0 0 1 0 16z" fill="currentColor"/>',
        'mail' => '<rect x="3.500" y="6" width="17" height="12" rx="1.500"/><path d="m4 7 8 6 8-6"/>',
        'lock' => '<rect x="5" y="10.500" width="14" height="9.500" rx="1.500"/><path d="M8 10.500V8a4 4 0 0 1 8 0v2.500"/>',
        'out' => '<path d="M10 4H6a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h4M14 8l4 4-4 4M18 12H9"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="m11 12 8-8M16 7l2.500 2.500"/>',
        'share' => '<path d="M12 15V4M8 7.500 12 4l4 3.500M6 12H5v8h14v-8h-1"/>',
        'book' => '<path d="M5 4.500h10.500A2.500 2.500 0 0 1 18 7v13H7a2 2 0 0 1-2-2zM5 18a2 2 0 0 1 2-2h11M9 8.500h5M9 11.500h5"/>',
        'finger' => '<path d="M6 18.500c.7-1.900 1-4 1-6.500a5 5 0 0 1 10 0c0 2.600-.2 5-.9 7.500M12 12c0 3.500-.4 6.300-1.600 9M3.800 14.500c.2-.8.2-1.600.2-2.500a8 8 0 0 1 13.500-5.800M19.700 9.700c.2.8.3 1.500.3 2.300 0 1.500 0 3-.3 4.500"/>',
        'help' => '<circle cx="12" cy="12" r="8.500"/><path d="M9.700 9.700a2.400 2.400 0 1 1 3.500 2.200c-.8.4-1.200.9-1.200 1.800M12 16.300v.1"/>',
        'pen' => '<path d="m5 19 1-4L16 5l3 3L9 18zM13.500 7.500l3 3M4 21.500h16"/>',
        'offline' => '<path d="M3.500 9.500a13 13 0 0 1 4-2.500M11 6.100a13 13 0 0 1 9.500 3.400M6.500 13a8.500 8.500 0 0 1 3.500-2M15 11.500a8.500 8.500 0 0 1 2.500 1.500M9.500 16.500a4 4 0 0 1 5 0M12 19.500v.01M4 4l16 16"/>',
        'add-home' => '<rect x="4" y="4" width="16" height="16" rx="4"/><path d="M12 8.500v7M8.500 12h7"/>',
        'dots' => '<circle cx="12" cy="5.500" r="1.200"/><circle cx="12" cy="12" r="1.200"/><circle cx="12" cy="18.500" r="1.200"/>',
        'more' => '<path d="M5 7h14M5 12h14M5 17h8"/>',
        'swap' => '<path d="M5 8.500h13M15 5l3.500 3.500L15 12M19 15.500H6M9 12l-3.500 3.500L9 19"/>',
        'phone' => '<rect x="7" y="3" width="10" height="18" rx="2"/><path d="M11 17.5h2"/>',
        'down' => '<path d="M12 5v14M6.5 13.5 12 19l5.5-5.5"/>',
        'up' => '<path d="M12 19V5M6.5 10.5 12 5l5.5 5.5"/>',
        'drop' => '<path d="M12 3.500c3.500 4 6 7.100 6 10.300a6 6 0 0 1-12 0c0-3.200 2.500-6.300 6-10.300zM9 14a3 3 0 0 0 3 3"/>',
        'bolt' => '<path d="M13 3 5.500 13.500H12L11 21l7.500-10.500H12z"/>',
        'window' => '<path d="M5 20V11a7 7 0 0 1 14 0v9zM12 4v16M5 12.500h14M3.500 20h17"/>',
        'stairs' => '<path d="M3.500 19.500h4.500v-4h4.500v-4H17v-4h3.500"/>',
        'bank' => '<path d="M4 9.500 12 4l8 5.500zM6 10v7M10 10v7M14 10v7M18 10v7M4 20h16"/>',
        'card' => '<rect x="3" y="5.500" width="18" height="13" rx="2"/><path d="M3 10h18M6.500 15h4"/>',
        'camera' => '<path d="M4.500 7.500H8L9.500 5h5L16 7.500h3.500a1 1 0 0 1 1 1V18a1 1 0 0 1-1 1h-15a1 1 0 0 1-1-1V8.500a1 1 0 0 1 1-1z"/><circle cx="12" cy="13" r="3.500"/>',
        'mic' => '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5.500 11.500a6.500 6.500 0 0 0 13 0M12 18v3"/>',
        'stop' => '<rect x="6.500" y="6.500" width="11" height="11" rx="1.500"/>',
        'sound' => '<path d="M4 9.500v5h3.500L12 18.500v-13L7.500 9.500zM15.500 9a4.200 4.200 0 0 1 0 6M18 6.500a7.800 7.800 0 0 1 0 11"/>',
        'call' => '<path d="M6 4h3l1.500 4-2 1.500a11 11 0 0 0 6 6l1.500-2 4 1.500v3a2 2 0 0 1-2 2A14 14 0 0 1 4 6a2 2 0 0 1 2-2z"/>',
        'door' => '<path d="M6 20V10a6 6 0 0 1 12 0v10M3.500 20h17M14.500 13v1"/>',
    ];
    return '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}

// ── Libellés ──────────────────────────────────────────────────────────────
function labels(string $group): array
{
    return match ($group) {
        'role' => ['admin' => t('Administrateur'), 'owner' => t('Propriétaire'), 'manager' => t('Gestionnaire'), 'accountant' => t('Comptable'), 'caretaker' => t('Intendant'), 'technician' => t('Technicien'), 'tenant' => t('Locataire')],
        'rent' => ['paid' => t('Payé'), 'late' => t('En retard'), 'partial' => t('Payé en partie'), 'due' => t('À venir'), 'vacant' => t('Libre'), 'occupied' => t('Occupé'), 'works' => t('En travaux')],
        'payment' => ['pending' => t('À vérifier'), 'confirmed' => t('Confirmé'), 'rejected' => t('Refusé'), 'voided' => t('Annulé')],
        'method' => ['mobile_money' => t('Mobile Money'), 'transfer' => t('Virement'), 'cash' => t('Espèces'), 'cheque' => t('Chèque'), 'card' => t('Carte')],
        'request' => ['new' => t('Nouvelle'), 'in_progress' => t('En cours'), 'resolved' => t('Résolue')],
        'category' => ['water' => t('Eau et plomberie'), 'power' => t('Électricité'), 'building' => t('Murs, portes, fenêtres'), 'common' => t('Parties communes'), 'neighbours' => t('Voisinage'), 'billing' => t('Loyer et paiements'), 'other' => t('Autre')],
        'project' => ['planned' => t('À démarrer'), 'active' => t('En cours'), 'paused' => t('En pause'), 'done' => t('Terminé')],
        'expense' => ['pending' => t('À approuver'), 'approved' => t('À payer'), 'paid' => t('Payée'), 'rejected' => t('Refusée')],
        'expense_category' => ['repair' => t('Réparations'), 'utilities' => t('Eau et électricité'), 'cleaning' => t('Nettoyage'), 'security' => t('Gardiennage'), 'salary' => t('Salaires'), 'tax' => t('Taxes et impôts'), 'insurance' => t('Assurance'), 'other' => t('Autre')],
        'unit' => ['apartment' => t('Appartement'), 'studio' => t('Studio'), 'room' => t('Chambre'), 'house' => t('Maison'), 'shop' => t('Local commercial'), 'office' => t('Bureau')],
        'dossier' => ['sent' => t('En attente du locataire'), 'filled' => t('À vérifier'), 'approved' => t('À signer par le locataire'), 'signed' => t('Signé'), 'cancelled' => t('Annulé'), 'expired' => t('Lien expiré')],
        'id_type' => ['card' => t('Carte d’identité'), 'passport' => t('Passeport'), 'licence' => t('Permis de conduire'), 'resident' => t('Carte de séjour')],
        'account_kind' => ['bank' => t('Banque'), 'mobile' => t('Mobile Money'), 'cash' => t('Espèces')],
        'ledger' => ['rent' => t('Loyers'), 'income' => t('Autres recettes'), 'contribution' => t('Apport du propriétaire'), 'loan_in' => t('Emprunt reçu'), 'deposit_in' => t('Caution reçue')] + labels('expense_category')
            + ['management' => t('Frais de gestion'), 'bank' => t('Frais bancaires'), 'loan_out' => t('Remboursement d’emprunt'), 'deposit_out' => t('Caution rendue'), 'payout' => t('Versement au propriétaire'), 'transfer' => t('Virement entre comptes')],
        'remit' => ['done' => t('Versé et validé'), 'pending' => t('À valider'), 'missing' => t('À verser'), 'late' => t('En retard'), 'none' => t('Sans loyer'), 'approved' => t('Validé'), 'rejected' => t('Refusé')],
        'import' => ['draft' => t('À valider'), 'done' => t('Importé'), 'undone' => t('Annulé')],
        'ticket' => ['open' => t('Nouveau'), 'working' => t('En cours'), 'waiting' => t('Votre réponse attendue'), 'closed' => t('Réglé')],
        'topic' => ['login' => t('Connexion'), 'rent' => t('Loyers et paiements'), 'tenant' => t('Locataires et contrats'), 'books' => t('Comptabilité'), 'display' => t('Affichage ou lenteur'), 'idea' => t('Une idée'), 'other' => t('Autre')],
        default => [],
    };
}
function label(string $group, string $key): string { return labels($group)[$key] ?? $key; }

function badge(string $group, string $key): string
{
    $tone = ['paid' => 'ok', 'confirmed' => 'ok', 'resolved' => 'ok', 'done' => 'ok', 'late' => 'bad', 'rejected' => 'bad', 'voided' => 'bad', 'new' => 'warn',
        'pending' => 'warn', 'partial' => 'warn', 'approved' => 'info', 'in_progress' => 'info', 'active' => 'info',
        'sent' => 'calm', 'filled' => 'warn', 'signed' => 'ok', 'cancelled' => 'calm', 'expired' => 'bad', 'open' => 'warn', 'working' => 'info', 'waiting' => 'warn', 'closed' => 'ok', 'draft' => 'warn', 'undone' => 'calm', 'missing' => 'warn'][$key] ?? 'calm';
    $ico = ['ok' => 'check', 'bad' => 'alert', 'warn' => 'clock', 'info' => 'right', 'calm' => ''][$tone];
    return "<span class=\"badge is-$tone\">" . ($ico ? icon($ico) : '') . e(label($group, $key)) . '</span>';
}

// ── Formulaires ───────────────────────────────────────────────────────────
function csrf(): string { return '<input type="hidden" name="_csrf" value="' . e(Auth::csrf()) . '">'; }

/** Champ avec libellé toujours visible et aide reliée au champ. */
function field(string $label, string $name, string $value = '', array $o = []): string
{
    static $n = 0;
    $id = 'f' . ++$n . '-' . $name;
    $type = $o['type'] ?? 'text';
    $hint = $o['hint'] ?? '';
    $attrs = '';
    foreach ($o['attrs'] ?? [] as $k => $v) $attrs .= $v === true ? " $k" : " $k=\"" . e($v) . '"';
    if ($type === 'email' || $type === 'tel') $attrs .= ' autocapitalize="none" spellcheck="false"';
    if ($o['required'] ?? false) $attrs .= ' required';
    if ($hint) $attrs .= " aria-describedby=\"$id-h\"";
    $optional = ($o['required'] ?? false) || $type === 'search' ? '' : ' <span class="optional">' . t('facultatif') . '</span>';
    $control = match ($type) {
        'textarea' => "<textarea id=\"$id\" name=\"$name\" rows=\"" . ($o['rows'] ?? 4) . "\"$attrs>" . e($value) . '</textarea>',
        'select' => "<select id=\"$id\" name=\"$name\"$attrs>" . options($o['options'], $value) . '</select>',
        default => "<input id=\"$id\" name=\"$name\" type=\"$type\"" . ($type === 'file' || $type === 'password' ? '' : ' value="' . e($value) . '"') . "$attrs>",
    };
    if ($o['unit'] ?? '') $control = '<span class="with-unit">' . $control . '<span>' . e($o['unit']) . '</span></span>';
    return '<div class="field' . (($o['half'] ?? false) ? ' half' : '') . "\"><label for=\"$id\">" . e($label) . "$optional</label>$control" . ($hint ? "<p class=\"hint\" id=\"$id-h\">" . e($hint) . '</p>' : '') . '</div>';
}
function options(array $options, string|int|null $selected): string
{
    $h = '';
    foreach ($options as $k => $v) $h .= is_array($v) ? '<optgroup label="' . e($k) . '">' . options($v, $selected) . '</optgroup>' : '<option value="' . e($k) . '"' . ((string) $k === (string) $selected ? ' selected' : '') . '>' . e($v) . '</option>';
    return $h;
}
function money_field(string $label, string $name, int $value, string $country, array $o = []): string
{
    return field($label, $name, $value ? money($value, $country, false) : '', $o + ['unit' => Countries::get($country)['symbol'], 'attrs' => ['inputmode' => 'decimal', 'autocomplete' => 'off']]);
}
function file_field(string $label, string $name, string $hint = ''): string
{
    return field($label, $name, '', ['type' => 'file', 'hint' => $hint ?: t('Photo ou PDF, 8 Mo au maximum.'), 'attrs' => ['data-shot' => t('Prendre une photo ou choisir un fichier'), 'data-change' => t('Changer'), 'accept' => 'image/jpeg,image/png,image/webp,application/pdf']]);
}
/** Deux à cinq choix : toujours visibles, jamais cachés dans une liste. */
function choices(string $legend, string $name, array $options, string $selected = ''): string
{
    $h = '<fieldset class="field choices"><legend>' . e($legend) . '</legend>';
    foreach ($options as $k => $v) $h .= '<label><input type="radio" name="' . $name . '" value="' . e($k) . '" required' . ((string) $k === $selected ? ' checked' : '') . '><span>' . e($v) . '</span></label>';
    return $h . '</fieldset>';
}
/** Choix en images : un dessin et un mot par case, pour choisir sans avoir à lire une liste. */
function tiles(string $legend, string $name, array $options, array $icons, string $selected = ''): string
{
    $h = '<fieldset class="field tiles"><legend>' . e($legend) . '</legend>';
    foreach ($options as $k => $v) $h .= '<label><input type="radio" name="' . $name . '" value="' . e($k) . '" required' . ((string) $k === $selected ? ' checked' : '') . '><span>' . icon($icons[$k] ?? 'help') . '<b>' . e($v) . '</b></span></label>';
    return $h . '</fieldset>';
}
const CATEGORY_ICONS = ['water' => 'drop', 'power' => 'bolt', 'building' => 'window', 'common' => 'stairs', 'neighbours' => 'people', 'billing' => 'money', 'other' => 'help'];
const METHOD_ICONS = ['mobile_money' => 'phone', 'transfer' => 'bank', 'cash' => 'money', 'cheque' => 'document', 'card' => 'card'];
/** Message vocal : enregistré dans la page, pour dire au lieu d'écrire. Le bloc reste caché si l'appareil ne sait pas enregistrer. */
function voice_field(): string
{
    return '<div class="field voice" data-voice hidden data-stop="' . e(t('Arrêter')) . '" data-denied="' . e(t('Le micro est bloqué. Autorisez-le dans votre navigateur, ou écrivez votre message.')) . '"><span class="voice-label">' . t('Message vocal') . ' <span class="optional">' . t('facultatif') . '</span></span>'
        . '<button type="button" class="btn big voice-btn" data-record>' . icon('mic') . icon('stop') . '<span>' . t('Parler au lieu d’écrire') . '</span></button>'
        . '<div class="voice-done" hidden><audio controls></audio><button type="button" class="btn small" data-erase>' . icon('close') . t('Effacer') . '</button></div>'
        . '<p class="hint" role="status">' . t('Deux minutes au maximum. L’autre personne pourra vous écouter.') . '</p><input type="file" name="voice" accept="audio/*" hidden tabindex="-1" aria-hidden="true"></div>';
}
/** Lecture à voix haute de la page ou de la fenêtre ouverte, par la voix de l'appareil. */
function listen(string $class = ''): string
{
    return '<button type="button" class="listen ' . $class . '" data-listen aria-pressed="false" hidden data-on="' . e(t('Arrêter')) . '" data-off="' . e(t('Écouter')) . '" title="' . e(t('Lire la page à voix haute')) . '">' . icon('sound') . icon('stop') . '<span>' . t('Écouter') . '</span></button>';
}
/** $ask : question posée avant l'envoi, seulement si la case a changé. */
function checkbox(string $label, string $name, bool $checked = false, string $value = '1', bool $required = false, string $ask = ''): string
{
    return '<label class="check"><input type="checkbox" name="' . $name . '" value="' . e($value) . '"' . ($checked ? ' checked' : '') . ($required ? ' required' : '') . ($ask ? ' data-ask="' . e($ask) . '"' : '') . '><span>' . $label . '</span></label>';
}
/** Petit formulaire à un seul bouton. */
function action(string $url, string $label, string $class = '', array $hidden = [], string $ico = '', string $confirm = ''): string
{
    $h = '<form method="post" action="' . e($url) . '" data-ajax' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . ' class="inline">' . csrf();
    foreach ($hidden as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    return $h . '<button class="btn ' . $class . '">' . ($ico ? icon($ico) : '') . e($label) . '</button></form>';
}
function opener(string $dialog, string $label, string $class = '', string $ico = ''): string
{
    return '<button type="button" class="btn ' . $class . '" command="show-modal" commandfor="' . $dialog . '">' . ($ico ? icon($ico) : '') . e($label) . '</button>';
}
function dialog(string $id, string $title, string $body): string
{
    return '<dialog id="' . $id . '" aria-labelledby="' . $id . '-t" class="sheet"><header><h1 id="' . $id . '-t" tabindex="-1" autofocus>' . e($title) . '</h1>' . listen('bare') . '<button type="button" class="icon-btn" command="close" commandfor="' . $id . '" aria-label="' . t('Fermer') . '">' . icon('close') . '</button></header><div class="sheet-body">' . $body . '</div></dialog>';
}
function dialog_form(string $id, string $title, string $action, string $fields, string $submit, bool $files = false): string
{
    return dialog($id, $title, '<form method="post" action="' . e($action) . '" data-ajax' . ($files ? ' enctype="multipart/form-data"' : '') . '>' . csrf() . '<div class="fields">' . $fields . '</div><footer><button class="btn primary">' . e($submit) . '</button></footer></form>');
}

// ── Éléments de page ──────────────────────────────────────────────────────
function heading(string $title, string $intro = '', string $actions = '', ?array $back = null): string
{
    return '<header class="page-head">' . ($back ? '<a class="back" href="' . e($back[0]) . '">' . icon('left') . e($back[1]) . '</a>' : '')
        . '<div><h1>' . e($title) . '</h1>' . ($intro !== '' ? '<p>' . e($intro) . '</p>' : '') . '</div>' . ($actions ? '<div class="actions">' . $actions . '</div>' : '') . '</header>';
}
/** Bandeau d'accueil, avec le mot ANTA en grand. */
function hero(string $title, string $intro = '', string $actions = ''): string
{
    return '<header class="hero"><div><h1>' . e($title) . '</h1>' . ($intro !== '' ? '<p>' . e($intro) . '</p>' : '') . '</div>' . ($actions ? '<div class="actions">' . $actions . '</div>' : '') . street() . '</header>';
}
function blank(string $title, string $text, string $action = ''): string
{
    return '<div class="blank">' . icon('door') . '<h2>' . e($title) . '</h2><p>' . e($text) . '</p>' . $action . '</div>';
}
function tabs(array $tabs, string $current): string
{
    $h = '<nav class="tabs" aria-label="' . t('Filtrer') . '">';
    foreach ($tabs as $href => [$key, $text]) $h .= '<a href="' . e($href) . '"' . ($key === $current ? ' aria-current="page"' : '') . '>' . e($text) . '</a>';
    return $h . '</nav>';
}
/** Texte saisi par une personne : jamais interprété, seulement mis en paragraphes. */
function prose(?string $text): string { return '<p>' . preg_replace('/\R{2,}/', '</p><p>', preg_replace('/(?<!\n)\n(?!\n)/', '<br>', str_replace("\r", '', e($text)))) . '</p>'; }

/** Documents : « ## Titre » pour un article, « - » pour une liste. */
function document_html(string $body): string
{
    $h = '';
    foreach (preg_split('/\R{2,}/', trim(str_replace("\r", '', $body))) as $block) {
        if (str_starts_with($block, '## ')) {
            [$title, $rest] = array_pad(explode("\n", substr($block, 3), 2), 2, '');
            $h .= '<h2>' . e($title) . '</h2>';
            $block = $rest;
        }
        if ($block === '') continue;
        $lines = explode("\n", $block);
        if (!array_filter($lines, static fn($l) => !str_starts_with($l, '- '))) $h .= '<ul>' . implode('', array_map(static fn($l) => '<li>' . e(substr($l, 2)) . '</li>', $lines)) . '</ul>';
        else $h .= '<p>' . nl2br(e($block), false) . '</p>';
    }
    return $h;
}
function attachment(?array $file): string
{
    if ($file && str_starts_with($file['mime'] ?? '', 'audio/')) return '<audio class="voice-play" controls preload="metadata" src="/fichiers/' . $file['id'] . '" aria-label="' . e(t('Message vocal')) . '"></audio>';
    return $file ? '<a class="attachment" href="/fichiers/' . $file['id'] . '" target="_blank" rel="noopener">' . icon('file') . e($file['original_name']) . '</a>' : '';
}
function whatsapp(?string $phone, string $text): string
{
    return $phone ? 'https://wa.me/' . ltrim($phone, '+') . '?text=' . rawurlencode($text) : '';
}

/**
 * Façade : chaque fenêtre est un logement, chaque ligne un étage.
 * L'état se lit par la couleur et le texte.
 */
function facade(array $units, string $name): string
{
    $floors = [];
    foreach ($units as $u) $floors[(int) $u['floor']][] = $u;
    krsort($floors);
    // Autant de colonnes que l'étage le plus long : les fenêtres restent alignées.
    $cols = max(array_map('count', $floors ?: [[]]));
    $h = '<div class="facade"><div class="roof" aria-hidden="true"></div><div class="floors' . ($cols < 5 ? ' cols-' . $cols : '') . '">';
    foreach ($floors as $floor => $row) {
        $h .= '<div class="floor"><span class="floor-no">' . ($floor === 0 ? t('RDC') : e($floor)) . '</span><ul>';
        foreach ($row as $u) {
            $text = label('rent', $u['state']);
            $h .= '<li><a class="window is-' . $u['state'] . '" href="/logements/' . $u['id'] . '" title="' . e($u['label'] . ' · ' . $text . ($u['tenant'] ? ' · ' . $u['tenant'] : '')) . '"><b>' . e($u['label']) . '</b><span>' . e($text) . '</span></a></li>';
        }
        $h .= '</ul></div>';
    }
    return '<figure class="facade-wrap" aria-label="' . e($name) . '">' . $h . '</div></div></figure>';
}
