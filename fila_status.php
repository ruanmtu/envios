<?php
/**
 * Chamado pela página da campanha a cada poucos segundos:
 * processa um lote da fila (se houver) e devolve o andamento.
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

$u = current_user();
if (!$u || !is_post()) {
    http_response_code(403);
    exit(json_encode(['ok' => false]));
}
csrf_check();
$id = (int)post('id');
session_write_close(); // não segura a sessão enquanto envia

$c = q('SELECT status FROM campanhas WHERE id = ?', [$id])->fetch();
if (!$c) {
    exit(json_encode(['ok' => false]));
}
if (in_array($c['status'], ['enviando', 'agendada'], true)) {
    try {
        fila_executar(20, false);
    } catch (Throwable $e) {
        error_log('[disparador] fila_status: ' . $e->getMessage());
    }
    $c = q('SELECT status FROM campanhas WHERE id = ?', [$id])->fetch() ?: $c;
}
$st = [];
foreach (q('SELECT status, COUNT(*) n FROM campanha_mensagens WHERE campanha_id = ? GROUP BY status', [$id])->fetchAll() as $r) {
    $st[$r['status']] = (int)$r['n'];
}
ksort($st);
echo json_encode(['ok' => true, 'status' => $c['status'], 'contagem' => $st, 'assinatura' => md5($c['status'] . json_encode($st))]);
