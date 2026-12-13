<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$acao = get('acao', 'lista');

// ===================== CRIAR =====================
if (is_post() && post('op') === 'criar') {
    csrf_check();
    $tpl = q("SELECT * FROM templates WHERE id = ? AND status = 'APPROVED'", [(int)post('template_id')])->fetch();
    $back = 'campanhas.php?acao=nova&template_id=' . (int)post('template_id');
    if (!$tpl) {
        flash('erro', 'Selecione um template aprovado.');
        redirect('campanhas.php?acao=nova');
    }
    $nome = mb_substr(post('nome'), 0, 150);
    if ($nome === '') {
        flash('erro', 'Dê um nome para a campanha.');
        redirect($back);
    }
    $f = template_fields(json_decode((string)$tpl['componentes'], true) ?: []);
    $cfg = ['header' => null, 'body' => [], 'buttons' => []];
    $faltando = false;

    if ($f['header']) {
        if ($f['header']['type'] === 'text') {
            $params = [];
            foreach ($f['header']['params'] as $p) {
                $val = post('h_' . $p);
                $faltando = $faltando || $val === '';
                $params[] = ['name' => $p, 'value' => $val];
            }
            $cfg['header'] = ['type' => 'text', 'params' => $params];
        } else {
            $url = post('h_url');
            if (!preg_match('#^https://#i', $url)) {
                flash('erro', 'Informe um link público https:// para a mídia do cabeçalho.');
                redirect($back);
            }
            $cfg['header'] = ['type' => $f['header']['type'], 'url' => $url, 'filename' => mb_substr(post('h_filename'), 0, 120)];
        }
    }
    foreach ($f['body'] as $p) {
        $val = post('b_' . $p);
        $faltando = $faltando || $val === '';
        $cfg['body'][] = ['name' => $p, 'value' => $val];
    }
    foreach ($f['buttons'] as $b) {
        $val = post('btn_' . $b['index']);
        $faltando = $faltando || $val === '';
        $cfg['buttons'][] = ['index' => $b['index'], 'value' => $val];
    }
    if ($faltando) {
        flash('erro', 'Preencha todas as variáveis do template.');
        redirect($back);
    }
    $agendar = post('agendar_para');
    $agendarSql = null;
    if ($agendar !== '') {
        $ts = strtotime($agendar);
        if (!$ts) {
            flash('erro', 'Data de agendamento inválida.');
            redirect($back);
        }
        $agendarSql = date('Y-m-d H:i:s', $ts);
    }
    $filtroTag = post('filtro_tag') ?: null;
    $excluirTag = post('excluir_tag') ?: null;
    if ($filtroTag && $excluirTag === $filtroTag) {
        $excluirTag = null;
    }
    q('INSERT INTO campanhas (nome, template_id, template_nome, template_idioma, config, filtro_tag, excluir_tag, status, agendar_para, criado_por, criado_em)
       VALUES (?,?,?,?,?,?,?,?,?,?,NOW())', [
        $nome, $tpl['id'], $tpl['nome'], $tpl['idioma'],
        json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        $filtroTag, $excluirTag, 'rascunho', $agendarSql, $user['id'],
    ]);
    $id = (int)db()->lastInsertId();
    flash('sucesso', 'Campanha criada como rascunho. Confira a pré-visualização, envie um teste e depois clique em "Iniciar envio".');
    redirect('campanha.php?id=' . $id);
}

// ===================== CONTAGEM DO PÚBLICO (AJAX) =====================
if ($acao === 'publico') {
    [$from, $p] = eligible_sql(get('tag') ?: null, get('excluir') ?: null);
    json_out(['total' => (int)q("SELECT COUNT(*) $from", $p)->fetchColumn()]);
}

// ===================== NOVA =====================
if ($acao === 'nova') {
    $templates = q("SELECT id, nome, idioma, categoria FROM templates WHERE status = 'APPROVED' ORDER BY nome")->fetchAll();
    $tpl = null;
    $f = null;
    // Duplicar uma campanha existente: reaproveita template, público e variáveis
    $orig = null;
    if (get('duplicar') !== '') {
        $orig = q('SELECT * FROM campanhas WHERE id = ?', [(int)get('duplicar')])->fetch() ?: null;
        if ($orig && get('template_id') === '') {
            $tid = q("SELECT id FROM templates WHERE nome = ? AND idioma = ? AND status = 'APPROVED'", [$orig['template_nome'], $orig['template_idioma']])->fetchColumn();
            if (!$tid) {
                flash('erro', 'O template da campanha original não está mais aprovado. Escolha outro.');
            } else {
                $_GET['template_id'] = (string)$tid;
            }
        }
    }
    if (get('template_id') !== '') {
        $tpl = q("SELECT * FROM templates WHERE id = ? AND status = 'APPROVED'", [(int)get('template_id')])->fetch() ?: null;
        if ($tpl) {
            $f = template_fields(json_decode((string)$tpl['componentes'], true) ?: []);
        }
    }
    $pre = ['nome' => '', 'filtro_tag' => '', 'excluir_tag' => '', 'h' => [], 'b' => [], 'btn' => [], 'h_url' => '', 'h_filename' => ''];
    if ($orig && $tpl && $orig['template_nome'] === $tpl['nome']) {
        $oc = json_decode((string)$orig['config'], true) ?: [];
        $pre['nome'] = $orig['nome'] . ' (cópia)';
        $pre['filtro_tag'] = (string)$orig['filtro_tag'];
        $pre['excluir_tag'] = (string)($orig['excluir_tag'] ?? '');
        foreach (($oc['body'] ?? []) as $p) {
            $pre['b'][$p['name']] = $p['value'];
        }
        if (($oc['header']['type'] ?? '') === 'text') {
            foreach ($oc['header']['params'] as $p) {
                $pre['h'][$p['name']] = $p['value'];
            }
        } elseif (!empty($oc['header'])) {
            $pre['h_url'] = (string)($oc['header']['url'] ?? '');
            $pre['h_filename'] = (string)($oc['header']['filename'] ?? '');
        }
        foreach (($oc['buttons'] ?? []) as $b) {
            $pre['btn'][$b['index']] = $b['value'];
        }
    }
    $tags = all_tags();
    [$fromAll, $pAll] = eligible_sql(null);
    $totalAptos = (int)q("SELECT COUNT(*) $fromAll", $pAll)->fetchColumn();
    $amostra = q('SELECT nome, telefone, ' . implode(', ', campo_keys()) . " $fromAll ORDER BY id LIMIT 1", $pAll)->fetch()
        ?: array_merge(['nome' => 'Maria Silva', 'telefone' => '5585999998888'], array_fill_keys(campo_keys(), ''));
    // apelidos dos campos com nome (ex.: {cargo}) para a pré-visualização
    $aliasJs = [];
    for ($i = 1; $i <= CAMPOS_TOTAL; $i++) {
        if ($sl = campo_slug($i)) {
            $aliasJs[$sl] = 'campo' . $i;
        }
    }
    page_header('Nova campanha', 'campanhas');
    ?>
    <div class="head"><h1><?= $orig ? 'Duplicar campanha' : 'Nova campanha' ?></h1><a class="btn sec" href="campanhas.php">← Voltar</a></div>

    <?php if (!$templates): ?>
      <div class="alert aviso"><span class="alert-ico"><?= icon('alert') ?></span><div>Nenhum template aprovado disponível. Crie um template no WhatsApp Manager e <a href="templates.php">sincronize</a>.</div></div>
    <?php else: ?>
    <div class="cols">
    <div>
    <div class="card">
      <div class="section-title"><span class="num">1</span><h2>Escolha o template</h2></div>
      <form method="get">
        <input type="hidden" name="acao" value="nova">
        <?php if ($orig): ?><input type="hidden" name="duplicar" value="<?= (int)$orig['id'] ?>"><?php endif; ?>
        <div class="toolbar" style="margin:0">
          <div class="grow"><select name="template_id" onchange="this.form.submit()">
            <option value="">Selecione…</option>
            <?php foreach ($templates as $t): ?>
              <option value="<?= (int)$t['id'] ?>" <?= $tpl && (int)$tpl['id'] === (int)$t['id'] ? 'selected' : '' ?>>
                <?= e($t['nome']) ?> (<?= e($t['idioma']) ?> · <?= e(strtolower((string)$t['categoria'])) ?>)</option>
            <?php endforeach; ?>
          </select></div>
          <noscript><button class="btn sec" type="submit">Carregar</button></noscript>
        </div>
      </form>
    </div>

    <?php if ($tpl && $f): ?>
    <form method="post" class="card" id="form-campanha">
      <?= csrf_field() ?>
      <input type="hidden" name="op" value="criar">
      <input type="hidden" name="template_id" value="<?= (int)$tpl['id'] ?>">
      <div class="section-title"><span class="num">2</span><h2>Dados e público</h2></div>
      <label style="margin-top:0">Nome da campanha *</label>
      <input type="text" name="nome" required placeholder="Ex.: Black Friday 2026" value="<?= e($pre['nome']) ?>">
      <div class="row">
        <div><label>Enviar para</label>
          <select name="filtro_tag" id="filtro_tag"><option value="">Todos os contatos aptos</option>
            <?php foreach ($tags as $t): ?><option value="<?= e($t) ?>" <?= $pre['filtro_tag'] === $t ? 'selected' : '' ?>>Somente tag: <?= e($t) ?></option><?php endforeach; ?>
          </select></div>
        <div><label>Excluir quem tem a tag</label>
          <select name="excluir_tag" id="excluir_tag"><option value="">Não excluir ninguém</option>
            <?php foreach ($tags as $t): ?><option value="<?= e($t) ?>" <?= $pre['excluir_tag'] === $t ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
          </select></div>
        <div><label>Agendar para (opcional)</label><input type="datetime-local" name="agendar_para" min="<?= e(date('Y-m-d\TH:i')) ?>">
          <div class="help">Em branco: começa quando você clicar em "Iniciar envio".</div></div>
      </div>
      <div class="audience"><?= icon('contatos', 22) ?><div><strong id="publico-n"><?= nf($totalAptos) ?></strong> <span>contato(s) aptos vão receber</span>
        <div class="small" id="publico-aviso" style="opacity:.8"></div></div></div>

      <?php if ($f['header'] || $f['body'] || $f['buttons']): ?>
      <div class="section-title" style="margin-top:26px"><span class="num">3</span><h2>Variáveis</h2></div>
      <p class="help" style="margin-top:0">Use texto fixo e/ou os dados do contato. Clique para inserir no campo selecionado:</p>
      <div class="vars-hint">
        <?php foreach (['{primeiro_nome|Cliente}' => 'Primeiro nome', '{nome}' => 'Nome completo', '{telefone}' => 'Telefone'] + campo_variaveis() as $v => $lbl): ?>
          <button type="button" data-var="<?= e($v) ?>" title="<?= e($lbl) ?>"><?= e($v) ?><?php if (!in_array($lbl, ['Primeiro nome', 'Nome completo', 'Telefone'], true) && !preg_match('/^Campo \d+$/', $lbl)): ?> <small><?= e($lbl) ?></small><?php endif; ?></button>
        <?php endforeach; ?>
      </div>

      <?php if ($f['header'] && $f['header']['type'] === 'text'): ?>
        <?php foreach ($f['header']['params'] as $p): ?>
          <label>Cabeçalho {{<?= e($p) ?>}}</label>
          <input type="text" name="h_<?= e($p) ?>" data-h="<?= e($p) ?>" value="<?= e($pre['h'][$p] ?? '') ?>" required>
        <?php endforeach; ?>
      <?php elseif ($f['header']): ?>
        <label>Link da mídia do cabeçalho (<?= e(['image' => 'imagem JPG/PNG', 'video' => 'vídeo MP4', 'document' => 'documento PDF'][$f['header']['type']]) ?>) *</label>
        <input type="url" name="h_url" id="h_url" placeholder="https://seusite.com.br/arquivo.jpg" value="<?= e($pre['h_url']) ?>" required>
        <div class="help">Precisa ser um link público https. Dica: suba o arquivo no Gerenciador de Arquivos da Hostinger e use o endereço dele.</div>
        <?php if ($f['header']['type'] === 'document'): ?>
          <label>Nome do arquivo exibido</label><input type="text" name="h_filename" placeholder="catalogo.pdf" value="<?= e($pre['h_filename']) ?>">
        <?php endif; ?>
      <?php endif; ?>

      <?php foreach ($f['body'] as $i => $p): ?>
        <label>Corpo {{<?= e($p) ?>}}</label>
        <input type="text" name="b_<?= e($p) ?>" data-b="<?= e($p) ?>" value="<?= e($pre['b'][$p] ?? ($i === 0 ? '{primeiro_nome|Cliente}' : '')) ?>" required>
      <?php endforeach; ?>

      <?php foreach ($f['buttons'] as $b): ?>
        <label>Botão "<?= e($b['text']) ?>": final do link</label>
        <input type="text" name="btn_<?= (int)$b['index'] ?>" value="<?= e($pre['btn'][$b['index']] ?? '') ?>" required>
        <div class="help">Link do template: <code><?= e($b['url']) ?></code>. Informe o que entra no lugar de {{1}}.</div>
      <?php endforeach; ?>
      <?php endif; ?>

      <div class="actions"><button class="btn" type="submit"><?= icon('check', 16) ?> Criar campanha (rascunho)</button></div>
      <p class="help">Nada é enviado agora. Na próxima tela você confere, envia um teste e inicia o envio.</p>
    </form>
    <?php endif; ?>
    </div>

    <?php if ($tpl && $f): ?>
    <div class="sticky">
      <div class="phone">
        <div class="ph-top"><?= brand_logo(30) ?><span><strong>Prévia</strong><small>Exemplo: <?= e($amostra['nome'] ?: format_phone($amostra['telefone'])) ?></small></span></div>
        <div class="wa-bg"><div class="preview" id="preview"><?= e(preview_message($f, ['header' => null, 'body' => []], [])) ?></div></div>
      </div>
      <p class="help" style="text-align:center">A prévia é atualizada enquanto você digita.</p>
    </div>
    <script>
    (function () {
      var F = <?= json_encode(['header_text' => $f['header_text'], 'header_type' => $f['header']['type'] ?? null, 'body_text' => $f['body_text'], 'footer_text' => $f['footer_text'], 'buttons' => $f['button_labels']], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
      var C = <?= json_encode($amostra, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
      var nome = (C.nome || '').trim();
      var V = { nome: nome, primeiro_nome: nome ? nome.split(/\s+/)[0] : '', telefone: C.telefone || '' };
      for (var ci = 1; ci <= <?= CAMPOS_TOTAL ?>; ci++) { V['campo' + ci] = C['campo' + ci] || ''; }
      var A = <?= json_encode((object)$aliasJs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
      Object.keys(A).forEach(function (k) { V[k] = V[A[k]] || ''; });
      function ph(t) {
        return t.replace(/\{(\w+)(?:\|([^}]*))?\}/g, function (m, k, d) { k = k.toLowerCase(); if (!(k in V)) return m; var v = (V[k] || '').trim(); return v !== '' ? v : (d || ''); }).replace(/[\t\r\n]+/g, ' ').trim() || '-';
      }
      function fill(t, sel, attr) {
        var vals = {};
        document.querySelectorAll(sel).forEach(function (i) { vals[i.getAttribute(attr)] = i.value === '' ? null : ph(i.value); });
        return t.replace(/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/g, function (m, k) { return vals[k] != null ? vals[k] : m; });
      }
      var pv = document.getElementById('preview');
      function render() {
        var parts = [];
        if (F.header_type && F.header_type !== 'text') parts.push('[' + ({ image: 'Imagem', video: 'Vídeo', document: 'Documento' })[F.header_type] + ']');
        else if (F.header_text) parts.push('*' + fill(F.header_text, '[data-h]', 'data-h') + '*');
        parts.push(fill(F.body_text, '[data-b]', 'data-b'));
        if (F.footer_text) parts.push('_' + F.footer_text + '_');
        if (F.buttons.length) parts.push(F.buttons.map(function (l) { return '[' + l + ']'; }).join('  |  '));
        pv.textContent = parts.join('\n\n');
      }
      var form = document.getElementById('form-campanha');
      form.addEventListener('input', render);
      render();
      // Inserir variável no campo em foco
      var last = null;
      form.querySelectorAll('input[type=text]').forEach(function (i) { i.addEventListener('focus', function () { if (i.name !== 'nome') last = i; }); });
      document.querySelectorAll('[data-var]').forEach(function (b) {
        b.addEventListener('click', function () {
          var i = last || form.querySelector('[data-b],[data-h]'); if (!i) return;
          var s = i.selectionStart != null ? i.selectionStart : i.value.length, e2 = i.selectionEnd != null ? i.selectionEnd : s;
          i.value = i.value.slice(0, s) + b.getAttribute('data-var') + i.value.slice(e2); i.focus(); render();
        });
      });
      // Contagem do público
      var n = document.getElementById('publico-n'), av = document.getElementById('publico-aviso');
      var limite = <?= (int)setting('limite_diario', '250') ?>, livres = <?= (int)min(PHP_INT_MAX >> 1, limite_status()['disponivel']) ?>;
      function publico() {
        var q = 'campanhas.php?acao=publico&tag=' + encodeURIComponent(document.getElementById('filtro_tag').value) + '&excluir=' + encodeURIComponent(document.getElementById('excluir_tag').value);
        n.style.opacity = .4;
        fetch(q, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
          n.style.opacity = 1; n.textContent = d.total.toLocaleString('pt-BR');
          av.textContent = limite > 0 && d.total > limite ? 'Acima do limite de ' + limite.toLocaleString('pt-BR') + ' contatos/24h: o envio será dividido em cerca de ' + Math.ceil(d.total / limite) + ' dias.' : (limite > 0 && d.total > livres ? 'Agora há ' + livres.toLocaleString('pt-BR') + ' vagas livres no limite de 24h; o restante sai conforme as vagas voltam (veja o contador no Painel).' : '');
        }).catch(function () { n.style.opacity = 1; });
      }
      document.getElementById('filtro_tag').addEventListener('change', publico);
      document.getElementById('excluir_tag').addEventListener('change', publico);
      publico();
    })();
    </script>
    <?php endif; ?>
    </div>
    <?php endif;
    page_footer();
    exit;
}

// ===================== LISTA =====================
$fStatus = get('status');
$busca = get('q');
$where = [];
$wp = [];
if ($fStatus !== '' && in_array($fStatus, ['rascunho', 'agendada', 'enviando', 'pausada', 'concluida', 'cancelada'], true)) {
    $where[] = 'c.status = ?';
    $wp[] = $fStatus;
}
if ($busca !== '') {
    $where[] = '(c.nome LIKE ? OR c.template_nome LIKE ?)';
    $wp[] = '%' . $busca . '%';
    $wp[] = '%' . $busca . '%';
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$porStatus = [];
foreach (q('SELECT status, COUNT(*) n FROM campanhas GROUP BY status')->fetchAll() as $r) {
    $porStatus[$r['status']] = (int)$r['n'];
}

$page = max(1, (int)get('p', '1'));
$per = 25;
$total = (int)q("SELECT COUNT(*) FROM campanhas c $whereSql", $wp)->fetchColumn();
$offset = ($page - 1) * $per;
$rows = q("SELECT c.*,
            (SELECT COUNT(*) FROM campanha_mensagens m WHERE m.campanha_id = c.id AND m.wamid IS NOT NULL) AS enviadas,
            (SELECT COUNT(*) FROM campanha_mensagens m WHERE m.campanha_id = c.id AND m.status = 'lida') AS lidas,
            (SELECT COUNT(*) FROM campanha_mensagens m WHERE m.campanha_id = c.id AND m.status = 'falhou') AS falhas
           FROM campanhas c $whereSql ORDER BY c.id DESC LIMIT $per OFFSET $offset", $wp)->fetchAll();

page_header('Campanhas', 'campanhas');
?>
<div class="head"><h1>Campanhas</h1><div class="actions" style="margin:0"><a class="btn sec" href="planilha.php"><?= icon('planilha', 16) ?> Enviar por planilha</a><a class="btn" href="campanhas.php?acao=nova"><?= icon('plus', 16) ?> Nova campanha</a></div></div>

<nav class="tabs">
  <a class="<?= $fStatus === '' ? 'on' : '' ?>" href="campanhas.php<?= $busca !== '' ? '?q=' . e(urlencode($busca)) : '' ?>">Todas<span class="n"><?= nf(array_sum($porStatus)) ?></span></a>
  <?php foreach (['rascunho', 'agendada', 'enviando', 'pausada', 'concluida', 'cancelada'] as $s): if (empty($porStatus[$s])) continue; ?>
    <a class="<?= $fStatus === $s ? 'on' : '' ?>" href="campanhas.php?<?= e(http_build_query(array_filter(['status' => $s, 'q' => $busca]))) ?>"><?= e(status_label($s)[0]) ?><span class="n"><?= nf($porStatus[$s]) ?></span></a>
  <?php endforeach; ?>
</nav>

<div class="card">
  <form method="get" class="toolbar" style="margin-bottom:14px">
    <?php if ($fStatus !== ''): ?><input type="hidden" name="status" value="<?= e($fStatus) ?>"><?php endif; ?>
    <div class="grow search-box"><?= icon('search', 16) ?><input type="search" name="q" value="<?= e($busca) ?>" placeholder="Buscar por nome da campanha ou template"></div>
  </form>
  <?php if (!$rows): ?>
    <div class="empty"><?= icon('campanhas', 36) ?><br><?= $where ? 'Nenhuma campanha encontrada com esse filtro.' : 'Nenhuma campanha criada ainda.' ?></div>
  <?php else: ?>
  <div class="table-wrap"><table>
    <tr><th>Campanha</th><th>Público</th><th>Status</th><th>Progresso</th><th>Leitura</th><th>Falhas</th><th>Criada</th><th><span class="sr">Excluir</span></th></tr>
    <?php foreach ($rows as $c): $p = $c['total'] > 0 ? (int)round($c['enviadas'] / $c['total'] * 100) : 0; ?>
      <tr data-href="campanha.php?id=<?= (int)$c['id'] ?>">
        <td><a href="campanha.php?id=<?= (int)$c['id'] ?>"><strong><?= e($c['nome']) ?></strong></a><div class="muted small"><?= e($c['template_nome']) ?></div></td>
        <td class="small"><?= $c['filtro_tag'] ? '<span class="tag">' . e($c['filtro_tag']) . '</span>' : 'Todos aptos' ?>
          <?php if (!empty($c['excluir_tag'])): ?><div class="muted">exceto <?= e($c['excluir_tag']) ?></div><?php endif; ?></td>
        <td><?= badge($c['status']) ?><?php if ($c['status'] === 'agendada'): ?><div class="small muted"><?= e(fmt_dt($c['agendar_para'])) ?></div><?php endif; ?></td>
        <td><div class="progress"><div style="width:<?= $p ?>%"></div></div><span class="small muted"><?= nf($c['enviadas']) ?>/<?= nf($c['total']) ?></span></td>
        <td class="small"><?= $c['enviadas'] > 0 ? (int)round($c['lidas'] / $c['enviadas'] * 100) . '%' : '—' ?></td>
        <td class="small"><?= $c['falhas'] > 0 ? '<span style="color:var(--danger);font-weight:700">' . nf($c['falhas']) . '</span>' : '0' ?></td>
        <td class="nowrap small muted"><?= e(tempo_relativo($c['criado_em'])) ?></td>
        <td class="col-acao">
          <?php $ativa = in_array($c['status'], ['enviando', 'agendada', 'pausada'], true); ?>
          <form method="post" action="campanha.php" class="inline" data-confirm="<?= e($ativa
              ? 'A campanha "' . $c['nome'] . '" está em andamento. Ela será cancelada e excluída, junto com o histórico. Continuar?'
              : 'Excluir a campanha "' . $c['nome'] . '" e o histórico de envios?') ?>">
            <?= csrf_field() ?><input type="hidden" name="op" value="excluir"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
            <button type="submit" class="btn-lixo" title="Excluir campanha" aria-label="Excluir a campanha <?= e($c['nome']) ?>"><?= es_icone('lixo', 18) ?></button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </table></div>
  <?= paginate($total, $page, $per, array_filter(['status' => $fStatus, 'q' => $busca])) ?>
  <?php endif; ?>
</div>
<?php page_footer();
