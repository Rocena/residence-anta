<?php
declare(strict_types=1);

/** Accès SQL. Toutes les valeurs passent par des requêtes préparées. */
final class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $c = config('db');
            self::$pdo = new PDO(
                "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4",
                $c['user'], $c['pass'],
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_STRINGIFY_FETCHES => false,
                ]
            );
            self::$pdo->exec("SET SESSION sql_mode='STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE', time_zone='" . date('P') . "'");
        }
        return self::$pdo;
    }

    public static function q(string $sql, array $params = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st;
    }

    public static function all(string $sql, array $params = []): array { return self::q($sql, $params)->fetchAll(); }
    public static function one(string $sql, array $params = []): ?array { return self::q($sql, $params)->fetch() ?: null; }
    public static function col(string $sql, array $params = []): array { return self::q($sql, $params)->fetchAll(PDO::FETCH_COLUMN); }

    public static function val(string $sql, array $params = []): mixed
    {
        $v = self::q($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    /** Les noms de table et de colonnes viennent toujours du code, jamais de l'utilisateur. */
    public static function insert(string $table, array $data): int
    {
        $cols = implode(',', array_keys($data));
        $marks = implode(',', array_fill(0, count($data), '?'));
        self::q("INSERT INTO $table ($cols) VALUES ($marks)", array_values($data));
        return (int) self::pdo()->lastInsertId();
    }

    public static function update(string $table, int $id, array $data): void
    {
        $set = implode(',', array_map(static fn($c) => "$c=?", array_keys($data)));
        self::q("UPDATE $table SET $set WHERE id=?", [...array_values($data), $id]);
    }

    public static function tx(callable $fn): mixed
    {
        if (self::pdo()->inTransaction()) return $fn();
        self::pdo()->beginTransaction();
        try {
            $result = $fn();
            self::pdo()->commit();
            return $result;
        } catch (Throwable $e) {
            self::pdo()->rollBack();
            throw $e;
        }
    }
}
