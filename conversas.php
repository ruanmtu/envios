<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();

$tel = preg_replace('/\D+/', '', get('tel') ?: post('tel')) ?? '';
$filtro = get('f');
$busca = get('q');
$qsLista = array_filter(['f' => $filtro, 'q' => $busca]);
$urlConversa = fn(string $t): string => 'conversas.php?' . http_build_query(array_merge($qsLista, ['tel' => $t]));

// ===================== RESPOSTAS RÁPIDAS =====================
if (is_post() && in_array(post('op'), ['qr_salvar', 'qr_excluir'], true)) {
    csrf_check();
    if (post('op') === 'qr_salvar') {
        $atalho = mb_substr(trim(post('atalho'), " /"), 0, 40);
        $texto = mb_substr(trim((string)($_POST['texto'] ?? '')), 0, 4096);
        if ($atalho === '' || $texto === '') {
            flash('erro', 'Informe o atalho e o texto da resposta rápida.');
        } else {
            q('INSERT INTO respostas_rapidas (atalho, texto, criado_em) VALUES (?, ?, NOW())', [$atalho, $texto]);
            flash('sucesso', 'Resposta rápida salva.');
        }
    } else {
        q('DELETE FROM respostas_rapidas WHERE id = ?', [(int)post('id')]);
        flash('sucesso', 'Resposta rápida excluída.');
    }
    redirect('conversas.php?acao=respostas');
}

/** Tiques de status (✓ enviada, ✓✓ entregue, ✓✓ azul lida). */
function wa_tick(?string $st): string
{
    $svg1 = '<svg viewBox="0 0 16 11" width="16" height="11" aria-hidden="true"><path d="M11.1 0.6L4.8 7.4 2 4.5 0.9 5.6l3.9 4 7.4-7.9z" fill="currentColor"/></svg>';
    $svg2 = '<svg viewBox="0 0 18 11" width="18" height="11" aria-hidden="true"><path d="M12.1 0.6L5.8 7.4 3 4.5 1.9 5.6l3.9 4 7.4-7.9zM16.2 0.6L9.9 7.4l-.9-.9-1.1 1.1 2 2.1 7.4-7.9z" fill="currentColor"/></svg>';
    return match ($st) {
        'lida' => '<span class="tick lida" title="Lida">' . $svg2 . '</span>',
        'entregue' => '<span class="tick" title="Entregue">' . $svg2 . '</span>',
        'enviada' => '<span class="tick" title="Enviada">' . $svg1 . '</span>',
        'falhou' => '<span class="tick falhou" title="Falhou">!</span>',
        default => '<span class="tick" title="Enviando">' . $svg1 . '</span>',
    };
}

/** Texto com formatação do WhatsApp (*negrito*, _itálico_, ~riscado~) e links clicáveis. */
function wa_texto_html(string $t): string
{
    $h = wa_format_html($t);
    return preg_replace('~(?<![="\'>])\b(https?://[^\s<]+[^\s<.,;:!?)\]])~u', '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>', $h) ?? $h;
}

/** HTML de um balão da conversa (texto, foto, vídeo, áudio, documento ou figurinha). */
function msg_html(array $m): string
{
    $id = (int)$m['id'];
    $tipo = (string)($m['tipo'] ?? 'text');
    $dir = $m['direcao'] === 'saida' ? 'saida' : 'entrada';
    $temMidia = !empty($m['midia_id']) || !empty($m['midia_arquivo']);
    $url = 'midia.php?id=' . $id;
    $corpo = '';
    if ($temMidia) {
        $nome = (string)($m['midia_nome'] ?? '');
        switch ($tipo) {
            case 'image':
                $corpo = '<a class="wa-img" href="' . $url . '" target="_blank" data-lightbox><img src="' . $url . '" loading="lazy" alt="Foto"></a>';
                break;
            case 'sticker':
                $corpo = '<img class="wa-sticker" src="' . $url . '" loading="lazy" alt="Figurinha">';
                break;
            case 'video':
                $corpo = '<video class="wa-video" src="' . $url . '" controls preload="metadata"></video>';
                break;
            case 'audio':
                $corpo = '<div class="wa-audio"><span class="wa-audio-ic"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0 0 14 0M12 17v4M8 21h8"/></svg></span><audio src="' . $url . '" controls preload="metadata"></audio></div>';
                break;
            default:
                $ext = strtoupper(midia_ext((string)($m['midia_mime'] ?? ''), $nome));
                $corpo = '<a class="wa-doc" href="' . $url . '" target="_blank" rel="noopener">'
                    . '<span class="wa-doc-ic ext-' . e(strtolower($ext)) . '">' . e(mb_substr($ext, 0, 4)) . '</span>'
                    . '<span class="wa-doc-txt"><strong>' . e($nome !== '' ? $nome : 'Documento') . '</strong><small>' . e(trim(tamanho_legivel(isset($m['midia_tamanho']) ? (int)$m['midia_tamanho'] : null) . ' · ' . $ext, ' ·')) . '</small></span>'
                    . '<span class="wa-doc-baixar" title="Baixar" data-baixar="' . $url . '&baixar=1"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg></span></a>';
        }
    }
    $texto = trim((string)($m['texto'] ?? ''));
    $hora = date('H:i', strtotime((string)$m['criado_em']));
    return '<div class="msg ' . $dir . ' tipo-' . e($tipo) . ($temMidia ? ' tem-midia' : '') . '" data-id="' . $id . '">'
        . $corpo
        . ($texto !== '' ? '<div class="wa-texto">' . wa_texto_html($texto) . '</div>' : '')
        . '<small class="wa-meta">' . $hora . ($dir === 'saida' ? ' ' . wa_tick($m['status'] ?? null) : '') . '</small></div>';
}

// ===================== ATUALIZAÇÃO AUTOMÁTICA (JSON) =====================
if (get('acao') === 'novas') {
    $after = (int)get('after');
    $out = ['ultimo_global' => (int)q('SELECT COALESCE(MAX(id), 0) FROM conversas')->fetchColumn(), 'msgs' => [], 'status' => []];
    if ($tel !== '') {
        foreach (q('SELECT * FROM conversas WHERE telefone = ? AND id > ? ORDER BY id LIMIT 100', [$tel, $after])->fetchAll() as $m) {
            $out['msgs'][] = ['id' => (int)$m['id'], 'direcao' => $m['direcao'], 'html' => msg_html($m), 'status' => (string)$m['status']];
        }
        if ($out['msgs']) {
            q("UPDATE conversas SET lida = 1 WHERE telefone = ? AND direcao = 'entrada' AND lida = 0", [$tel]);
        }
        foreach (q("SELECT id, status FROM conversas WHERE telefone = ? AND direcao = 'saida' ORDER BY id DESC LIMIT 30", [$tel])->fetchAll() as $m) {
            $out['status'][(int)$m['id']] = wa_tick((string)$m['status']);
        }
    }
    json_out($out);
}

// ===================== ENVIAR / DESCADASTRAR =====================
if (is_post() && !$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    json_out(['ok' => false, 'erro' => 'O arquivo passa do limite do servidor (' . ini_get('post_max_size') . ').'], 413);
}
if (is_post() && $tel !== '') {
    csrf_check();
    $op = post('op');
    $contato = find_contact_by_phone($tel);
    $ajax = post('ajax') === '1';

    if ($op === 'responder') {
        $texto = trim((string)($_POST['texto'] ?? ''));
        $ultima = q("SELECT MAX(criado_em) FROM conversas WHERE telefone = ? AND direcao = 'entrada'", [$tel])->fetchColumn();
        $erro = null;
        if ($texto === '') {
            $erro = 'Digite uma mensagem.';
        } elseif (!$ultima || strtotime((string)$ultima) < time() - 24 * 3600) {
            $erro = 'A janela de 24h desse contato está fechada. Só é possível iniciar a conversa com um template aprovado (crie uma campanha).';
        } else {
            $r = WhatsApp::fromSettings()->sendText($tel, mb_substr($texto, 0, 4096));
            if ($r['ok']) {
                q('INSERT INTO conversas (contato_id, telefone, direcao, tipo, texto, wamid, status, lida, usuario_id, criado_em)
                   VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, NOW())', [
                    $contato['id'] ?? null, $tel, 'saida', 'text', $texto, $r['data']['messages'][0]['id'] ?? null, 'enviada', $user['id'],
                ]);
            } else {
                $erro = 'Não foi possível enviar (código ' . $r['error']['code'] . '): ' . explain_meta_error((string)$r['error']['code'], (string)$r['error']['message']);
            }
        }
        if ($ajax) {
            json_out($erro ? ['ok' => false, 'erro' => $erro] : ['ok' => true], $erro ? 422 : 200);
        }
        if ($erro) {
            flash('erro', $erro);
        }
    }

    if ($op === 'enviar_midia') {
        $erro = null;
        $f = $_FILES['arquivo'] ?? null;
        $legenda = trim((string)($_POST['texto'] ?? ''));
        $ultima = q("SELECT MAX(criado_em) FROM conversas WHERE telefone = ? AND direcao = 'entrada'", [$tel])->fetchColumn();
        if (!$ultima || strtotime((string)$ultima) < time() - 24 * 3600) {
            $erro = 'A janela de 24h desse contato está fechada. Só é possível iniciar a conversa com um template aprovado.';
        } elseif (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $cod = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
            $erro = in_array($cod, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'O arquivo é maior que o limite do servidor (' . ini_get('upload_max_filesize') . ').'
                : 'Não recebi o arquivo. Tente de novo.';
        } else {
            @set_time_limit(300);
            $nomeArq = mb_substr(trim(preg_replace('/[\\\/:*?"<>|\x00-\x1F]+/u', '_', basename((string)$f['name'])) ?? 'arquivo'), 0, 200) ?: 'arquivo';
            $mime = midia_mime_real($f['tmp_name'], $nomeArq, (string)($f['type'] ?? ''));
            $tam = (int)$f['size'];
            [$tipoWa, $erroTipo] = midia_tipo_whatsapp($mime, $tam, $nomeArq);
            if ($erroTipo) {
                $erro = $erroTipo;
            } else {
                $rel = midia_salvar_bin((string)file_get_contents($f['tmp_name']), $mime, $nomeArq);
                $wa = WhatsApp::fromSettings();
                $up = $wa->uploadMedia((string)midia_caminho($rel), $mime, $nomeArq);
                if (!$up['ok']) {
                    $erro = 'A Meta recusou o arquivo (código ' . $up['error']['code'] . '): ' . $up['error']['message'];
                } else {
                    $r = $wa->sendMedia($tel, $tipoWa, (string)$up['data']['id'], $legenda, $nomeArq);
                    if ($r['ok']) {
                        $comLegenda = in_array($tipoWa, ['image', 'video', 'document'], true);
                        q('INSERT INTO conversas (contato_id, telefone, direcao, tipo, texto, midia_id, midia_mime, midia_nome, midia_arquivo, midia_tamanho, wamid, status, lida, usuario_id, criado_em)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, NOW())', [
                            $contato['id'] ?? null, $tel, 'saida', $tipoWa, $comLegenda ? $legenda : '', (string)$up['data']['id'], $mime, $nomeArq, $rel, $tam,
                            $r['data']['messages'][0]['id'] ?? null, 'enviada', $user['id'],
                        ]);
                        if (!$comLegenda && $legenda !== '') { // áudio não tem legenda: vai como mensagem separada
                            $rt = $wa->sendText($tel, mb_substr($legenda, 0, 4096));
                            if ($rt['ok']) {
                                q('INSERT INTO conversas (contato_id, telefone, direcao, tipo, texto, wamid, status, lida, usuario_id, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, NOW())',
                                    [$contato['id'] ?? null, $tel, 'saida', 'text', $legenda, $rt['data']['messages'][0]['id'] ?? null, 'enviada', $user['id']]);
                            }
                        }
                    } else {
                        $erro = 'Não foi possível enviar (código ' . $r['error']['code'] . '): ' . explain_meta_error((string)$r['error']['code'], (string)$r['error']['message']);
                    }
                }
                if ($erro) {
                    @unlink((string)midia_caminho($rel));
                }
            }
        }
        if ($erro) {
            log_event('aviso', 'Falha ao enviar arquivo para ' . format_phone($tel) . ': ' . $erro);
        }
        json_out($erro ? ['ok' => false, 'erro' => $erro] : ['ok' => true], $erro ? 422 : 200);
    }

    if ($op === 'optout' && $contato) {
        apply_optout((int)$contato['id']);
        flash('sucesso', 'Contato descadastrado.');
    }
    if ($op === 'nao_lida') {
        q("UPDATE conversas SET lida = 0 WHERE id = (SELECT id FROM (SELECT MAX(id) id FROM conversas WHERE telefone = ? AND direcao = 'entrada') t)", [$tel]);
        redirect('conversas.php' . ($qsLista ? '?' . http_build_query($qsLista) : ''));
    }
    redirect($urlConversa($tel));
}

$respostasRapidas = q('SELECT * FROM respostas_rapidas ORDER BY atalho')->fetchAll();

// ===================== GERENCIAR RESPOSTAS RÁPIDAS =====================
if (get('acao') === 'respostas') {
    page_header('Respostas rápidas', 'conversas');
    ?>
    <div class="head"><h1>Respostas rápidas</h1><a class="btn sec" href="conversas.php">← Conversas</a></div>
    <div class="cols">
      <div class="card">
        <?php if (!$respostasRapidas): ?>
          <div class="empty"><?= icon('bolt', 34) ?><br>Nenhuma resposta rápida ainda. Crie mensagens prontas para usar no atendimento.</div>
        <?php else: ?>
        <div class="table-wrap"><table>
          <tr><th>Atalho</th><th>Texto</th><th></th></tr>
          <?php foreach ($respostasRapidas as $r): ?>
            <tr>
              <td class="nowrap"><code>/<?= e($r['atalho']) ?></code></td>
              <td class="small" style="white-space:pre-wrap"><?= e($r['texto']) ?></td>
              <td><form method="post" class="inline" data-confirm="Excluir esta resposta rápida?"><?= csrf_field() ?>
                <input type="hidden" name="op" value="qr_excluir"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button class="btn ghost sm" type="submit" aria-label="Excluir"><?= icon('trash', 15) ?></button></form></td>
            </tr>
          <?php endforeach; ?>
        </table></div>
        <?php endif; ?>
      </div>
      <form method="post" class="card">
        <?= csrf_field() ?><input type="hidden" name="op" value="qr_salvar">
        <h2>Nova resposta rápida</h2>
        <label style="margin-top:0">Atalho</label>
        <input type="text" name="atalho" required maxlength="40" placeholder="horario">
        <label>Texto</label>
        <textarea name="texto" required maxlength="4096" placeholder="Nosso horário de atendimento é de segunda a sexta, das 8h às 18h."></textarea>
        <p class="help">Na conversa, digite <code>/</code> + atalho ou clique no botão da resposta para inserir. Você pode usar <code>{primeiro_nome}</code> e <code>{nome}</code>.</p>
        <div class="actions"><button class="btn" type="submit"><?= icon('plus', 16) ?> Salvar</button></div>
      </form>
    </div>
    <?php
    page_footer();
    exit;
}

// ===================== LISTA (coluna da esquerda) =====================
$w = [];
$wp = [];
if ($busca !== '') {
    $dig = preg_replace('/\D+/', '', $busca) ?? '';
    $w[] = $dig !== '' ? '(ct.nome LIKE ? OR cv.nome_perfil LIKE ? OR t.telefone LIKE ?)' : '(ct.nome LIKE ? OR cv.nome_perfil LIKE ?)';
    $wp[] = '%' . $busca . '%';
    $wp[] = '%' . $busca . '%';
    if ($dig !== '') {
        $wp[] = '%' . $dig . '%';
    }
}
if ($filtro === 'nao_lidas') {
    $w[] = 't.nao_lidas > 0';
} elseif ($filtro === 'abertas') {
    $w[] = 't.ultima_entrada >= (NOW() - INTERVAL 24 HOUR)';
}
$lista = q("SELECT t.telefone, t.ultimo_id, t.nao_lidas, t.ultima_entrada, cv.texto, cv.tipo, cv.midia_nome, cv.direcao, cv.criado_em, cv.nome_perfil, ct.nome
            FROM (SELECT telefone, MAX(id) AS ultimo_id, SUM(direcao = 'entrada' AND lida = 0) AS nao_lidas,
                         MAX(CASE WHEN direcao = 'entrada' THEN criado_em END) AS ultima_entrada
                  FROM conversas GROUP BY telefone) t
            JOIN conversas cv ON cv.id = t.ultimo_id
            LEFT JOIN contatos ct ON ct.telefone = t.telefone
            " . ($w ? 'WHERE ' . implode(' AND ', $w) : '') . "
            ORDER BY t.ultimo_id DESC LIMIT 200", $wp)->fetchAll();
$totalNaoLidas = (int)q("SELECT COUNT(DISTINCT telefone) FROM conversas WHERE direcao = 'entrada' AND lida = 0")->fetchColumn();
$ultimoGlobal = (int)q('SELECT COALESCE(MAX(id), 0) FROM conversas')->fetchColumn();

// ===================== CONVERSA ABERTA =====================
$msgs = [];
$contato = null;
if ($tel !== '') {
    q("UPDATE conversas SET lida = 1 WHERE telefone = ? AND direcao = 'entrada' AND lida = 0", [$tel]);
    $msgs = q('SELECT * FROM (SELECT * FROM conversas WHERE telefone = ? ORDER BY id DESC LIMIT 300) t ORDER BY id', [$tel])->fetchAll();
    $contato = find_contact_by_phone($tel);
    $perfil = '';
    $ultimaEntrada = null;
    foreach ($msgs as $m) {
        if ($m['direcao'] === 'entrada') {
            $perfil = $m['nome_perfil'] ?: $perfil;
            $ultimaEntrada = $m['criado_em'];
        }
    }
    $janelaAberta = $ultimaEntrada && strtotime($ultimaEntrada) >= time() - 24 * 3600;
    $fimJanela = $ultimaEntrada ? strtotime($ultimaEntrada) + 24 * 3600 : 0;
    $titulo = ($contato['nome'] ?? '') ?: ($perfil ?: format_phone($tel));
}

$diaLabel = function (string $dt): string {
    $d = date('Y-m-d', strtotime($dt));
    if ($d === date('Y-m-d')) {
        return 'Hoje';
    }
    if ($d === date('Y-m-d', strtotime('-1 day'))) {
        return 'Ontem';
    }
    return date('d/m/Y', strtotime($dt));
};

page_header($tel !== '' ? 'Conversa' : 'Conversas', 'conversas');
?>
<div class="head">
  <h1>Conversas<?php if ($totalNaoLidas): ?> <span class="badge verde"><?= nf($totalNaoLidas) ?> não lida(s)</span><?php endif; ?></h1>
  <a class="btn sec" href="conversas.php?acao=respostas"><?= icon('bolt', 16) ?> Respostas rápidas</a>
</div>

<div class="split <?= $tel !== '' ? 'has-chat' : '' ?>">
  <aside class="pane-list">
    <div class="pl-head">
      <form method="get" class="search-box">
        <?php if ($filtro): ?><input type="hidden" name="f" value="<?= e($filtro) ?>"><?php endif; ?>
        <?= icon('search', 16) ?><input type="search" name="q" value="<?= e($busca) ?>" placeholder="Buscar nome ou número">
      </form>
      <nav class="tabs">
        <a class="<?= $filtro === '' ? 'on' : '' ?>" href="conversas.php<?= $busca ? '?q=' . e(urlencode($busca)) : '' ?>">Todas</a>
        <a class="<?= $filtro === 'nao_lidas' ? 'on' : '' ?>" href="conversas.php?<?= e(http_build_query(array_filter(['f' => 'nao_lidas', 'q' => $busca]))) ?>">Não lidas<?php if ($totalNaoLidas): ?><span class="n"><?= nf($totalNaoLidas) ?></span><?php endif; ?></a>
        <a class="<?= $filtro === 'abertas' ? 'on' : '' ?>" href="conversas.php?<?= e(http_build_query(array_filter(['f' => 'abertas', 'q' => $busca]))) ?>" title="Contatos que escreveram nas últimas 24h">Janela aberta</a>
      </nav>
    </div>
    <div class="conv-items">
      <?php if (!$lista): ?>
        <div class="empty small"><?= icon('inbox', 30) ?><br><?= $busca || $filtro ? 'Nada encontrado.' : 'Nenhuma mensagem recebida ainda. Confira se o webhook está configurado na Meta.' ?></div>
      <?php endif; ?>
      <?php foreach ($lista as $l): $nome = $l['nome'] ?: ($l['nome_perfil'] ?: format_phone($l['telefone'])); ?>
        <a class="conv-item <?= $l['nao_lidas'] > 0 && $l['telefone'] !== $tel ? 'unread' : '' ?> <?= $l['telefone'] === $tel ? 'on' : '' ?>" href="<?= e($urlConversa($l['telefone'])) ?>">
          <span class="avatar"><?= e(iniciais((string)$nome)) ?></span>
          <span class="t">
            <span class="l1"><strong><?= e($nome) ?></strong><time><?= e(tempo_relativo($l['criado_em'])) ?></time></span>
            <span class="l2"><span><?= $l['direcao'] === 'saida' ? 'Você: ' : '' ?><?= e(mb_strimwidth(midia_rotulo($l), 0, 60, '…')) ?></span>
              <?php if ($l['nao_lidas'] > 0 && $l['telefone'] !== $tel): ?><span class="pill"><?= (int)$l['nao_lidas'] ?></span><?php endif; ?></span>
          </span>
        </a>
      <?php endforeach; ?>
    </div>
  </aside>

  <section class="pane-chat">
    <?php if ($tel === ''): ?>
      <div class="empty-chat"><div><?= icon('conversas', 46) ?><h2 style="margin:12px 0 4px">Selecione uma conversa</h2>
        <p class="small" style="margin:0">As respostas dos contatos aparecem aqui. Você pode responder com texto livre<br>por até 24h após a última mensagem do cliente.</p></div></div>
    <?php else: ?>
      <div class="pc-head">
        <a class="btn ghost sm hide-desk" href="conversas.php<?= $qsLista ? '?' . e(http_build_query($qsLista)) : '' ?>" aria-label="Voltar">←</a>
        <span class="avatar"><?= e(iniciais($titulo)) ?></span>
        <span class="t"><strong><?= e($titulo) ?></strong>
          <small><?= e(format_phone($tel)) ?> ·
            <?php if ($contato): ?><?= $contato['optout'] ? 'descadastrado' : ($contato['optin'] ? 'apto' : 'sem opt-in') ?><?php else: ?>não cadastrado<?php endif; ?></small></span>
        <?php if ($contato): ?>
          <a class="btn sec sm" href="contatos.php?acao=editar&id=<?= (int)$contato['id'] ?>"><?= icon('conta', 14) ?> Ficha</a>
        <?php else: ?>
          <a class="btn sec sm" href="contatos.php?acao=novo&tel=<?= e($tel) ?>"><?= icon('plus', 14) ?> Cadastrar</a>
        <?php endif; ?>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="op" value="nao_lida"><input type="hidden" name="tel" value="<?= e($tel) ?>">
          <button class="btn ghost sm" type="submit" title="Marcar como não lida" data-no-loading><?= icon('eye', 15) ?></button></form>
        <?php if ($contato && !$contato['optout']): ?>
          <form method="post" class="inline" data-confirm="Descadastrar este contato das campanhas?"><?= csrf_field() ?>
            <input type="hidden" name="op" value="optout"><input type="hidden" name="tel" value="<?= e($tel) ?>">
            <button class="btn ghost sm" type="submit" title="Descadastrar"><?= icon('user-x', 15) ?></button></form>
        <?php endif; ?>
      </div>

      <div class="chat" id="chat">
        <?php $dia = ''; foreach ($msgs as $m): $dl = $diaLabel($m['criado_em']); if ($dl !== $dia): $dia = $dl; ?>
          <div class="day"><?= e($dl) ?></div>
        <?php endif; ?>
          <?= msg_html($m) ?>
        <?php endforeach; ?>
      </div>

      <div class="composer" id="composer">
        <?php if ($janelaAberta): ?>
          <?php if ($respostasRapidas): ?>
            <div class="qr-list">
              <?php foreach ($respostasRapidas as $r): ?>
                <button type="button" data-qr="<?= e($r['texto']) ?>" title="<?= e($r['texto']) ?>">/<?= e($r['atalho']) ?></button>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <!-- Prévia dos arquivos escolhidos -->
          <div class="wa-anexos" id="anexos" hidden>
            <div class="wa-anexos-topo"><strong id="anexos-titulo">Enviar arquivo</strong><button type="button" class="wa-x" id="anexos-fechar" aria-label="Cancelar">✕</button></div>
            <div class="wa-anexos-lista" id="anexos-lista"></div>
            <div class="wa-anexos-pe"><span class="small" id="anexos-dica"></span></div>
          </div>

          <!-- Gravação de áudio -->
          <div class="wa-gravando" id="gravando" hidden>
            <button type="button" class="wa-btn-ic" id="grav-cancelar" title="Descartar" aria-label="Descartar"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v6M14 11v6"/></svg></button>
            <span class="wa-rec-ponto"></span><span id="grav-tempo">0:00</span><span class="wa-rec-onda" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></span>
            <button type="button" class="wa-btn-enviar" id="grav-enviar" title="Enviar áudio" aria-label="Enviar áudio"><?= icon('send', 18) ?></button>
          </div>

          <form method="post" id="form-resp" enctype="multipart/form-data">
            <?= csrf_field() ?><input type="hidden" name="op" value="responder"><input type="hidden" name="tel" value="<?= e($tel) ?>">
            <div class="wa-clip">
              <button type="button" class="wa-btn-ic" id="btn-clip" title="Anexar" aria-label="Anexar" aria-haspopup="true"><svg viewBox="0 0 24 24" width="23" height="23" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21.4 11.1l-9.2 9.2a6 6 0 0 1-8.5-8.5l9.2-9.2a4 4 0 0 1 5.7 5.7l-9.2 9.2a2 2 0 0 1-2.8-2.8l8.5-8.5"/></svg></button>
              <div class="wa-menu" id="menu-clip" hidden>
                <label><span class="wa-mi doc"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/></svg></span>Documento (PDF, Word, Excel…)
                  <input type="file" data-anexo multiple hidden accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip,.rar,.odt,.ods,application/*,text/*"></label>
                <label><span class="wa-mi foto"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="M21 15l-5-5L5 21"/></svg></span>Fotos e vídeos
                  <input type="file" data-anexo multiple hidden accept="image/jpeg,image/png,image/webp,video/mp4,video/3gpp,.jpg,.jpeg,.png,.webp,.mp4,.3gp"></label>
                <label><span class="wa-mi audio"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg></span>Arquivo de áudio
                  <input type="file" data-anexo multiple hidden accept="audio/*,.mp3,.ogg,.opus,.m4a,.aac,.amr"></label>
              </div>
            </div>
            <textarea name="texto" id="texto" maxlength="4096" rows="1" placeholder="Digite uma mensagem"></textarea>
            <button class="wa-btn-enviar" type="submit" id="btn-enviar" aria-label="Enviar" hidden><?= icon('send', 18) ?></button>
            <button class="wa-btn-enviar" type="button" id="btn-mic" aria-label="Gravar áudio" title="Gravar áudio"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0 0 14 0M12 17v4M8 21h8"/></svg></button>
          </form>
          <div class="info"><span>Janela aberta até <?= e(date('d/m H:i', $fimJanela)) ?> (<span id="restante"></span>) · arraste ou cole arquivos aqui</span><span id="contador">0/4096</span></div>
        <?php else: ?>
          <div class="closed"><?= icon('clock', 18) ?><span>A janela de 24h está fechada. Para falar de novo com este contato, use um template aprovado (<a href="campanhas.php?acao=nova">campanha</a>).</span></div>
        <?php endif; ?>
      </div>
      <div class="wa-lightbox" id="lightbox" hidden><button type="button" class="wa-x" aria-label="Fechar">✕</button><img alt=""></div>
    <?php endif; ?>
  </section>
</div>

<script src="assets/gravador.js?v=<?= e(APP_VERSION) ?>"></script>
<script>
(function () {
  var chat = document.getElementById('chat');
  var tel = <?= json_encode($tel) ?>;
  var ultimoGlobal = <?= $ultimoGlobal ?>;
  var contato = <?= json_encode(['nome' => (string)($contato['nome'] ?? '')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  var limiteServidor = <?= (int)min(midia_ini_bytes((string)ini_get('upload_max_filesize')), midia_ini_bytes((string)ini_get('post_max_size'))) ?>;
  function rolarFim() { if (chat) chat.scrollTop = chat.scrollHeight; }
  rolarFim();
  // imagens carregando depois empurram a conversa: mantém no fim
  if (chat) chat.querySelectorAll('img').forEach(function (i) { if (!i.complete) i.addEventListener('load', rolarFim, { once: true }); });

  var ta = document.getElementById('texto');
  var form = document.getElementById('form-resp');
  function lastId() { var m = chat ? chat.querySelectorAll('.msg[data-id]') : []; return m.length ? +m[m.length - 1].getAttribute('data-id') : 0; }
  function diaHoje() {
    var dias = chat.querySelectorAll('.day');
    if (!dias.length || dias[dias.length - 1].textContent !== 'Hoje') { var d = document.createElement('div'); d.className = 'day'; d.textContent = 'Hoje'; chat.appendChild(d); }
  }
  function addMsg(m) {
    if (chat.querySelector('.msg[data-id="' + m.id + '"]')) return;
    diaHoje();
    var t = document.createElement('div'); t.innerHTML = m.html; var el = t.firstElementChild;
    el.classList.add('nova'); chat.appendChild(el);
    el.querySelectorAll('img').forEach(function (i) { i.addEventListener('load', function () { if (perto(300)) rolarFim(); }, { once: true }); });
  }
  function perto(px) { return chat.scrollHeight - chat.scrollTop - chat.clientHeight < (px || 120); }
  var pollAtivo = false;
  function poll() {
    if (document.hidden || pollAtivo) return;
    pollAtivo = true;
    fetch('conversas.php?acao=novas&tel=' + encodeURIComponent(tel) + '&after=' + lastId(), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (chat) {
          var estavaPerto = perto();
          d.msgs.forEach(addMsg);
          Object.keys(d.status).forEach(function (id) { var el = chat.querySelector('.msg[data-id="' + id + '"] .wa-meta .tick'); if (el) el.outerHTML = d.status[id]; });
          if (d.msgs.length && estavaPerto) rolarFim();
        }
        if (d.ultimo_global > ultimoGlobal) {
          var outra = !chat || d.msgs.length === 0 || d.msgs[d.msgs.length - 1].id < d.ultimo_global;
          ultimoGlobal = d.ultimo_global;
          if (outra && (!ta || (ta.value === '' && fila.length === 0 && !gravacao))) location.reload();
        }
      }).catch(function () {}).then(function () { pollAtivo = false; });
  }
  setInterval(poll, 6000);

  // Foto em tela cheia
  var lb = document.getElementById('lightbox');
  if (chat && lb) {
    chat.addEventListener('click', function (ev) {
      var baixar = ev.target.closest('[data-baixar]');
      if (baixar) { ev.preventDefault(); location.href = baixar.getAttribute('data-baixar'); return; }
      var a = ev.target.closest('[data-lightbox]'); if (!a) return;
      ev.preventDefault(); lb.querySelector('img').src = a.getAttribute('href'); lb.hidden = false;
    });
    lb.addEventListener('click', function () { lb.hidden = true; lb.querySelector('img').src = ''; });
    document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') lb.hidden = true; });
  }

  if (!ta || !form) return;
  var cont = document.getElementById('contador');
  var btnEnviar = document.getElementById('btn-enviar'), btnMic = document.getElementById('btn-mic');
  var fila = [], gravacao = null;
  function alternarBotao() {
    var temAlgo = ta.value.trim() !== '' || fila.length > 0;
    btnEnviar.hidden = !temAlgo; btnMic.hidden = temAlgo;
  }
  function grow() { ta.style.height = 'auto'; ta.style.height = Math.min(180, ta.scrollHeight) + 'px'; cont.textContent = ta.value.length + '/4096'; alternarBotao(); }
  ta.addEventListener('input', function () {
    grow();
    var m = ta.value.match(/^\/(\S+)$/);
    if (m) { document.querySelectorAll('[data-qr]').forEach(function (q) { if (q.textContent === '/' + m[1]) { inserir(q.getAttribute('data-qr'), true); } }); }
  });
  ta.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' && !ev.shiftKey && !ev.isComposing) { ev.preventDefault(); enviar(); } });
  function inserir(txt, substituir) {
    var nome = (contato.nome || '').trim();
    txt = txt.replace(/\{primeiro_nome\}/g, nome ? nome.split(/\s+/)[0] : '').replace(/\{nome\}/g, nome);
    ta.value = substituir ? txt : (ta.value ? ta.value.replace(/\s*$/, ' ') : '') + txt; ta.focus(); grow();
  }
  document.querySelectorAll('[data-qr]').forEach(function (b) { b.addEventListener('click', function () { inserir(b.getAttribute('data-qr'), false); }); });

  // ---------- Anexos
  var menu = document.getElementById('menu-clip'), clip = document.getElementById('btn-clip');
  var painel = document.getElementById('anexos'), lista = document.getElementById('anexos-lista');
  clip.addEventListener('click', function (ev) { ev.stopPropagation(); menu.hidden = !menu.hidden; });
  document.addEventListener('click', function (ev) { if (!ev.target.closest('.wa-clip')) menu.hidden = true; });
  document.querySelectorAll('[data-anexo]').forEach(function (inp) {
    inp.addEventListener('change', function () { adicionar(inp.files); inp.value = ''; menu.hidden = true; });
  });
  function tamanho(b) { return b < 1024 ? b + ' B' : b < 1048576 ? (b / 1024).toFixed(0) + ' KB' : (b / 1048576).toFixed(1).replace('.', ',') + ' MB'; }
  function extDe(n) { var m = /\.([a-z0-9]{1,5})$/i.exec(n || ''); return m ? m[1].toUpperCase() : 'ARQ'; }
  function adicionar(files) {
    Array.prototype.forEach.call(files || [], function (f) {
      if (f.size > limiteServidor) { alert('"' + f.name + '" tem ' + tamanho(f.size) + ' e passa do limite do servidor (' + tamanho(limiteServidor) + ').'); return; }
      if (f.size > 100 * 1048576) { alert('"' + f.name + '" passa de 100 MB, o limite do WhatsApp.'); return; }
      fila.push(f);
    });
    desenhar();
  }
  function desenhar() {
    lista.innerHTML = '';
    fila.forEach(function (f, i) {
      var it = document.createElement('div'); it.className = 'wa-anexo';
      var thumb;
      if (/^image\//.test(f.type)) { thumb = document.createElement('img'); thumb.src = URL.createObjectURL(f); }
      else if (/^video\//.test(f.type)) { thumb = document.createElement('video'); thumb.src = URL.createObjectURL(f); thumb.muted = true; }
      else if (/^audio\//.test(f.type)) { thumb = document.createElement('span'); thumb.className = 'wa-anexo-ic audio'; thumb.textContent = '♪'; }
      else { thumb = document.createElement('span'); thumb.className = 'wa-anexo-ic'; thumb.textContent = extDe(f.name).slice(0, 4); }
      var info = document.createElement('div'); info.className = 'wa-anexo-info';
      var nm = document.createElement('strong'); nm.textContent = f.name; var tm = document.createElement('small'); tm.textContent = tamanho(f.size);
      info.appendChild(nm); info.appendChild(tm);
      var rm = document.createElement('button'); rm.type = 'button'; rm.className = 'wa-x'; rm.textContent = '✕'; rm.setAttribute('aria-label', 'Remover');
      rm.addEventListener('click', function () { fila.splice(i, 1); desenhar(); });
      it.appendChild(thumb); it.appendChild(info); it.appendChild(rm); lista.appendChild(it);
    });
    painel.hidden = fila.length === 0;
    document.getElementById('anexos-titulo').textContent = fila.length > 1 ? fila.length + ' arquivos' : 'Enviar arquivo';
    document.getElementById('anexos-dica').textContent = fila.length ? 'O texto digitado vai como legenda do primeiro arquivo.' : '';
    ta.placeholder = fila.length ? 'Adicione uma legenda (opcional)' : 'Digite uma mensagem';
    alternarBotao(); if (fila.length) ta.focus();
  }
  document.getElementById('anexos-fechar').addEventListener('click', function () { fila = []; desenhar(); });

  // arrastar e soltar / colar imagem
  var pane = document.querySelector('.pane-chat');
  ['dragenter', 'dragover'].forEach(function (t) { pane.addEventListener(t, function (ev) { if (ev.dataTransfer && Array.prototype.indexOf.call(ev.dataTransfer.types, 'Files') !== -1) { ev.preventDefault(); pane.classList.add('soltando'); } }); });
  ['dragleave', 'drop'].forEach(function (t) { pane.addEventListener(t, function (ev) { if (t === 'dragleave' && pane.contains(ev.relatedTarget)) return; pane.classList.remove('soltando'); }); });
  pane.addEventListener('drop', function (ev) { if (ev.dataTransfer && ev.dataTransfer.files.length) { ev.preventDefault(); adicionar(ev.dataTransfer.files); } });
  ta.addEventListener('paste', function (ev) {
    var arqs = []; Array.prototype.forEach.call((ev.clipboardData && ev.clipboardData.items) || [], function (it) { if (it.kind === 'file') { var f = it.getAsFile(); if (f) arqs.push(f.name && f.name !== 'image.png' ? f : new File([f], 'imagem-' + Date.now() + '.png', { type: f.type })); } });
    if (arqs.length) { ev.preventDefault(); adicionar(arqs); }
  });

  // ---------- Envio (texto e arquivos)
  var ocupado = false;
  function balaoTemporario(rotulo) {
    diaHoje();
    var d = document.createElement('div'); d.className = 'msg saida enviando nova';
    d.innerHTML = '<div class="wa-texto"></div><div class="wa-progresso"><i></i></div><small class="wa-meta">enviando…</small>';
    d.querySelector('.wa-texto').textContent = rotulo; chat.appendChild(d); rolarFim(); return d;
  }
  function postar(fd, temp) {
    return new Promise(function (ok) {
      var x = new XMLHttpRequest(); x.open('POST', 'conversas.php');
      if (temp) x.upload.onprogress = function (e) { if (e.lengthComputable) temp.querySelector('.wa-progresso i').style.width = Math.round(e.loaded / e.total * 100) + '%'; };
      x.onload = function () { var d; try { d = JSON.parse(x.responseText); } catch (e) { d = { ok: false, erro: x.status === 413 ? 'Arquivo grande demais para o servidor.' : 'Resposta inesperada do servidor (' + x.status + ').' }; } ok(d); };
      x.onerror = function () { ok({ ok: false, erro: 'Falha de conexão. Tente novamente.' }); };
      x.send(fd);
    });
  }
  function base(op) { var fd = new FormData(); fd.append('_csrf', form.querySelector('[name=_csrf]').value); fd.append('tel', tel); fd.append('op', op); fd.append('ajax', '1'); return fd; }
  function enviarArquivo(f, legenda) {
    var temp = balaoTemporario((/^audio\//.test(f.type) ? '🎤 ' : /^image\//.test(f.type) ? '📷 ' : /^video\//.test(f.type) ? '🎥 ' : '📄 ') + f.name);
    var fd = base('enviar_midia'); fd.append('arquivo', f, f.name); fd.append('texto', legenda || '');
    return postar(fd, temp).then(function (d) {
      temp.remove();
      if (!d.ok) alert('"' + f.name + '": ' + (d.erro || 'não foi possível enviar.'));
      return d.ok;
    });
  }
  function enviar() {
    if (ocupado || gravacao) return;
    var txt = ta.value.trim();
    if (!fila.length && !txt) return;
    ocupado = true; btnEnviar.disabled = true;
    var arquivos = fila.slice(); fila = []; desenhar();
    ta.value = ''; grow();
    var cadeia = Promise.resolve();
    if (arquivos.length) {
      arquivos.forEach(function (f, i) { cadeia = cadeia.then(function () { return enviarArquivo(f, i === 0 ? txt : ''); }).then(function () { poll(); }); });
    } else {
      var fd = base('responder'); fd.append('texto', txt);
      cadeia = postar(fd).then(function (d) { if (!d.ok) { alert(d.erro || 'Não foi possível enviar.'); ta.value = txt; grow(); } });
    }
    cadeia.then(function () { ocupado = false; btnEnviar.disabled = false; pollAtivo = false; poll(); ta.focus(); });
  }
  form.addEventListener('submit', function (ev) { ev.preventDefault(); enviar(); });

  // ---------- Gravar áudio
  var barra = document.getElementById('gravando'), tempo = document.getElementById('grav-tempo'), relogio = null;
  function modoGravando(on) { barra.hidden = !on; form.hidden = on; if (!on) { clearInterval(relogio); } }
  btnMic.addEventListener('click', function () {
    if (!window.Gravador || !Gravador.suportado() || !window.isSecureContext) { alert('Seu navegador não permite gravar áudio aqui. Use "Anexar › Arquivo de áudio".'); return; }
    Gravador.iniciar().then(function (g) {
      gravacao = g; modoGravando(true); tempo.textContent = '0:00';
      relogio = setInterval(function () { var s = g.segundos(); tempo.textContent = Math.floor(s / 60) + ':' + ('0' + s % 60).slice(-2); if (s >= 900) document.getElementById('grav-enviar').click(); }, 250);
    }, function (e) {
      alert(e && e.name === 'NotAllowedError' ? 'Permita o uso do microfone no navegador (ícone de cadeado na barra de endereço) e tente de novo.' : 'Não encontrei um microfone disponível.');
    });
  });
  document.getElementById('grav-cancelar').addEventListener('click', function () { if (gravacao) gravacao.cancelar(); gravacao = null; modoGravando(false); });
  document.getElementById('grav-enviar').addEventListener('click', function () {
    if (!gravacao) return;
    var g = gravacao; gravacao = null; modoGravando(false);
    if (g.segundos() < 1) { g.cancelar(); return; }
    g.parar().then(function (arquivo) {
      ocupado = true;
      enviarArquivo(arquivo, '').then(function () { ocupado = false; pollAtivo = false; poll(); });
    }, function () { alert('Não consegui processar a gravação. Tente de novo.'); });
  });

  // Tempo restante da janela
  var fim = <?= (int)($fimJanela ?? 0) ?> * 1000, rest = document.getElementById('restante');
  function relogioJanela() { var s = Math.max(0, Math.floor((fim - Date.now()) / 1000)); var h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60); rest.textContent = s ? 'faltam ' + h + 'h' + (m < 10 ? '0' : '') + m : 'expirada'; }
  relogioJanela(); setInterval(relogioJanela, 30000);
  grow();
})();
</script>
<?php page_footer();
