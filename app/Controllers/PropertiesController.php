<?php
declare(strict_types=1);

final class PropertiesController
{
    public static function index(): void
    {
        page('properties/index', t('Biens'), ['props' => Access::properties(), 'units' => HomeController::unitStates()]);
    }
    private static function read(): array
    {
        return [
            'name' => need('name', t('Nom du bien'), 120), 'address' => need('address', t('Adresse')), 'city' => need('city', t('Ville'), 80),
            'landlord_name' => input('landlord_name', 120), 'landlord_contact' => input('landlord_contact'), 'payment_info' => input('payment_info', 2000),
        ];
    }
    public static function create(): void
    {
        $data = self::read() + ['country' => pick('country', Countries::codes())];
        $id = Db::tx(static function () use ($data): int {
            $id = Db::insert('properties', $data);
            if (Auth::user()['role'] !== 'admin') Db::insert('user_properties', ['user_id' => Auth::id(), 'property_id' => $id]);
            Audit::log('property.create', 'property', $id, ['name' => $data['name']]);
            return $id;
        });
        redirect("/biens/$id", t('« %s » est ajouté. Indiquez maintenant ses logements.', $data['name']));
    }
    public static function show(int $id): void
    {
        $p = Access::property($id);
        page('properties/show', $p['name'], ['p' => $p, 'units' => HomeController::unitStates($id)[$id] ?? [], 'staff' => Access::staffOf($id),
            'projects' => Db::all("SELECT * FROM projects WHERE property_id=? AND status<>'done' ORDER BY id DESC", [$id])]);
    }
    public static function update(int $id): void
    {
        Access::property($id);
        // Le pays ne change pas : les montants déjà enregistrés sont dans sa devise.
        Db::update('properties', $id, self::read());
        Audit::log('property.update', 'property', $id);
        redirect("/biens/$id", t('Les informations du bien sont enregistrées.'));
    }
    public static function archive(int $id): void
    {
        Access::property($id);
        if (Db::val('SELECT 1 FROM leases l JOIN units un ON un.id=l.unit_id WHERE un.property_id=? AND l.left_on IS NULL LIMIT 1', [$id])) {
            throw new UserError(t('Ce bien a encore des locataires. Enregistrez d’abord leur départ.'));
        }
        Db::update('properties', $id, ['archived_at' => now()]);
        Audit::log('property.archive', 'property', $id);
        redirect('/biens', t('Le bien est archivé. Son historique est conservé.'));
    }
    /** Plusieurs numéros séparés par des virgules : un étage entier en une seule saisie. */
    public static function addUnits(int $id): void
    {
        $p = Access::property($id);
        $names = array_values(array_unique(array_filter(array_map('trim', explode(',', need('labels', t('Numéros des logements'), 600))), static fn($l) => $l !== '')));
        if (count($names) > 60) throw new UserError(t('Ajoutez 60 logements au maximum à la fois.'));
        $floor = (int) input('floor');
        if ($floor < -5 || $floor > 120) throw new UserError(t('L’étage n’est pas valide.'));
        $row = ['property_id' => $id, 'floor' => $floor, 'type' => pick('type', array_keys(labels('unit'))),
            'rent' => parse_money(need('rent', t('Loyer')), $p['country']), 'charges' => input('charges') === '' ? 0 : parse_money(input('charges'), $p['country'])];
        Db::tx(static function () use ($names, $row, $id): void {
            foreach ($names as $l) {
                if (mb_strlen($l) > 12) throw new UserError(t('Le numéro « %s » est trop long (12 caractères au maximum).', $l));
                if (Db::val('SELECT 1 FROM units WHERE property_id=? AND label=?', [$id, $l])) throw new UserError(t('Le logement « %s » existe déjà dans ce bien.', $l));
                Db::insert('units', $row + ['label' => $l]);
            }
            Audit::log('units.create', 'property', $id, ['labels' => $names]);
        });
        redirect("/biens/$id", count($names) === 1 ? t('1 logement ajouté.') : t('%d logements ajoutés.', count($names)));
    }
    private static function findUnit(int $id): array
    {
        $u = Db::one('SELECT un.*, p.name AS property, p.country, p.city FROM units un JOIN properties p ON p.id=un.property_id WHERE un.id=?', [$id]);
        if (!$u || !Access::seesProperty($u['property_id'])) abort(404);
        return $u;
    }
    public static function unit(int $id): void
    {
        $u = self::findUnit($id);
        page('properties/unit', t('Logement %s', $u['label']), ['u' => $u,
            'leases' => Access::can('tenants.view') ? Db::all('SELECT l.*, t.name AS tenant FROM leases l JOIN tenants t ON t.id=l.tenant_id WHERE l.unit_id=? ORDER BY l.left_on IS NULL DESC, l.start_date DESC', [$id]) : [],
            'occupied' => (bool) Db::val('SELECT 1 FROM leases WHERE unit_id=? AND left_on IS NULL', [$id]),
            'requests' => Access::can('requests.view') ? Db::all('SELECT * FROM requests WHERE unit_id=? ORDER BY id DESC LIMIT 10', [$id]) : []]);
    }
    public static function updateUnit(int $id): void
    {
        $u = self::findUnit($id);
        $label = need('label', t('Numéro'), 12);
        if (Db::val('SELECT 1 FROM units WHERE property_id=? AND label=? AND id<>?', [$u['property_id'], $label, $id])) throw new UserError(t('Le logement « %s » existe déjà dans ce bien.', $label));
        Db::update('units', $id, ['label' => $label, 'floor' => max(-5, min(120, (int) input('floor'))), 'type' => pick('type', array_keys(labels('unit'))),
            'rent' => parse_money(need('rent', t('Loyer')), $u['country']), 'charges' => input('charges') === '' ? 0 : parse_money(input('charges'), $u['country']),
            'in_works' => (int) (input('in_works') === '1')]);
        Audit::log('unit.update', 'unit', $id);
        redirect("/logements/$id", t('Le logement est enregistré. Le loyer des baux en cours ne change pas.'));
    }
}
