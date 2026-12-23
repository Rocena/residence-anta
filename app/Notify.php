<?php
declare(strict_types=1);

final class Notify
{
    /** Notification dans l'application, traduite à l'affichage dans la langue du destinataire.
     *  $mail : moment important, aussi envoyé par e-mail (si la personne ne l'a pas coupé dans Mon compte). */
    public static function user(?int $userId, string $message, array $args, string $url, bool $mail = false): void
    {
        if (!$userId || $userId === Auth::id()) return;
        Db::insert('notifications', ['user_id' => $userId, 'message' => $message, 'args' => json_encode($args, JSON_UNESCAPED_UNICODE), 'url' => $url]);
        if ($mail) self::alert($userId, $message, $args, $url);
    }
    public static function staff(int $propertyId, string $permission, string $message, array $args, string $url, bool $mail = false): void
    {
        foreach (Access::staffOf($propertyId, $permission) as $u) self::user($u['id'], $message, $args, $url, $mail);
    }
    private static function alert(int $userId, string $message, array $args, string $url): void
    {
        $u = Db::one('SELECT name, email, locale, mail_alerts FROM users WHERE id=? AND is_active=1', [$userId]);
        if (!$u || !$u['email'] || !$u['mail_alerts']) return;
        in_locale($u['locale'] ?: 'fr', static function () use ($u, $message, $args, $url): void {
            $text = t($message, ...$args);
            self::mail($u['email'], mb_strimwidth($text, 0, 90, '…'), t('Bonjour %s', explode(' ', $u['name'])[0]) . ",\n\n" . $text . "\n\n" . t('Pour voir le détail : %s', url($url))
                . "\n\n" . t('Vous recevez cet e-mail pour les moments importants. Vous pouvez l’arrêter dans Mon compte.'));
        });
    }
    public static function unread(): int
    {
        return (int) Db::val('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL', [Auth::id()]);
    }

    public static function mail(?string $to, string $subject, string $body): bool
    {
        if (!$to) return false;
        $from = (string) config('mail.from');
        $subject = str_replace(["\r", "\n"], ' ', $subject);
        $body .= "\n\n--\n" . (setting('company_name') ?: 'ANTA immo') . "\n" . url('/');
        if (config('mail.mode') === 'log') {
            $dir = getenv('ANTA_OUTBOX') ?: ROOT . '/storage/outbox';
            // Horodaté à la microseconde : deux e-mails de la même seconde restent dans l'ordre d'envoi.
            [$us, $s] = explode(' ', microtime());
            file_put_contents($dir . '/' . date('Ymd-His-', (int) $s) . substr($us, 2, 6) . '-' . bin2hex(random_bytes(3)) . '.txt', "À : $to\nObjet : $subject\n\n$body");
            return true;
        }
        try {
            return mail($to, mb_encode_mimeheader($subject, 'UTF-8'), $body,
                ['From' => "ANTA immo <$from>", 'MIME-Version' => '1.0', 'Content-Type' => 'text/plain; charset=UTF-8', 'Content-Transfer-Encoding' => '8bit']);
        } catch (Throwable $e) {
            error_log('Envoi e-mail impossible : ' . $e->getMessage());
            return false;
        }
    }
}
