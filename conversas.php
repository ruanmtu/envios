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

// ===================== ATUALIZAÇÃO AUTOMÁTICA (JSON) =====================
if (get('acao') === 'novas') {
    $after = (int)get('after');
    $out = ['ultimo_global' => (int)q('SELECT COALESCE(MAX(id), 0) FROM conversas')->fetchColumn(), 'msgs' => [], 'status' => []];
    if ($tel !== '') {
        foreach (q('SELECT id, direcao, texto, status, criado_em FROM conversas WHERE telefone = ? AND id > ? ORDER BY id LIMIT 100', [$tel, $after])->fetchAll() as $m) {
            $out['msgs'][] = ['id' => (int)$m['id'], 'direcao' => $m['direcao'], 'texto' => (string)$m['texto'], 'hora' => date('H:i', strtotime($m['criado_em'])), 'status' => (string)$m['status']];
        }
        if ($out['msgs']) {
            q("UPDATE conversas SET lida = 1 WHERE telefone = ? AND direcao = 'entrada' AND lida = 0", [$tel]);
        }
        foreach (q("SELECT id, status FROM conversas WHERE telefone = ? AND direcao = 'saida' ORDER BY id DESC LIMIT 30", [$tel])->fetchAll() as $m) {
            $out['status'][(int)$m['id']] = (string)$m['status'];
        }
    }
    json_out($out);
}

// ===================== ENVIAR / DESCADASTRAR =====================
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
    <?php page_intro('bolt', 'Respostas rápidas', 'Mensagens prontas para agilizar o atendimento. Na conversa, clique no atalho ou digite <code>/atalho</code> para inserir o texto.', '<a class="btn ghost" href="conversas.php">← Conversas</a>'); ?>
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
$lista = q("SELECT t.telefone, t.ultimo_id, t.nao_lidas, t.ultima_entrada, cv.texto, cv.direcao, cv.criado_em, cv.nome_perfil, ct.nome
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

$tick = function (?string $st): string {
    return match ($st) {
        'lida' => '<span class="tick lida" title="Lida">✓✓</span>',
        'entregue' => '<span class="tick" title="Entregue">✓✓</span>',
        'enviada' => '<span class="tick" title="Enviada">✓</span>',
        'falhou' => '<span class="tick" title="Falhou" style="color:var(--danger)">!</span>',
        default => '',
    };
};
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
<?php page_intro('conversas', 'Conversas', 'Aqui chegam as respostas dos clientes. Você pode responder com texto livre por até <strong>24 horas</strong> após a última mensagem de cada cliente.',
    '<a class="btn sec" href="conversas.php?acao=respostas">' . icon('bolt', 16) . ' Respostas rápidas</a>', [
    ['Escolha a conversa', 'Clique em um contato na lista. Os não lidos aparecem em destaque com um número verde.'],
    ['Responda', 'Digite e aperte Enter. Shift+Enter quebra a linha. As mensagens novas aparecem sozinhas.'],
    ['Use atalhos', 'Clique em uma resposta rápida (ou digite / e o atalho) para inserir um texto pronto.'],
    ['Fique de olho na janela', 'Depois de 24h sem o cliente escrever, só é possível falar de novo com um template (campanha).'],
], $totalNaoLidas ? ' <span class="badge verde">' . nf($totalNaoLidas) . ' não lida(s)</span>' : ''); ?>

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
            <span class="l2"><span><?= $l['direcao'] === 'saida' ? 'Você: ' : '' ?><?= e(mb_strimwidth((string)$l['texto'], 0, 60, '…')) ?></span>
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
          <div class="msg <?= e($m['direcao']) ?>" data-id="<?= (int)$m['id'] ?>"><?= e($m['texto']) ?>
            <small><?= e(date('H:i', strtotime($m['criado_em']))) ?><?= $m['direcao'] === 'saida' ? ' ' . $tick($m['status']) : '' ?></small></div>
        <?php endforeach; ?>
      </div>

      <div class="composer">
        <?php if ($janelaAberta): ?>
          <?php if ($respostasRapidas): ?>
            <div class="qr-list">
              <?php foreach ($respostasRapidas as $r): ?>
                <button type="button" data-qr="<?= e($r['texto']) ?>" title="<?= e($r['texto']) ?>">/<?= e($r['atalho']) ?></button>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <form method="post" id="form-resp">
            <?= csrf_field() ?><input type="hidden" name="op" value="responder"><input type="hidden" name="tel" value="<?= e($tel) ?>">
            <textarea name="texto" id="texto" required maxlength="4096" rows="1" placeholder="Digite uma mensagem…  (Enter envia, Shift+Enter quebra linha)"></textarea>
            <button class="btn" type="submit" aria-label="Enviar"><?= icon('send', 18) ?></button>
          </form>
          <div class="info"><span>Janela aberta até <?= e(date('d/m H:i', $fimJanela)) ?> (<span id="restante"></span>)</span><span id="contador">0/4096</span></div>
        <?php else: ?>
          <div class="closed"><?= icon('clock', 18) ?><span>A janela de 24h está fechada. Para falar de novo com este contato, use um template aprovado (<a href="campanhas.php?acao=nova">campanha</a>).</span></div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </section>
</div>

<script>
(function () {
  var chat = document.getElementById('chat');
  var tel = <?= json_encode($tel) ?>;
  var ultimoGlobal = <?= $ultimoGlobal ?>;
  var contato = <?= json_encode(['nome' => (string)($contato['nome'] ?? '')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  if (chat) chat.scrollTop = chat.scrollHeight;
  var ta = document.getElementById('texto');
  var form = document.getElementById('form-resp');
  var ticks = { lida: '<span class="tick lida">✓✓</span>', entregue: '<span class="tick">✓✓</span>', enviada: '<span class="tick">✓</span>', falhou: '<span class="tick" style="color:var(--danger)">!</span>' };
  function lastId() { var m = chat ? chat.querySelectorAll('.msg[data-id]') : []; return m.length ? +m[m.length - 1].getAttribute('data-id') : 0; }
  function addMsg(m) {
    if (chat.querySelector('.msg[data-id="' + m.id + '"]')) return;
    var d = document.createElement('div'); d.className = 'msg nova ' + m.direcao; d.setAttribute('data-id', m.id);
    d.appendChild(document.createTextNode(m.texto));
    var s = document.createElement('small'); s.innerHTML = m.hora + (m.direcao === 'saida' ? ' ' + (ticks[m.status] || '') : '');
    d.appendChild(s); chat.appendChild(d);
  }
  function poll() {
    if (document.hidden) return;
    fetch('conversas.php?acao=novas&tel=' + encodeURIComponent(tel) + '&after=' + lastId(), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (chat) {
          var perto = chat.scrollHeight - chat.scrollTop - chat.clientHeight < 120;
          d.msgs.forEach(addMsg);
          Object.keys(d.status).forEach(function (id) { var el = chat.querySelector('.msg[data-id="' + id + '"] small .tick'); if (el && ticks[d.status[id]]) el.outerHTML = ticks[d.status[id]]; });
          if (d.msgs.length && perto) chat.scrollTop = chat.scrollHeight;
        }
        // Mensagem nova de outro contato: recarrega a lista se o usuário não estiver digitando
        if (d.ultimo_global > ultimoGlobal) {
          var outra = !chat || d.msgs.length === 0 || d.msgs[d.msgs.length - 1].id < d.ultimo_global;
          ultimoGlobal = d.ultimo_global;
          if (outra && (!ta || ta.value === '')) location.reload();
        }
      }).catch(function () {});
  }
  setInterval(poll, 8000);

  if (!ta || !form) return;
  var cont = document.getElementById('contador');
  function grow() { ta.style.height = 'auto'; ta.style.height = Math.min(180, ta.scrollHeight) + 'px'; cont.textContent = ta.value.length + '/4096'; }
  ta.addEventListener('input', function () {
    grow();
    var m = ta.value.match(/^\/(\S+)$/);
    if (m) { document.querySelectorAll('[data-qr]').forEach(function (q) { if (q.textContent === '/' + m[1]) { inserir(q.getAttribute('data-qr'), true); } }); }
  });
  ta.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' && !ev.shiftKey && !ev.isComposing) { ev.preventDefault(); if (ta.value.trim()) form.requestSubmit ? form.requestSubmit() : form.submit(); } });
  function inserir(txt, substituir) {
    var nome = (contato.nome || '').trim();
    txt = txt.replace(/\{primeiro_nome\}/g, nome ? nome.split(/\s+/)[0] : '').replace(/\{nome\}/g, nome);
    ta.value = substituir ? txt : (ta.value ? ta.value.replace(/\s*$/, ' ') : '') + txt; ta.focus(); grow();
  }
  document.querySelectorAll('[data-qr]').forEach(function (b) { b.addEventListener('click', function () { inserir(b.getAttribute('data-qr'), false); }); });
  // Envio sem recarregar a página
  form.setAttribute('data-ajax', '1');
  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    var txt = ta.value.trim(); if (!txt) return;
    var fd = new FormData(form); fd.append('ajax', '1');
    var btn = form.querySelector('button'); btn.disabled = true; btn.classList.add('loading');
    fetch('conversas.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d.ok) { ta.value = ''; grow(); poll(); } else { alert(d.erro || 'Não foi possível enviar.'); }
      }).catch(function () { alert('Falha de conexão. Tente novamente.'); })
      .then(function () { btn.disabled = false; btn.classList.remove('loading'); ta.focus(); });
  });
  // Tempo restante da janela
  var fim = <?= (int)($fimJanela ?? 0) ?> * 1000, rest = document.getElementById('restante');
  function tick() { var s = Math.max(0, Math.floor((fim - Date.now()) / 1000)); var h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60); rest.textContent = s ? 'faltam ' + h + 'h' + (m < 10 ? '0' : '') + m : 'expirada'; }
  tick(); setInterval(tick, 30000);
  grow();
})();
</script>
<?php page_footer();
