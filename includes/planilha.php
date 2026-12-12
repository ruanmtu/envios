<?php
declare(strict_types=1);

/**
 * Leitura/escrita de planilhas (.xlsx e .csv) sem bibliotecas externas.
 * Usa só ZipArchive + XMLReader/SimpleXML, que vêm ativos na Hostinger.
 */

// ===================== LEITURA =====================

/** Lê a 1ª aba de um .xlsx. Retorna [nº da linha => [células por índice de coluna]]. */
function xlsx_read(string $path): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('A extensão "zip" do PHP não está ativa. Ative em hPanel → Avançado → Configuração do PHP → Extensões, ou envie o arquivo em .csv.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new RuntimeException('Não foi possível abrir o arquivo. Confirme se é um .xlsx válido (Excel 2007 ou mais novo).');
    }

    // Textos compartilhados
    $shared = [];
    $ss = $zip->getFromName('xl/sharedStrings.xml');
    if ($ss !== false) {
        $xr = new XMLReader();
        $xr->XML($ss, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT);
        while ($xr->read()) {
            if ($xr->nodeType === XMLReader::ELEMENT && $xr->localName === 'si') {
                $node = simplexml_load_string($xr->readOuterXml(), 'SimpleXMLElement', LIBXML_NONET);
                $shared[] = $node ? xlsx_text($node) : '';
            }
        }
        $xr->close();
    }

    // Descobre o arquivo da 1ª aba
    $sheetPath = 'xl/worksheets/sheet1.xml';
    $wb = $zip->getFromName('xl/workbook.xml');
    $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
    if ($wb !== false && $rels !== false) {
        $wbx = simplexml_load_string($wb, 'SimpleXMLElement', LIBXML_NONET);
        $rx = simplexml_load_string($rels, 'SimpleXMLElement', LIBXML_NONET);
        if ($wbx && $rx && isset($wbx->sheets->sheet[0])) {
            $rid = (string)$wbx->sheets->sheet[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            foreach ($rx->Relationship as $r) {
                if ((string)$r['Id'] === $rid) {
                    $t = ltrim((string)$r['Target'], '/');
                    $sheetPath = str_starts_with($t, 'xl/') ? $t : 'xl/' . $t;
                    break;
                }
            }
        }
    }
    $sheet = $zip->getFromName($sheetPath);
    $zip->close();
    if ($sheet === false) {
        throw new RuntimeException('Não encontrei nenhuma aba com dados na planilha.');
    }

    $rows = [];
    $xr = new XMLReader();
    $xr->XML($sheet, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
    while ($xr->read()) {
        if ($xr->nodeType !== XMLReader::ELEMENT || $xr->localName !== 'row') {
            continue;
        }
        $rowXml = simplexml_load_string($xr->readOuterXml(), 'SimpleXMLElement', LIBXML_NONET);
        if (!$rowXml) {
            continue;
        }
        $rowNum = (int)$rowXml['r'];
        $cells = [];
        $next = 0;
        foreach ($rowXml->c as $c) {
            $ref = (string)$c['r'];
            $idx = $ref !== '' ? xlsx_col_index($ref) : $next;
            $next = $idx + 1;
            $t = (string)$c['t'];
            if ($t === 's') {
                $val = $shared[(int)$c->v] ?? '';
            } elseif ($t === 'inlineStr') {
                $val = isset($c->is) ? xlsx_text($c->is) : '';
            } elseif ($t === 'b') {
                $val = ((string)$c->v) === '1' ? 'VERDADEIRO' : 'FALSO';
            } elseif ($t === 'e') {
                $val = '';
            } else { // número, data ou fórmula de texto
                $val = (string)$c->v;
                if ($t !== 'str' && $val !== '' && is_numeric($val)) {
                    $val = xlsx_number($val);
                }
            }
            $cells[$idx] = $val;
        }
        if ($rowNum > 0) {
            $rows[$rowNum] = $cells;
        } else {
            $rows[] = $cells;
        }
    }
    $xr->close();
    ksort($rows);
    return array_map(function (array $cells): array {
        if (!$cells) {
            return [];
        }
        $out = array_fill(0, max(array_keys($cells)) + 1, '');
        foreach ($cells as $i => $v) {
            $out[$i] = $v;
        }
        return $out;
    }, $rows);
}

function xlsx_text(SimpleXMLElement $node): string
{
    $node->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $parts = $node->xpath('.//m:t') ?: $node->xpath('.//t') ?: [];
    return implode('', array_map('strval', $parts));
}

/** "AB12" → 27 (índice a partir de 0). */
function xlsx_col_index(string $ref): int
{
    $letters = strtoupper(preg_replace('/[^A-Za-z]/', '', $ref) ?? 'A');
    $n = 0;
    for ($i = 0, $l = strlen($letters); $i < $l; $i++) {
        $n = $n * 26 + (ord($letters[$i]) - 64);
    }
    return max(0, $n - 1);
}

/**
 * Números do Excel chegam como texto bruto (ex.: "5585999990000" ou "5.58599999E+12").
 * Inteiros são devolvidos sem notação científica e sem ".0", para não perder dígitos de telefone.
 */
function xlsx_number(string $raw): string
{
    if (preg_match('/^-?\d+$/', $raw)) {
        return $raw;
    }
    $f = (float)$raw;
    if (is_finite($f) && floor($f) === $f && abs($f) < 1e17) {
        return sprintf('%.0f', $f);
    }
    return rtrim(rtrim(sprintf('%.6F', $f), '0'), '.');
}

/** Lê texto delimitado (.csv/.tsv/.txt): ; , tab ou |, em UTF-8, UTF-16 ou Windows-1252. Retorna [nº da linha => células]. */
function csv_read(string $path): array
{
    return csv_parse_string((string)file_get_contents($path));
}

function csv_parse_string(string $content): array
{
    if (str_starts_with($content, "\xFF\xFE") || str_starts_with($content, "\xFE\xFF")) {
        $content = mb_convert_encoding(substr($content, 2), 'UTF-8', str_starts_with($content, "\xFF\xFE") ? 'UTF-16LE' : 'UTF-16BE');
    }
    $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
    if (!mb_check_encoding($content, 'UTF-8')) {
        $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
    }
    $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
    $delim = null;
    if (isset($lines[0]) && preg_match('/^\s*sep=(.)\s*$/i', $lines[0], $m)) { // dica "sep=;" do Excel
        $delim = $m[1];
        $lines[0] = '';
    }
    if ($delim === null) {
        // escolhe o separador mais frequente nas primeiras linhas com conteúdo
        $amostra = implode("\n", array_slice(array_values(array_filter($lines, fn($l) => trim($l) !== '')), 0, 10));
        $counts = [';' => substr_count($amostra, ';'), ',' => substr_count($amostra, ','), "\t" => substr_count($amostra, "\t"), '|' => substr_count($amostra, '|')];
        arsort($counts);
        $delim = (string)array_key_first($counts);
        if ($counts[$delim] === 0) {
            $delim = ';';
        }
    }
    $rows = [];
    $buf = '';
    $inicio = 0;
    foreach ($lines as $i => $line) {
        // campo entre aspas com quebra de linha: junta com a próxima linha
        $buf = $buf === '' ? $line : $buf . "\n" . $line;
        if ($buf === $line) {
            $inicio = $i;
        }
        if (substr_count($buf, '"') % 2 === 1) {
            continue;
        }
        $rows[$inicio + 1] = $buf === '' ? [] : array_map(fn($v) => trim((string)$v), str_getcsv($buf, $delim, '"', ''));
        $buf = '';
    }
    return $rows;
}

/** Lê a 1ª aba de um .ods (LibreOffice / Google Planilhas). */
function ods_read(string $path): array
{
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new RuntimeException('Não foi possível abrir o arquivo .ods.');
    }
    $xml = $zip->getFromName('content.xml');
    $zip->close();
    if ($xml === false) {
        throw new RuntimeException('Arquivo .ods sem conteúdo.');
    }
    $NS_TABLE = 'urn:oasis:names:tc:opendocument:xmlns:table:1.0';
    $NS_OFFICE = 'urn:oasis:names:tc:opendocument:xmlns:office:1.0';
    $NS_TEXT = 'urn:oasis:names:tc:opendocument:xmlns:text:1.0';
    $doc = new DOMDocument();
    $doc->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
    $table = $doc->getElementsByTagNameNS($NS_TABLE, 'table')->item(0);
    if (!$table) {
        return [];
    }
    $rows = [];
    $r = 1;
    foreach ($doc->getElementsByTagNameNS($NS_TABLE, 'table-row') as $row) {
        if ($row->parentNode !== $table && $row->parentNode->parentNode !== $table) {
            continue; // só a 1ª aba
        }
        $rep = max(1, (int)$row->getAttributeNS($NS_TABLE, 'number-rows-repeated'));
        $cells = [];
        $c = 0;
        foreach ($row->childNodes as $cell) {
            if (!$cell instanceof DOMElement || !in_array($cell->localName, ['table-cell', 'covered-table-cell'], true)) {
                continue;
            }
            $crep = max(1, (int)$cell->getAttributeNS($NS_TABLE, 'number-columns-repeated'));
            $tipo = $cell->getAttributeNS($NS_OFFICE, 'value-type');
            $val = '';
            if (in_array($tipo, ['float', 'percentage', 'currency'], true) && $cell->hasAttributeNS($NS_OFFICE, 'value')) {
                $val = xlsx_number($cell->getAttributeNS($NS_OFFICE, 'value'));
            } else {
                $ps = [];
                foreach ($cell->getElementsByTagNameNS($NS_TEXT, 'p') as $pEl) {
                    $ps[] = $pEl->textContent;
                }
                $val = trim(implode(' ', $ps));
            }
            if ($val !== '') {
                for ($k = 0; $k < min($crep, 200); $k++) {
                    $cells[$c + $k] = $val;
                }
            }
            $c += $crep;
        }
        if ($cells) {
            $out = array_fill(0, max(array_keys($cells)) + 1, '');
            foreach ($cells as $i => $v) {
                $out[$i] = $v;
            }
            $rows[$r] = $out;
            if ($rep > 1 && $rep < 1000) { // linhas iguais repetidas
                for ($k = 1; $k < $rep; $k++) {
                    $rows[$r + $k] = $out;
                }
            }
        }
        $r += $rep;
        if ($r > 200000) {
            break;
        }
    }
    return $rows;
}

/**
 * Lê .xls (Excel 97-2003). Aceita também os ".xls" que na verdade são HTML, XML 2003 ou texto,
 * gerados por muitos sistemas na hora de exportar.
 */
function xls_read(string $path): array
{
    $data = (string)file_get_contents($path);
    if (str_starts_with($data, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
        return biff_read($data);
    }
    if (str_starts_with($data, 'PK')) {
        return xlsx_read($path); // .xlsx salvo com a extensão errada
    }
    $inicio = strtolower(substr(ltrim(preg_replace('/^\xEF\xBB\xBF/', '', $data) ?? $data), 0, 4000));
    if (str_contains($inicio, 'urn:schemas-microsoft-com:office:spreadsheet') || str_contains($inicio, '<workbook')) {
        return xml2003_read($data);
    }
    if (str_contains($inicio, '<table') || str_contains($inicio, '<html')) {
        return html_table_read($data);
    }
    return csv_parse_string($data);
}

/** Planilha XML 2003 (SpreadsheetML). */
function xml2003_read(string $xml): array
{
    $doc = new DOMDocument();
    if (!@$doc->loadXML($xml, LIBXML_NONET | LIBXML_PARSEHUGE)) {
        throw new RuntimeException('Não consegui ler o arquivo XML da planilha.');
    }
    $rows = [];
    $ws = $doc->getElementsByTagName('Worksheet')->item(0) ?? $doc->documentElement;
    $r = 0;
    foreach ($ws->getElementsByTagName('Row') as $row) {
        $idx = $row->getAttribute('ss:Index') ?: $row->getAttributeNS('urn:schemas-microsoft-com:office:spreadsheet', 'Index');
        $r = $idx !== '' ? (int)$idx : $r + 1;
        $cells = [];
        $c = 0;
        foreach ($row->getElementsByTagName('Cell') as $cell) {
            $ci = $cell->getAttribute('ss:Index') ?: $cell->getAttributeNS('urn:schemas-microsoft-com:office:spreadsheet', 'Index');
            $c = $ci !== '' ? (int)$ci - 1 : $c;
            $dataEl = $cell->getElementsByTagName('Data')->item(0);
            $v = $dataEl ? trim($dataEl->textContent) : '';
            if ($dataEl && strtolower($dataEl->getAttribute('ss:Type') ?: '') === 'number' && is_numeric($v)) {
                $v = xlsx_number($v);
            }
            $cells[$c] = $v;
            $c++;
        }
        if ($cells) {
            $out = array_fill(0, max(array_keys($cells)) + 1, '');
            foreach ($cells as $i => $v) {
                $out[$i] = $v;
            }
            $rows[$r] = $out;
        }
    }
    return $rows;
}

/** Tabela HTML (exportações "xls" de vários sistemas). */
function html_table_read(string $html): array
{
    if (!mb_check_encoding($html, 'UTF-8')) {
        $html = mb_convert_encoding($html, 'UTF-8', 'Windows-1252');
    }
    $doc = new DOMDocument();
    @$doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $table = $doc->getElementsByTagName('table')->item(0);
    if (!$table) {
        throw new RuntimeException('Não encontrei nenhuma tabela no arquivo.');
    }
    $rows = [];
    $r = 1;
    foreach ($table->getElementsByTagName('tr') as $tr) {
        $cells = [];
        foreach ($tr->childNodes as $td) {
            if ($td instanceof DOMElement && in_array(strtolower($td->nodeName), ['td', 'th'], true)) {
                $cells[] = trim(preg_replace('/\s+/u', ' ', $td->textContent) ?? '');
                for ($k = 1; $k < (int)$td->getAttribute('colspan'); $k++) {
                    $cells[] = '';
                }
            }
        }
        $rows[$r++] = $cells;
    }
    return $rows;
}

/** Leitor do formato binário do Excel 97-2003 (arquivo OLE + registros BIFF8), só a 1ª aba. */
function biff_read(string $data): array
{
    // ---- arquivo composto (OLE/CFB)
    $u16 = fn(int $o) => unpack('v', substr($data, $o, 2))[1];
    $u32 = fn(int $o) => unpack('V', substr($data, $o, 4))[1];
    $secShift = $u16(30);
    $miniShift = $u16(32);
    $secSize = 1 << $secShift;
    $numFatSec = $u32(44);
    $dirStart = $u32(48);
    $miniCutoff = $u32(56);
    $miniFatStart = $u32(60);
    $difStart = $u32(68);
    $numDif = $u32(72);
    $sec = fn(int $n) => substr($data, ($n + 1) * $secSize, $secSize);
    $fatSecs = [];
    for ($i = 0; $i < 109 && count($fatSecs) < $numFatSec; $i++) {
        $fatSecs[] = $u32(76 + $i * 4);
    }
    $d = $difStart;
    for ($k = 0; $k < $numDif && $d < 0xFFFFFFFA; $k++) {
        $blk = $sec($d);
        for ($i = 0; $i < $secSize / 4 - 1 && count($fatSecs) < $numFatSec; $i++) {
            $fatSecs[] = unpack('V', substr($blk, $i * 4, 4))[1];
        }
        $d = unpack('V', substr($blk, $secSize - 4, 4))[1];
    }
    $fat = [];
    foreach ($fatSecs as $fs) {
        $fat = array_merge($fat, array_values(unpack('V*', $sec($fs))));
    }
    $chain = function (int $start, array $tabela) {
        $out = [];
        $guard = 0;
        while ($start < 0xFFFFFFFA && isset($tabela[$start]) && $guard++ < 1000000) {
            $out[] = $start;
            $start = $tabela[$start];
        }
        return $out;
    };
    $readStream = fn(int $start) => implode('', array_map($sec, $chain($start, $fat)));
    $dir = $readStream($dirStart);
    $wbStart = null;
    $wbSize = 0;
    $rootStart = 0;
    for ($o = 0; $o + 128 <= strlen($dir); $o += 128) {
        $nameLen = unpack('v', substr($dir, $o + 64, 2))[1];
        $name = $nameLen > 2 ? mb_convert_encoding(substr($dir, $o, $nameLen - 2), 'UTF-8', 'UTF-16LE') : '';
        $type = ord($dir[$o + 66]);
        $start = unpack('V', substr($dir, $o + 116, 4))[1];
        $size = unpack('V', substr($dir, $o + 120, 4))[1];
        if ($type === 5) {
            $rootStart = $start;
        }
        if ($type === 2 && in_array(strtolower($name), ['workbook', 'book'], true)) {
            $wbStart = $start;
            $wbSize = $size;
        }
    }
    if ($wbStart === null) {
        throw new RuntimeException('Arquivo .xls sem planilha (Workbook) dentro.');
    }
    if ($wbSize < $miniCutoff) { // fluxo pequeno: está no mini-stream
        $miniFat = $miniFatStart < 0xFFFFFFFA ? array_values(unpack('V*', $readStream($miniFatStart))) : [];
        $miniData = $readStream($rootStart);
        $miniSize = 1 << $miniShift;
        $wb = implode('', array_map(fn($n) => substr($miniData, $n * $miniSize, $miniSize), $chain($wbStart, $miniFat)));
    } else {
        $wb = $readStream($wbStart);
    }
    $wb = substr($wb, 0, $wbSize);

    // ---- registros BIFF8
    $len = strlen($wb);
    $recs = [];
    for ($o = 0; $o + 4 <= $len;) {
        $h = unpack('vid/vlen', substr($wb, $o, 4));
        $recs[] = [$h['id'], substr($wb, $o + 4, $h['len'])];
        $o += 4 + $h['len'];
    }
    $sst = [];
    $sheetOffsets = [];
    $rkNum = function (int $rk): string {
        if ($rk & 2) {
            $v = (float)($rk >> 2);
        } else {
            $v = unpack('d', "\0\0\0\0" . pack('V', $rk & 0xFFFFFFFC))[1];
        }
        if ($rk & 1) {
            $v /= 100;
        }
        return xlsx_number((string)$v);
    };
    // string Unicode do BIFF8 dentro de um registro (com CONTINUE já anexados em $parts)
    $offsetsAbs = [];
    $pos = 0;
    foreach ($recs as $i => [$id, $body]) {
        $offsetsAbs[$i] = $pos;
        $pos += 4 + strlen($body);
    }
    $firstBof = true;
    foreach ($recs as $i => [$id, $body]) {
        if ($id === 0x0085) { // BOUNDSHEET
            $sheetOffsets[] = unpack('V', substr($body, 0, 4))[1];
        } elseif ($id === 0x00FC) { // SST + CONTINUE
            $parts = [$body];
            for ($j = $i + 1; isset($recs[$j]) && $recs[$j][0] === 0x003C; $j++) {
                $parts[] = $recs[$j][1];
            }
            $sst = biff_sst($parts);
        }
    }
    $alvo = $sheetOffsets[0] ?? null;
    $rows = [];
    $dentro = false;
    $pendente = null; // FORMULA seguida de STRING
    foreach ($recs as $i => [$id, $body]) {
        if ($id === 0x0809) { // BOF
            $dentro = $alvo === null ? !$firstBof : $offsetsAbs[$i] === $alvo;
            $firstBof = false;
            continue;
        }
        if (!$dentro) {
            continue;
        }
        if ($id === 0x000A) { // EOF da aba
            break;
        }
        $put = function (int $r, int $c, string $v) use (&$rows) {
            $rows[$r + 1][$c] = $v;
        };
        switch ($id) {
            case 0x00FD: // LABELSST
                $x = unpack('vr/vc/vxf/Vi', $body);
                $put($x['r'], $x['c'], $sst[$x['i']] ?? '');
                break;
            case 0x0204: // LABEL
                $x = unpack('vr/vc/vxf/vlen', $body);
                $flag = ord($body[8] ?? "\0");
                $str = substr($body, 9);
                $put($x['r'], $x['c'], ($flag & 1) ? mb_convert_encoding(substr($str, 0, $x['len'] * 2), 'UTF-8', 'UTF-16LE') : mb_convert_encoding(substr($str, 0, $x['len']), 'UTF-8', 'Windows-1252'));
                break;
            case 0x0203: // NUMBER
                $x = unpack('vr/vc/vxf/dv', $body);
                $put($x['r'], $x['c'], xlsx_number((string)$x['v']));
                break;
            case 0x027E: // RK
                $x = unpack('vr/vc/vxf/Vrk', $body);
                $put($x['r'], $x['c'], $rkNum($x['rk']));
                break;
            case 0x00BD: // MULRK
                $r = unpack('v', substr($body, 0, 2))[1];
                $c0 = unpack('v', substr($body, 2, 2))[1];
                $n = intdiv(strlen($body) - 6, 6);
                for ($k = 0; $k < $n; $k++) {
                    $rk = unpack('V', substr($body, 4 + $k * 6 + 2, 4))[1];
                    $put($r, $c0 + $k, $rkNum($rk));
                }
                break;
            case 0x0006: // FORMULA (valor calculado)
                $x = unpack('vr/vc/vxf', $body);
                $res = substr($body, 6, 8);
                if (substr($res, 6, 2) === "\xFF\xFF") {
                    $tipo = ord($res[0]);
                    if ($tipo === 0) {
                        $pendente = [$x['r'], $x['c']]; // texto vem no registro STRING
                    } elseif ($tipo === 1) {
                        $put($x['r'], $x['c'], ord($res[2]) ? 'VERDADEIRO' : 'FALSO');
                    }
                } else {
                    $put($x['r'], $x['c'], xlsx_number((string)unpack('d', $res)[1]));
                }
                break;
            case 0x0207: // STRING (resultado de fórmula)
                if ($pendente) {
                    $n = unpack('v', substr($body, 0, 2))[1];
                    $flag = ord($body[2] ?? "\0");
                    $str = substr($body, 3);
                    $put($pendente[0], $pendente[1], ($flag & 1) ? mb_convert_encoding(substr($str, 0, $n * 2), 'UTF-8', 'UTF-16LE') : mb_convert_encoding(substr($str, 0, $n), 'UTF-8', 'Windows-1252'));
                    $pendente = null;
                }
                break;
            case 0x0205: // BOOLERR
                $x = unpack('vr/vc/vxf/Cv/Ce', $body);
                if (!$x['e']) {
                    $put($x['r'], $x['c'], $x['v'] ? 'VERDADEIRO' : 'FALSO');
                }
                break;
        }
    }
    ksort($rows);
    foreach ($rows as $r => $cells) {
        $out = array_fill(0, max(array_keys($cells)) + 1, '');
        foreach ($cells as $c => $v) {
            $out[$c] = trim($v);
        }
        $rows[$r] = $out;
    }
    return $rows;
}

/** Tabela de textos compartilhados (SST) do BIFF8, com strings quebradas entre registros CONTINUE. */
function biff_sst(array $parts): array
{
    $out = [];
    $pi = 0;
    $buf = $parts[0];
    $p = 8; // pula total e únicos
    $total = unpack('V', substr($buf, 4, 4))[1];
    $avanca = function () use (&$pi, &$buf, &$p, $parts): bool {
        if (!isset($parts[$pi + 1])) {
            return false;
        }
        $pi++;
        $buf = $parts[$pi];
        $p = 0;
        return true;
    };
    for ($s = 0; $s < $total; $s++) {
        if ($p >= strlen($buf) && !$avanca()) {
            break;
        }
        $n = unpack('v', substr($buf, $p, 2))[1];
        $flag = ord($buf[$p + 2]);
        $p += 3;
        $rt = 0;
        $sz = 0;
        if ($flag & 0x08) {
            $rt = unpack('v', substr($buf, $p, 2))[1];
            $p += 2;
        }
        if ($flag & 0x04) {
            $sz = unpack('V', substr($buf, $p, 4))[1];
            $p += 4;
        }
        $str = '';
        $restante = $n;
        $wide = ($flag & 1) === 1;
        while ($restante > 0) {
            $disp = strlen($buf) - $p;
            $cab = $wide ? intdiv($disp, 2) : $disp;
            $pega = min($restante, $cab);
            $bytes = substr($buf, $p, $wide ? $pega * 2 : $pega);
            $str .= $wide ? mb_convert_encoding($bytes, 'UTF-8', 'UTF-16LE') : mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
            $p += strlen($bytes);
            $restante -= $pega;
            if ($restante > 0) {
                if (!$avanca()) {
                    break;
                }
                $wide = (ord($buf[0]) & 1) === 1; // cada CONTINUE recomeça com o byte de opções
                $p = 1;
            }
        }
        // pula formatação rica e dados estendidos (podem atravessar registros)
        $pular = $rt * 4 + $sz;
        while ($pular > 0) {
            $disp = strlen($buf) - $p;
            if ($pular <= $disp) {
                $p += $pular;
                $pular = 0;
            } else {
                $pular -= $disp;
                if (!$avanca()) {
                    break;
                }
            }
        }
        $out[] = $str;
    }
    return $out;
}

/** Lê qualquer planilha aceita. Retorna [nº da linha => [células]]. */
function planilha_read(string $path, string $originalName): array
{
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $inicio = (string)file_get_contents($path, false, null, 0, 8);
    if (in_array($ext, ['xlsx', 'xlsm', 'xltx', 'xltm'], true) || ($ext !== 'ods' && str_starts_with($inicio, 'PK'))) {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('A extensão "zip" do PHP não está ativa. Ative em hPanel → Avançado → Configuração do PHP → Extensões, ou envie o arquivo em .csv.');
        }
        $z = new ZipArchive();
        if ($z->open($path) === true) {
            $ehOds = $z->locateName('content.xml') !== false && $z->locateName('xl/workbook.xml') === false;
            $z->close();
            return $ehOds ? ods_read($path) : xlsx_read($path);
        }
    }
    if ($ext === 'ods') {
        return ods_read($path);
    }
    if (in_array($ext, ['xls', 'xlt', 'xml', 'htm', 'html'], true) || str_starts_with($inicio, "\xD0\xCF\x11\xE0")) {
        return xls_read($path);
    }
    if (in_array($ext, ['csv', 'txt', 'tsv', 'tab', 'prn', ''], true)) {
        return csv_read($path);
    }
    throw new RuntimeException('Formato não reconhecido. Envie a planilha em .xlsx, .xls, .ods ou .csv.');
}

// ===================== CABEÇALHO =====================

/** Normaliza o título de uma coluna: minúsculas, sem acentos, espaços simples. */
function header_norm(string $h): string
{
    $h = strtolower(strip_accents(trim($h)));
    return trim(preg_replace('/\s+/', ' ', $h) ?? $h);
}

/** Letra da coluna (0 → A, 26 → AA). */
function col_letra(int $i): string
{
    $s = '';
    for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
        $s = chr(65 + ($i - 1) % 26) . $s;
    }
    return $s;
}

function header_eh_telefone(string $n): bool
{
    foreach (['whats', 'wpp', 'zap', 'celular', 'telefone', 'fone', 'phone', 'mobile'] as $k) {
        if (str_contains($n, $k)) {
            return true;
        }
    }
    return in_array($n, ['tel', 'tel.', 'cel', 'cel.', 'numero', 'número', 'contato', 'ddd + numero'], true);
}

function header_eh_primeiro_nome(string $n): bool
{
    return str_contains($n, 'primeiro nome') || str_contains($n, 'first name') || in_array($n, ['primeiro_nome', 'primeironome', 'prenome', 'apelido', 'como chamar'], true);
}

function header_eh_nome(string $n): bool
{
    if (header_eh_primeiro_nome($n)) {
        return false;
    }
    if (in_array($n, ['nome', 'nome completo', 'name', 'full name', 'aluno', 'aluna', 'cliente', 'candidato', 'candidata', 'participante', 'pessoa', 'lead', 'responsavel'], true)) {
        return true;
    }
    return str_starts_with($n, 'nome') && !preg_match('/grupo|material|curso|campanha|cargo|empresa|disciplina|turma|arquivo|produto/', $n);
}

/** Linha do cabeçalho: a 1ª (entre as 20 primeiras) que tem um título de telefone; senão, a 1ª com 2+ textos. */
function planilha_header_row(array $rows): ?int
{
    $candidatas = [];
    foreach ($rows as $n => $cells) {
        $vals = array_filter(array_map(fn($v) => trim((string)$v), $cells), fn($v) => $v !== '');
        if (!$vals) {
            continue;
        }
        $candidatas[$n] = $cells;
        if (count($candidatas) >= 20) {
            break;
        }
    }
    foreach ($candidatas as $n => $cells) {
        foreach ($cells as $c) {
            if (header_eh_telefone(header_norm((string)$c))) {
                return (int)$n;
            }
        }
    }
    foreach ($candidatas as $n => $cells) {
        $textos = array_filter($cells, fn($v) => trim((string)$v) !== '' && !is_numeric(preg_replace('/[\s().+-]/', '', (string)$v)));
        if (count($textos) >= 2) {
            return (int)$n;
        }
    }
    return $candidatas ? (int)array_key_first($candidatas) : null;
}

/**
 * Descobre as colunas pelo título (em qualquer ordem e escrita) e, se não houver título de
 * telefone, pela coluna em que a maioria dos valores é um celular válido.
 * Retorna ['whatsapp' => idx, 'primeiro_nome' => idx, 'nome' => idx, 'campo1' => idx, ...] (só as encontradas).
 */
function planilha_detect_columns(array $header, array $amostra = []): array
{
    $found = [];
    foreach ($header as $i => $h) {
        $n = header_norm((string)$h);
        if ($n === '') {
            continue;
        }
        $key = null;
        if (header_eh_primeiro_nome($n)) {
            $key = 'primeiro_nome';
        } elseif (header_eh_telefone($n)) {
            $key = 'whatsapp';
        } elseif (header_eh_nome($n)) {
            $key = 'nome';
        } elseif (preg_match('/^campo\s*_?\s*(\d+)/', $n, $m)) {
            $key = 'campo' . (int)$m[1];
        }
        if ($key !== null && !isset($found[$key])) {
            $found[$key] = (int)$i;
        }
    }
    // título de telefone, mas valores que não são telefone (ex.: "Contato" com nomes): procura a coluna certa pelos valores
    if (isset($found['whatsapp']) && $amostra) {
        $preench = $validos = 0;
        foreach ($amostra as $cells) {
            $v = trim((string)($cells[$found['whatsapp']] ?? ''));
            if ($v !== '') {
                $preench++;
                $validos += planilha_phone($v) !== '' ? 1 : 0;
            }
        }
        if ($preench >= 3 && $validos / $preench < 0.3) {
            unset($found['whatsapp']);
        }
    }
    if (!isset($found['whatsapp']) && $amostra) {
        $melhor = null;
        $melhorTaxa = 0.0;
        $nCols = max(array_map('count', $amostra) ?: [0]);
        for ($c = 0; $c < $nCols; $c++) {
            $preench = $validos = 0;
            foreach ($amostra as $cells) {
                $v = trim((string)($cells[$c] ?? ''));
                if ($v === '') {
                    continue;
                }
                $preench++;
                if (planilha_phone($v) !== '') {
                    $validos++;
                }
            }
            $taxa = $preench ? $validos / $preench : 0;
            if ($taxa >= 0.6 && $taxa > $melhorTaxa) {
                $melhor = $c;
                $melhorTaxa = $taxa;
            }
        }
        if ($melhor !== null) {
            $found['whatsapp'] = $melhor;
        }
    }
    return $found;
}

/** Rótulo de uma coluna para a tela: "B · Celular (WhatsApp)". */
function planilha_col_rotulo(array $headers, int $i): string
{
    $h = trim((string)($headers[$i] ?? ''));
    return col_letra($i) . ' · ' . ($h !== '' ? $h : 'Coluna ' . col_letra($i));
}

/** "rUAN uchoa" → "Ruan uchoa" (só a primeira letra maiúscula). */
function primeira_maiuscula(string $s): string
{
    $s = mb_strtolower(trim($s));
    return $s === '' ? '' : mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
}

/** Telefone da planilha → 55DDDNÚMERO (só dígitos) ou '' se inválido. */
function planilha_phone(string $raw): string
{
    $raw = trim($raw);
    if (preg_match('/^\d+(\.\d+)?E\+?\d+$/i', $raw)) { // notação científica que veio de CSV
        $raw = sprintf('%.0f', (float)$raw);
    }
    $raw = preg_replace('/\.0+$/', '', $raw) ?? $raw;
    $d = ltrim(preg_replace('/\D+/', '', $raw) ?? '', '0');
    if (strlen($d) === 10 || strlen($d) === 11) {
        $d = '55' . $d;
    }
    if (!str_starts_with($d, '55') || (strlen($d) !== 12 && strlen($d) !== 13)) {
        return '';
    }
    $ddd = (int)substr($d, 2, 2);
    if ($ddd < 11 || $ddd > 99) {
        return '';
    }
    return $d;
}

// ===================== ESCRITA (.xlsx) =====================

/** Gera e envia um .xlsx simples (todas as células como texto, cabeçalho em negrito). */
function xlsx_download(string $filename, array $header, iterable $rows): never
{
    if (!class_exists('ZipArchive')) {
        csv_download(preg_replace('/\.xlsx$/', '.csv', $filename) ?? $filename, $header, $rows);
    }
    $esc = fn($v) => htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $col = function (int $i): string {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }
        return $s;
    };
    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<cols>';
    foreach ($header as $i => $_) {
        $sheet .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . ($i === 0 ? 24 : 20) . '" customWidth="1"/>';
    }
    $sheet .= '</cols><sheetData>';
    $r = 1;
    $line = function (array $vals, bool $bold) use (&$r, $esc, $col): string {
        $x = '<row r="' . $r . '">';
        foreach (array_values($vals) as $i => $v) {
            $x .= '<c r="' . $col($i) . $r . '" t="inlineStr"' . ($bold ? ' s="1"' : '') . '><is><t xml:space="preserve">' . $esc($v ?? '') . '</t></is></c>';
        }
        $r++;
        return $x . '</row>';
    };
    $sheet .= $line($header, true);
    foreach ($rows as $row) {
        $sheet .= $line((array)$row, false);
    }
    $sheet .= '</sheetData></worksheet>';

    $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
    $z = new ZipArchive();
    $z->open($tmp, ZipArchive::OVERWRITE);
    $z->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
    $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $z->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Relatório" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    $z->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
    $z->addFromString('xl/worksheets/sheet1.xml', $sheet);
    $z->close();

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    @unlink($tmp);
    exit;
}

// ===================== FORMATAÇÃO WHATSAPP =====================

/** Converte *negrito*, _itálico_ e ~riscado~ em HTML (texto já escapado). */
function wa_format_html(string $text): string
{
    $h = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $h = preg_replace('/(?<![\w*])\*(?!\s)([^*\n]+?)(?<!\s)\*(?![\w*])/u', '<strong>$1</strong>', $h) ?? $h;
    $h = preg_replace('/(?<![\w_])_(?!\s)([^_\n]+?)(?<!\s)_(?![\w_])/u', '<em>$1</em>', $h) ?? $h;
    $h = preg_replace('/(?<![\w~])~(?!\s)([^~\n]+?)(?<!\s)~(?![\w~])/u', '<del>$1</del>', $h) ?? $h;
    return $h; // as quebras de linha são mantidas pelo CSS (white-space: pre-wrap)
}
