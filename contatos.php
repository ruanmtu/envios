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
        $c1 = mb_substr(post('campo1'), 0, 255);
        $c2 = mb_substr(post('campo2'), 0, 255);
        $c3 = mb_substr(post('campo3'), 0, 255);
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
        $dup = q('SELECT id FROM contatos WHERE telefone = ? AND id <> ?', [$tel, $id])->fetchColumn();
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
            q('UPDATE contatos SET nome=?, telefone=?, tags=?, campo1=?, campo2=?, campo3=?, notas=?, optin=?, optin_origem=?, optin_em=?, optout=?, optout_em=? WHERE id=?', [
                $nome, $tel, $tags, $c1, $c2, $c3, trim($notas) ?: null,
                $optin, $origem ?: null, $optin ? ($old['optin'] ? $old['optin_em'] : $now) : null,
                $optout, $optout ? ($old['optout'] ? $old['optout_em'] : $now) : null,
                $id,
            ]);
            if ($optout && !$old['optout']) {
                apply_optout($id);
            }
        } else {
            q('INSERT INTO contatos (nome, telefone, tags, campo1, campo2, campo3, notas, optin, optin_origem, optin_em, optout, optout_em, criado_em)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,NOW())', [
                $nome, $tel, $tags, $c1, $c2, $c3, trim($notas) ?: null, $optin, $origem ?: null, $optin ? $now : null, $optout, $optout ? $now : null,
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
        $content = (string)file_get_contents($f['tmp_name']);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $first = $lines[0] ?? '';
        $counts = [';' => substr_count($first, ';'), ',' => substr_count($first, ','), "\t" => substr_count($first, "\t")];
        arsort($counts);
        $delim = (string)array_key_first($counts);

        $aliases = [
            'nome' => ['nome', 'name', 'cliente', 'nome completo'],
            'telefone' => ['telefone', 'celular', 'whatsapp', 'fone', 'phone', 'numero', 'número', 'tel'],
            'tags' => ['tags', 'tag', 'grupo', 'grupos', 'etiqueta', 'etiquetas'],
            'campo1' => ['campo1', 'campo 1'],
            'campo2' => ['campo2', 'campo 2'],
            'campo3' => ['campo3', 'campo 3'],
        ];
        $hdr = array_map(fn($h) => mb_strtolower(trim((string)$h)), str_getcsv($first, $delim, '"', ''));
        $map = ['nome' => 0, 'telefone' => 1, 'tags' => 2, 'campo1' => 3, 'campo2' => 4, 'campo3' => 5];
        $start = 0;
        $isHeader = false;
        foreach ($hdr as $h) {
            foreach ($aliases as $als) {
                if (in_array($h, $als, true)) {
                    $isHeader = true;
                }
            }
        }
        if ($isHeader) {
            $map = [];
            foreach ($aliases as $k => $als) {
                foreach ($hdr as $i => $h) {
                    if (in_array($h, $als, true)) {
                        $map[$k] = $i;
                        break;
                    }
                }
            }
            $start = 1;
            if (!isset($map['telefone'])) {
                flash('erro', 'Não encontrei a coluna "telefone" no cabeçalho do arquivo.');
                redirect($back);
            }
        }

        $col = fn(array $cols, string $k): string => isset($map[$k]) ? trim((string)($cols[$map[$k]] ?? '')) : '';
        $novos = $atualizados = $invalidos = $descadastrados = 0;
        $listaInvalidos = [];
        $sel = db()->prepare('SELECT * FROM contatos WHERE telefone = ?');
        $ins = db()->prepare('INSERT INTO contatos (nome, telefone, tags, campo1, campo2, campo3, optin, optin_origem, optin_em, criado_em) VALUES (?,?,?,?,?,?,1,?,NOW(),NOW())');
        $upd = db()->prepare('UPDATE contatos SET nome=?, tags=?, campo1=?, campo2=?, campo3=?, optin=?, optin_origem=?, optin_em=? WHERE id=?');

        db()->beginTransaction();
        for ($i = $start, $n = count($lines); $i < $n; $i++) {
            if (trim($lines[$i]) === '') {
                continue;
            }
            $cols = str_getcsv($lines[$i], $delim, '"', '');
            $tel = normalize_phone($col($cols, 'telefone'));
            if ($tel === '') {
                $invalidos++;
                if (count($listaInvalidos) < 15) {
                    $listaInvalidos[] = 'Linha ' . ($i + 1) . ': ' . mb_substr($lines[$i], 0, 60);
                }
                continue;
            }
            $nome = mb_substr($col($cols, 'nome'), 0, 150);
            $tags = merge_tags($col($cols, 'tags'), $tagExtra);
            $c1 = mb_substr($col($cols, 'campo1'), 0, 255);
            $c2 = mb_substr($col($cols, 'campo2'), 0, 255);
            $c3 = mb_substr($col($cols, 'campo3'), 0, 255);

            $sel->execute([$tel]);
            $ex = $sel->fetch();
            if ($ex) {
                $keepOptin = (int)$ex['optout'] === 1; // respeita quem pediu para sair
                if ($keepOptin) {
                    $descadastrados++;
                }
                $upd->execute([
                    $nome !== '' ? $nome : $ex['nome'],
                    merge_tags($ex['tags'], $tags),
                    $c1 !== '' ? $c1 : $ex['campo1'],
                    $c2 !== '' ? $c2 : $ex['campo2'],
                    $c3 !== '' ? $c3 : $ex['campo3'],
                    $keepOptin ? $ex['optin'] : 1,
                    $ex['optin_origem'] ?: $origem,
                    $ex['optin_em'] ?: date('Y-m-d H:i:s'),
                    $ex['id'],
                ]);
                $atualizados++;
            } else {
                $ins->execute([$nome, $tel, $tags, $c1 ?: null, $c2 ?: null, $c3 ?: null, $origem]);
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
    $rows = q("SELECT nome, telefone, tags, campo1, campo2, campo3,
                IF(optin=1,'sim','não'), optin_origem, optin_em, IF(optout=1,'sim','não'), optout_em, criado_em
               FROM contatos $whereSql ORDER BY id", $params);
    csv_download('contatos-' . date('Y-m-d') . '.csv',
        ['nome', 'telefone', 'tags', 'campo1', 'campo2', 'campo3', 'optin', 'optin_origem', 'optin_em', 'descadastrado', 'descadastrado_em', 'criado_em'],
        $rows);
}

// ===================== FORMULÁRIO =====================
if ($acao === 'novo' || $acao === 'editar') {
    $c = ['id' => 0, 'nome' => '', 'telefone' => normalize_phone(get('tel')), 'tags' => '', 'campo1' => '', 'campo2' => '', 'campo3' => '', 'notas' => '', 'optin' => 1, 'optin_origem' => '', 'optout' => 0, 'optin_em' => null, 'optout_em' => null, 'ultima_interacao' => null, 'criado_em' => null];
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
    <?php page_intro($c['id'] ? 'conta' : 'plus', $c['id'] ? ($c['nome'] ?: format_phone($c['telefone'])) : 'Novo contato',
        $c['id'] ? e(format_phone($c['telefone'])) . ' · cadastrado ' . e(tempo_relativo($c['criado_em'])) : 'Preencha pelo menos o WhatsApp. Marque o opt-in apenas se a pessoa autorizou receber suas mensagens.',
        ($c['id'] ? '<a class="btn sec" href="conversas.php?tel=' . e($c['telefone']) . '">' . icon('conversas', 16) . ' Conversa</a>' : '') . '<a class="btn ghost" href="contatos.php">← Voltar</a>'); ?>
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
        <div class="row">
          <div><label>Campo 1</label><input type="text" name="campo1" value="<?= e($c['campo1']) ?>"></div>
          <div><label>Campo 2</label><input type="text" name="campo2" value="<?= e($c['campo2']) ?>"></div>
          <div><label>Campo 3</label><input type="text" name="campo3" value="<?= e($c['campo3']) ?>"></div>
        </div>
        <div class="help">Campos livres para usar nas mensagens: {campo1}, {campo2}, {campo3} (ex.: cupom, cidade, vencimento).</div>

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
    page_intro('upload', 'Importar contatos', 'Suba uma planilha com seus clientes. O sistema reconhece as colunas sozinho, corrige os telefones e não duplica quem já está cadastrado.',
        '<a class="btn sec" href="modelo-contatos.csv" download>' . icon('download', 16) . ' Baixar modelo</a><a class="btn ghost" href="contatos.php">← Voltar</a>', [
        ['Prepare a planilha', 'No Excel, use as colunas nome, telefone e, se quiser, tags, campo1, campo2, campo3. Só o telefone é obrigatório.'],
        ['Salve como CSV', 'Arquivo → Salvar como → "CSV (separado por ponto e vírgula)".'],
        ['Arraste o arquivo', 'Solte o arquivo na área abaixo e confira a prévia das primeiras linhas.'],
        ['Confirme e importe', 'Informe de onde veio a autorização (opt-in) e clique em Importar.'],
    ]);
    ?>
    <form method="post" enctype="multipart/form-data" id="form-import">
      <?= csrf_field() ?>
      <input type="hidden" name="op" value="importar">
      <div class="cols">
      <div>
        <div class="card">
          <div class="section-title"><span class="num">1</span><h2>Escolha o arquivo</h2></div>
          <label class="drop" id="drop">
            <input type="file" name="arquivo" id="arquivo" accept=".csv,.txt,text/csv" required>
            <span class="d-ico"><?= icon('upload', 26) ?></span>
            <strong id="drop-t">Arraste o arquivo CSV aqui</strong>
            <small id="drop-s">ou clique para escolher · até 10 MB</small>
          </label>
          <div class="csv-preview" id="preview">
            <div class="col-chips" id="cols"></div>
            <div class="table-wrap"><table id="prev-table"></table></div>
            <p class="help" id="prev-info"></p>
          </div>
        </div>

        <div class="card">
          <div class="section-title"><span class="num">2</span><h2>Informações da importação</h2></div>
          <div class="row">
            <div><label style="margin-top:0">De onde vieram esses contatos? *</label><input type="text" name="optin_origem" placeholder="Ex.: cadastro no site em 2026" required>
              <div class="help">Fica registrado como prova da autorização (opt-in).</div></div>
            <div><label style="margin-top:0">Colocar uma tag em todos (opcional)</label><input type="text" name="tag" placeholder="Ex.: lista-novembro" list="lista-tags-imp">
              <datalist id="lista-tags-imp"><?php foreach (all_tags() as $t): ?><option value="<?= e($t) ?>"><?php endforeach; ?></datalist>
              <div class="help">Facilita enviar uma campanha só para este grupo.</div></div>
          </div>
          <label class="check" style="margin-top:16px"><input type="checkbox" name="confirmo" value="1" required>
            <span>Confirmo que <strong>todos</strong> os contatos deste arquivo autorizaram receber mensagens da minha empresa pelo WhatsApp. Listas compradas ou sem autorização violam as políticas da Meta e a LGPD, e podem levar ao bloqueio do número.</span></label>
          <div class="actions"><button class="btn" type="submit"><?= icon('upload', 16) ?> Importar contatos</button></div>
        </div>
      </div>
      <div>
        <div class="card">
          <h2>Como o arquivo deve ficar</h2>
          <div class="table-wrap"><table class="small">
            <tr><th>nome</th><th>telefone</th><th>tags</th></tr>
            <tr><td>Maria Silva</td><td>85 99999-1111</td><td>vip</td></tr>
            <tr><td>João Lima</td><td>5585988887777</td><td>clientes</td></tr>
          </table></div>
          <ul class="checklist small" style="margin-top:14px">
            <li class="ok"><span class="ck"><?= icon('check', 12) ?></span><span>Telefone com DDD (o 55 é opcional)</span></li>
            <li class="ok"><span class="ck"><?= icon('check', 12) ?></span><span>Separado por ponto e vírgula ou vírgula</span></li>
            <li class="ok"><span class="ck"><?= icon('check', 12) ?></span><span>Quem já existe é atualizado, não duplicado</span></li>
            <li class="ok"><span class="ck"><?= icon('check', 12) ?></span><span>Quem pediu para sair continua descadastrado</span></li>
          </ul>
        </div>
      </div>
      </div>
    </form>
    <script>
    (function () {
      var drop = document.getElementById('drop'), inp = document.getElementById('arquivo');
      ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('over'); }); });
      ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function () { drop.classList.remove('over'); }); });
      drop.addEventListener('drop', function (e) { e.preventDefault(); if (e.dataTransfer.files.length) { inp.files = e.dataTransfer.files; mostrar(); } });
      inp.addEventListener('change', mostrar);
      var aliases = { nome: ['nome', 'name', 'cliente', 'nome completo'], telefone: ['telefone', 'celular', 'whatsapp', 'fone', 'phone', 'numero', 'número', 'tel'],
        tags: ['tags', 'tag', 'grupo', 'grupos', 'etiqueta', 'etiquetas'], campo1: ['campo1', 'campo 1'], campo2: ['campo2', 'campo 2'], campo3: ['campo3', 'campo 3'] };
      function esc(t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; }
      function mostrar() {
        var f = inp.files[0]; if (!f) return;
        drop.classList.add('has-file');
        document.getElementById('drop-t').textContent = f.name;
        document.getElementById('drop-s').textContent = (f.size / 1024).toFixed(0) + ' KB · clique para trocar';
        var r = new FileReader();
        r.onload = function () {
          var txt = String(r.result).replace(/^﻿/, ''), linhas = txt.split(/\r\n|\r|\n/).filter(function (l) { return l.trim() !== ''; });
          if (!linhas.length) return;
          var p = linhas[0], cont = { ';': p.split(';').length, ',': p.split(',').length, '\t': p.split('\t').length };
          var d = Object.keys(cont).sort(function (a, b) { return cont[b] - cont[a]; })[0];
          var split = function (l) { return l.split(d).map(function (c) { return c.replace(/^"|"$/g, '').trim(); }); };
          var head = split(p), mapa = {}, temCab = false;
          head.forEach(function (h, i) { var hl = h.toLowerCase(); Object.keys(aliases).forEach(function (k) { if (aliases[k].indexOf(hl) >= 0 && !(k in mapa)) { mapa[k] = i; temCab = true; } }); });
          var corpo = temCab ? linhas.slice(1) : linhas, chips = '';
          Object.keys(aliases).forEach(function (k) { chips += '<span class="tag" style="' + (k in mapa || !temCab && ['nome', 'telefone'].indexOf(k) >= 0 ? 'border-color:var(--primary);color:var(--primary-700)' : 'opacity:.5') + '">' + (k in mapa || !temCab && ['nome', 'telefone'].indexOf(k) >= 0 ? '✓ ' : '') + k + '</span>'; });
          document.getElementById('cols').innerHTML = '<strong class="small" style="margin-right:4px">Colunas reconhecidas:</strong>' + chips;
          var th = (temCab ? head : head.map(function (_, i) { return 'coluna ' + (i + 1); })).map(function (h, i) { var m = Object.keys(mapa).some(function (k) { return mapa[k] === i; }); return '<th class="' + (m ? 'map' : '') + '">' + esc(h) + '</th>'; }).join('');
          var rows = corpo.slice(0, 5).map(function (l) { return '<tr>' + split(l).map(function (c) { return '<td>' + esc(c) + '</td>'; }).join('') + '</tr>'; }).join('');
          document.getElementById('prev-table').innerHTML = '<tr>' + th + '</tr>' + rows;
          var aviso = temCab && !('telefone' in mapa) ? ' <strong style="color:var(--danger)">Atenção: não encontrei a coluna "telefone".</strong>' : '';
          document.getElementById('prev-info').innerHTML = 'Prévia das primeiras linhas · <strong>' + corpo.length.toLocaleString('pt-BR') + '</strong> contato(s) no arquivo.' + aviso;
          document.getElementById('preview').classList.add('show');
        };
        r.readAsText(f.slice(0, 2 * 1024 * 1024), 'UTF-8');
      }
    })();
    </script>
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
<?php page_intro('contatos', 'Contatos', 'Sua lista de clientes. Só recebem campanhas os contatos <strong>aptos</strong>: que autorizaram (opt-in) e não pediram para sair.',
    '<a class="btn" href="contatos.php?acao=novo">' . icon('plus', 16) . ' Novo</a>'
    . '<a class="btn sec" href="contatos.php?acao=importar">' . icon('upload', 16) . ' Importar</a>'
    . '<a class="btn sec" href="contatos.php?' . e(http_build_query(array_merge($filtros, ['acao' => 'exportar']))) . '">' . icon('download', 16) . ' Exportar</a>', [
    ['Adicione contatos', 'Importe uma planilha CSV ou cadastre manualmente em "Novo".'],
    ['Organize com tags', 'Marque vários contatos na caixinha à esquerda e use "Adicionar tag" na barra que aparece embaixo.'],
    ['Filtre', 'Use as abas (Aptos, Sem opt-in…), a busca e o filtro de tag para encontrar quem precisa.'],
    ['Abra a ficha', 'Clique na linha do contato para editar, ver o histórico de campanhas e anotar observações.'],
]); ?>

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
    <?= $filtros ? empty_state('search', 'Nenhum contato encontrado', 'Tente outra busca ou limpe os filtros.', '<a class="btn sec" href="contatos.php">Limpar filtros</a>')
        : empty_state('contatos', 'Sua lista está vazia', 'Comece importando uma planilha com seus clientes ou cadastre um contato manualmente.', '<a class="btn" href="contatos.php?acao=importar">' . icon('upload', 16) . ' Importar planilha</a><a class="btn sec" href="contatos.php?acao=novo">' . icon('plus', 16) . ' Cadastrar</a>') ?>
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
