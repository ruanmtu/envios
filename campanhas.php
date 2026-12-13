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
    $templates = q("SELECT id, nome, idioma, categoria, componentes FROM templates WHERE status = 'APPROVED' ORDER BY nome")->fetchAll();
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
    $amostra = q("SELECT nome, telefone, campo1, campo2, campo3 $fromAll ORDER BY id LIMIT 1", $pAll)->fetch() ?: ['nome' => 'Maria Silva', 'telefone' => '5585999998888', 'campo1' => '', 'campo2' => '', 'campo3' => ''];
    page_header('Nova campanha', 'campanhas');
    ?>
    <?php page_intro('campanhas', $orig ? 'Duplicar campanha' : 'Nova campanha', 'Siga as etapas: escolha o modelo da mensagem, defina quem vai receber e preencha as partes que mudam para cada pessoa. Nada é enviado nesta tela.',
        '<a class="btn sec" href="campanhas.php">← Voltar</a>'); ?>
    <?php $etapa = !$tpl ? 1 : 2; ?>
    <nav class="stepper" id="stepper">
      <a href="#etapa1" class="<?= $tpl ? 'feito' : 'atual' ?>"><span class="sn"><?= $tpl ? icon('check', 13) : '1' ?></span>Modelo</a>
      <a href="#etapa2" class="<?= $tpl ? 'atual' : '' ?>" data-step="2"><span class="sn">2</span>Público</a>
      <a href="#etapa3" data-step="3"><span class="sn">3</span>Mensagem</a>
      <a href="#etapa4" data-step="4"><span class="sn">4</span>Revisar</a>
    </nav>

    <?php if (!$templates): ?>
      <div class="card"><?= empty_state('templates', 'Você ainda não tem templates aprovados', 'Para enviar campanhas, a Meta exige um modelo de mensagem aprovado. Crie no WhatsApp Manager e depois sincronize aqui.', '<a class="btn" href="templates.php">' . icon('refresh', 16) . ' Ir para Templates</a>') ?></div>
    <?php else: ?>
    <div class="<?= $tpl && $f ? 'cols' : '' ?>">
    <div>
    <div class="card step-card" id="etapa1">
      <div class="section-title"><span class="num">1</span><h2>Escolha o modelo da mensagem</h2>
        <?php if ($tpl): ?><span class="state ok"><?= icon('check', 13) ?> <?= e($tpl['nome']) ?></span><?php endif; ?></div>
      <p class="help" style="margin-top:-6px">São os templates aprovados pela Meta. Clique em um para usar.</p>
      <div class="tpl-pick">
        <?php foreach ($templates as $t):
            $tf = template_fields(json_decode((string)$t['componentes'], true) ?: []);
            $qs = array_filter(['acao' => 'nova', 'template_id' => $t['id'], 'duplicar' => $orig['id'] ?? null]); ?>
          <a href="campanhas.php?<?= e(http_build_query($qs)) ?>#etapa2" class="<?= $tpl && (int)$tpl['id'] === (int)$t['id'] ? 'on' : '' ?>">
            <strong><?= e($t['nome']) ?><span class="ck"><?= icon('check', 12) ?></span></strong>
            <p><?= e($tf['body_text']) ?></p>
            <small><?= e(['MARKETING' => 'Marketing', 'UTILITY' => 'Utilidade', 'AUTHENTICATION' => 'Autenticação'][$t['categoria']] ?? $t['categoria']) ?> · <?= e($t['idioma']) ?><?= count($tf['body']) ? ' · ' . count($tf['body']) . ' variável(is)' : '' ?></small>
          </a>
        <?php endforeach; ?>
      </div>
    </div>

    <?php if ($tpl && $f): ?>
    <form method="post" id="form-campanha">
      <?= csrf_field() ?>
      <input type="hidden" name="op" value="criar">
      <input type="hidden" name="template_id" value="<?= (int)$tpl['id'] ?>">
      <div class="card step-card" id="etapa2">
      <div class="section-title"><span class="num">2</span><h2>Para quem enviar</h2></div>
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

      </div>

      <div class="card step-card" id="etapa3">
      <div class="section-title"><span class="num">3</span><h2>Partes que mudam para cada pessoa</h2></div>
      <?php if (!$f['header'] && !$f['body'] && !$f['buttons']): ?>
        <p class="muted small" style="margin:0">Este template não tem variáveis: todos recebem exatamente o mesmo texto. Pode seguir para a revisão.</p>
      <?php endif; ?>
      <?php if ($f['header'] || $f['body'] || $f['buttons']): ?>
      <p class="help" style="margin-top:0">Cada <code>{{1}}</code>, <code>{{2}}</code>… do template é trocado pelo que você escrever aqui. Use texto fixo ou os dados do contato (clique para inserir no campo selecionado). A prévia ao lado mostra o resultado.</p>
      <div class="vars-hint">
        <?php foreach (['{primeiro_nome|Cliente}', '{nome}', '{primeiro_nome}', '{telefone}', '{campo1}', '{campo2}', '{campo3}'] as $v): ?>
          <button type="button" data-var="<?= e($v) ?>"><?= e($v) ?></button>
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

      </div>

      <div class="card step-card" id="etapa4">
        <div class="section-title"><span class="num">4</span><h2>Revisar</h2></div>
        <div class="review">
          <div><span>Modelo</span><strong><?= e($tpl['nome']) ?></strong></div>
          <div><span>Nome</span><strong id="rv-nome">—</strong></div>
          <div><span>Público</span><strong id="rv-publico">—</strong></div>
          <div><span>Quando</span><strong id="rv-quando">Ao clicar em "Iniciar envio"</strong></div>
          <?php $lsR = limite_status(); if ($lsR['limite'] > 0): ?>
          <div><span>Vagas livres agora</span><strong><?= nf($lsR['disponivel']) ?> de <?= nf($lsR['limite']) ?><?= $lsR['minutos'] ? ' · +' . nf($lsR['minutos'][0][1]) . ' ' . e($lsR['minutos'][0][3]) . ' às ' . e($lsR['minutos'][0][2]) : '' ?></strong></div>
          <?php endif; ?>
        </div>
        <div class="actions"><button class="btn" type="submit"><?= icon('check', 16) ?> Criar campanha (rascunho)</button></div>
        <p class="help">Fique tranquilo: nada é enviado agora. Na próxima tela você envia um teste para o seu número e só então inicia o envio.</p>
      </div>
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
      var V = { nome: nome, primeiro_nome: nome ? nome.split(/\s+/)[0] : '', telefone: C.telefone || '', campo1: C.campo1 || '', campo2: C.campo2 || '', campo3: C.campo3 || '' };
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
      var limite = <?= (int)setting('limite_diario', '250') ?>;
      function publico() {
        var q = 'campanhas.php?acao=publico&tag=' + encodeURIComponent(document.getElementById('filtro_tag').value) + '&excluir=' + encodeURIComponent(document.getElementById('excluir_tag').value);
        n.style.opacity = .4;
        fetch(q, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
          n.style.opacity = 1; n.textContent = d.total.toLocaleString('pt-BR');
          av.textContent = limite > 0 && d.total > limite ? 'Acima do limite de ' + limite.toLocaleString('pt-BR') + ' contatos/24h: o envio será dividido em cerca de ' + Math.ceil(d.total / limite) + ' dias.' : '';
        }).catch(function () { n.style.opacity = 1; });
      }
      // Revisão ao vivo
      function revisar() {
        var nm = form.querySelector('[name=nome]').value.trim(), ft = document.getElementById('filtro_tag'), ex = document.getElementById('excluir_tag'), ag = form.querySelector('[name=agendar_para]').value;
        document.getElementById('rv-nome').textContent = nm || '— (preencha o nome)';
        document.getElementById('rv-publico').textContent = n.textContent + ' contato(s) · ' + (ft.value ? 'tag ' + ft.value : 'todos os aptos') + (ex.value ? ', exceto ' + ex.value : '');
        document.getElementById('rv-quando').textContent = ag ? new Date(ag).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : 'Ao clicar em "Iniciar envio"';
      }
      form.addEventListener('input', revisar); form.addEventListener('change', revisar);
      new MutationObserver(revisar).observe(n, { childList: true, characterData: true, subtree: true });
      revisar();
      // Etapa atual conforme a rolagem
      if ('IntersectionObserver' in window) {
        var links = document.querySelectorAll('#stepper a[data-step]');
        var so = new IntersectionObserver(function (ents) {
          ents.forEach(function (en) { if (!en.isIntersecting) return; var k = +en.target.id.replace('etapa', '');
            links.forEach(function (l) { var st = +l.getAttribute('data-step'); l.classList.toggle('atual', st === k); l.classList.toggle('feito', st < k); }); });
        }, { rootMargin: '-40% 0px -55% 0px' });
        ['etapa2', 'etapa3', 'etapa4'].forEach(function (id) { var el = document.getElementById(id); if (el) so.observe(el); });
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
<?php page_intro('campanhas', 'Campanhas', 'Uma campanha envia um template aprovado para um grupo de contatos. Aqui você cria, acompanha o andamento e vê os resultados.',
    '<a class="btn" href="campanhas.php?acao=nova">' . icon('plus', 16) . ' Nova campanha</a>', [
    ['Crie a campanha', 'Clique em "Nova campanha", escolha o template e para quem enviar.'],
    ['Envie um teste', 'Na tela da campanha, mande um teste para o seu WhatsApp e confira.'],
    ['Inicie o envio', 'As mensagens saem aos poucos, a cada minuto, respeitando o limite diário.'],
    ['Acompanhe', 'Veja quantas foram entregues, lidas e quem respondeu. Clique numa linha para abrir.'],
]); ?>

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
    <?= $where ? empty_state('search', 'Nada encontrado', 'Nenhuma campanha corresponde a esse filtro.', '<a class="btn sec" href="campanhas.php">Limpar filtro</a>')
        : empty_state('campanhas', 'Nenhuma campanha ainda', 'Crie sua primeira campanha para enviar um template aos seus contatos.', '<a class="btn" href="campanhas.php?acao=nova">' . icon('plus', 16) . ' Criar campanha</a>') ?>
  <?php else: ?>
  <div class="table-wrap"><table>
    <tr><th>Campanha</th><th>Público</th><th>Status</th><th>Progresso</th><th>Leitura</th><th>Falhas</th><th>Criada</th></tr>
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
      </tr>
    <?php endforeach; ?>
  </table></div>
  <?= paginate($total, $page, $per, array_filter(['status' => $fStatus, 'q' => $busca])) ?>
  <?php endif; ?>
</div>
<?php page_footer();
