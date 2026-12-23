<?php
declare(strict_types=1);

/**
 * Pays gérés : devise, indicatif et repères juridiques.
 * Les repères sont des rappels non bloquants, tirés d'une recherche documentaire de décembre 2026 (sources secondaires).
 * Ils doivent être validés par un juriste local ; « confirmed » vaut false quand les sources se contredisent.
 */
final class Countries
{
    private const LIST = [
        'SN' => [
            'fr' => 'Sénégal', 'en' => 'Senegal', 'symbol' => 'FCFA', 'decimals' => 0, 'dial' => '+221', 'locale' => 'fr',
            'deposit_months' => 2, 'deposit_rent_cap' => 500000, 'confirmed' => true,
            'law_fr' => 'Code des obligations civiles et commerciales et décret n° 2023-382', 'law_en' => 'Code of Civil and Commercial Obligations and Decree No. 2023-382',
            'note_fr' => 'La caution est limitée à deux mois de loyer pour les loyers jusqu’à 500 000 FCFA : un mois à l’entrée, le reste étalé sur douze mois. Litiges : CONAREL, puis tribunal d’instance.',
            'note_en' => 'The deposit is limited to two months’ rent for rents up to 500,000 FCFA: one month on entry, the rest spread over twelve months. Disputes: CONAREL, then the Tribunal d’instance.',
            'privacy' => 'Loi n° 2008-12, Commission de protection des données personnelles (CDP)',
        ],
        'TG' => [
            'fr' => 'Togo', 'en' => 'Togo', 'symbol' => 'FCFA', 'decimals' => 0, 'dial' => '+228', 'locale' => 'fr',
            'deposit_months' => 3, 'deposit_rent_cap' => null, 'confirmed' => true,
            'law_fr' => 'décret n° 2022-001/PR du 5 janvier 2022', 'law_en' => 'Decree No. 2022-001/PR of 5 January 2022',
            'note_fr' => 'La caution et la garantie de loyer sont limitées à trois mois chacune. La caution se rend dans le mois qui suit la remise des clés.',
            'note_en' => 'The deposit and the rent guarantee are each limited to three months. The deposit is returned within one month of handing back the keys.',
            'privacy' => 'Loi n° 2019-014, Instance de protection des données à caractère personnel (IPDCP)',
        ],
        'ML' => [
            'fr' => 'Mali', 'en' => 'Mali', 'symbol' => 'FCFA', 'decimals' => 0, 'dial' => '+223', 'locale' => 'fr',
            'deposit_months' => 1, 'deposit_rent_cap' => null, 'confirmed' => false,
            'law_fr' => 'loi n° 2015-036 du 16 juillet 2015 et décret n° 2016-0482/P-RM', 'law_en' => 'Act No. 2015-036 of 16 July 2015 and Decree No. 2016-0482/P-RM',
            'note_fr' => 'Les sources se contredisent sur le plafond de la caution : certaines parlent d’un mois de loyer, d’autres d’aucun plafond. Faites vérifier ce point avant de signer.',
            'note_en' => 'Sources disagree on the deposit limit: some mention one month’s rent, others no limit at all. Have this checked before signing.',
            'privacy' => 'Loi n° 2013-015, Autorité de protection des données à caractère personnel (APDP)',
        ],
        'GH' => [
            'fr' => 'Ghana', 'en' => 'Ghana', 'symbol' => 'GHS', 'decimals' => 2, 'dial' => '+233', 'locale' => 'en',
            'deposit_months' => null, 'deposit_rent_cap' => null, 'confirmed' => true,
            'law_fr' => 'Rent Act, 1963 (Act 220)', 'law_en' => 'Rent Act, 1963 (Act 220)',
            'note_fr' => 'L’avance de loyer est limitée à six mois pour un bail de plus de six mois, et à un mois sinon. Une « rent card » doit être remise au locataire. L’expulsion passe par le Rent Control Department ou le tribunal.',
            'note_en' => 'Advance rent is limited to six months for tenancies over six months, and to one month otherwise. The tenant must receive a rent card. Eviction goes through the Rent Control Department or the court.',
            'privacy' => 'Data Protection Act, 2012 (Act 843), Data Protection Commission',
        ],
    ];

    public static function codes(): array { return array_keys(self::LIST); }
    public static function get(string $code): array { return self::LIST[$code] ?? throw new InvalidArgumentException("Pays inconnu : $code"); }
    public static function name(string $code): string { return self::get($code)[locale()]; }
    public static function names(): array { return array_combine(self::codes(), array_map([self::class, 'name'], self::codes())); }
    public static function note(string $code): string { return self::get($code)['note_' . locale()]; }
    public static function law(string $code): string { return self::get($code)['law_' . locale()]; }

    /** Rappel à afficher pour un bail, jamais bloquant. */
    public static function depositWarning(string $code, int $rent, int $deposit): ?string
    {
        $c = self::get($code);
        $max = $c['deposit_months'];
        if ($max === null || $deposit <= $rent * $max || ($c['deposit_rent_cap'] && $rent > $c['deposit_rent_cap'])) return null;
        return $c['confirmed']
            ? t('La caution dépasse %d mois de loyer, la limite indiquée pour ce pays (%s).', $max, self::name($code))
            : t('La caution dépasse %d mois de loyer. Les sources se contredisent sur la limite dans ce pays (%s) : faites vérifier.', $max, self::name($code));
    }
}
