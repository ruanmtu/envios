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

/** Lê um .csv (; , ou tab), em UTF-8 ou Windows-1252. Retorna [nº da linha => células]. */
function csv_read(string $path): array
{
    $content = (string)file_get_contents($path);
    $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
    if (!mb_check_encoding($content, 'UTF-8')) {
        $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
    }
    $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
    $first = $lines[0] ?? '';
    $counts = [';' => substr_count($first, ';'), ',' => substr_count($first, ','), "\t" => substr_count($first, "\t")];
    arsort($counts);
    $delim = (string)array_key_first($counts);
    $rows = [];
    foreach ($lines as $i => $line) {
        $rows[$i + 1] = $line === '' ? [] : array_map('strval', str_getcsv($line, $delim, '"', ''));
    }
    return $rows;
}

function planilha_read(string $path, string $originalName): array
{
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if ($ext === 'xlsx') {
        return xlsx_read($path);
    }
    if (in_array($ext, ['csv', 'txt'], true)) {
        return csv_read($path);
    }
    throw new RuntimeException('Formato não aceito. Envie um arquivo .xlsx (Excel) ou .csv.');
}

// ===================== CABEÇALHO =====================

/** Normaliza o título de uma coluna: minúsculas, sem acentos, espaços simples. */
function header_norm(string $h): string
{
    $h = strtolower(strip_accents(trim($h)));
    return trim(preg_replace('/\s+/', ' ', $h) ?? $h);
}

/**
 * Localiza as colunas usadas pela importação, pelo nome do cabeçalho.
 * Retorna ['whatsapp' => idx, 'primeiro_nome' => idx, 'nome' => idx, 'campo1' => idx, ...] (só as encontradas).
 */
function planilha_detect_columns(array $header): array
{
    $found = [];
    foreach ($header as $i => $h) {
        $n = header_norm((string)$h);
        if ($n === '') {
            continue;
        }
        $key = null;
        if (in_array($n, ['whatsapp', 'whats app', 'telefone', 'celular'], true)) {
            $key = 'whatsapp';
        } elseif (in_array($n, ['primeiro nome', 'primeironome', 'primeiro_nome'], true)) {
            $key = 'primeiro_nome';
        } elseif (in_array($n, ['nome', 'nome completo'], true)) {
            $key = 'nome';
        } elseif (preg_match('/^campo\s*_?\s*([1-4])(\s*\(.*\))?$/', $n, $m)) {
            $key = 'campo' . $m[1];
        }
        if ($key !== null && !isset($found[$key])) {
            $found[$key] = $i; // fica com a primeira ocorrência
        }
    }
    return $found;
}

/** Rótulos das origens que podem preencher uma variável. */
function planilha_fontes(): array
{
    return [
        'primeiro_nome' => 'Primeiro nome (ou 1ª palavra de "Nome")',
        'campo1' => 'Campo 1 (cargo)',
        'campo2' => 'Campo 2',
        'campo3' => 'Campo 3',
        'campo4' => 'Campo 4',
        'fixo' => 'Texto fixo (igual para todos)',
    ];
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
