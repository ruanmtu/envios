<?php
/**
 * Processa a fila de envio. Deve rodar a cada minuto pelo Cron Job da Hostinger.
 *   Comando (hPanel → Avançado → Cron Jobs → tipo PHP):  caminho/para/cron/enviar.php
 *   Alternativa por URL: https://seusite.com.br/cron/enviar.php?chave=SUA_CHAVE
 */
declare(strict_types=1);
define('NO_SESSION', true);
define('FILA_ECHO', true);
require dirname(__DIR__) . '/includes/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    $k = $_GET['chave'] ?? '';
    if (!is_string($k) || $k === '' || !hash_equals((string)setting('cron_chave', ''), $k)) {
        http_response_code(403);
        exit('Acesso negado');
    }
    header('Content-Type: text/plain; charset=utf-8');
}

@set_time_limit(120);
ignore_user_abort(true);

try {
    fila_executar(50, true);
} catch (Throwable $e) {
    out('Erro: ' . $e->getMessage());
    throw $e;
}
