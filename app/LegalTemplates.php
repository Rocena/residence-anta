<?php
declare(strict_types=1);

/**
 * Modèles de documents locatifs, en français et en anglais.
 * Ce sont des bases de travail : les parties entre crochets restent à compléter,
 * et chaque modèle doit être validé par un juriste du pays avant un usage réel.
 */
final class LegalTemplates
{
    /** type => [titre, description] */
    public static function types(?string $country = null): array
    {
        $all = [
            'lease' => [t('Contrat de bail d’habitation'), t('Le contrat principal entre le bailleur et le locataire.')],
            'inventory_in' => [t('État des lieux d’entrée'), t('À remplir ensemble, le jour de la remise des clés.')],
            'inventory_out' => [t('État des lieux de sortie'), t('À comparer avec celui de l’entrée.')],
            'deposit_receipt' => [t('Reçu de caution'), t('Prouve que la caution a été versée.')],
            'deposit_return' => [t('Solde de la caution'), t('Détaille ce qui est rendu et ce qui est retenu.')],
            'rules' => [t('Règlement intérieur'), t('Les règles de vie dans l’immeuble.')],
            'guarantee' => [t('Engagement de garant'), t('Une autre personne se porte garante du loyer.')],
            'formal_notice' => [t('Mise en demeure de payer'), t('Dernier rappel écrit avant une procédure.')],
            'payment_plan' => [t('Échéancier de paiement'), t('Un accord pour régler un retard en plusieurs fois.')],
            'notice_landlord' => [t('Congé donné par le bailleur'), t('Le bailleur met fin au bail.')],
            'notice_tenant' => [t('Congé donné par le locataire'), t('Le locataire annonce son départ.')],
            'mandate' => [t('Mandat de gestion'), t('Le propriétaire vous confie la gestion du logement.')],
        ];
        if ($country === null || $country === 'GH') $all['rent_card'] = [t('Rent card (Ghana)'), t('Remise au locataire au Ghana, avec les paiements inscrits.')];
        return $all;
    }

    public static function build(string $type, array $l): string
    {
        $en = locale() === 'en';
        $m = static fn(int $v): string => money($v, $l['country']);
        $v = [
            '{landlord}' => $l['landlord_name'] ?: (setting('company_name') ?: '[' . ($en ? 'landlord name' : 'nom du bailleur') . ']'),
            '{landlord_contact}' => $l['landlord_contact'] ?: '[' . ($en ? 'landlord address and phone' : 'adresse et téléphone du bailleur') . ']',
            '{agent}' => setting('company_name') ?: '[' . ($en ? 'managing agent' : 'gestionnaire') . ']',
            '{tenant}' => $l['tenant'],
            '{tenant_contact}' => implode(', ', array_filter([$l['identity'] ?? null, $l['phone'], $l['email']])),
            '{unit}' => $l['label'], '{unit_type}' => mb_strtolower(label('unit', $l['unit_type'])),
            '{property}' => $l['property'], '{address}' => $l['address'] . ', ' . $l['city'] . ', ' . Countries::name($l['country']), '{city}' => $l['city'],
            '{law}' => Countries::law($l['country']),
            '{start}' => fdate($l['start_date']), '{end}' => $l['end_date'] ? fdate($l['end_date']) : '[' . ($en ? 'end date or “open-ended”' : 'date de fin ou « durée indéterminée »') . ']',
            '{rent}' => $m($l['rent']), '{charges}' => $m($l['charges']), '{total}' => $m($l['rent'] + $l['charges']), '{deposit}' => $m($l['deposit']),
            '{due_day}' => (string) $l['due_day'], '{payment}' => $l['payment_info'] ?: '[' . ($en ? 'how and where to pay' : 'comment et où payer') . ']',
            '{today}' => fdate(date('Y-m-d')), '{left}' => $l['left_on'] ? fdate($l['left_on']) : '[' . ($en ? 'date keys returned' : 'date de remise des clés') . ']',
            '{balance}' => $m(Rent::balance($l['id'])), '{arrears}' => self::arrears($l),
            '{receipts}' => self::paid($l),
        ];
        return strtr(($en ? self::en($type) : self::fr($type)) . self::signatures($type, $en), $v);
    }

    private static function arrears(array $l): string
    {
        $lines = [];
        foreach (Rent::query('r.lease_id=? AND r.due_date < ?', [$l['id'], date('Y-m-d')], 'ORDER BY r.period') as $r) {
            if ($r['paid'] < $r['amount']) $lines[] = '- ' . fmonth($r['period']) . ' : ' . money($r['amount'] - (int) $r['paid'], $l['country']);
        }
        return $lines ? implode("\n", $lines) : '- [' . (locale() === 'en' ? 'months and amounts due' : 'mois et montants dus') . ']';
    }
    private static function paid(array $l): string
    {
        $rows = Db::all("SELECT y.paid_on, y.amount, k.number FROM payments y JOIN receipts k ON k.payment_id=y.id WHERE y.lease_id=? AND y.status='confirmed' ORDER BY y.paid_on", [$l['id']]);
        return $rows ? implode("\n", array_map(static fn($r) => '- ' . fdate($r['paid_on']) . ' : ' . money($r['amount'], $l['country']) . ' (' . $r['number'] . ')', $rows)) : '- ' . (locale() === 'en' ? 'No payment recorded yet.' : 'Aucun paiement enregistré.');
    }

    private static function signatures(string $type, bool $en): string
    {
        if ($type === 'rules') return $en ? "\n\nIssued in {city}, {today}." : "\n\nFait à {city}, le {today}.";
        $who = match ($type) {
            'notice_tenant' => $en ? 'The tenant, {tenant}' : 'Le locataire, {tenant}',
            'formal_notice', 'notice_landlord', 'deposit_receipt' => $en ? 'For the landlord, {landlord}' : 'Pour le bailleur, {landlord}',
            'guarantee' => $en ? "The guarantor\n\nThe landlord, {landlord}\n\nThe tenant, {tenant}" : "Le garant (« lu et approuvé »)\n\nLe bailleur, {landlord}\n\nLe locataire, {tenant}",
            'mandate' => $en ? "The owner, {landlord}\n\nThe agent, {agent}" : "Le propriétaire, {landlord}\n\nLe gestionnaire, {agent}",
            default => $en ? "The landlord, {landlord}\n\nThe tenant, {tenant}" : "Le bailleur, {landlord}\n\nLe locataire, {tenant} (« lu et approuvé »)",
        };
        return ($en ? "\n\n## Signatures\nSigned in {city}, {today}.\n\n" : "\n\n## Signatures\nFait à {city}, le {today}.\n\n") . $who;
    }

    private static function fr(string $type): string
    {
        $rooms = "## Pièce par pièce\n- Entrée : [état des murs, sol, porte]\n- Séjour : [état des murs, sol, fenêtres, prises]\n- Cuisine : [évier, robinet, meubles]\n- Chambre(s) : [état des murs, sol, fenêtres]\n- Salle d’eau et toilettes : [robinets, évacuation, carrelage]\n\n## Compteurs\n- Électricité : [relevé]\n- Eau : [relevé]\n\n## Clés\n[nombre et type de clés]\n\n## Remarques\n[remarques du locataire et du bailleur]";
        return match ($type) {
            'lease' => "Entre {landlord}, bailleur, {landlord_contact}, et {tenant}, locataire, {tenant_contact}, il est convenu ce qui suit.\n\n## 1. Logement loué\nLe bailleur loue au locataire le logement {unit} ({unit_type}), dans « {property} », {address}. Le logement sert uniquement d’habitation.\n\n## 2. Durée\nLe bail commence le {start} et se termine : {end}. Les conditions de renouvellement sont celles prévues par la loi : {law}.\n\n## 3. Loyer et charges\nLe loyer est de {rent} par mois, plus {charges} de charges, soit {total}. Il se paie au plus tard le {due_day} de chaque mois.\n\nMoyens de paiement : {payment}\n\nUne quittance est remise gratuitement après chaque paiement complet.\n\n## 4. Révision du loyer\nLe loyer ne peut changer que par accord écrit ou dans les cas prévus par la loi. [préciser la règle de révision]\n\n## 5. Caution\nLe locataire verse une caution de {deposit}. Elle est rendue après l’état des lieux de sortie, dans un délai de [délai], moins les sommes dues et les réparations justifiées par des factures.\n\n## 6. Obligations du bailleur\n- Remettre un logement propre, sûr et en bon état.\n- Faire les grosses réparations et entretenir l’immeuble.\n- Laisser le locataire vivre tranquillement et le prévenir avant toute visite.\n- Remettre une quittance pour chaque paiement.\n\n## 7. Obligations du locataire\n- Payer le loyer et les charges à la date prévue.\n- Entretenir le logement et signaler vite tout problème.\n- Respecter le voisinage et le règlement intérieur.\n- Ne pas sous-louer ni faire de travaux importants sans accord écrit.\n\n## 8. État des lieux\nUn état des lieux est fait ensemble à l’entrée et à la sortie. Les deux documents sont joints au bail.\n\n## 9. Fin du bail\nChaque partie peut mettre fin au bail par écrit, dans le respect du préavis légal de [durée du préavis]. Le loyer reste dû pendant le préavis.\n\n## 10. Retard de paiement\nEn cas de retard, le bailleur envoie d’abord un rappel, puis une mise en demeure. Seul un juge peut ordonner l’expulsion.\n\n## 11. Données personnelles\nLes informations du locataire servent uniquement à gérer ce bail. Il peut les consulter, les corriger ou demander leur suppression, dans les limites de la loi.\n\n## 12. Litiges et droit applicable\nLes parties cherchent d’abord un accord amiable. À défaut, le tribunal du lieu du logement est compétent. Textes applicables : {law}.\n\n## Annexes\n- État des lieux d’entrée\n- Règlement intérieur\n- [pièces d’identité et autres annexes]",
            'inventory_in' => "Logement {unit}, « {property} », {address}. Entrée le {start}.\n\nCet état des lieux est établi en présence de {landlord} ou de son représentant et de {tenant}.\n\n$rooms",
            'inventory_out' => "Logement {unit}, « {property} », {address}. Sortie le {left}.\n\nCet état des lieux est établi en présence de {landlord} ou de son représentant et de {tenant}. Il se compare à celui de l’entrée du {start}.\n\n$rooms\n\n## Nouvelle adresse du locataire\n[adresse où envoyer le solde de la caution]",
            'deposit_receipt' => "{landlord} reconnaît avoir reçu de {tenant} la somme de {deposit}, versée comme caution pour le logement {unit}, « {property} », {address}.\n\nDate de réception : [date]. Moyen de paiement : [moyen].\n\nCette somme n’est pas un loyer. Elle est rendue à la fin du bail, moins les sommes dues et les réparations justifiées.",
            'deposit_return' => "Logement {unit}, « {property} », {address}. Clés rendues le {left}.\n\n## Décompte\n- Caution versée : {deposit}\n- Loyers et charges restant dus : {balance}\n- Réparations justifiées : [montant et liste des factures]\n- Somme rendue au locataire : [montant]\n\nLes justificatifs des retenues sont joints. La somme est versée le [date], par [moyen de paiement].",
            'rules' => "Ce règlement s’applique à tous les occupants et visiteurs de « {property} », {address}.\n\n## Tranquillité\n- Pas de bruit gênant entre [22 h] et [6 h].\n- Prévenir les voisins avant une fête ou des travaux.\n\n## Parties communes\n- Garder les couloirs, escaliers et sorties dégagés.\n- Jeter les ordures aux endroits et heures prévus : [lieu et horaires].\n\n## Sécurité\n- Fermer les portes d’entrée et ne pas prêter les clés.\n- Ne pas stocker de produits dangereux. Les bouteilles de gaz restent dans un endroit aéré.\n- Signaler tout de suite une fuite, une panne ou un danger.\n\n## Eau et électricité\n- Fermer les robinets et signaler les fuites.\n- Ne pas modifier l’installation électrique.\n\n## Véhicules et animaux\n[règles de stationnement et d’accueil des animaux]\n\n## Contact\n{agent}",
            'guarantee' => "Je soussigné(e) [nom, date de naissance et adresse du garant] me porte garant(e) de {tenant}, locataire du logement {unit}, « {property} », {address}.\n\n## Montant garanti\nLe loyer est de {total} par mois, charges comprises. Mon engagement couvre les loyers, charges et réparations dus par le locataire, jusqu’à un maximum de [montant maximal].\n\n## Durée\nMon engagement commence le {start} et prend fin le [date de fin].\n\n## Ce que j’ai compris\nSi le locataire ne paie pas, le bailleur peut me demander de payer à sa place, après m’avoir prévenu(e) par écrit. J’ai reçu une copie du bail.",
            'formal_notice' => "À l’attention de {tenant}, logement {unit}, « {property} », {address}.\n\nMalgré nos rappels, les sommes suivantes restent à régler :\n\n{arrears}\n\nTotal dû : {balance}.\n\nNous vous demandons de régler ce montant avant le [date limite]. Moyens de paiement : {payment}\n\nSi vous avez une difficulté, contactez-nous avant cette date : un échéancier est possible. Sans réponse, nous saisirons l’autorité ou le tribunal compétent. Textes applicables : {law}.\n\nCette lettre vaut mise en demeure. Si vous avez déjà payé, envoyez-nous simplement la preuve.\n\nMode d’envoi : [remise en main propre, huissier ou courrier recommandé]",
            'payment_plan' => "{landlord} et {tenant} conviennent de régler en plusieurs fois le retard de loyer du logement {unit}, « {property} ».\n\n## Somme due\n{arrears}\n\nTotal : {balance}.\n\n## Paiements prévus\n- [date] : [montant]\n- [date] : [montant]\n- [date] : [montant]\n\n## Règles\n- Le loyer courant de {total} continue d’être payé normalement.\n- Tant que l’échéancier est respecté, le bailleur n’engage pas de procédure.\n- Si une échéance n’est pas payée, le bailleur prévient le locataire par écrit. Sans paiement sous [nombre] jours, l’accord prend fin.",
            'notice_landlord' => "À l’attention de {tenant}, logement {unit}, « {property} », {address}.\n\nNous vous informons que nous mettons fin au bail commencé le {start}.\n\n## Motif\n[motif prévu par la loi]\n\n## Date de départ\nLe préavis est de [durée du préavis]. Le logement devra être libre le [date].\n\nLe loyer reste dû jusqu’à cette date. Nous vous proposerons un rendez-vous pour l’état des lieux et la remise des clés.\n\nTextes applicables : {law}.\n\nMode d’envoi : [huissier ou autre forme exigée par la loi]",
            'notice_tenant' => "À l’attention de {landlord}, {landlord_contact}.\n\nJe soussigné(e), {tenant}, locataire du logement {unit}, « {property} », {address}, vous informe que je mets fin au bail commencé le {start}.\n\nJe respecte un préavis de [durée du préavis] et quitterai le logement le [date].\n\nMerci de me proposer un rendez-vous pour l’état des lieux de sortie. La caution de {deposit} pourra m’être rendue par [moyen de paiement].",
            'mandate' => "{landlord}, propriétaire, {landlord_contact}, confie à {agent} la gestion du logement {unit}, « {property} », {address}.\n\n## Missions\n- Chercher des locataires et préparer les baux.\n- Encaisser les loyers et remettre les quittances.\n- Faire faire l’entretien courant, jusqu’à [montant] par intervention sans accord préalable.\n- Suivre les retards et les demandes des locataires.\n- Rendre des comptes chaque [mois ou trimestre].\n\n## Rémunération\n[pourcentage ou montant], payable [fréquence].\n\n## Versement au propriétaire\nLes sommes encaissées, moins la rémunération et les dépenses justifiées, sont versées avant le [jour] de chaque mois.\n\n## Durée\nLe mandat commence le [date] pour une durée de [durée]. Chaque partie peut y mettre fin par écrit avec un préavis de [durée du préavis].\n\n## Droit applicable\n{law}.",
            'rent_card' => "Carte remise au locataire en application du {law}.\n\n- Bailleur : {landlord}, {landlord_contact}\n- Locataire : {tenant}, {tenant_contact}\n- Logement : {unit}, « {property} », {address}\n- Début de la location : {start}\n- Loyer mensuel : {rent}\n- Avance versée : [montant et nombre de mois]\n- Caution : {deposit}\n\n## Paiements reçus\n{receipts}",
            default => throw new InvalidArgumentException($type),
        };
    }

    private static function en(string $type): string
    {
        $rooms = "## Room by room\n- Entrance: [walls, floor, door]\n- Living room: [walls, floor, windows, sockets]\n- Kitchen: [sink, tap, units]\n- Bedroom(s): [walls, floor, windows]\n- Bathroom and toilet: [taps, drains, tiles]\n\n## Meters\n- Electricity: [reading]\n- Water: [reading]\n\n## Keys\n[number and type of keys]\n\n## Remarks\n[remarks from tenant and landlord]";
        return match ($type) {
            'lease' => "This agreement is made between {landlord}, the landlord, {landlord_contact}, and {tenant}, the tenant, {tenant_contact}.\n\n## 1. The home\nThe landlord lets to the tenant unit {unit} ({unit_type}), at “{property}”, {address}. It is to be used as a home only.\n\n## 2. Term\nThe tenancy starts on {start} and ends: {end}. Renewal follows the applicable law: {law}.\n\n## 3. Rent and service charges\nThe rent is {rent} per month plus {charges} in service charges, {total} in all. It is due by day {due_day} of each month.\n\nHow to pay: {payment}\n\nA receipt is given free of charge after every payment.\n\n## 4. Rent review\nThe rent may change only by written agreement or where the law allows it. [state the review rule]\n\n## 5. Advance rent and deposit\nAdvance rent paid: [amount and number of months]. Deposit: {deposit}. The deposit is returned after the final inspection, within [period], less any sums owed and repairs supported by invoices.\n\n## 6. The landlord agrees to\n- Hand over a clean, safe home in good repair.\n- Carry out major repairs and maintain the building.\n- Let the tenant live undisturbed and give notice before any visit.\n- Give a receipt for every payment.\n\n## 7. The tenant agrees to\n- Pay rent and service charges on time.\n- Look after the home and report problems quickly.\n- Respect neighbours and the house rules.\n- Not sublet or make major alterations without written consent.\n\n## 8. Inventory\nBoth parties complete an inventory together at move-in and move-out. Both are attached to this agreement.\n\n## 9. Ending the tenancy\nEither party may end the tenancy in writing, giving the legal notice of [notice period]. Rent remains due during the notice period.\n\n## 10. Late payment\nIf rent is late, the landlord first sends a reminder, then a formal demand. Eviction requires a decision from the competent authority or court.\n\n## 11. Personal data\nThe tenant’s information is used only to manage this tenancy. The tenant may view it, correct it or ask for its deletion, within the limits of the law.\n\n## 12. Disputes and governing law\nThe parties first try to agree. Failing that, the competent authority or court where the home is located decides. Governing law: {law}.\n\n## Attachments\n- Move-in inventory\n- House rules\n- [identity documents and other attachments]",
            'inventory_in' => "Unit {unit}, “{property}”, {address}. Move-in on {start}.\n\nCompleted in the presence of {landlord} or their representative and {tenant}.\n\n$rooms",
            'inventory_out' => "Unit {unit}, “{property}”, {address}. Move-out on {left}.\n\nCompleted in the presence of {landlord} or their representative and {tenant}, and compared with the move-in inventory of {start}.\n\n$rooms\n\n## Tenant’s new address\n[address for returning the deposit]",
            'deposit_receipt' => "{landlord} confirms receiving {deposit} from {tenant} as the deposit for unit {unit}, “{property}”, {address}.\n\nDate received: [date]. Payment method: [method].\n\nThis sum is not rent. It is returned at the end of the tenancy, less any sums owed and documented repairs.",
            'deposit_return' => "Unit {unit}, “{property}”, {address}. Keys returned on {left}.\n\n## Statement\n- Deposit paid: {deposit}\n- Rent and charges still owed: {balance}\n- Documented repairs: [amount and list of invoices]\n- Amount returned to the tenant: [amount]\n\nInvoices for any deduction are attached. The amount is paid on [date] by [payment method].",
            'rules' => "These rules apply to everyone living in or visiting “{property}”, {address}.\n\n## Quiet\n- No disturbing noise between [10 pm] and [6 am].\n- Tell neighbours before a party or building work.\n\n## Shared areas\n- Keep corridors, stairs and exits clear.\n- Leave rubbish at the agreed place and time: [place and times].\n\n## Safety\n- Close entrance doors and do not lend keys.\n- Do not store dangerous products. Keep gas cylinders in a ventilated place.\n- Report leaks, faults or hazards straight away.\n\n## Water and electricity\n- Turn off taps and report leaks.\n- Do not alter the electrical installation.\n\n## Vehicles and pets\n[parking and pet rules]\n\n## Contact\n{agent}",
            'guarantee' => "I, [guarantor’s name, date of birth and address], guarantee the obligations of {tenant}, tenant of unit {unit}, “{property}”, {address}.\n\n## Amount guaranteed\nThe rent is {total} per month including service charges. I guarantee rent, charges and repairs owed by the tenant, up to a maximum of [maximum amount].\n\n## Duration\nThis guarantee starts on {start} and ends on [end date].\n\n## What I understand\nIf the tenant does not pay, the landlord may ask me to pay instead after notifying me in writing. I have received a copy of the tenancy agreement.",
            'formal_notice' => "To {tenant}, unit {unit}, “{property}”, {address}.\n\nDespite our reminders, the following amounts are still unpaid:\n\n{arrears}\n\nTotal due: {balance}.\n\nPlease pay this amount before [deadline]. How to pay: {payment}\n\nIf you are in difficulty, contact us before that date: a payment plan is possible. Without a reply, we will refer the matter to the competent authority or court. Governing law: {law}.\n\nThis letter is a formal demand for payment. If you have already paid, simply send us the proof.\n\nDelivery method: [by hand, bailiff or registered post]",
            'payment_plan' => "{landlord} and {tenant} agree that the rent arrears for unit {unit}, “{property}”, will be paid in instalments.\n\n## Amount owed\n{arrears}\n\nTotal: {balance}.\n\n## Instalments\n- [date]: [amount]\n- [date]: [amount]\n- [date]: [amount]\n\n## Terms\n- Current rent of {total} continues to be paid as normal.\n- While the plan is respected, the landlord takes no legal action.\n- If an instalment is missed, the landlord notifies the tenant in writing. Without payment within [number] days, this agreement ends.",
            'notice_landlord' => "To {tenant}, unit {unit}, “{property}”, {address}.\n\nWe are giving notice to end the tenancy that started on {start}.\n\n## Reason\n[ground provided by law]\n\n## Leaving date\nThe notice period is [notice period]. The home must be vacated by [date].\n\nRent remains due until that date. We will arrange an appointment for the inspection and return of keys.\n\nGoverning law: {law}.\n\nDelivery method: [method required by law]",
            'notice_tenant' => "To {landlord}, {landlord_contact}.\n\nI, {tenant}, tenant of unit {unit}, “{property}”, {address}, give notice to end the tenancy that started on {start}.\n\nI am giving [notice period] and will leave the home on [date].\n\nPlease suggest an appointment for the final inspection. The deposit of {deposit} can be returned to me by [payment method].",
            'mandate' => "{landlord}, the owner, {landlord_contact}, appoints {agent} to manage unit {unit}, “{property}”, {address}.\n\n## Services\n- Find tenants and prepare tenancy agreements.\n- Collect rent and issue receipts.\n- Arrange routine maintenance, up to [amount] per job without prior approval.\n- Follow up late payments and tenant requests.\n- Report every [month or quarter].\n\n## Fee\n[percentage or amount], payable [frequency].\n\n## Payment to the owner\nSums collected, less the fee and documented expenses, are paid before day [day] of each month.\n\n## Term\nThis mandate starts on [date] for [duration]. Either party may end it in writing with [notice period].\n\n## Governing law\n{law}.",
            'rent_card' => "Issued to the tenant under the {law}.\n\n- Landlord: {landlord}, {landlord_contact}\n- Tenant: {tenant}, {tenant_contact}\n- Premises: {unit}, “{property}”, {address}\n- Tenancy started: {start}\n- Monthly rent: {rent}\n- Advance paid: [amount and number of months]\n- Deposit: {deposit}\n\n## Payments received\n{receipts}",
            default => throw new InvalidArgumentException($type),
        };
    }
}
