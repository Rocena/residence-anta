<?php
declare(strict_types=1);

/**
 * Mise à jour de la base : il suffit d'envoyer les nouveaux fichiers du site.
 * À la première visite, les fichiers database/updates/<numéro>.sql qui manquent sont appliqués dans l'ordre.
 * Les données existantes ne sont ni effacées ni remplacées.
 */
final class Updates
{
    public const SCHEMA = 5;

    public static function run(): void
    {
        if ((int) (setting('schema') ?: 1) >= self::SCHEMA) return;
        // Deux visites simultanées ne doivent pas lancer la mise à jour deux fois.
        if (!Db::val("SELECT GET_LOCK('anta-update', 20)")) throw new RuntimeException('Mise à jour de la base déjà en cours');
        try {
            $done = (int) (Db::val("SELECT value FROM settings WHERE name='schema'") ?? 1);
            for ($n = $done + 1; $n <= self::SCHEMA; $n++) {
                self::apply(file_get_contents(ROOT . "/database/updates/$n.sql"));
                setting('schema', (string) $n);
            }
        } finally {
            Db::val("SELECT RELEASE_LOCK('anta-update')");
        }
    }

    private static function apply(string $sql): void
    {
        // « -- colonne: table.nom définition » : ajoutée seulement si elle manque.
        preg_match_all('/^-- colonne: (\w+)\.(\w+) (.+)$/m', $sql, $cols, PREG_SET_ORDER);
        foreach ($cols as [, $table, $column, $definition]) {
            if (!Db::val('SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?', [$table, $column])) {
                Db::pdo()->exec("ALTER TABLE $table ADD COLUMN $column " . trim($definition));
            }
        }
        $sql = preg_replace('/^--.*$/m', '', $sql);
        foreach (preg_split('/;\s*(\R|$)/', $sql) as $statement) if (trim($statement) !== '') Db::pdo()->exec($statement);
    }
}
