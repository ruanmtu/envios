<?php
/**
 * Mostra ou baixa um arquivo de uma conversa (foto, áudio, vídeo, documento).
 * Arquivos recebidos são baixados da Meta na primeira vez e guardados no servidor.
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require_login();
session_write_close();

$id = (int)get('id');
$m = q('SELECT * FROM conversas WHERE id = ?', [$id])->fetch();
if (!$m || (!$m['midia_arquivo'] && !$m['midia_id'])) {
    http_response_code(404);
    exit('Arquivo não encontrado.');
}
$path = midia_caminho($m['midia_arquivo']);
if (!$path && $m['midia_id']) {
    @set_time_limit(180);
    $r = WhatsApp::fromSettings()->downloadMedia((string)$m['midia_id']);
    if (!$r['ok']) {
        http_response_code(502);
        exit('Não foi possível baixar este arquivo da Meta. A Meta guarda as mídias recebidas por até 30 dias.');
    }
    $mime = (string)($m['midia_mime'] ?: $r['mime']);
    $rel = midia_salvar_bin($r['bin'], $mime, (string)$m['midia_nome']);
    q('UPDATE conversas SET midia_arquivo = ?, midia_mime = ?, midia_tamanho = ? WHERE id = ?', [$rel, $mime, strlen($r['bin']), $id]);
    $m['midia_mime'] = $mime;
    $path = midia_caminho($rel);
}
if (!$path) {
    http_response_code(404);
    exit('Arquivo não encontrado.');
}
$mime = (string)($m['midia_mime'] ?: 'application/octet-stream');
$nome = (string)($m['midia_nome'] ?: ('arquivo-' . $id . '.' . midia_ext($mime)));
// só tipos seguros abrem no navegador; o resto é baixado
$inline = (bool)preg_match('#^(image/(jpeg|png|webp|gif)|audio/|video/(mp4|3gpp|webm)|application/pdf)#', $mime);
midia_enviar($path, $mime, $nome, get('baixar') === '1' || !$inline);
