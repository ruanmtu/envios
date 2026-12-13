<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();

$id = (int)(get('id') ?: post('id'));
$c = q('SELECT * FROM campanhas WHERE id = ?', [$id])->fetch();
if (!$c) {
    flash('erro', 'Campanha não encontrada.');
    redirect('campanhas.php');
}
$cfg = json_decode((string)$c['config'], true) ?: [];
$self = 'campanha.php?id=' . $id;

// ===================== AÇÕES =====================
if (is_post()) {
    csrf_check();
    $op = post('op');

    if ($op === 'iniciar' && $c['status'] === 'rascunho') {
        if (!WhatsApp::fromSettings()->configured()) {
            flash('erro', 'Configure a API da Meta antes de iniciar o envio.');
            redirect($self);
        }
        [$from, $p] = eligible_sql($c['filtro_tag'], $c['excluir_tag'] ?? null);
        $st = q("INSERT IGNORE INTO campanha_mensagens (campanha_id, contato_id, telefone, status, atualizado_em)
                 SELECT ?, id, telefone, 'pendente', NOW() $from", array_merge([$id], $p));
        $n = $st->rowCount();
        if ($n === 0) {
            flash('erro', 'Nenhum contato apto (com opt-in) para essa campanha.');
            redirect($self);
        }
        $agendada = $c['agendar_para'] && strtotime($c['agendar_para']) > time();
        q('UPDATE campanhas SET total = ?, status = ?, iniciado_em = ? WHERE id = ?', [
            $n, $agendada ? 'agendada' : 'enviando', $agendada ? null : date('Y-m-d H:i:s'), $id,
        ]);
        log_event('info', "Campanha #$id \"{$c['nome']}\" iniciada por {$user['usuario']} com $n contatos");
        flash('sucesso', $agendada
            ? "Campanha agendada para " . fmt_dt($c['agendar_para']) . " com $n contatos."
            : "Envio iniciado para $n contatos. O primeiro lote já está saindo; o restante segue automaticamente a cada minuto.");
        $agendada ? redirect($self) : redirecionar_e_enviar($self);
    }

    if ($op === 'pausar' && in_array($c['status'], ['enviando', 'agendada'], true)) {
        q("UPDATE campanhas SET status = 'pausada' WHERE id = ?", [$id]);
        flash('sucesso', 'Campanha pausada.');
        redirect($self);
    }

    if ($op === 'retomar' && $c['status'] === 'pausada') {
        q("UPDATE campanhas SET status = 'enviando', iniciado_em = COALESCE(iniciado_em, NOW()) WHERE id = ?", [$id]);
        flash('sucesso', 'Envio retomado.');
        redirecionar_e_enviar($self);
    }

    if ($op === 'cancelar' && in_array($c['status'], ['enviando', 'agendada', 'pausada'], true)) {
        q("UPDATE campanha_mensagens SET status = 'cancelada', erro = 'Campanha cancelada', atualizado_em = NOW() WHERE campanha_id = ? AND status = 'pendente'", [$id]);
        q("UPDATE campanhas SET status = 'cancelada', concluido_em = NOW() WHERE id = ?", [$id]);
        log_event('info', "Campanha #$id cancelada por {$user['usuario']}");
        flash('sucesso', 'Campanha cancelada. As mensagens que ainda estavam na fila não serão enviadas.');
        redirect($self);
    }

    if ($op === 'reenviar_falhas' && in_array($c['status'], ['concluida', 'pausada', 'enviando'], true)) {
        $n = q("UPDATE campanha_mensagens m JOIN contatos ct ON ct.id = m.contato_id
                SET m.status = 'pendente', m.tentativas = 0, m.erro = NULL, m.erro_codigo = NULL, m.wamid = NULL, m.atualizado_em = NOW()
                WHERE m.campanha_id = ? AND m.status = 'falhou' AND ct.optout = 0 AND ct.optin = 1", [$id])->rowCount();
        if ($n > 0) {
            q("UPDATE campanhas SET status = 'enviando', concluido_em = NULL WHERE id = ?", [$id]);
        }
        flash('sucesso', "$n mensagem(ns) com falha voltaram para a fila.");
        $n > 0 ? redirecionar_e_enviar($self) : redirect($self);
    }

    if ($op === 'excluir' && in_array($c['status'], ['rascunho', 'concluida', 'cancelada'], true)) {
        q('DELETE FROM campanha_mensagens WHERE campanha_id = ?', [$id]);
        q('DELETE FROM campanhas WHERE id = ?', [$id]);
        flash('sucesso', 'Campanha excluída.');
        redirect('campanhas.php');
    }

    if ($op === 'teste') {
        $tel = normalize_phone(post('telefone'));
        if ($tel === '') {
            flash('erro', 'Telefone de teste inválido.');
            redirect($self);
        }
        $wa = WhatsApp::fromSettings();
        if (!$wa->configured()) {
            flash('erro', 'Configure a API da Meta primeiro.');
            redirect($self);
        }
        $contatoTeste = find_contact_by_phone($tel) ?? ['nome' => post('nome') ?: 'Teste', 'telefone' => $tel];
        $r = $wa->sendTemplate($tel, $c['template_nome'], $c['template_idioma'], build_components($cfg, $contatoTeste));
        if ($r['ok']) {
            $_SESSION['teste_ok'][$id] = true;
            flash('sucesso', 'Mensagem de teste enviada para ' . format_phone($tel) . '. Confira no WhatsApp.');
        } else {
            flash('erro', 'A Meta recusou o teste (código ' . $r['error']['code'] . '): ' . $r['error']['message']);
            log_event('erro', "Teste da campanha #$id falhou", $r['error']);
        }
        redirect($self);
    }

    redirect($self);
}

// ===================== EXPORTAR =====================
if (get('exportar')) {
    $rows = q('SELECT ct.nome, m.telefone, m.status, m.enviado_em, m.atualizado_em, m.erro_codigo, m.erro
               FROM campanha_mensagens m LEFT JOIN contatos ct ON ct.id = m.contato_id
               WHERE m.campanha_id = ? ORDER BY m.id', [$id]);
    csv_download('campanha-' . $id . '.csv', ['nome', 'telefone', 'status', 'enviado_em', 'atualizado_em', 'erro_codigo', 'erro'], $rows);
}

// ===================== DADOS =====================
$stats = [];
foreach (q('SELECT status, COUNT(*) n FROM campanha_mensagens WHERE campanha_id = ? GROUP BY status', [$id])->fetchAll() as $r) {
    $stats[$r['status']] = (int)$r['n'];
}
$enviadas = ($stats['enviada'] ?? 0) + ($stats['entregue'] ?? 0) + ($stats['lida'] ?? 0);
$total = (int)$c['total'];
$feitas = $enviadas + ($stats['falhou'] ?? 0) + ($stats['cancelada'] ?? 0);
$progresso = $total > 0 ? (int)round($feitas / $total * 100) : 0;

[$from, $p] = eligible_sql($c['filtro_tag'], $c['excluir_tag'] ?? null);
$elegiveis = $c['status'] === 'rascunho' ? (int)q("SELECT COUNT(*) $from", $p)->fetchColumn() : $total;
$amostra = q("SELECT * $from ORDER BY id LIMIT 1", $p)->fetch() ?: ['nome' => 'Maria Silva', 'telefone' => '5585999998888'];

$tpl = q('SELECT * FROM templates WHERE nome = ? AND idioma = ?', [$c['template_nome'], $c['template_idioma']])->fetch();
$fields = $tpl ? template_fields(json_decode((string)$tpl['componentes'], true) ?: []) : null;

$filtroStatus = get('status');
$pg = max(1, (int)get('p', '1'));
$per = 100;
$w = 'WHERE m.campanha_id = ?';
$wp = [$id];
if ($filtroStatus !== '') {
    $w .= ' AND m.status = ?';
    $wp[] = $filtroStatus;
}
$totalLista = (int)q("SELECT COUNT(*) FROM campanha_mensagens m $w", $wp)->fetchColumn();
$off = ($pg - 1) * $per;
$msgs = q("SELECT m.*, ct.nome FROM campanha_mensagens m LEFT JOIN contatos ct ON ct.id = m.contato_id $w ORDER BY m.id LIMIT $per OFFSET $off", $wp)->fetchAll();

$respostas = 0;
if ($c['iniciado_em']) {
    $respostas = (int)q("SELECT COUNT(*) FROM campanha_mensagens m
                         WHERE m.campanha_id = ? AND m.enviado_em IS NOT NULL AND EXISTS (
                           SELECT 1 FROM conversas cv WHERE cv.telefone = m.telefone AND cv.direcao = 'entrada' AND cv.criado_em >= m.enviado_em)", [$id])->fetchColumn();
}
$entregues = ($stats['entregue'] ?? 0) + ($stats['lida'] ?? 0);
$pc = fn(int $n): int => $enviadas > 0 ? (int)round($n / $enviadas * 100) : 0;

$limite = (int)setting('limite_diario', '250');
$lote = (int)setting('lote_por_minuto', '30');
$pendentes = $stats['pendente'] ?? 0;

page_header('Campanha: ' . $c['nome'], 'campanhas', in_array($c['status'], ['enviando'], true) ? '<meta http-equiv="refresh" content="15">' : '');
?>
<?php
page_intro('campanhas', $c['nome'], 'Modelo <strong>' . e($c['template_nome']) . '</strong> · ' . ($c['filtro_tag'] ? 'tag ' . e($c['filtro_tag']) : 'todos os contatos aptos') . (!empty($c['excluir_tag']) ? ', exceto ' . e($c['excluir_tag']) : '') . ' · criada ' . e(tempo_relativo($c['criado_em'])),
    '<a class="btn sec" href="campanhas.php?acao=nova&duplicar=' . $id . '">' . icon('copy', 16) . ' Duplicar</a>'
    . ($c['status'] !== 'rascunho' ? '<a class="btn sec" href="' . e($self) . '&exportar=1">' . icon('download', 16) . ' Relatório</a>' : '')
    . '<a class="btn ghost" href="campanhas.php">← Campanhas</a>', [
    ['Confira a prévia', 'Veja abaixo como a mensagem vai chegar, com os dados de um contato de exemplo.'],
    ['Envie um teste', 'Em "Enviar teste", mande para o seu WhatsApp e confira o resultado no celular.'],
    ['Inicie o envio', 'Clique em "Iniciar envio". Você pode pausar ou cancelar a qualquer momento.'],
    ['Acompanhe', 'Os números se atualizam sozinhos. Falhas mostram o motivo na lista no fim da página.'],
], ' ' . badge($c['status']));

$cronUlt = setting('cron_ultima');
$cronOk = $cronUlt && (time() - strtotime($cronUlt)) <= 300;
$testeOk = !empty($_SESSION['teste_ok'][$id]);
$minutos = $lote > 0 ? (int)ceil($pendentes / $lote) : 0;
$agendadoFuturo = $c['agendar_para'] && strtotime($c['agendar_para']) > time();
?>
<?php if ($c['status'] === 'rascunho'): ?>
  <div class="next">
    <span class="nx-ico"><?= icon('rocket', 22) ?></span>
    <div class="nx-t"><strong>Próximo passo: <?= $testeOk ? 'iniciar o envio' : 'enviar um teste' ?></strong>
      <ul class="checklist" style="margin-top:8px">
        <li class="ok"><span class="ck"><?= icon('check', 12) ?></span><span>Campanha criada</span></li>
        <li class="<?= $testeOk ? 'ok' : '' ?>"><span class="ck"><?= icon('check', 12) ?></span><span>Teste enviado para o seu WhatsApp <?= $testeOk ? '' : '(recomendado)' ?></span></li>
        <li><span class="ck"><?= icon('check', 12) ?></span><span><?= $agendadoFuturo ? 'Agendar para ' . e(fmt_dt($c['agendar_para'])) : 'Iniciar o envio para ' . nf($elegiveis) . ' contato(s)' ?></span></li>
      </ul></div>
    <a class="btn <?= $testeOk ? '' : 'sec' ?>" href="#<?= $testeOk ? 'acoes' : 'teste' ?>"><?= $testeOk ? icon('play', 15) . ' Ir para o envio' : icon('send', 15) . ' Enviar teste' ?></a>
  </div>
<?php elseif ($c['status'] === 'agendada'): ?>
  <div class="next roxo azul"><span class="nx-ico"><?= icon('calendar', 22) ?></span>
    <div class="nx-t"><strong>Agendada para <?= e(fmt_dt($c['agendar_para'])) ?></strong><p>Começa sozinha no horário marcado<?= $cronOk ? '' : ', <strong>mas o envio automático está parado</strong>: peça ao administrador para verificar o Cron Job' ?>. Você pode pausar ou cancelar antes disso.</p></div></div>
<?php elseif ($c['status'] === 'enviando'): ?>
  <div class="next <?= $cronOk ? 'azul' : 'vermelho' ?>"><span class="nx-ico"><?= $cronOk ? '<span class="pulse-dot"></span>' : icon('alert', 22) ?></span>
    <div class="nx-t"><strong><?= $cronOk ? 'Enviando agora' : 'Envio travado: o envio automático está parado' ?></strong>
      <p><?= $cronOk
        ? nf($pendentes) . ' mensagem(ns) na fila. ' . ($pendentes > 0 && ($prev = limite_previsao($pendentes)) ? 'Previsão de término: <b>' . e(quando($prev)) . '</b>' . (limite_status()['disponivel'] < $pendentes ? ' (o restante espera as vagas do limite de 24h voltarem; veja o contador abaixo)' : '') . '. ' : '') . 'Esta página se atualiza sozinha a cada 15 segundos.'
        : 'As mensagens só saem quando o Cron Job roda a cada minuto. Última execução: ' . e($cronUlt ? tempo_relativo($cronUlt) : 'nunca') . '.' ?></p></div></div>
<?php elseif ($c['status'] === 'pausada'): ?>
  <div class="next amarelo"><span class="nx-ico"><?= icon('pause', 22) ?></span>
    <div class="nx-t"><strong>Campanha pausada</strong><p>Nenhuma mensagem sai enquanto estiver pausada. Se ela pausou sozinha, provavelmente houve um problema com o template, o pagamento ou o token: veja o motivo nas mensagens com falha abaixo.</p></div>
    <a class="btn" href="#acoes"><?= icon('play', 15) ?> Retomar</a></div>
<?php elseif ($c['status'] === 'concluida'): ?>
  <div class="next"><span class="nx-ico"><?= icon('check', 22) ?></span>
    <div class="nx-t"><strong>Campanha concluída</strong><p><?= nf($entregues) ?> entregue(s), <?= nf($stats['lida'] ?? 0) ?> lida(s) e <?= nf($respostas) ?> pessoa(s) responderam. <?= ($stats['falhou'] ?? 0) > 0 ? nf($stats['falhou']) . ' falharam: você pode tentar de novo em "Reenviar falhas".' : '' ?></p></div>
    <?php if ($respostas > 0): ?><a class="btn sec" href="conversas.php"><?= icon('conversas', 15) ?> Ver respostas</a><?php endif; ?></div>
<?php elseif ($c['status'] === 'cancelada'): ?>
  <div class="next vermelho"><span class="nx-ico"><?= icon('x', 22) ?></span>
    <div class="nx-t"><strong>Campanha cancelada</strong><p>As mensagens que estavam na fila não foram enviadas. Para enviar de novo, use "Duplicar".</p></div></div>
<?php endif; ?>

<?php if (in_array($c['status'], ['rascunho', 'agendada', 'enviando', 'pausada'], true)) echo limite_widget('Limite de envios agora'); ?>

<div class="grid g6">
  <div class="stat"><div class="ico"><?= icon('contatos', 20) ?></div><div class="n"><?= nf($c['status'] === 'rascunho' ? $elegiveis : $total) ?></div><div class="l"><?= $c['status'] === 'rascunho' ? 'Contatos aptos agora' : 'Destinatários' ?></div></div>
  <div class="stat c2"><div class="ico"><?= icon('send', 20) ?></div><div class="n"><?= nf($enviadas) ?></div><div class="l">Enviadas</div></div>
  <div class="stat"><div class="ico"><?= icon('check', 20) ?></div><div class="n"><?= nf($entregues) ?></div><div class="l">Entregues<?= $enviadas ? ' · ' . $pc($entregues) . '%' : '' ?></div></div>
  <div class="stat c3"><div class="ico"><?= icon('eye', 20) ?></div><div class="n"><?= nf($stats['lida'] ?? 0) ?></div><div class="l">Lidas<?= $enviadas ? ' · ' . $pc($stats['lida'] ?? 0) . '%' : '' ?></div></div>
  <div class="stat c4"><div class="ico"><?= icon('reply', 20) ?></div><div class="n"><?= nf($respostas) ?></div><div class="l">Responderam<?= $enviadas ? ' · ' . $pc($respostas) . '%' : '' ?></div></div>
  <div class="stat c5"><div class="ico"><?= icon('alert', 20) ?></div><div class="n"><?= nf($stats['falhou'] ?? 0) ?></div><div class="l">Falhas</div></div>
</div>

<?php if ($c['status'] !== 'rascunho'): ?>
<div class="card">
  <div class="progress" style="height:12px"><div style="width:<?= $progresso ?>%"></div></div>
  <p class="small muted" style="margin-bottom:0"><?= $progresso ?>% processado · <?= number_format($pendentes, 0, ',', '.') ?> na fila
    <?php if ($c['status'] === 'enviando' && $pendentes > 0 && $lote > 0): ?>
      · ritmo de até <?= $lote ?>/min<?= $limite > 0 ? ', limitado a ' . number_format($limite, 0, ',', '.') . ' contatos únicos a cada 24h' : '' ?>
    <?php endif; ?>
    <?php if ($c['status'] === 'enviando'): ?> · página atualiza sozinha a cada 15 segundos<?php endif; ?></p>
</div>
<?php endif; ?>

<?php if ($enviadas > 0): ?>
<div class="card">
  <h2>Funil da campanha</h2>
  <div class="funnel">
    <div class="f-row"><span class="lbl">Enviadas</span><div class="f-bar"><div style="width:100%"></div></div><span class="val"><?= nf($enviadas) ?></span></div>
    <div class="f-row"><span class="lbl">Entregues</span><div class="f-bar"><div style="width:<?= $pc($entregues) ?>%"></div></div><span class="val"><?= nf($entregues) ?><small><?= $pc($entregues) ?>%</small></span></div>
    <div class="f-row"><span class="lbl">Lidas</span><div class="f-bar"><div style="width:<?= $pc($stats['lida'] ?? 0) ?>%"></div></div><span class="val"><?= nf($stats['lida'] ?? 0) ?><small><?= $pc($stats['lida'] ?? 0) ?>%</small></span></div>
    <div class="f-row"><span class="lbl">Responderam</span><div class="f-bar"><div style="width:<?= min(100, $pc($respostas)) ?>%"></div></div><span class="val"><?= nf($respostas) ?><small><?= $pc($respostas) ?>%</small></span></div>
  </div>
</div>
<?php endif; ?>

<div class="row">
  <div class="card">
    <h2>Pré-visualização</h2>
    <p class="small muted">Exemplo com o contato: <?= e($amostra['nome'] ?: format_phone($amostra['telefone'])) ?></p>
    <?php if ($fields): ?>
      <div class="wa-bg"><div class="preview"><?= e(preview_message($fields, $cfg, $amostra)) ?></div></div>
    <?php else: ?>
      <p class="muted">Template não encontrado localmente (sincronize os templates).</p>
    <?php endif; ?>
    <dl class="kv small" style="margin-top:14px">
      <dt>Template</dt><dd><?= e($c['template_nome']) ?> (<?= e($c['template_idioma']) ?>)</dd>
      <dt>Público</dt><dd><?= $c['filtro_tag'] ? 'Tag: ' . e($c['filtro_tag']) : 'Todos os contatos aptos' ?><?= !empty($c['excluir_tag']) ? ', exceto tag ' . e($c['excluir_tag']) : '' ?></dd>
      <?php if ($c['agendar_para']): ?><dt>Agendada para</dt><dd><?= e(fmt_dt($c['agendar_para'])) ?></dd><?php endif; ?>
      <dt>Criada em</dt><dd><?= e(fmt_dt($c['criado_em'])) ?></dd>
      <?php if ($c['iniciado_em']): ?><dt>Iniciada em</dt><dd><?= e(fmt_dt($c['iniciado_em'])) ?></dd><?php endif; ?>
      <?php if ($c['concluido_em']): ?><dt>Finalizada em</dt><dd><?= e(fmt_dt($c['concluido_em'])) ?></dd><?php endif; ?>
    </dl>
  </div>

  <div class="card" id="acoes">
    <h2>Ações</h2>
    <?php if ($c['status'] === 'rascunho'): ?>
      <form method="post" data-confirm="Iniciar o envio para <?= $elegiveis ?> contato(s)? Cada mensagem é cobrada pela Meta.">
        <?= csrf_field() ?><input type="hidden" name="op" value="iniciar"><input type="hidden" name="id" value="<?= $id ?>">
        <button class="btn" type="submit" <?= $elegiveis === 0 ? 'disabled' : '' ?>><?= icon('play', 15) ?> <?= $c['agendar_para'] && strtotime($c['agendar_para']) > time() ? 'Agendar envio' : 'Iniciar envio' ?> (<?= $elegiveis ?>)</button>
      </form>
      <?php if ($limite > 0 && $elegiveis > $limite): ?>
        <p class="help">Seu limite atual é de <?= number_format($limite, 0, ',', '.') ?> contatos únicos por 24h. O restante será enviado automaticamente nos dias seguintes.</p>
      <?php endif; ?>
    <?php endif; ?>

    <div class="actions">
      <?php if (in_array($c['status'], ['enviando', 'agendada'], true)): ?>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="op" value="pausar"><input type="hidden" name="id" value="<?= $id ?>">
          <button class="btn sec" type="submit"><?= icon('pause', 15) ?> Pausar</button></form>
      <?php endif; ?>
      <?php if ($c['status'] === 'pausada'): ?>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="op" value="retomar"><input type="hidden" name="id" value="<?= $id ?>">
          <button class="btn" type="submit"><?= icon('play', 15) ?> Retomar</button></form>
      <?php endif; ?>
      <?php if (in_array($c['status'], ['enviando', 'agendada', 'pausada'], true)): ?>
        <form method="post" class="inline" data-confirm="Cancelar a campanha? As mensagens na fila não serão enviadas.">
          <?= csrf_field() ?><input type="hidden" name="op" value="cancelar"><input type="hidden" name="id" value="<?= $id ?>">
          <button class="btn danger" type="submit">Cancelar</button></form>
      <?php endif; ?>
      <?php if (($stats['falhou'] ?? 0) > 0 && in_array($c['status'], ['concluida', 'pausada', 'enviando'], true)): ?>
        <form method="post" class="inline" data-confirm="Colocar as mensagens com falha de volta na fila?">
          <?= csrf_field() ?><input type="hidden" name="op" value="reenviar_falhas"><input type="hidden" name="id" value="<?= $id ?>">
          <button class="btn sec" type="submit"><?= icon('refresh', 15) ?> Reenviar falhas</button></form>
      <?php endif; ?>
    </div>

    <h2 style="margin-top:22px" id="teste">Enviar teste</h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="op" value="teste"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="row">
        <div><label style="margin-top:0">Seu WhatsApp</label><input type="text" name="telefone" placeholder="85 99999-8888" required></div>
        <div><label style="margin-top:0">Nome no teste</label><input type="text" name="nome" placeholder="Teste"></div>
      </div>
      <div class="actions"><button class="btn sec" type="submit">Enviar teste</button></div>
      <p class="help">O teste é cobrado como uma mensagem normal e conta no limite diário.</p>
    </form>

    <?php if (in_array($c['status'], ['rascunho', 'concluida', 'cancelada'], true)): ?>
      <form method="post" data-confirm="Excluir esta campanha e seu histórico?" style="margin-top:20px">
        <?= csrf_field() ?><input type="hidden" name="op" value="excluir"><input type="hidden" name="id" value="<?= $id ?>">
        <button class="btn danger sm" type="submit">Excluir campanha</button></form>
    <?php endif; ?>
  </div>
</div>

<?php if ($c['status'] !== 'rascunho'): ?>
<div class="card">
  <div class="head" style="margin-bottom:10px">
    <h2 style="margin:0">Mensagens</h2>
    <form method="get" class="inline">
      <input type="hidden" name="id" value="<?= $id ?>">
      <select name="status" onchange="this.form.submit()" style="width:auto">
        <option value="">Todas</option>
        <?php foreach (['pendente', 'processando', 'enviada', 'entregue', 'lida', 'falhou', 'cancelada'] as $s): ?>
          <option value="<?= $s ?>" <?= $filtroStatus === $s ? 'selected' : '' ?>><?= e(status_label($s)[0]) ?> (<?= $stats[$s] ?? 0 ?>)</option>
        <?php endforeach; ?>
      </select>
    </form>
  </div>
  <div class="table-wrap"><table>
    <tr><th>Contato</th><th>Status</th><th>Enviada em</th><th>Detalhe</th></tr>
    <?php foreach ($msgs as $m): ?>
      <tr>
        <td><a href="conversas.php?tel=<?= e($m['telefone']) ?>" style="color:inherit"><?= e($m['nome'] ?: '—') ?></a><div class="small muted"><?= e(format_phone($m['telefone'])) ?></div></td>
        <td><?= badge($m['status']) ?></td>
        <td class="nowrap small"><?= e(fmt_dt($m['enviado_em'])) ?></td>
        <td class="small"><?= $m['erro'] ? e(($m['erro_codigo'] ? '[' . $m['erro_codigo'] . '] ' : '') . $m['erro']) : '' ?></td>
      </tr>
    <?php endforeach; ?>
  </table></div>
  <?= paginate($totalLista, $pg, $per, array_filter(['id' => $id, 'status' => $filtroStatus])) ?>
</div>
<?php endif; ?>
<?php page_footer();
