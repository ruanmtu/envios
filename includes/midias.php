<?php
declare(strict_types=1);

/**
 * Arquivos das conversas (fotos, áudios, vídeos, documentos).
 * Ficam em includes/midias/AAAAMM/ (pasta bloqueada para acesso direto) e são servidos por midia.php, só para quem está logado.
 */
const MIDIA_DIR = APP_ROOT . '/includes/midias';

/** Extensão a partir do tipo do arquivo. */
function midia_ext(string $mime, string $nome = ''): string
{
    $e = strtolower(pathinfo($nome, PATHINFO_EXTENSION));
    if ($e !== '' && preg_match('/^[a-z0-9]{1,5}$/', $e)) {
        return $e;
    }
    return [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif',
        'video/mp4' => 'mp4', 'video/3gpp' => '3gp', 'audio/ogg' => 'ogg', 'audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a',
        'audio/aac' => 'aac', 'audio/amr' => 'amr', 'audio/webm' => 'webm', 'application/pdf' => 'pdf',
        'application/msword' => 'doc', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.ms-excel' => 'xls', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.ms-powerpoint' => 'ppt', 'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
        'text/plain' => 'txt', 'text/csv' => 'csv', 'application/zip' => 'zip',
    ][strtolower(explode(';', $mime)[0])] ?? 'bin';
}

/** Grava o conteúdo na pasta de mídias e devolve o caminho relativo (AAAAMM/arquivo.ext). */
function midia_salvar_bin(string $bin, string $mime, string $nome = ''): string
{
    $sub = date('Ym');
    $dir = MIDIA_DIR . '/' . $sub;
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    $rel = $sub . '/' . bin2hex(random_bytes(12)) . '.' . midia_ext($mime, $nome);
    if (file_put_contents(MIDIA_DIR . '/' . $rel, $bin) === false) {
        throw new RuntimeException('Não foi possível gravar o arquivo no servidor (verifique o espaço e as permissões da pasta includes/midias).');
    }
    return $rel;
}

function midia_caminho(?string $rel): ?string
{
    if (!$rel || str_contains($rel, '..')) {
        return null;
    }
    $p = MIDIA_DIR . '/' . $rel;
    return is_file($p) ? $p : null;
}

/** Tipo de arquivo detectado pelo conteúdo (não confia só na extensão enviada pelo navegador). */
function midia_mime_real(string $path, string $nomeOriginal = '', string $mimeNavegador = ''): string
{
    $m = '';
    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        $m = $fi ? (string)finfo_file($fi, $path) : '';
    }
    $ext = strtolower(pathinfo($nomeOriginal, PATHINFO_EXTENSION));
    if ($m === '' || $m === 'application/octet-stream') {
        $m = $mimeNavegador !== '' ? strtolower(explode(';', $mimeNavegador)[0]) : 'application/octet-stream';
    }
    if (in_array($m, ['video/webm', 'audio/webm'], true)) {
        return 'audio/webm';
    }
    if (in_array($m, ['application/ogg', 'video/ogg', 'audio/x-ogg'], true) || ($ext === 'ogg' && str_starts_with($m, 'audio'))) {
        return 'audio/ogg';
    }
    if (in_array($m, ['audio/x-m4a', 'audio/m4a'], true) || (in_array($m, ['video/mp4', 'audio/mp4'], true) && in_array($ext, ['m4a', 'aac'], true))) {
        return 'audio/mp4';
    }
    if (in_array($m, ['audio/mp3', 'audio/x-mpeg', 'audio/mpeg3'], true)) {
        return 'audio/mpeg';
    }
    if ($m === 'audio/x-aac') {
        return 'audio/aac';
    }
    return $m;
}

/**
 * Como o WhatsApp aceita cada arquivo: [tipo da mensagem, erro ou null].
 * Imagem: JPG/PNG até 5 MB · Vídeo: MP4/3GP até 16 MB · Áudio: OGG(opus)/MP3/M4A/AAC/AMR até 16 MB · Documento: até 100 MB.
 */
function midia_tipo_whatsapp(string $mime, int $tamanho, string $nome): array
{
    $mb = $tamanho / 1048576;
    if (in_array($mime, ['image/jpeg', 'image/png'], true)) {
        return $mb <= 5 ? ['image', null] : ['document', null];
    }
    if ($mime === 'image/webp' && $mb <= 0.5 && preg_match('/sticker|figurinha/i', $nome)) {
        return ['sticker', null];
    }
    if (in_array($mime, ['video/mp4', 'video/3gpp'], true)) {
        return $mb <= 16 ? ['video', null] : ['document', null];
    }
    if (in_array($mime, ['audio/ogg', 'audio/mpeg', 'audio/mp4', 'audio/aac', 'audio/amr', 'audio/x-m4a', 'audio/mp3'], true)) {
        return $mb <= 16 ? ['audio', null] : [null, 'Áudio maior que 16 MB: o WhatsApp não aceita.'];
    }
    if ($mime === 'audio/webm') {
        return [null, 'Este áudio está em WEBM, que o WhatsApp não aceita. Use MP3, M4A ou OGG.'];
    }
    if ($mb > 100) {
        return [null, 'Arquivo maior que 100 MB: o WhatsApp não aceita.'];
    }
    return ['document', null];
}

function tamanho_legivel(?int $b): string
{
    if (!$b) {
        return '';
    }
    if ($b < 1024) {
        return $b . ' B';
    }
    if ($b < 1048576) {
        return number_format($b / 1024, 0, ',', '.') . ' KB';
    }
    return number_format($b / 1048576, 1, ',', '.') . ' MB';
}

/** Texto curto para listas e notificações (ex.: "📷 Foto", "🎤 Áudio"). */
function midia_rotulo(array $m): string
{
    $t = trim((string)($m['texto'] ?? ''));
    $r = match ((string)($m['tipo'] ?? 'text')) {
        'image' => '📷 Foto',
        'video' => '🎬 Vídeo',
        'audio' => '🎤 Áudio',
        'document' => '📄 ' . ((string)($m['midia_nome'] ?? '') ?: 'Documento'),
        'sticker' => '🙂 Figurinha',
        default => '',
    };
    if ($r === '') {
        return $t;
    }
    return $t !== '' ? $r . ' · ' . $t : $r;
}

/** Envia o arquivo ao navegador (com suporte a "Range", necessário para áudio e vídeo). */
function midia_enviar(string $path, string $mime, string $nome, bool $baixar): never
{
    $tam = filesize($path);
    $ini = 0;
    $fim = $tam - 1;
    header('Content-Type: ' . $mime);
    header('Accept-Ranges: bytes');
    header('Cache-Control: private, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    $seguro = preg_replace('/[^\w.\- ]+/u', '_', $nome) ?: 'arquivo';
    header('Content-Disposition: ' . ($baixar ? 'attachment' : 'inline') . '; filename="' . $seguro . '"; filename*=UTF-8\'\'' . rawurlencode($nome));
    if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', (string)$_SERVER['HTTP_RANGE'], $m)) {
        if ($m[1] !== '') {
            $ini = (int)$m[1];
            $fim = $m[2] !== '' ? min((int)$m[2], $tam - 1) : $tam - 1;
        } elseif ($m[2] !== '') {
            $ini = max(0, $tam - (int)$m[2]);
        }
        if ($ini > $fim || $ini >= $tam) {
            http_response_code(416);
            header('Content-Range: bytes */' . $tam);
            exit;
        }
        http_response_code(206);
        header('Content-Range: bytes ' . $ini . '-' . $fim . '/' . $tam);
    }
    header('Content-Length: ' . ($fim - $ini + 1));
    $fh = fopen($path, 'rb');
    fseek($fh, $ini);
    $restante = $fim - $ini + 1;
    while ($restante > 0 && !feof($fh)) {
        $chunk = fread($fh, (int)min(65536, $restante));
        if ($chunk === false) {
            break;
        }
        echo $chunk;
        $restante -= strlen($chunk);
        flush();
    }
    fclose($fh);
    exit;
}

/** Converte valores do php.ini como "100M" em bytes. */
function midia_ini_bytes(string $v): int
{
    $v = trim($v);
    if ($v === '') {
        return 0;
    }
    $n = (float)$v;
    return (int)match (strtolower(substr($v, -1))) {
        'g' => $n * 1073741824,
        'm' => $n * 1048576,
        'k' => $n * 1024,
        default => $n,
    };
}
