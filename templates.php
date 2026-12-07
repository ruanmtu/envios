<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();

if (is_post()) {
    csrf_check();
    if (post('op') === 'sincronizar') {
        $wa = WhatsApp::fromSettings();
        if (!$wa->configured()) {
            flash('erro', 'Configure a API da Meta antes de sincronizar.');
            redirect('templates.php');
        }
        $r = $wa->listTemplates();
        if (!$r['ok']) {
            flash('erro', 'Erro ao buscar templates: ' . $r['error']['message']);
            log_event('erro', 'Falha ao sincronizar templates', $r['error']);
            redirect('templates.php');
        }
        $ids = [];
        $st = db()->prepare('INSERT INTO templates (meta_id, nome, idioma, categoria, status, parametro_formato, componentes, atualizado_em)
            VALUES (?,?,?,?,?,?,?,NOW())
            ON DUPLICATE KEY UPDATE meta_id=VALUES(meta_id), categoria=VALUES(categoria), status=VALUES(status),
              parametro_formato=VALUES(parametro_formato), componentes=VALUES(componentes), atualizado_em=NOW()');
        foreach ($r['data'] as $t) {
            $st->execute([
                (string)($t['id'] ?? ''),
                (string)$t['name'],
                (string)$t['language'],
                (string)($t['category'] ?? ''),
                (string)($t['status'] ?? ''),
                (string)($t['parameter_format'] ?? ''),
                json_encode($t['components'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            $ids[] = (string)($t['id'] ?? '');
        }
        // remove os que não existem mais na Meta
        if ($ids) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            q("DELETE FROM templates WHERE meta_id NOT IN ($in)", $ids);
        } else {
            q('DELETE FROM templates');
        }
        flash('sucesso', count($r['data']) . ' template(s) sincronizado(s).');
        redirect('templates.php');
    }
}

$fStatus = get('status');
$busca = get('q');
$all = q("SELECT * FROM templates ORDER BY status = 'APPROVED' DESC, nome")->fetchAll();
$cont = ['' => count($all)];
foreach ($all as $t) {
    $cont[$t['status']] = ($cont[$t['status']] ?? 0) + 1;
}
$rows = array_values(array_filter($all, fn($t) => ($fStatus === '' || $t['status'] === $fStatus)
    && ($busca === '' || stripos($t['nome'], $busca) !== false)));
$usos = [];
foreach (q('SELECT template_nome, template_idioma, COUNT(*) n FROM campanhas GROUP BY template_nome, template_idioma')->fetchAll() as $u) {
    $usos[$u['template_nome'] . '|' . $u['template_idioma']] = (int)$u['n'];
}
$cat = ['MARKETING' => 'Marketing', 'UTILITY' => 'Utilidade', 'AUTHENTICATION' => 'Autenticação'];
$ultimaSync = $all ? max(array_column($all, 'atualizado_em')) : null;

page_header('Templates', 'templates');
?>
<?php page_intro('templates', 'Templates', 'Templates são os modelos de mensagem aprovados pela Meta. Toda campanha usa um deles.'
    . ($ultimaSync ? ' Última sincronização: ' . e(tempo_relativo($ultimaSync)) . '.' : ''),
    '<a class="btn sec" href="https://business.facebook.com/wa/manage/message-templates/" target="_blank" rel="noopener">' . icon('plus', 16) . ' Criar na Meta</a>'
    . '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="op" value="sincronizar"><button class="btn" type="submit">' . icon('refresh', 16) . ' Sincronizar</button></form>', [
    ['Crie na Meta', 'Clique em "Criar na Meta" e monte a mensagem no WhatsApp Manager. Use {{1}}, {{2}} nas partes que mudam (ex.: nome).'],
    ['Aguarde a aprovação', 'A Meta analisa em minutos ou algumas horas. Marketing = promoções; Utilidade = avisos de pedidos e pagamentos.'],
    ['Sincronize', 'Clique em "Sincronizar" para trazer os templates e o status de aprovação para cá.'],
    ['Use numa campanha', 'Nos aprovados, clique em "Usar" para começar uma campanha com ele.'],
]); ?>

<?php if ($all): ?>
<div class="toolbar" style="align-items:center">
  <nav class="tabs" style="margin:0">
    <?php foreach (['' => 'Todos', 'APPROVED' => 'Aprovados', 'PENDING' => 'Em análise', 'REJECTED' => 'Rejeitados', 'PAUSED' => 'Pausados', 'DISABLED' => 'Desativados'] as $k => $l):
        if ($k !== '' && empty($cont[$k])) continue; ?>
      <a class="<?= $fStatus === $k ? 'on' : '' ?>" href="templates.php?<?= e(http_build_query(array_filter(['status' => $k, 'q' => $busca]))) ?>"><?= e($l) ?><span class="n"><?= nf($cont[$k] ?? 0) ?></span></a>
    <?php endforeach; ?>
  </nav>
  <form method="get" class="grow search-box" style="max-width:320px;margin-left:auto">
    <?php if ($fStatus): ?><input type="hidden" name="status" value="<?= e($fStatus) ?>"><?php endif; ?>
    <?= icon('search', 16) ?><input type="search" name="q" value="<?= e($busca) ?>" placeholder="Buscar template">
  </form>
</div>
<?php endif; ?>

<?php if (!$rows): ?>
  <div class="card"><?= $all ? empty_state('search', 'Nenhum template com esse filtro', '', '<a class="btn sec" href="templates.php">Ver todos</a>')
      : empty_state('templates', 'Nenhum template por aqui ainda', 'Crie seus modelos no WhatsApp Manager da Meta e depois clique em Sincronizar para trazê-los.', '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="op" value="sincronizar"><button class="btn" type="submit">' . icon('refresh', 16) . ' Sincronizar agora</button></form>') ?></div>
<?php else: ?>
<div class="tpl-grid">
  <?php foreach ($rows as $t):
      $f = template_fields(json_decode((string)$t['componentes'], true) ?: []);
      $nVars = count($f['body']) + count($f['header']['params'] ?? []) + count($f['buttons']);
      $u = $usos[$t['nome'] . '|' . $t['idioma']] ?? 0; ?>
    <div class="tpl-card">
      <div class="th">
        <div><strong><?= e($t['nome']) ?></strong>
          <small><?= e($cat[$t['categoria']] ?? $t['categoria']) ?> · <?= e($t['idioma']) ?><?= $nVars ? ' · ' . $nVars . ' variável(is)' : '' ?></small></div>
        <?= badge((string)$t['status']) ?>
      </div>
      <div class="wa-bg"><div class="preview"><?= e(preview_message($f, ['header' => $f['header'] && $f['header']['type'] !== 'text' ? ['type' => $f['header']['type']] : null, 'body' => []], [])) ?></div></div>
      <div class="tf">
        <span class="small muted"><?= $u ? 'Usado em ' . $u . ' campanha(s)' : 'Ainda não usado' ?></span>
        <?php if ($t['status'] === 'APPROVED'): ?>
          <a class="btn sm" href="campanhas.php?acao=nova&template_id=<?= (int)$t['id'] ?>"><?= icon('send', 14) ?> Usar</a>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php page_footer();
