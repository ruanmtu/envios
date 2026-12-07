<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$user = require_admin();

if (is_post()) {
    csrf_check();
    $n = q('DELETE FROM logs WHERE criado_em < (NOW() - INTERVAL 30 DAY)')->rowCount();
    flash('sucesso', "$n registro(s) antigos removidos.");
    redirect('logs.php');
}

$nivel = get('nivel');
$busca = get('q');
$where = [];
$params = [];
if (in_array($nivel, ['info', 'aviso', 'erro'], true)) {
    $where[] = 'nivel = ?';
    $params[] = $nivel;
}
if ($busca !== '') {
    $where[] = '(mensagem LIKE ? OR contexto LIKE ?)';
    $params[] = '%' . $busca . '%';
    $params[] = '%' . $busca . '%';
}
$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$rows = q("SELECT * FROM logs $w ORDER BY id DESC LIMIT 300", $params)->fetchAll();
$cont = ['' => 0, 'info' => 0, 'aviso' => 0, 'erro' => 0];
foreach (q('SELECT nivel, COUNT(*) n FROM logs GROUP BY nivel')->fetchAll() as $r) {
    $cont[$r['nivel']] = (int)$r['n'];
    $cont[''] += (int)$r['n'];
}
$erros24 = (int)q("SELECT COUNT(*) FROM logs WHERE nivel = 'erro' AND criado_em >= (NOW() - INTERVAL 24 HOUR)")->fetchColumn();
$icones = ['info' => 'info', 'aviso' => 'alert', 'erro' => 'x'];
$nomes = ['' => 'Todos', 'info' => 'Informações', 'aviso' => 'Avisos', 'erro' => 'Erros'];

page_header('Logs', 'logs');
page_intro('logs', 'Logs do sistema', 'O histórico do que aconteceu nos bastidores: campanhas iniciadas, mensagens não entregues, erros da Meta e alterações de configuração.'
    . ($erros24 ? ' <strong style="color:var(--danger)">' . nf($erros24) . ' erro(s) nas últimas 24h.</strong>' : ''),
    '<form method="post" class="inline" data-confirm="Apagar registros com mais de 30 dias?">' . csrf_field() . '<button class="btn sec sm" type="submit">' . icon('trash', 14) . ' Limpar antigos</button></form>', [
    ['Comece pelos erros', 'Clique na aba "Erros" para ver só o que deu errado.'],
    ['Leia a mensagem', 'Cada registro explica o problema em português, com o código da Meta quando houver.'],
    ['Detalhes técnicos', 'Clique em "Detalhes" para ver os dados completos (útil para suporte).'],
]);
?>
<div class="toolbar" style="align-items:center">
  <nav class="tabs" style="margin:0">
    <?php foreach ($nomes as $k => $l): ?>
      <a class="<?= $nivel === $k ? 'on' : '' ?>" href="logs.php?<?= e(http_build_query(array_filter(['nivel' => $k, 'q' => $busca]))) ?>"><?= e($l) ?><span class="n"><?= nf($cont[$k]) ?></span></a>
    <?php endforeach; ?>
  </nav>
  <form method="get" class="grow search-box" style="max-width:340px;margin-left:auto">
    <?php if ($nivel): ?><input type="hidden" name="nivel" value="<?= e($nivel) ?>"><?php endif; ?>
    <?= icon('search', 16) ?><input type="search" name="q" value="<?= e($busca) ?>" placeholder="Buscar no histórico (ex.: 131026)">
  </form>
</div>
<div class="card">
  <?php if (!$rows): ?>
    <?= empty_state('check', $busca || $nivel ? 'Nada encontrado' : 'Nenhum registro ainda', $busca || $nivel ? 'Nenhum registro corresponde a esse filtro.' : 'Os eventos do sistema aparecerão aqui.') ?>
  <?php else: ?>
  <div class="log-list">
    <?php $dia = ''; foreach ($rows as $r): $d = date('d/m/Y', strtotime($r['criado_em']));
        if ($d !== $dia): $dia = $d; ?>
      <div class="small muted" style="font-weight:700;padding:12px 4px 4px;text-transform:uppercase;letter-spacing:.05em"><?= $d === date('d/m/Y') ? 'Hoje' : ($d === date('d/m/Y', strtotime('-1 day')) ? 'Ontem' : e($d)) ?></div>
    <?php endif; ?>
      <div class="log-item <?= e($r['nivel']) ?>">
        <span class="li"><?= icon($icones[$r['nivel']] ?? 'info', 16) ?></span>
        <div class="lt">
          <p><?= e($r['mensagem']) ?></p>
          <small><?= e(date('H:i:s', strtotime($r['criado_em']))) ?> · <?= e($nomes[$r['nivel']] ?? $r['nivel']) ?></small>
          <?php if ($r['contexto']):
              $ctx = json_decode((string)$r['contexto'], true);
              $txt = is_array($ctx) ? json_encode($ctx, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string)$r['contexto']; ?>
            <details><summary>Detalhes</summary><pre><?= e($txt) ?></pre></details>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>
<?php page_footer();
