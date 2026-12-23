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
    /** Rappel à l'équipe d'un bien, pas plus d'une fois tous les $days jours pour la même chose. */
    public static function nudge(int $propertyId, string $permission, int $days, string $message, array $args, string $url, bool $mail = false): void
    {
        foreach (Access::staffOf($propertyId, $permission) as $u) {
            if (Db::val('SELECT 1 FROM notifications WHERE user_id=? AND message=? AND url=? AND args=? AND created_at > ? LIMIT 1', [$u['id'], $message, $url, json_encode($args, JSON_UNESCAPED_UNICODE), date('Y-m-d H:i:s', time() - $days * 86400 + 3600)])) continue;
            self::user((int) $u['id'], $message, $args, $url, $mail);
        }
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
    /** Empreinte de ce que la personne peut voir changer : l'écran se met à jour quand elle change. */
    public static function pulse(): array
    {
        $last = Db::one('SELECT id, message, args FROM notifications WHERE user_id=? AND read_at IS NULL ORDER BY id DESC LIMIT 1', [Auth::id()]);
        $unread = self::unread();
        $seen = [Auth::id(), $unread, $last['id'] ?? 0];
        if (!Auth::isTenant()) array_push($seen, Db::val("SELECT id FROM audit_log WHERE action NOT IN ('login','logout') ORDER BY id DESC LIMIT 1"),
            Db::val('SELECT MAX(id) FROM payments'), Db::val('SELECT MAX(id) FROM requests'), Db::val('SELECT MAX(id) FROM comments'));
        return ['sig' => substr(hash_hmac('sha256', implode('-', $seen), (string) config('app_key')), 0, 16), 'unread' => $unread, 'last' => (int) ($last['id'] ?? 0),
            'text' => $last ? t($last['message'], ...(json_decode($last['args'] ?: '[]', true) ?: [])) : ''];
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
