<?php
declare(strict_types=1);

/**
 * Tableurs sans dépendance : lecture CSV et Excel (.xlsx), écriture CSV et Excel.
 * Un .xlsx est une archive ZIP de fichiers XML ; elle est lue et écrite ici avec zlib, présent partout.
 */
final class Sheet
{
    private const MAX_ROWS = 3000;
    private const MAX_COLS = 40;
    private const MAX_UNZIPPED = 25 * 1024 * 1024;

    /** Lignes du fichier envoyé, sous forme de tableaux de textes. */
    public static function read(string $path, string $name): array
    {
        $head = (string) file_get_contents($path, false, null, 0, 4);
        $rows = str_starts_with($head, "PK\x03\x04") ? self::readXlsx($path) : (str_starts_with($head, "\xD0\xCF\x11\xE0")
            ? throw new UserError(t('Ce fichier est au format Excel ancien (.xls). Ouvrez-le puis enregistrez-le au format .xlsx ou CSV.'))
            : self::readCsv((string) file_get_contents($path)));
        $rows = array_values(array_filter(array_map(static fn($r) => array_map(static fn($v) => trim((string) $v), array_slice($r, 0, self::MAX_COLS)), $rows), static fn($r) => implode('', $r) !== ''));
        if (!$rows) throw new UserError(t('Le fichier est vide, ou son contenu n’est pas lisible.'));
        if (count($rows) > self::MAX_ROWS) throw new UserError(t('Le fichier a plus de %d lignes. Découpez-le en plusieurs fichiers.', self::MAX_ROWS));
        $width = max(array_map('count', $rows));
        return array_map(static fn($r) => array_pad($r, $width, ''), $rows);
    }

    // ── CSV ────────────────────────────────────────────────────────────────
    public static function readCsv(string $raw): array
    {
        if (str_starts_with($raw, "\xEF\xBB\xBF")) $raw = substr($raw, 3);
        if (!mb_check_encoding($raw, 'UTF-8')) $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        $first = strtok($raw, "\n");
        $sep = ';';
        $best = -1;
        foreach ([';', ',', "\t", '|'] as $s) if (substr_count((string) $first, $s) > $best) { $best = substr_count((string) $first, $s); $sep = $s; }
        $f = fopen('php://memory', 'r+');
        fwrite($f, $raw);
        rewind($f);
        $rows = [];
        while (($r = fgetcsv($f, null, $sep, '"', '')) !== false) {
            if ($r !== [null]) $rows[] = $r;
            if (count($rows) > self::MAX_ROWS + 50) break;
        }
        fclose($f);
        return $rows;
    }
    /** Écrit un CSV pour Excel en français : point-virgule, UTF-8 avec BOM, formules neutralisées. */
    public static function csv(string $filename, array $rows): never
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\u{FEFF}");
        foreach ($rows as $row) fputcsv($out, array_map(static fn($v) => is_array($v) ? self::plain($v) : ReportsController::safe($v), $row), ';', '"', '');
        exit;
    }
    private static function plain(array $money): string
    {
        [$minor, $decimals] = $money;
        return number_format($minor / 10 ** $decimals, $decimals, locale() === 'en' ? '.' : ',', '');
    }

    // ── XLSX : lecture ─────────────────────────────────────────────────────
    private static function unzip(string $path): array
    {
        $zip = (string) file_get_contents($path);
        $end = strrpos(substr($zip, -66000), "PK\x05\x06");
        if ($end === false) throw new UserError(t('Le fichier Excel est abîmé. Enregistrez-le à nouveau puis réessayez.'));
        $end += max(0, strlen($zip) - 66000);
        $e = unpack('vdisk/vstart/ventries/vtotal/Vsize/Voffset', substr($zip, $end + 4, 16));
        $files = [];
        $total = 0;
        $p = $e['offset'];
        for ($i = 0; $i < min($e['total'], 400); $i++) {
            $c = unpack('Vsig/vmade/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/velen/vclen/vdisk/vint/Vext/Voffset', substr($zip, $p, 46));
            if ($c['sig'] !== 0x02014b50) break;
            $name = substr($zip, $p + 46, $c['nlen']);
            $p += 46 + $c['nlen'] + $c['elen'] + $c['clen'];
            if (!preg_match('#^(xl/(workbook\.xml|sharedStrings\.xml|styles\.xml|_rels/workbook\.xml\.rels|worksheets/sheet\d+\.xml))$#', $name)) continue;
            $total += $c['usize'];
            if ($c['usize'] > self::MAX_UNZIPPED || $total > self::MAX_UNZIPPED) throw new UserError(t('Le fichier Excel est trop gros une fois ouvert. Gardez seulement les lignes utiles.'));
            $l = unpack('Vsig/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/velen', substr($zip, $c['offset'], 30));
            $data = substr($zip, $c['offset'] + 30 + $l['nlen'] + $l['elen'], $c['csize']);
            $files[$name] = match ($c['method']) {
                0 => $data,
                8 => @gzinflate($data, self::MAX_UNZIPPED) ?: throw new UserError(t('Le fichier Excel est abîmé. Enregistrez-le à nouveau puis réessayez.')),
                default => throw new UserError(t('Ce fichier Excel utilise une compression inconnue. Enregistrez-le au format CSV.')),
            };
        }
        return $files;
    }
    private static function xml(string $s): SimpleXMLElement
    {
        // Pas d'entités externes ni d'accès réseau.
        if (preg_match('/<!DOCTYPE/i', $s)) throw new UserError(t('Le fichier Excel est abîmé. Enregistrez-le à nouveau puis réessayez.'));
        $x = simplexml_load_string($s, SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
        if ($x === false) throw new UserError(t('Le fichier Excel est abîmé. Enregistrez-le à nouveau puis réessayez.'));
        return $x;
    }
    public static function readXlsx(string $path): array
    {
        $f = self::unzip($path);
        // Première feuille du classeur.
        $sheet = 'xl/worksheets/sheet1.xml';
        if (isset($f['xl/workbook.xml'], $f['xl/_rels/workbook.xml.rels'])) {
            $wb = self::xml($f['xl/workbook.xml']);
            $first = $wb->sheets->sheet[0] ?? null;
            $rid = $first ? (string) $first->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] : '';
            foreach (self::xml($f['xl/_rels/workbook.xml.rels'])->Relationship as $r) {
                if ((string) $r['Id'] === $rid) $sheet = 'xl/' . ltrim(preg_replace('#^/?xl/#', '', (string) $r['Target']), '/');
            }
        }
        if (!isset($f[$sheet])) throw new UserError(t('Aucune feuille lisible dans ce fichier Excel.'));
        $strings = [];
        if (isset($f['xl/sharedStrings.xml'])) foreach (self::xml($f['xl/sharedStrings.xml'])->si as $si) $strings[] = isset($si->t) ? (string) $si->t : implode('', array_map('strval', iterator_to_array($si->xpath('.//*[local-name()="t"]'), false)));
        $dates = [];
        if (isset($f['xl/styles.xml'])) {
            $st = self::xml($f['xl/styles.xml']);
            $custom = [];
            foreach ($st->numFmts->numFmt ?? [] as $n) $custom[(int) $n['numFmtId']] = (string) $n['formatCode'];
            foreach ($st->cellXfs->xf ?? [] as $i => $xf) {
                $id = (int) $xf['numFmtId'];
                $code = preg_replace('/\[[^\]]*\]|"[^"]*"/', '', $custom[$id] ?? '');
                $dates[] = ($id >= 14 && $id <= 22) || ($id >= 45 && $id <= 47) || ($code !== '' && preg_match('/[dy]/i', $code));
            }
        }
        $rows = [];
        foreach (self::xml($f[$sheet])->sheetData->row as $row) {
            $r = [];
            foreach ($row->c as $c) {
                $col = 0;
                foreach (str_split(preg_replace('/\d/', '', (string) $c['r'])) as $ch) $col = $col * 26 + ord($ch) - 64;
                if ($col < 1 || $col > self::MAX_COLS) continue;
                $type = (string) $c['t'];
                $v = (string) $c->v;
                $v = match ($type) {
                    's' => $strings[(int) $v] ?? '',
                    'inlineStr' => (string) ($c->is->t ?? implode('', array_map('strval', iterator_to_array($c->xpath('.//*[local-name()="t"]'), false)))),
                    'b' => $v === '1' ? 'VRAI' : 'FAUX',
                    default => $v,
                };
                if ($type === '' && is_numeric($v) && ($dates[(int) $c['s']] ?? false)) $v = gmdate('Y-m-d', (int) round(((float) $v - 25569) * 86400));
                $r[$col - 1] = $v;
            }
            if ($r) { $max = max(array_keys($r)); $rows[] = array_replace(array_fill(0, $max + 1, ''), $r); }
            if (count($rows) > self::MAX_ROWS + 50) break;
        }
        return $rows;
    }

    // ── XLSX : écriture ────────────────────────────────────────────────────
    /** $rows : textes, nombres, ['date' => 'Y-m-d'] ou [montant en plus petite unité, décimales]. */
    public static function xlsx(string $filename, string $title, array $rows, array $widths = []): never
    {
        $cells = '';
        foreach ($rows as $y => $row) {
            $cells .= '<row r="' . ($y + 1) . '">';
            foreach (array_values($row) as $x => $v) {
                $ref = self::col($x) . ($y + 1);
                if (is_array($v) && isset($v['date'])) {
                    $cells .= "<c r=\"$ref\" s=\"2\"><v>" . (strtotime($v['date'] . ' UTC') / 86400 + 25569) . '</v></c>';
                } elseif (is_array($v)) {
                    [$minor, $decimals] = $v;
                    $cells .= "<c r=\"$ref\" s=\"" . ($decimals ? 4 : 3) . '"><v>' . ($minor / 10 ** $decimals) . '</v></c>';
                } elseif (is_int($v) || is_float($v)) {
                    $cells .= "<c r=\"$ref\"><v>$v</v></c>";
                } elseif ($v !== null && $v !== '') {
                    // Texte toujours écrit comme texte : jamais interprété comme une formule.
                    $cells .= "<c r=\"$ref\" t=\"inlineStr\"" . ($y === 0 ? ' s="1"' : '') . '><is><t xml:space="preserve">' . htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $v), ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></is></c>';
                }
            }
            $cells .= '</row>';
        }
        $cols = '';
        foreach ($widths as $i => $w) $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . "\" width=\"$w\" customWidth=\"1\"/>";
        $ns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?><workbook $ns xmlns:r=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships\"><sheets><sheet name=\"" . htmlspecialchars(mb_substr(preg_replace('#[\\\\/?*\[\]:]#', ' ', $title), 0, 31), ENT_XML1 | ENT_QUOTES, 'UTF-8') . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?><styleSheet $ns><numFmts count=\"1\"><numFmt numFmtId=\"164\" formatCode=\"#,##0.00\"/></numFmts><fonts count=\"2\"><font><sz val=\"11\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"11\"/><name val=\"Calibri\"/></font></fonts><fills count=\"2\"><fill><patternFill patternType=\"none\"/></fill><fill><patternFill patternType=\"gray125\"/></fill></fills><borders count=\"1\"><border/></borders><cellStyleXfs count=\"1\"><xf/></cellStyleXfs><cellXfs count=\"5\"><xf/><xf fontId=\"1\" applyFont=\"1\"/><xf numFmtId=\"14\" applyNumberFormat=\"1\"/><xf numFmtId=\"3\" applyNumberFormat=\"1\"/><xf numFmtId=\"164\" applyNumberFormat=\"1\"/></cellXfs></styleSheet>",
            'xl/worksheets/sheet1.xml' => "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?><worksheet $ns><sheetViews><sheetView workbookViewId=\"0\"><pane ySplit=\"1\" topLeftCell=\"A2\" activePane=\"bottomLeft\" state=\"frozen\"/></sheetView></sheetViews>" . ($cols ? "<cols>$cols</cols>" : '') . "<sheetData>$cells</sheetData></worksheet>",
        ];
        $zip = self::zip($files);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
        header('Content-Length: ' . strlen($zip));
        echo $zip;
        exit;
    }
    private static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s;
        return $s;
    }
    public static function zip(array $files): string
    {
        $data = $central = '';
        foreach ($files as $name => $content) {
            $packed = gzdeflate($content, 6);
            $head = pack('vvvvVVVvv', 20, 0, 8, 0, 0x21, crc32($content), strlen($packed), strlen($content), strlen($name));
            $central .= "PK\x01\x02" . pack('v', 20) . $head . pack('vvvvVV', 0, 0, 0, 0, 0, strlen($data)) . $name;
            $data .= "PK\x03\x04" . $head . pack('v', 0) . $name . $packed;
        }
        return $data . $central . "PK\x05\x06" . pack('vvvvVVv', 0, 0, count($files), count($files), strlen($central), strlen($data), 0);
    }
}
