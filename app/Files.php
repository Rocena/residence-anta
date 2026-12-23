<?php
declare(strict_types=1);

/** Pièces jointes : type réel vérifié, nom aléatoire, stockage hors du site public. */
final class Files
{
    private const TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    /** Seulement pour les messages vocaux. Les navigateurs enregistrent en WebM ou MP4, que PHP peut annoncer comme une vidéo. */
    private const VOICE = ['audio/webm' => 'webm', 'video/webm' => 'webm', 'audio/ogg' => 'ogg', 'application/ogg' => 'ogg', 'video/ogg' => 'ogg', 'audio/mp4' => 'm4a', 'audio/x-m4a' => 'm4a', 'video/mp4' => 'm4a'];
    private const MAX = 8 * 1024 * 1024;
    private const PERMISSION = ['payment' => 'rents.view', 'request' => 'requests.view', 'expense' => 'expenses.view', 'document' => 'documents.view', 'project' => 'projects.view',
        'identity' => 'tenants.edit', 'entry' => 'books.view', 'support' => 'admin', 'remit' => 'remit.view'];

    private static function dir(): string { return getenv('ANTA_FILES') ?: ROOT . '/storage/files'; }

    /** Enregistre le fichier du champ $field ; null si aucun fichier n'a été choisi. */
    public static function store(string $field, string $kind, ?int $propertyId, ?int $tenantId, bool $shared, bool $voice = false): ?int
    {
        $f = $_FILES[$field] ?? null;
        if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
        if (is_array($f['error'])) abort(400);
        if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > self::MAX) throw new UserError(t('Le fichier est trop lourd (8 Mo au maximum).'));
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new UserError(t('Le fichier n’est pas arrivé en entier. Réessayez.'));
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        $types = $voice ? self::VOICE : self::TYPES;
        if ($voice && !isset($types[$mime])) throw new UserError(t('Ce message vocal n’est pas lisible. Réessayez ou écrivez votre message.'));
        if (!isset($types[$mime])) throw new UserError(t('Ce type de fichier n’est pas accepté. Envoyez une photo (JPG, PNG, WebP) ou un PDF.'));
        $ext = $types[$mime];
        if ($voice) $mime = ['webm' => 'audio/webm', 'ogg' => 'audio/ogg', 'm4a' => 'audio/mp4'][$ext];
        $stored = bin2hex(random_bytes(20));
        if (!move_uploaded_file($f['tmp_name'], self::dir() . '/' . $stored)) throw new RuntimeException('Écriture du fichier impossible');
        $base = preg_replace('/[^\p{L}\p{N} ._-]/u', '', pathinfo($f['name'], PATHINFO_FILENAME)) ?: 'fichier';
        return Db::insert('files', [
            'stored_name' => $stored, 'original_name' => mb_substr($base, 0, 120) . '.' . $ext, 'mime' => $mime, 'size' => $f['size'],
            'kind' => $kind, 'property_id' => $propertyId, 'tenant_id' => $tenantId, 'shared' => (int) $shared, 'uploaded_by' => Auth::id() ?: null,
        ]);
    }

    public static function send(int $id): never
    {
        $f = Db::one('SELECT * FROM files WHERE id=?', [$id]);
        if (!$f || !self::allowed($f)) abort(404);
        $path = self::dir() . '/' . $f['stored_name'];
        if (!is_file($path)) abort(404);
        $size = filesize($path);
        [$from, $to] = [0, $size - 1];
        // Les iPhone lisent le son par morceaux.
        if (preg_match('/^bytes=(\d*)-(\d*)$/', $_SERVER['HTTP_RANGE'] ?? '', $m) && $m[1] . $m[2] !== '') {
            [$from, $to] = $m[1] === '' ? [max(0, $size - (int) $m[2]), $size - 1] : [(int) $m[1], $m[2] === '' ? $size - 1 : min((int) $m[2], $size - 1)];
            if ($from > $to) { http_response_code(416); header("Content-Range: bytes */$size"); exit; }
            http_response_code(206);
            header("Content-Range: bytes $from-$to/$size");
        }
        header('Accept-Ranges: bytes');
        header('Content-Type: ' . $f['mime']);
        header('Content-Length: ' . ($to - $from + 1));
        header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($f['original_name']));
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src 'self'; frame-ancestors 'none'");
        $h = fopen($path, 'rb');
        fseek($h, $from);
        echo stream_get_contents($h, $to - $from + 1);
        fclose($h);
        exit;
    }

    /** Efface le fichier du disque et sa fiche. */
    public static function remove(?int $id): void
    {
        if (!$id || !($f = Db::one('SELECT * FROM files WHERE id=?', [$id]))) return;
        Db::q('DELETE FROM files WHERE id=?', [$id]);
        $path = self::dir() . '/' . $f['stored_name'];
        if (is_file($path)) unlink($path);
    }

    private static function allowed(array $f): bool
    {
        if ($f['uploaded_by'] === Auth::id()) return true;
        // Support : la personne qui a ouvert le ticket voit les pièces des réponses, jamais celles des notes internes.
        if ($f['kind'] === 'support' && Db::val('SELECT 1 FROM ticket_messages m JOIN tickets k ON k.id=m.ticket_id WHERE m.file_id=? AND m.is_internal=0 AND k.user_id=?', [$f['id'], Auth::id()])) return true;
        if (Auth::isTenant()) {
            if (!$f['shared']) return false;
            return $f['tenant_id'] !== null ? $f['tenant_id'] === Access::tenant()['id'] : Access::seesProperty($f['property_id']);
        }
        return Access::can(self::PERMISSION[$f['kind']] ?? 'admin') && Access::seesProperty($f['property_id']);
    }
}
