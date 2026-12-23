<?php
declare(strict_types=1);

/** Création du premier administrateur. Se ferme définitivement dès qu'un compte existe. */
final class SetupController
{
    private static function guard(): void
    {
        if (Db::val('SELECT 1 FROM users LIMIT 1')) abort(404);
        if (strlen((string) config('setup_key')) < 20 || strlen((string) config('app_key')) < 32) {
            throw new RuntimeException('config.php : app_key (32 caractères) et setup_key (20 caractères) sont obligatoires.');
        }
    }
    public static function form(): void
    {
        self::guard();
        page('session/setup', t('Installation'), [], 'door');
    }
    public static function save(): void
    {
        self::guard();
        if (Auth::tooMany('setup', 10)) throw new UserError(t('Trop d’essais. Attendez 15 minutes puis recommencez.'));
        if (!hash_equals((string) config('setup_key'), input('setup_key'))) {
            Auth::hit('setup');
            throw new UserError(t('La clé d’installation n’est pas la bonne. Elle se trouve dans config.php.'));
        }
        // Tout est vérifié avant d'enregistrer : créer le compte ferme cette page.
        $company = need('company', t('Nom de votre organisation'), 120);
        $data = ['name' => need('name', t('Nom complet'), 120), 'email' => clean_email(need('email', t('E-mail'))), 'phone' => null, 'role' => 'admin', 'locale' => locale()];
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        Auth::checkStrength($password, $data);
        $id = Db::insert('users', $data + ['password_hash' => Auth::hash($password)]);
        setting('company_name', $company);
        Auth::login(Db::one('SELECT * FROM users WHERE id=?', [$id]));
        redirect('/aujourdhui', t('Bienvenue. Commençons par ajouter votre premier bien.'));
    }
}
