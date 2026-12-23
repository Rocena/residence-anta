<?php
declare(strict_types=1);

/** Qui peut faire quoi (rôle) et sur quels biens (affectation). Les deux contrôles se cumulent. */
final class Access
{
    public const ROLES = ['admin', 'owner', 'manager', 'accountant', 'caretaker', 'technician'];
    private const ALL = self::ROLES;

    private const MATRIX = [
        'home'             => self::ALL,
        'properties.view'  => self::ALL,
        'properties.edit'  => ['admin', 'manager'],
        'tenants.view'     => ['admin', 'owner', 'manager', 'accountant', 'caretaker'],
        'tenants.edit'     => ['admin', 'manager'],
        'rents.view'       => ['admin', 'owner', 'manager', 'accountant'],
        'rents.collect'    => ['admin', 'manager', 'accountant'],
        'requests.view'    => ['admin', 'owner', 'manager', 'caretaker', 'technician'],
        'requests.edit'    => ['admin', 'manager', 'caretaker', 'technician'],
        'projects.view'    => self::ALL,
        'projects.edit'    => ['admin', 'owner', 'manager'],
        'expenses.add'     => ['admin', 'manager', 'accountant', 'caretaker', 'technician'],
        'expenses.view'    => ['admin', 'owner', 'manager', 'accountant'],
        'expenses.approve' => ['admin', 'owner'],
        // L'intendant encaisse les loyers et les verse sur le compte d'ANTA au plus tard le 15.
        'remit.view'       => ['admin', 'owner', 'manager', 'accountant', 'caretaker'],
        'remit.send'       => ['admin', 'manager', 'accountant', 'caretaker'],
        'remit.approve'    => ['admin', 'owner'],
        'expenses.pay'     => ['admin', 'manager', 'accountant'],
        'documents.view'   => ['admin', 'owner', 'manager', 'accountant'],
        'documents.edit'   => ['admin', 'manager'],
        'news.view'        => ['admin', 'owner', 'manager', 'caretaker'],
        'news.edit'        => ['admin', 'manager'],
        'reports.view'     => ['admin', 'owner', 'manager', 'accountant'],
        'books.view'       => ['admin', 'owner', 'accountant'],
        'books.edit'       => ['admin', 'owner', 'accountant'],
        'books.close'      => ['admin', 'owner'],
        'admin'            => ['admin'],
    ];

    public static function roleCan(string $role, string $permission): bool { return in_array($role, self::MATRIX[$permission] ?? [], true); }
    public static function can(string $permission): bool
    {
        $u = Auth::user();
        return $u !== null && self::roleCan($u['role'], $permission);
    }
    public static function need(string $permission): void { if (!self::can($permission)) abort(403); }

    /** Identifiants des biens visibles, ou null pour « tous ». */
    public static function propertyIds(): ?array
    {
        static $cache = [];
        $u = Auth::user();
        if (!$u) return [];
        if ($u['role'] === 'admin') return null;
        return $cache[$u['id']] ??= array_map('intval', Auth::isTenant()
            ? Db::col('SELECT DISTINCT un.property_id FROM leases l JOIN units un ON un.id=l.unit_id JOIN tenants t ON t.id=l.tenant_id
                WHERE t.user_id=? AND (l.left_on IS NULL OR l.left_on >= ?)', [$u['id'], date('Y-m-d')])
            : Db::col('SELECT property_id FROM user_properties WHERE user_id=?', [$u['id']]));
    }
    /** Condition SQL limitant une colonne aux biens visibles. Les identifiants sont des entiers. */
    public static function scope(string $column): string
    {
        $ids = self::propertyIds();
        if ($ids === null) return '1=1';
        return $ids ? "$column IN (" . implode(',', $ids) . ')' : '1=0';
    }
    public static function seesProperty(?int $id): bool
    {
        $ids = self::propertyIds();
        return $ids === null || ($id !== null && in_array($id, $ids, true));
    }
    public static function property(int $id): array
    {
        $p = Db::one('SELECT * FROM properties WHERE id=?', [$id]);
        if (!$p || !self::seesProperty($id)) abort(404);
        return $p;
    }
    public static function properties(): array
    {
        return Db::all('SELECT * FROM properties WHERE archived_at IS NULL AND ' . self::scope('id') . ' ORDER BY name');
    }
    /** Membres de l'équipe ayant accès à un bien (et, si demandé, une permission). */
    public static function staffOf(int $propertyId, ?string $permission = null): array
    {
        $rows = Db::all("SELECT u.* FROM users u WHERE u.is_active=1 AND u.role<>'tenant' AND (u.role='admin' OR EXISTS
            (SELECT 1 FROM user_properties x WHERE x.user_id=u.id AND x.property_id=?)) ORDER BY u.name", [$propertyId]);
        return $permission ? array_values(array_filter($rows, static fn($u) => self::roleCan($u['role'], $permission))) : $rows;
    }
    /** Personne choisie dans une liste : elle doit avoir accès au bien. */
    public static function pickStaff(string $field, int $propertyId): ?int
    {
        $id = input_int($field);
        if (!$id) return null;
        if (!in_array($id, array_column(self::staffOf($propertyId), 'id'), true)) throw new UserError(t('Cette personne n’a pas accès à ce bien.'));
        return $id;
    }
    public static function tenant(): array
    {
        return Db::one('SELECT * FROM tenants WHERE user_id=?', [Auth::id()]) ?? abort(403);
    }
}
