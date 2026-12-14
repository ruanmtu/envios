<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$acao = get('acao', 'lista');

// ===================== AÇÕES (POST) =====================
if (is_post()) {
    csrf_check();
    $op = post('op');

    if ($op === 'salvar') {
        $id = (int)post('id');
        $back = 'contatos.php?acao=' . ($id ? 'editar&id=' . $id : 'novo');
        $nome = mb_substr(post('nome'), 0, 150);
        $tel = normalize_phone(post('telefone'));
        $tags = normalize_tags(post('tags'));
        $campos = [];
        foreach (campo_keys() as $k) {
            $v = mb_substr(post($k), 0, 255);
            $campos[$k] = $v !== '' ? $v : null;
        }
        $setCampos = implode(', ', array_map(fn($k) => "$k=?", campo_keys()));
        $optin = isset($_POST['optin']) ? 1 : 0;
        $origem = mb_substr(post('optin_origem'), 0, 150);
        $optout = isset($_POST['optout']) ? 1 : 0;
        $notas = mb_substr((string)($_POST['notas'] ?? ''), 0, 5000);

        if ($tel === '') {
            flash('erro', 'Telefone inválido. Informe DDD + número (ex.: 85 99999-8888) ou o número com código do país.');
            redirect($back);
        }
        if ($optin && $origem === '') {
            flash('erro', 'Informe a origem do opt-in (ex.: formulário do site, cadastro na loja).');
            redirect($back);
        }
        $varsTel = phone_variants($tel);
        $dup = q('SELECT id FROM contatos WHERE telefone IN (' . implode(',', array_fill(0, count($varsTel), '?')) . ') AND id <> ?', array_merge($varsTel, [$id]))->fetchColumn();
        if ($dup) {
            flash('erro', 'Já existe um contato com esse telefone.');
            redirect('contatos.php?acao=editar&id=' . (int)$dup);
        }
        $now = date('Y-m-d H:i:s');
        if ($id) {
            $old = q('SELECT * FROM contatos WHERE id = ?', [$id])->fetch();
            if (!$old) {
                redirect('contatos.php');
            }
            q("UPDATE contatos SET nome=?, telefone=?, tags=?, $setCampos, notas=?, optin=?, optin_origem=?, optin_em=?, optout=?, optout_em=? WHERE id=?", [
                $nome, $tel, $tags, ...array_values($campos),
                ...[
                    trim($notas) ?: null,
                    $optin, $origem ?: null, $optin ? ($old['optin'] ? $old['optin_em'] : $now) : null,
                    $optout, $optout ? ($old['optout'] ? $old['optout_em'] : $now) : null,
                    $id,
                ],
            ]);
            if ($optout && !$old['optout']) {
                apply_optout($id);
            }
        } else {
            $colsCampos = implode(', ', campo_keys());
            $qs = implode(',', array_fill(0, CAMPOS_TOTAL, '?'));
            q("INSERT INTO contatos (nome, telefone, tags, $colsCampos, notas, optin, optin_origem, optin_em, optout, optout_em, criado_em)
               VALUES (?,?,?,$qs,?,?,?,?,?,?,NOW())", [
                $nome, $tel, $tags, ...array_values($campos),
                ...[trim($notas) ?: null, $optin, $origem ?: null, $optin ? $now : null, $optout, $optout ? $now : null],
            ]);
        }
        flash('sucesso', 'Contato salvo.');
        redirect('contatos.php');
    }

    if ($op === 'excluir') {
        $id = (int)post('id');
        q("UPDATE campanha_mensagens SET status = 'cancelada', erro = 'Contato excluído', atualizado_em = NOW() WHERE contato_id = ? AND status = 'pendente'", [$id]);
        q('DELETE FROM contatos WHERE id = ?', [$id]);
        flash('sucesso', 'Contato excluído.');
        redirect('contatos.php');
    }

    if ($op === 'massa') {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
        $acaoMassa = post('acao_massa');
        $voltar = 'contatos.php' . (post('voltar') !== '' && str_starts_with(post('voltar'), '?') ? post('voltar') : '');
        if (!$ids) {
            flash('erro', 'Selecione pelo menos um contato.');
            redirect($voltar);
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $n = count($ids);
        if ($acaoMassa === 'add_tag' || $acaoMassa === 'remove_tag') {
            $tagsInf = array_filter(explode(',', normalize_tags(post('tag_massa'))));
            if (!$tagsInf) {
                flash('erro', 'Informe a tag.');
                redirect($voltar);
            }
            $upd = db()->prepare('UPDATE contatos SET tags = ? WHERE id = ?');
            db()->beginTransaction();
            foreach (q("SELECT id, tags FROM contatos WHERE id IN ($in)", $ids)->fetchAll() as $row) {
                $atuais = array_filter(explode(',', $row['tags']));
                $novas = $acaoMassa === 'add_tag' ? array_unique(array_merge($atuais, $tagsInf)) : array_diff($atuais, $tagsInf);
                $upd->execute([implode(',', $novas), $row['id']]);
            }
            db()->commit();
            flash('sucesso', ($acaoMassa === 'add_tag' ? 'Tag adicionada a ' : 'Tag removida de ') . "$n contato(s).");
        } elseif ($acaoMassa === 'optout') {
            foreach ($ids as $cid) {
                apply_optout($cid);
            }
            log_event('info', "$n contato(s) descadastrados em massa por {$user['usuario']}");
            flash('sucesso', "$n contato(s) descadastrado(s).");
        } elseif ($acaoMassa === 'excluir') {
            q("UPDATE campanha_mensagens SET status = 'cancelada', erro = 'Contato excluído', atualizado_em = NOW() WHERE contato_id IN ($in) AND status = 'pendente'", $ids);
            q("DELETE FROM contatos WHERE id IN ($in)", $ids);
            log_event('info', "$n contato(s) excluídos em massa por {$user['usuario']}");
            flash('sucesso', "$n contato(s) excluído(s).");
        }
        redirect($voltar);
    }

    if ($op === 'importar') {
        $back = 'contatos.php?acao=importar';
        $origem = mb_substr(post('optin_origem'), 0, 150);
        $tagExtra = normalize_tags(post('tag'));
        if (!isset($_POST['confirmo'])) {
            flash('erro', 'Confirme que todos os contatos do arquivo autorizaram receber mensagens (opt-in).');
            redirect($back);
        }
        if ($origem === '') {
            flash('erro', 'Informe a origem do opt-in desses contatos.');
            redirect($back);
        }
        if ($tagExtra === '') {
            flash('erro', 'Informe a tag desses contatos. Ela é obrigatória para separar cada lista e enviar campanhas só para ela. Nenhum contato foi salvo.');
            redirect($back);
        }
        $f = $_FILES['arquivo'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) {
            flash('erro', 'Selecione um arquivo CSV válido.');
            redirect($back);
        }
        if ($f['size'] > 10 * 1024 * 1024) {
            flash('erro', 'Arquivo muito grande (máximo 10 MB).');
            redirect($back);
        }
        @set_time_limit(300);
        try {
            $linhasPl = planilha_read($f['tmp_name'], (string)$f['name']); // .xlsx, .xls, .ods, .csv, .tsv, .txt
        } catch (Throwable $ex) {
            flash('erro', $ex->getMessage());
            redirect($back);
        }
        $hdrLinha = planilha_header_row($linhasPl);
        if ($hdrLinha === null) {
            flash('erro', 'O arquivo está vazio.');
            redirect($back);
        }
        $aliases = [
            'tags' => ['tags', 'tag', 'grupo', 'grupos', 'etiqueta', 'etiquetas', 'segmento', 'lista'],
        ];
        for ($ci = 1; $ci <= CAMPOS_TOTAL; $ci++) {
            $als = ['campo' . $ci, 'campo ' . $ci, 'campo_' . $ci];
            if (setting('campo_rotulo_' . $ci)) {
                $als[] = header_norm(campo_label($ci));
                if ($sl = campo_slug($ci)) {
                    $als[] = $sl;
                    $als[] = str_replace('_', ' ', $sl);
                }
            }
            $aliases['campo' . $ci] = array_values(array_unique($als));
        }
        $hdr = array_map(fn($h) => header_norm((string)$h), $linhasPl[$hdrLinha]);
        $amostraPl = [];
        foreach ($linhasPl as $nl => $cells) {
            if ($nl > $hdrLinha && count($amostraPl) < 200) {
                $amostraPl[] = $cells;
            }
        }
        $det = planilha_detect_columns($linhasPl[$hdrLinha], $amostraPl);
        $map = [];
        if (isset($det['whatsapp'])) {
            $map['telefone'] = $det['whatsapp'];
        }
        if (isset($det['nome'])) {
            $map['nome'] = $det['nome'];
        } elseif (isset($det['primeiro_nome'])) {
            $map['nome'] = $det['primeiro_nome'];
        }
        foreach ($aliases as $k => $als) {
            foreach ($hdr as $i => $h) {
                if (in_array($h, $als, true) || (str_starts_with($k, 'campo') && preg_match('/^campo\s*_?\s*' . substr($k, 5) . '(\D|$)/', $h))) {
                    $map[$k] = $i;
                    break;
                }
            }
        }
        if (!isset($map['telefone'])) {
            flash('erro', 'Não encontrei a coluna de telefone/WhatsApp na planilha. Dê um título à coluna (ex.: "WhatsApp" ou "Celular") e envie de novo.');
            redirect($back);
        }
        $lines = [];
        foreach ($linhasPl as $nl => $cells) {
            if ($nl > $hdrLinha) {
                $lines[$nl] = $cells;
            }
        }

        $col = fn(array $cols, string $k): string => isset($map[$k]) ? trim((string)($cols[$map[$k]] ?? '')) : '';
        $novos = $atualizados = $invalidos = $descadastrados = 0;
        $listaInvalidos = [];
        $sel = db()->prepare('SELECT * FROM contatos WHERE telefone = ?');
        $colsCampos = implode(', ', campo_keys());
        $qs = implode(',', array_fill(0, CAMPOS_TOTAL, '?'));
        $setCampos = implode(', ', array_map(fn($k) => "$k=?", campo_keys()));
        $ins = db()->prepare("INSERT INTO contatos (nome, telefone, tags, $colsCampos, optin, optin_origem, optin_em, criado_em) VALUES (?,?,?,$qs,1,?,NOW(),NOW())");
        $upd = db()->prepare("UPDATE contatos SET nome=?, tags=?, $setCampos, optin=?, optin_origem=?, optin_em=? WHERE id=?");

        db()->beginTransaction();
        foreach ($lines as $i => $cols) {
            if (implode('', array_map(fn($v) => trim((string)$v), $cols)) === '') {
                continue;
            }
            $tel = normalize_phone($col($cols, 'telefone'));
            if ($tel === '') {
                $invalidos++;
                if (count($listaInvalidos) < 15) {
                    $listaInvalidos[] = 'Linha ' . $i . ': ' . mb_substr(implode(' | ', array_filter($cols, fn($v) => trim((string)$v) !== '')), 0, 60);
                }
                continue;
            }
            $nome = mb_substr($col($cols, 'nome'), 0, 150);
            $tags = merge_tags($col($cols, 'tags'), $tagExtra);
            $vals = [];
            foreach (campo_keys() as $k) {
                $vals[$k] = mb_substr($col($cols, $k), 0, 255);
            }

            $ex = find_contact_by_phone($tel);
            if ($ex) {
                $keepOptin = (int)$ex['optout'] === 1; // respeita quem pediu para sair
                if ($keepOptin) {
                    $descadastrados++;
                }
                $novosCampos = [];
                foreach (campo_keys() as $k) {
                    $novosCampos[] = $vals[$k] !== '' ? $vals[$k] : $ex[$k];
                }
                $upd->execute(array_merge(
                    [$nome !== '' ? $nome : $ex['nome'], merge_tags($ex['tags'], $tags)],
                    $novosCampos,
                    [
                        $keepOptin ? $ex['optin'] : 1,
                        $ex['optin_origem'] ?: $origem,
                        $ex['optin_em'] ?: date('Y-m-d H:i:s'),
                        $ex['id'],
                    ]
                ));
                $atualizados++;
            } else {
                $ins->execute(array_merge(
                    [$nome, $tel, $tags],
                    array_map(fn($v) => $v !== '' ? $v : null, array_values($vals)),
                    [$origem]
                ));
                $novos++;
            }
        }
        db()->commit();

        $msg = "Importação concluída: $novos novos, $atualizados atualizados, $invalidos inválidos.";
        if ($descadastrados) {
            $msg .= "\n$descadastrados contato(s) já tinham pedido para sair e continuam descadastrados.";
        }
        if ($listaInvalidos) {
            $msg .= "\nTelefones inválidos:\n" . implode("\n", $listaInvalidos);
        }
        log_event('info', "Importação de contatos por {$user['usuario']}: $novos novos, $atualizados atualizados, $invalidos inválidos");
        flash($invalidos ? 'aviso' : 'sucesso', $msg);
        redirect('contatos.php');
    }
}

// ===================== FILTROS =====================
$busca = get('q');
$tag = get('tag');
$situacao = get('situacao');
$where = [];
$params = [];
if ($busca !== '') {
    $dig = preg_replace('/\D+/', '', $busca) ?? '';
    if ($dig !== '') {
        $where[] = '(nome LIKE ? OR telefone LIKE ?)';
        $params[] = '%' . $busca . '%';
        $params[] = '%' . $dig . '%';
    } else {
        $where[] = 'nome LIKE ?';
        $params[] = '%' . $busca . '%';
    }
}
if ($tag !== '') {
    $where[] = 'FIND_IN_SET(?, tags)';
    $params[] = $tag;
}
if ($situacao === 'aptos') {
    $where[] = 'optin = 1 AND optout = 0';
} elseif ($situacao === 'sem_optin') {
    $where[] = 'optin = 0 AND optout = 0';
} elseif ($situacao === 'optout') {
    $where[] = 'optout = 1';
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// ===================== EXPORTAR =====================
if ($acao === 'exportar') {
    $colsCampos = implode(', ', campo_keys());
    $rows = q("SELECT nome, telefone, tags, $colsCampos,
                IF(optin=1,'sim','não'), optin_origem, optin_em, IF(optout=1,'sim','não'), optout_em, criado_em
               FROM contatos $whereSql ORDER BY id", $params);
    $hdrCampos = [];
    for ($i = 1; $i <= CAMPOS_TOTAL; $i++) {
        $hdrCampos[] = campo_slug($i) ?? 'campo' . $i;
    }
    csv_download('contatos-' . date('Y-m-d') . '.csv',
        array_merge(['nome', 'telefone', 'tags'], $hdrCampos, ['optin', 'optin_origem', 'optin_em', 'descadastrado', 'descadastrado_em', 'criado_em']),
        $rows);
}

// ===================== FORMULÁRIO =====================
if ($acao === 'novo' || $acao === 'editar') {
    $c = ['id' => 0, 'nome' => '', 'telefone' => normalize_phone(get('tel')), 'tags' => '',  'notas' => '', 'optin' => 1, 'optin_origem' => '', 'optout' => 0, 'optin_em' => null, 'optout_em' => null, 'ultima_interacao' => null, 'criado_em' => null];
    if ($acao === 'editar') {
        $c = q('SELECT * FROM contatos WHERE id = ?', [(int)get('id')])->fetch();
        if (!$c) {
            flash('erro', 'Contato não encontrado.');
            redirect('contatos.php');
        }
    }
    $historico = [];
    $resumo = ['recebidas' => 0, 'lidas' => 0, 'respostas' => 0];
    if ($c['id']) {
        $historico = q('SELECT m.status, m.enviado_em, m.atualizado_em, m.erro_codigo, m.erro, k.id AS campanha_id, k.nome AS campanha
                        FROM campanha_mensagens m JOIN campanhas k ON k.id = m.campanha_id
                        WHERE m.contato_id = ? ORDER BY m.id DESC LIMIT 20', [$c['id']])->fetchAll();
        foreach ($historico as $h) {
            $resumo['recebidas'] += in_array($h['status'], ['enviada', 'entregue', 'lida'], true) ? 1 : 0;
            $resumo['lidas'] += $h['status'] === 'lida' ? 1 : 0;
        }
        $resumo['respostas'] = (int)q("SELECT COUNT(*) FROM conversas WHERE telefone = ? AND direcao = 'entrada'", [$c['telefone']])->fetchColumn();
    }
    page_header($c['id'] ? 'Editar contato' : 'Novo contato', 'contatos');
    ?>
    <div class="head">
      <h1><?php if ($c['id']): ?><span class="avatar"><?= e(iniciais($c['nome'] ?: '#')) ?></span><?php endif; ?><?= $c['id'] ? e($c['nome'] ?: format_phone($c['telefone'])) : 'Novo contato' ?></h1>
      <div class="actions" style="margin:0">
        <?php if ($c['id']): ?><a class="btn sec" href="conversas.php?tel=<?= e($c['telefone']) ?>"><?= icon('conversas', 16) ?> Conversa</a><?php endif; ?>
        <a class="btn sec" href="contatos.php">← Voltar</a>
      </div>
    </div>
    <div class="cols">
    <div>
    <div class="card">
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="op" value="salvar">
        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
        <div class="row">
          <div><label>Nome</label><input type="text" name="nome" value="<?= e($c['nome']) ?>" placeholder="Maria Silva"></div>
          <div><label>WhatsApp *</label><input type="text" name="telefone" value="<?= e($c['telefone']) ?>" placeholder="85 99999-8888" required inputmode="tel">
            <div class="help">Com DDD. Para outros países, inclua o código (ex.: 351...).</div></div>
        </div>
        <label>Tags</label>
        <input type="text" name="tags" value="<?= e($c['tags']) ?>" placeholder="clientes, fortaleza, vip" list="lista-tags">
        <datalist id="lista-tags"><?php foreach (all_tags() as $t): ?><option value="<?= e($t) ?>"><?php endforeach; ?></datalist>
        <div class="help">Separe por vírgula. Use para segmentar campanhas.</div>
        <div class="campos-grid">
          <?php for ($i = 1; $i <= CAMPOS_TOTAL; $i++): $k = 'campo' . $i; $var = '{' . (campo_slug($i) ?? $k) . '}'; ?>
            <div>
              <label><?= e(campo_label($i)) ?> <span class="var-tag"><?= e($var) ?></span></label>
              <input type="text" name="<?= $k ?>" value="<?= e($c[$k] ?? '') ?>">
            </div>
          <?php endfor; ?>
        </div>
        <div class="help">Campos livres para usar nas mensagens das campanhas (ex.: cargo, modalidade, material, grupo).
          <?php if ($user['perfil'] === 'admin'): ?>Dê um nome a cada campo em <a href="configuracoes.php#campos">Configurações → Campos dos contatos</a>.<?php endif; ?></div>

        <label>Anotações internas</label>
        <textarea name="notas" placeholder="Observações sobre o cliente (não são enviadas)"><?= e($c['notas'] ?? '') ?></textarea>

        <label class="check" style="margin-top:18px"><input type="checkbox" name="optin" value="1" <?= $c['optin'] ? 'checked' : '' ?>>
          <span>Este contato <strong>autorizou</strong> receber mensagens da empresa pelo WhatsApp (opt-in)</span></label>
        <label>Origem do opt-in</label>
        <input type="text" name="optin_origem" value="<?= e($c['optin_origem']) ?>" placeholder="Ex.: formulário do site, cadastro na loja">
        <?php if ($c['optin_em']): ?><div class="help">Opt-in registrado em <?= e(fmt_dt($c['optin_em'])) ?></div><?php endif; ?>

        <label class="check" style="margin-top:14px"><input type="checkbox" name="optout" value="1" <?= $c['optout'] ? 'checked' : '' ?>>
          <span>Contato <strong>pediu para não receber</strong> mais mensagens (descadastrado)</span></label>
        <?php if ($c['optout_em']): ?><div class="help">Descadastrado em <?= e(fmt_dt($c['optout_em'])) ?></div><?php endif; ?>

        <div class="actions"><button class="btn" type="submit"><?= icon('check', 16) ?> Salvar</button></div>
      </form>
    </div>
    <?php if ($c['id']): ?>
      <form method="post" data-confirm="Excluir este contato definitivamente?">
        <?= csrf_field() ?><input type="hidden" name="op" value="excluir"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
        <button class="btn danger sm" type="submit"><?= icon('trash', 14) ?> Excluir contato</button>
      </form>
    <?php endif; ?>
    </div>

    <?php if ($c['id']): ?>
    <div>
      <div class="card">
        <h2>Resumo</h2>
        <dl class="kv small">
          <dt>Situação</dt><dd><?= $c['optout'] ? '<span class="badge vermelho">Descadastrado</span>' : ($c['optin'] ? '<span class="badge verde">Apto</span>' : '<span class="badge amarelo">Sem opt-in</span>') ?></dd>
          <dt>Tags</dt><dd><?= tag_chips($c['tags'], true) ?: '—' ?></dd>
          <dt>Campanhas recebidas</dt><dd><?= nf($resumo['recebidas']) ?></dd>
          <dt>Lidas</dt><dd><?= nf($resumo['lidas']) ?></dd>
          <dt>Mensagens enviadas por ele</dt><dd><?= nf($resumo['respostas']) ?></dd>
          <dt>Última interação</dt><dd><?= e(fmt_dt($c['ultima_interacao'])) ?></dd>
          <dt>Cadastrado em</dt><dd><?= e(fmt_dt($c['criado_em'])) ?></dd>
        </dl>
      </div>
      <div class="card">
        <h2>Histórico de campanhas</h2>
        <?php if (!$historico): ?>
          <p class="muted small" style="margin:0">Este contato ainda não recebeu campanhas.</p>
        <?php else: ?>
        <ul class="timeline">
          <?php foreach ($historico as $h): ?>
            <li class="<?= $h['status'] === 'falhou' ? 'falhou' : '' ?>">
              <a href="campanha.php?id=<?= (int)$h['campanha_id'] ?>"><strong><?= e($h['campanha']) ?></strong></a> <?= badge($h['status']) ?>
              <small><?= e(fmt_dt($h['enviado_em'] ?: $h['atualizado_em'])) ?><?= $h['erro'] ? ' · ' . e(mb_strimwidth((string)$h['erro'], 0, 80, '…')) : '' ?></small>
            </li>
          <?php endforeach; ?>
        </ul>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
    </div>
    <?php
    page_footer();
    exit;
}

// ===================== IMPORTAR =====================
if ($acao === 'importar') {
    page_header('Importar contatos', 'contatos');
    ?>
    <div class="head"><h1>Importar contatos</h1><a class="btn sec" href="contatos.php">← Voltar</a></div>
    <div class="card">
      <p>Envie a planilha em <strong>.xlsx</strong> ou <strong>.xls</strong> (Excel), <strong>.ods</strong> (Google Planilhas / LibreOffice) ou <strong>.csv</strong>/.txt. O sistema encontra sozinho a linha de títulos e a coluna do telefone. Títulos reconhecidos, por exemplo:</p>
      <?php $hdrEx = ['nome', 'telefone', 'tags']; for ($i = 1; $i <= CAMPOS_TOTAL; $i++) { $hdrEx[] = campo_slug($i) ?? 'campo' . $i; } ?>
      <p><code><?= e(implode(';', $hdrEx)) ?></code></p>
      <p class="muted small">Os campos extras podem vir com o nome padrão (<code>campo1</code> … <code>campo10</code>) ou com o nome que você deu a eles em Configurações (ex.: <code>cargo</code>). Use só as colunas que precisar, em qualquer ordem.</p>
      <p class="muted small">Na planilha, só a coluna <strong>telefone</strong> é obrigatória; no formulário, a <strong>tag</strong> também é. Números já cadastrados são atualizados, e quem pediu para sair continua descadastrado.</p>
      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="op" value="importar">
        <label>Arquivo da planilha</label>
        <input type="file" name="arquivo" accept=".xlsx,.xlsm,.xls,.ods,.csv,.tsv,.txt" required>
        <div class="row">
          <div><label>Origem do opt-in *</label><input type="text" name="optin_origem" placeholder="Ex.: cadastro no site em 2026" required></div>
          <div><label>Tag para estes contatos *</label><input type="text" name="tag" placeholder="Ex.: radar-seduc-2026" list="tags-existentes" required maxlength="60">
            <datalist id="tags-existentes"><?php foreach (all_tags() as $t): ?><option value="<?= e($t) ?>"><?php endforeach; ?></datalist>
            <div class="help">Obrigatória: todos os contatos do arquivo recebem essa tag. Depois, na campanha, escolha "Somente tag" para enviar só para eles.</div></div>
        </div>
        <label class="check" style="margin-top:16px"><input type="checkbox" name="confirmo" value="1" required>
          <span>Confirmo que <strong>todos</strong> os contatos deste arquivo autorizaram receber mensagens da minha empresa pelo WhatsApp. Listas compradas ou sem autorização violam as políticas da Meta e a LGPD, e podem levar ao bloqueio do número.</span></label>
        <div class="actions"><button class="btn" type="submit">Importar</button></div>
      </form>
    </div>
    <?php
    page_footer();
    exit;
}

// ===================== LISTA =====================
$page = max(1, (int)get('p', '1'));
$per = 50;
$total = (int)q("SELECT COUNT(*) FROM contatos $whereSql", $params)->fetchColumn();
$offset = ($page - 1) * $per;
$rows = q("SELECT * FROM contatos $whereSql ORDER BY id DESC LIMIT $per OFFSET $offset", $params)->fetchAll();
$tags = all_tags();
$filtros = array_filter(['q' => $busca, 'tag' => $tag, 'situacao' => $situacao], fn($v) => $v !== '');
$cont = q('SELECT COUNT(*) total, SUM(optin = 1 AND optout = 0) aptos, SUM(optin = 0 AND optout = 0) sem_optin, SUM(optout = 1) optout FROM contatos')->fetch();
$abas = ['' => ['Todos', $cont['total']], 'aptos' => ['Aptos', $cont['aptos']], 'sem_optin' => ['Sem opt-in', $cont['sem_optin']], 'optout' => ['Descadastrados', $cont['optout']]];
$qsAtual = $filtros ? '?' . http_build_query(array_merge($filtros, $page > 1 ? ['p' => $page] : [])) : '';

page_header('Contatos', 'contatos');
?>
<div class="head">
  <h1>Contatos</h1>
  <div class="actions" style="margin:0">
    <a class="btn" href="contatos.php?acao=novo"><?= icon('plus', 16) ?> Novo</a>
    <a class="btn sec" href="contatos.php?acao=importar"><?= icon('upload', 16) ?> Importar planilha</a>
    <a class="btn sec" href="contatos.php?<?= e(http_build_query(array_merge($filtros, ['acao' => 'exportar']))) ?>"><?= icon('download', 16) ?> Exportar</a>
  </div>
</div>

<nav class="tabs">
  <?php foreach ($abas as $k => [$label, $n]): ?>
    <a class="<?= $situacao === $k ? 'on' : '' ?>" href="contatos.php?<?= e(http_build_query(array_filter(['q' => $busca, 'tag' => $tag, 'situacao' => $k]))) ?>"><?= e($label) ?><span class="n"><?= nf($n) ?></span></a>
  <?php endforeach; ?>
</nav>

<form class="toolbar card" method="get" style="padding:14px">
  <?php if ($situacao !== ''): ?><input type="hidden" name="situacao" value="<?= e($situacao) ?>"><?php endif; ?>
  <div class="grow"><label style="margin-top:0">Buscar <span class="kbd">/</span></label>
    <div class="search-box"><?= icon('search', 16) ?><input type="search" name="q" value="<?= e($busca) ?>" placeholder="Nome ou telefone"></div></div>
  <div><label style="margin-top:0">Tag</label>
    <select name="tag" onchange="this.form.submit()"><option value="">Todas</option>
      <?php foreach ($tags as $t): ?><option value="<?= e($t) ?>" <?= $tag === $t ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
    </select></div>
  <div><button class="btn sec" type="submit" data-no-loading><?= icon('search', 16) ?> Filtrar</button></div>
  <?php if ($busca !== '' || $tag !== ''): ?><div><a class="btn ghost" href="contatos.php<?= $situacao ? '?situacao=' . e($situacao) : '' ?>">Limpar</a></div><?php endif; ?>
</form>

<form method="post" id="form-massa">
<?= csrf_field() ?>
<input type="hidden" name="op" value="massa">
<input type="hidden" name="voltar" value="<?= e($qsAtual) ?>">
<div class="card">
  <?php if (!$rows): ?>
    <div class="empty"><?= icon('contatos', 36) ?><br>Nenhum contato encontrado.
      <?php if (!$filtros): ?><br><a href="contatos.php?acao=importar">Importe uma lista</a> ou <a href="contatos.php?acao=novo">cadastre manualmente</a>.<?php endif; ?></div>
  <?php else: ?>
  <div class="table-wrap"><table>
    <tr><th class="chk"><input type="checkbox" data-check-all="ids" aria-label="Selecionar todos"></th><th>Contato</th><th>Tags</th><th>Situação</th><th>Última interação</th><th></th></tr>
    <?php foreach ($rows as $c): ?>
      <tr data-href="contatos.php?acao=editar&id=<?= (int)$c['id'] ?>">
        <td class="chk"><input type="checkbox" name="ids[]" value="<?= (int)$c['id'] ?>" aria-label="Selecionar"></td>
        <td><div class="cell-user"><span class="avatar"><?= e(iniciais($c['nome'] ?: '#')) ?></span>
          <span class="t"><strong><?= e($c['nome'] ?: '—') ?></strong><span class="small muted nowrap"><?= e(format_phone($c['telefone'])) ?></span></span></div></td>
        <td><?= tag_chips($c['tags']) ?></td>
        <td><?php
            if ($c['optout']) echo '<span class="badge vermelho">Descadastrado</span>';
            elseif ($c['optin']) echo '<span class="badge verde">Apto</span>';
            else echo '<span class="badge amarelo">Sem opt-in</span>';
        ?></td>
        <td class="nowrap small muted"><?= e($c['ultima_interacao'] ? tempo_relativo($c['ultima_interacao']) : '—') ?></td>
        <td class="nowrap"><a class="btn ghost sm" href="conversas.php?tel=<?= e($c['telefone']) ?>" title="Conversa"><?= icon('conversas', 15) ?></a>
          <a class="btn sec sm" href="contatos.php?acao=editar&id=<?= (int)$c['id'] ?>"><?= icon('edit', 14) ?> Editar</a></td>
      </tr>
    <?php endforeach; ?>
  </table></div>
  <?= paginate($total, $page, $per, $filtros) ?>
  <?php endif; ?>
</div>

<div class="bulk-bar" data-bulk-bar="ids">
  <span><strong data-count>0</strong> selecionado(s)</span>
  <span class="sep"></span>
  <input type="text" name="tag_massa" placeholder="tag" list="lista-tags-massa" aria-label="Tag">
  <datalist id="lista-tags-massa"><?php foreach ($tags as $t): ?><option value="<?= e($t) ?>"><?php endforeach; ?></datalist>
  <button class="btn sec sm" type="submit" name="acao_massa" value="add_tag"><?= icon('tag', 14) ?> Adicionar tag</button>
  <button class="btn sec sm" type="submit" name="acao_massa" value="remove_tag">Remover tag</button>
  <span class="sep"></span>
  <button class="btn sec sm" type="submit" name="acao_massa" value="optout" data-ask="Descadastrar os contatos selecionados? Eles não receberão mais campanhas."><?= icon('user-x', 14) ?> Descadastrar</button>
  <button class="btn danger sm" type="submit" name="acao_massa" value="excluir" data-ask="Excluir definitivamente os contatos selecionados?"><?= icon('trash', 14) ?> Excluir</button>
</div>
</form>
<script>
document.querySelectorAll('#form-massa [data-ask]').forEach(function (b) {
  b.addEventListener('click', function (ev) { if (!confirm(b.getAttribute('data-ask'))) ev.preventDefault(); });
});
</script>
<?php page_footer();
