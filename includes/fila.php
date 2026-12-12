<?php
declare(strict_types=1);

/**
 * Fila de envio: usada pelo Cron (cron/enviar.php) e também disparada na hora
 * em que uma campanha é iniciada e enquanto a página da campanha está aberta.
 * Um trava no MySQL (GET_LOCK) garante que só uma execução envie por vez.
 */

function out(string $s): void
{
    $linha = date('H:i:s') . ' ' . $s;
    $GLOBALS['fila_log'][] = $linha;
    if (defined('FILA_ECHO')) {
        echo $linha . PHP_EOL;
    }
}

// Códigos de erro da Meta
const ERR_TOKEN = ['190', '10', '200', '3'];                                  // token/permissão
const ERR_RATE = ['4', '80007', '130429', '131048', '131056', '133016'];     // limites de velocidade: tenta depois
// problemas no template, pagamento ou conta: pausa a campanha para não gerar falhas em massa
const ERR_TEMPLATE = ['132000', '132001', '132005', '132007', '132012', '132015', '132016', '132068', '132069', '131042', '131031', '368'];
const ERR_TEMP = ['1', '2', '131000', '131016', 'rede'];                    // falhas temporárias

function run_queue(int $maxSegundos = 50, bool $doCron = true): void
{
    if ($doCron) {
        setting_set('cron_ultima', date('Y-m-d H:i:s'));
    }

    // destrava mensagens presas (ex.: execução interrompida)
    q("UPDATE campanha_mensagens SET status = 'pendente' WHERE status = 'processando' AND atualizado_em < (NOW() - INTERVAL 10 MINUTE)");

    // ativa campanhas agendadas
    $n = q("UPDATE campanhas SET status = 'enviando', iniciado_em = COALESCE(iniciado_em, NOW())
            WHERE status = 'agendada' AND agendar_para <= NOW()")->rowCount();
    if ($n) {
        out("$n campanha(s) agendada(s) iniciada(s).");
    }

    $wa = WhatsApp::fromSettings();
    if (!$wa->configured()) {
        out('API da Meta não configurada.');
        return;
    }

    $limite = (int)setting('limite_diario', '250');
    $lote = max(1, min(500, (int)setting('lote_por_minuto', '30')));
    $intervalo = max(0, min(5000, (int)setting('intervalo_ms', '300')));

    $usados = (int)q('SELECT COUNT(DISTINCT telefone) FROM campanha_mensagens
                      WHERE wamid IS NOT NULL AND enviado_em >= (NOW() - INTERVAL 24 HOUR)')->fetchColumn();
    $disponivel = $limite > 0 ? $limite - $usados : PHP_INT_MAX;
    if ($disponivel <= 0) {
        out("Limite de $limite contatos em 24h atingido ($usados). Aguardando.");
        finish_campaigns();
        return;
    }
    // respeita o ritmo "mensagens por minuto", mesmo que a fila seja chamada várias vezes no mesmo minuto
    $ultimoMinuto = (int)q('SELECT COUNT(*) FROM campanha_mensagens WHERE enviado_em >= (NOW() - INTERVAL 60 SECOND)')->fetchColumn();
    $qtd = (int)min($lote - $ultimoMinuto, $disponivel);
    if ($qtd <= 0) {
        out('Ritmo por minuto atingido; o próximo lote sai em instantes.');
        return;
    }

    $rows = q("SELECT m.id, m.campanha_id, m.contato_id, m.telefone, m.tentativas, m.variaveis,
                      ct.id AS cid, ct.nome, ct.campo1, ct.campo2, ct.campo3, ct.campo4, ct.campo5, ct.campo6, ct.campo7, ct.campo8, ct.campo9, ct.campo10, ct.optin, ct.optout
               FROM campanha_mensagens m
               JOIN campanhas k ON k.id = m.campanha_id
               LEFT JOIN contatos ct ON ct.id = m.contato_id
               WHERE k.status = 'enviando' AND m.status = 'pendente'
               ORDER BY m.campanha_id, m.id
               LIMIT $qtd")->fetchAll();

    if (!$rows) {
        out('Nada na fila.');
        finish_campaigns();
        return;
    }

    $camps = [];
    $pausadas = [];
    $enviados = $falhas = 0;
    $inicio = microtime(true);

    foreach ($rows as $r) {
        if (microtime(true) - $inicio > $maxSegundos) {
            break;
        }
        $mid = (int)$r['id'];
        $cid = (int)$r['campanha_id'];
        if (isset($pausadas[$cid])) {
            continue;
        }
        if (!$r['cid'] || (int)$r['optout'] === 1 || (int)$r['optin'] !== 1) {
            q("UPDATE campanha_mensagens SET status = 'cancelada', erro = 'Contato sem opt-in, descadastrado ou excluído', atualizado_em = NOW() WHERE id = ?", [$mid]);
            continue;
        }
        // reserva a mensagem (evita envio duplicado)
        if (q("UPDATE campanha_mensagens SET status = 'processando', atualizado_em = NOW() WHERE id = ? AND status = 'pendente'", [$mid])->rowCount() === 0) {
            continue;
        }
        if (!isset($camps[$cid])) {
            $k = q('SELECT * FROM campanhas WHERE id = ?', [$cid])->fetch();
            $camps[$cid] = ['nome' => $k['template_nome'], 'idioma' => $k['template_idioma'], 'cfg' => json_decode((string)$k['config'], true) ?: []];
        }
        $camp = $camps[$cid];
        // última verificação: esse número já recebeu? (contato duplicado, número com/sem 9, outra campanha)
        $motivoRepetido = fila_ja_recebeu($mid, $cid, (string)$r['telefone'], (string)$camp['nome']);
        if ($motivoRepetido !== null) {
            q("UPDATE campanha_mensagens SET status = 'cancelada', erro_codigo = 'duplicado', erro = ?, atualizado_em = NOW() WHERE id = ?", [$motivoRepetido, $mid]);
            out("Ignorado {$r['telefone']}: $motivoRepetido");
            continue;
        }
        $contato = ['nome' => $r['nome'], 'telefone' => $r['telefone']];
        foreach (campo_keys() as $k) {
            $contato[$k] = $r[$k];
        }

        $valores = $r['variaveis'] ? (json_decode((string)$r['variaveis'], true) ?: null) : null;
        $res = $wa->sendTemplate($r['telefone'], $camp['nome'], $camp['idioma'], build_components($camp['cfg'], $contato, $valores));

        if ($res['ok']) {
            $wamid = $res['data']['messages'][0]['id'] ?? null;
            q("UPDATE campanha_mensagens SET status = 'enviada', wamid = ?, enviado_em = NOW(), atualizado_em = NOW(),
               tentativas = tentativas + 1, erro = NULL, erro_codigo = NULL WHERE id = ?", [$wamid, $mid]);
            $enviados++;
        } else {
            $code = (string)$res['error']['code'];
            $msg = mb_substr($res['error']['message'], 0, 480);
            $tent = (int)$r['tentativas'] + 1;

            if (in_array($code, ERR_TOKEN, true) || $res['status'] === 401) {
                q("UPDATE campanha_mensagens SET status = 'pendente', atualizado_em = NOW() WHERE id = ?", [$mid]);
                q("UPDATE campanhas SET status = 'pausada' WHERE status = 'enviando'");
                log_event('erro', 'Token da Meta inválido ou sem permissão. Campanhas pausadas. Atualize o token em Configurações.', $res['error']);
                out("ERRO de autenticação ($code): $msg. Campanhas pausadas.");
                return;
            }
            if (in_array($code, ERR_RATE, true)) {
                q("UPDATE campanha_mensagens SET status = 'pendente', atualizado_em = NOW() WHERE id = ?", [$mid]);
                log_event('aviso', "Limite de velocidade da Meta ($code). Envio retomado no próximo minuto.", $res['error']);
                out("Limite de velocidade ($code). Parando esta execução.");
                break;
            }
            if (in_array($code, ERR_TEMPLATE, true)) {
                q("UPDATE campanha_mensagens SET status = 'falhou', erro_codigo = ?, erro = ?, tentativas = ?, atualizado_em = NOW() WHERE id = ?", [$code, $msg, $tent, $mid]);
                q("UPDATE campanhas SET status = 'pausada' WHERE id = ?", [$cid]);
                $pausadas[$cid] = true;
                log_event('erro', "Campanha #$cid pausada: problema no template, pagamento ou conta ($code) - $msg", $res['error']);
                out("Campanha #$cid pausada: template ($code) $msg");
                $falhas++;
                continue;
            }
            if ((in_array($code, ERR_TEMP, true) || $res['status'] >= 500) && $tent < 3) {
                q("UPDATE campanha_mensagens SET status = 'pendente', tentativas = ?, erro_codigo = ?, erro = ?, atualizado_em = NOW() WHERE id = ?", [$tent, $code, $msg, $mid]);
                out("Falha temporária ($code) para {$r['telefone']}, nova tentativa depois.");
                if ($code === 'rede') {
                    break;
                }
                continue;
            }
            q("UPDATE campanha_mensagens SET status = 'falhou', erro_codigo = ?, erro = ?, tentativas = ?, atualizado_em = NOW() WHERE id = ?", [$code, $msg, $tent, $mid]);
            if ($code === '131050') { // usuário parou de receber marketing
                apply_optout((int)$r['cid']);
            }
            $falhas++;
        }
        if ($intervalo > 0) {
            usleep($intervalo * 1000);
        }
    }
    out("Enviadas: $enviados · Falhas: $falhas · Usados 24h: " . ($usados + $enviados) . ($limite > 0 ? "/$limite" : ''));
    finish_campaigns();
}

/**
 * Diz se o número já recebeu (ou está recebendo) esta mensagem. Devolve o motivo ou null.
 * Considera o número com e sem o nono dígito.
 */
function fila_ja_recebeu(int $mid, int $cid, string $telefone, string $template): ?string
{
    $vars = phone_variants($telefone);
    $in = implode(',', array_fill(0, count($vars), '?'));
    $mesma = q("SELECT id FROM campanha_mensagens
                WHERE campanha_id = ? AND id <> ? AND telefone IN ($in)
                  AND (wamid IS NOT NULL OR status IN ('processando','enviada','entregue','lida'))
                LIMIT 1", array_merge([$cid, $mid], $vars))->fetchColumn();
    if ($mesma) {
        return 'Número repetido nesta campanha: já recebeu a mensagem, não foi enviada de novo';
    }
    $horas = max(0, min(720, (int)setting('bloquear_repetido_horas', '24')));
    if ($horas > 0 && $template !== '') {
        $outra = q("SELECT m.campanha_id FROM campanha_mensagens m JOIN campanhas k ON k.id = m.campanha_id
                    WHERE m.id <> ? AND m.campanha_id <> ? AND m.telefone IN ($in) AND k.template_nome = ?
                      AND m.wamid IS NOT NULL AND m.enviado_em >= (NOW() - INTERVAL $horas HOUR)
                    LIMIT 1", array_merge([$mid, $cid], $vars, [$template]))->fetchColumn();
        if ($outra) {
            return "Já recebeu este mesmo template nas últimas {$horas}h (campanha #$outra)";
        }
    }
    return null;
}

/**
 * Tira da fila os números repetidos de uma campanha (mesmo número em contatos diferentes,
 * com e sem o nono dígito). Fica só a primeira ocorrência. Devolve quantos foram ignorados.
 */
function fila_remover_repetidos(int $cid): int
{
    $vistos = [];
    foreach (q("SELECT telefone FROM campanha_mensagens WHERE campanha_id = ? AND status <> 'pendente' AND status <> 'cancelada'", [$cid])->fetchAll() as $r) {
        $vistos[phone_chave((string)$r['telefone'])] = true;
    }
    $repetidos = [];
    foreach (q("SELECT id, telefone FROM campanha_mensagens WHERE campanha_id = ? AND status = 'pendente' ORDER BY id", [$cid])->fetchAll() as $r) {
        $chave = phone_chave((string)$r['telefone']);
        if (isset($vistos[$chave])) {
            $repetidos[] = (int)$r['id'];
        } else {
            $vistos[$chave] = true;
        }
    }
    foreach (array_chunk($repetidos, 500) as $lote) {
        $in = implode(',', array_fill(0, count($lote), '?'));
        q("UPDATE campanha_mensagens SET status = 'cancelada', erro_codigo = 'duplicado',
             erro = 'Número repetido na lista: enviado só uma vez', atualizado_em = NOW() WHERE id IN ($in)", $lote);
    }
    return count($repetidos);
}

function finish_campaigns(): void
{
    $n = q("UPDATE campanhas k SET status = 'concluida', concluido_em = NOW()
            WHERE k.status = 'enviando' AND NOT EXISTS (
              SELECT 1 FROM campanha_mensagens m WHERE m.campanha_id = k.id AND m.status IN ('pendente','processando'))")->rowCount();
    if ($n) {
        out("$n campanha(s) concluída(s).");
    }
}


/** Executa um ciclo da fila com trava. Retorna false se outra execução já estava rodando. */
function fila_executar(int $maxSegundos = 50, bool $doCron = true): bool
{
    $lock = (int)q("SELECT GET_LOCK('disparador_fila', 0)")->fetchColumn();
    if ($lock !== 1) {
        out('Outra execução já está em andamento.');
        return false;
    }
    try {
        run_queue($maxSegundos, $doCron);
    } finally {
        q("SELECT RELEASE_LOCK('disparador_fila')");
    }
    return true;
}

/**
 * Responde ao navegador na hora (redirecionando) e continua processando a fila em segundo plano.
 * Assim a tela não fica "pensando" enquanto as mensagens saem.
 */
function redirecionar_e_processar(string $url, int $maxSegundos = 40): never
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close(); // libera a sessão para o usuário continuar navegando
    }
    ignore_user_abort(true);
    @set_time_limit($maxSegundos + 30);
    header('Location: ' . $url);
    header('Connection: close');
    header('Content-Length: 0');
    if (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    } elseif (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } else {
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        flush();
    }
    try {
        fila_executar($maxSegundos, false);
    } catch (Throwable $e) {
        error_log('[disparador] fila: ' . $e->getMessage());
    }
    exit;
}
