<?php
declare(strict_types=1);

final class Audit
{
    public static function log(string $action, string $entity = '', ?int $id = null, array $details = []): void
    {
        Db::insert('audit_log', [
            'user_id' => Auth::id() ?: null, 'action' => $action, 'entity' => $entity, 'entity_id' => $id,
            'details' => $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
            'ip' => client_ip(), 'at' => now(),
        ]);
    }
}
