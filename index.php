<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$isAdmin = $user['perfil'] === 'admin';

$aptos = (int)q('SELECT COUNT(*) FROM contatos WHERE optin = 1 AND optout = 0')->fetchColumn();
$totalContatos = (int)q('SELECT COUNT(*) FROM contatos')->fetchColumn();
$usados24h = (int)q('SELECT COUNT(DISTINCT telefone) FROM campanha_mensagens WHERE wamid IS NOT NULL AND enviado_em >= (NOW() - INTERVAL 24 HOUR)')->fetchColumn();
$limite = (int)setting('limite_diario', '250');
$naFila = (int)q("SELECT COUNT(*) FROM campanha_mensagens m JOIN campanhas c ON c.id = m.campanha_id
                  WHERE m.status = 'pendente' AND c.status IN ('enviando','agendada')")->fetchColumn();

$st7 = q("SELECT
            SUM(wamid IS NOT NULL) AS enviadas,
            SUM(status IN ('entregue','lida')) AS entregues,
            SUM(status = 'lida') AS lidas,
            SUM(status = 'falhou') AS falhas
          FROM campanha_mensagens WHERE atualizado_em >= (NOW() - INTERVAL 7 DAY)")->fetch();
$env7 = (int)($st7['enviadas'] ?? 0);
$pctN = fn($n) => $env7 > 0 ? (int)round(((int)$n / $env7) * 100) : 0;
$respostas7 = (int)q("SELECT COUNT(DISTINCT telefone) FROM conversas WHERE direcao = 'entrada' AND criado_em >= (NOW() - INTERVAL 7 DAY)")->fetchColumn();

// Envios por dia (14 dias)
$dias = [];
for ($i = 13; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i day"));
    $dias[$d] = ['enviadas' => 0, 'entregues' => 0, 'lidas' => 0, 'falhas' => 0];
}
foreach (q("SELECT DATE(enviado_em) d, COUNT(*) enviadas, SUM(status IN ('entregue','lida')) entregues, SUM(status = 'lida') lidas, SUM(status = 'falhou') falhas
            FROM campanha_mensagens WHERE enviado_em >= (CURDATE() - INTERVAL 13 DAY) GROUP BY DATE(enviado_em)")->fetchAll() as $r) {
    if (isset($dias[$r['d']])) {
        $dias[$r['d']] = ['enviadas' => (int)$r['enviadas'], 'entregues' => (int)$r['entregues'], 'lidas' => (int)$r['lidas'], 'falhas' => (int)$r['falhas']];
    }
}
$maxDia = max(1, ...array_column($dias, 'enviadas'));
$total14 = array_sum(array_column($dias, 'enviadas'));
$semana = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];

$cronUltima = setting('cron_ultima');
$cronAtrasado = !$cronUltima || (time() - strtotime($cronUltima)) > 300;
$apiOk = WhatsApp::fromSettings()->configured();

$campanhas = q('SELECT c.*,
        (SELECT COUNT(*) FROM campanha_mensagens m WHERE m.campanha_id = c.id AND m.wamid IS NOT NULL) AS enviadas
    FROM campanhas c ORDER BY c.id DESC LIMIT 6')->fetchAll();

$respostas = q("SELECT t.telefone, t.nao_lidas, cv.texto, cv.criado_em, cv.nome_perfil, ct.nome
                FROM (SELECT telefone, MAX(id) ultimo_id, SUM(lida = 0) nao_lidas FROM conversas WHERE direcao = 'entrada' GROUP BY telefone ORDER BY ultimo_id DESC LIMIT 6) t
                JOIN conversas cv ON cv.id = t.ultimo_id
                LEFT JOIN contatos ct ON ct.telefone = t.telefone
                ORDER BY t.ultimo_id DESC")->fetchAll();

// Primeiros passos
$nTemplates = (int)q("SELECT COUNT(*) FROM templates WHERE status = 'APPROVED'")->fetchColumn();
$nCampanhas = (int)q('SELECT COUNT(*) FROM campanhas')->fetchColumn();
$webhookOk = setting('webhook_ultimo') !== null || (int)q('SELECT COUNT(*) FROM conversas')->fetchColumn() > 0;
$passos = [
    ['Conectar a API da Meta', 'Token, Phone Number ID e WABA ID', $apiOk, $isAdmin ? 'configuracoes.php' : null],
    ['Configurar o webhook', 'Para receber entregas e respostas', $webhookOk, $isAdmin ? 'configuracoes.php#webhook' : null],
    ['Ativar o envio automático', 'Cron Job rodando a cada minuto', !$cronAtrasado, $isAdmin ? 'configuracoes.php#cron' : null],
    ['Sincronizar templates', 'Pelo menos um aprovado', $nTemplates > 0, 'templates.php'],
    ['Importar contatos', 'Com opt-in registrado', $aptos > 0, 'contatos.php?acao=importar'],
    ['Criar a primeira campanha', 'Teste antes de enviar', $nCampanhas > 0, 'campanhas.php?acao=nova'],
];
$feitos = count(array_filter($passos, fn($p) => $p[2]));

page_header('Painel', 'painel');
?>
<?php $mesesPt = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
      $hh = (int)date('G'); $saud = $hh < 5 ? 'Boa noite' : ($hh < 12 ? 'Bom dia' : ($hh < 18 ? 'Boa tarde' : 'Boa noite')); ?>
<section class="painel-hero">
  <div class="painel-hero-texto">
    <p class="painel-hero-data"><?= ucfirst($mesesPt[(int)date('n')]) ?> de <?= date('Y') ?> · Disparador WhatsApp</p>
    <h1><?= e($saud) ?>, <?= e(explode(' ', $user['nome'])[0]) ?>!</h1>
    <p>Acompanhe suas campanhas, a fila de envio e o desempenho das mensagens no WhatsApp.</p>
  </div>
  <div class="painel-hero-acoes">
    <a class="btn" href="campanhas.php?acao=nova"><?= icon('plus', 16) ?> Nova campanha</a>
    <a class="btn sec" href="planilha.php"><?= icon('upload', 16) ?> Enviar por planilha</a>
    <a class="btn sec" href="conversas.php"><?= icon('conversas', 16) ?> Conversas</a>
  </div>
</section>

<?php if ($feitos < count($passos)): ?>
<div class="card">
  <div class="chart-head"><h2 style="margin:0"><?= icon('rocket', 18) ?> Primeiros passos</h2><span class="small muted"><?= $feitos ?> de <?= count($passos) ?> concluídos</span></div>
  <div class="meter"><div style="width:<?= (int)round($feitos / count($passos) * 100) ?>%"></div></div>
  <div class="steps">
    <?php foreach ($passos as [$t, $sub, $ok, $href]): $tag = $href && !$ok ? 'a' : 'div'; ?>
      <<?= $tag ?> class="step <?= $ok ? 'done' : '' ?>"<?= $tag === 'a' ? ' href="' . e($href) . '"' : '' ?>>
        <span class="ck"><?= icon('check', 14) ?></span><span><strong><?= e($t) ?></strong><small><?= e($sub) ?></small></span>
      </<?= $tag ?>>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<?php if ($feitos === count($passos) || $apiOk): ?>
  <?php if (!$apiOk): ?>
    <div class="alert aviso"><span class="alert-ico"><?= icon('alert') ?></span><div>A conexão com a API da Meta ainda não foi configurada.
      <?php if ($isAdmin): ?><a href="configuracoes.php">Configurar agora</a><?php endif; ?></div></div>
  <?php endif; ?>
  <?php if ($cronAtrasado): ?>
    <div class="alert aviso"><span class="alert-ico"><?= icon('clock') ?></span><div>O envio automático (Cron Job) não rodou nos últimos 5 minutos<?= $cronUltima ? ' (última execução: ' . e(fmt_dt($cronUltima)) . ')' : '' ?>.
      Sem ele, as campanhas ficam paradas na fila.
      <?php if ($isAdmin): ?><a href="configuracoes.php#cron">Veja como configurar</a><?php endif; ?></div></div>
  <?php endif; ?>
<?php endif; ?>

<div class="grid">
  <a class="stat" href="contatos.php?situacao=aptos"><div class="ico"><?= icon('contatos', 20) ?></div><div class="n"><?= nf($aptos) ?></div><div class="l">Contatos aptos (com opt-in)</div><div class="sub">de <?= nf($totalContatos) ?> cadastrados</div></a>
  <div class="stat c3">
    <div class="ico"><?= icon('zap', 20) ?></div>
    <div class="n"><?= nf($usados24h) ?><span class="muted" style="font-size:16px;font-weight:600"> / <?= $limite > 0 ? nf($limite) : '∞' ?></span></div>
    <div class="l">Alcançados nas últimas 24h</div>
    <?php if ($limite > 0): ?><div class="progress" style="margin-top:10px"><div style="width:<?= min(100, (int)round($usados24h / max(1, $limite) * 100)) ?>%"></div></div><?php endif; ?>
  </div>
  <div class="stat c4"><div class="ico"><?= icon('clock', 20) ?></div><div class="n"><?= nf($naFila) ?></div><div class="l">Mensagens na fila</div>
    <?php if ($naFila > 0 && $limite > 0): ?><div class="sub">≈ <?= max(1, (int)ceil($naFila / $limite)) ?> dia(s) para concluir no limite atual</div><?php endif; ?></div>
  <a class="stat c2" href="conversas.php"><div class="ico"><?= icon('reply', 20) ?></div><div class="n"><?= nf($respostas7) ?></div><div class="l">Contatos que responderam (7 dias)</div></a>
</div>

<div class="cols">
  <div>
    <div class="card">
      <div class="chart-head">
        <div><h2 style="margin:0 0 2px">Mensagens enviadas por dia</h2><span class="small muted">Últimos 14 dias</span></div>
        <div class="big"><?= nf($total14) ?></div>
      </div>
      <div class="chart" role="img" aria-label="Gráfico de mensagens enviadas por dia nos últimos 14 dias">
        <?php foreach ($dias as $d => $v): $h = $v['enviadas'] > 0 ? max(3, (int)round($v['enviadas'] / $maxDia * 100)) : 2; ?>
          <div class="col"><div class="bar <?= $v['enviadas'] ? '' : 'vazio' ?>" style="height:<?= $h ?>%"></div>
            <div class="tip"><strong><?= e(date('d/m', strtotime($d))) ?></strong> · <?= nf($v['enviadas']) ?> enviadas<br><?= nf($v['entregues']) ?> entregues · <?= nf($v['lidas']) ?> lidas<?= $v['falhas'] ? '<br>' . nf($v['falhas']) . ' falhas' : '' ?></div></div>
        <?php endforeach; ?>
      </div>
      <div class="chart-x"><?php foreach (array_keys($dias) as $i => $d): ?><span><?= $i % 2 === 1 ? e(date('d/m', strtotime($d))) : e($semana[(int)date('w', strtotime($d))]) ?></span><?php endforeach; ?></div>
    </div>

    <div class="card">
      <h2>Desempenho · últimos 7 dias</h2>
      <div class="funnel">
        <div class="f-row"><span class="lbl">Enviadas</span><div class="f-bar"><div style="width:<?= $env7 ? 100 : 0 ?>%"></div></div><span class="val"><?= nf($env7) ?></span></div>
        <div class="f-row"><span class="lbl">Entregues</span><div class="f-bar"><div style="width:<?= $pctN($st7['entregues'] ?? 0) ?>%"></div></div><span class="val"><?= nf($st7['entregues'] ?? 0) ?><small><?= $env7 ? $pctN($st7['entregues'] ?? 0) . '%' : '' ?></small></span></div>
        <div class="f-row"><span class="lbl">Lidas</span><div class="f-bar"><div style="width:<?= $pctN($st7['lidas'] ?? 0) ?>%"></div></div><span class="val"><?= nf($st7['lidas'] ?? 0) ?><small><?= $env7 ? $pctN($st7['lidas'] ?? 0) . '%' : '' ?></small></span></div>
        <div class="f-row"><span class="lbl">Falhas</span><div class="f-bar vermelho"><div style="width:<?= $pctN($st7['falhas'] ?? 0) ?>%"></div></div><span class="val"><?= nf($st7['falhas'] ?? 0) ?><small><?= $env7 ? $pctN($st7['falhas'] ?? 0) . '%' : '' ?></small></span></div>
      </div>
    </div>

    <div class="card">
      <div class="head" style="margin-bottom:12px"><h2 style="margin:0">Campanhas recentes</h2><a class="btn sec sm" href="campanhas.php">Ver todas</a></div>
      <?php if (!$campanhas): ?>
        <div class="empty"><?= icon('campanhas', 36) ?><br>Nenhuma campanha ainda. Comece sincronizando seus <a href="templates.php">templates</a> e importando seus <a href="contatos.php">contatos</a>.</div>
      <?php else: ?>
      <div class="table-wrap"><table>
        <tr><th>Campanha</th><th>Status</th><th>Progresso</th><th>Criada</th></tr>
        <?php foreach ($campanhas as $c): $p = $c['total'] > 0 ? (int)round($c['enviadas'] / $c['total'] * 100) : 0; ?>
          <tr data-href="campanha.php?id=<?= (int)$c['id'] ?>">
            <td><a href="campanha.php?id=<?= (int)$c['id'] ?>"><strong><?= e($c['nome']) ?></strong></a><div class="muted small"><?= e($c['template_nome']) ?></div></td>
            <td><?= badge($c['status']) ?></td>
            <td><div class="progress"><div style="width:<?= $p ?>%"></div></div><span class="small muted"><?= nf($c['enviadas']) ?>/<?= nf($c['total']) ?></span></td>
            <td class="nowrap small muted"><?= e(tempo_relativo($c['criado_em'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </table></div>
      <?php endif; ?>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="head" style="margin-bottom:6px"><h2 style="margin:0">Respostas recentes</h2><a class="btn ghost sm" href="conversas.php">Ver todas</a></div>
      <?php if (!$respostas): ?>
        <div class="empty small"><?= icon('inbox', 32) ?><br>Nenhuma resposta recebida ainda.</div>
      <?php else: ?>
      <div class="feed">
        <?php foreach ($respostas as $r): $nome = $r['nome'] ?: ($r['nome_perfil'] ?: format_phone($r['telefone'])); ?>
          <a href="conversas.php?tel=<?= e($r['telefone']) ?>">
            <span class="avatar sm"><?= e(iniciais((string)$nome)) ?></span>
            <span class="t"><strong><?= e($nome) ?></strong><span><?= e(mb_strimwidth((string)$r['texto'], 0, 70, '…')) ?></span></span>
            <?php if ($r['nao_lidas'] > 0): ?><span class="dot-new" title="Não lida"></span><?php endif; ?>
            <time><?= e(tempo_relativo($r['criado_em'])) ?></time>
          </a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>

    <div class="card">
      <h2>Status do sistema</h2>
      <dl class="kv small">
        <dt>API da Meta</dt><dd><?= $apiOk ? '<span class="badge verde">Conectada</span>' : '<span class="badge amarelo">Pendente</span>' ?></dd>
        <dt>Envio automático</dt><dd><?= !$cronAtrasado ? '<span class="badge verde">Ativo</span>' : '<span class="badge amarelo">Parado</span>' ?></dd>
        <dt>Último cron</dt><dd><?= e($cronUltima ? tempo_relativo($cronUltima) : 'nunca') ?></dd>
        <dt>Templates aprovados</dt><dd><?= nf($nTemplates) ?></dd>
        <dt>Limite diário</dt><dd><?= $limite > 0 ? nf($limite) . ' contatos/24h' : 'Ilimitado' ?></dd>
      </dl>
    </div>
  </div>
</div>
<?php page_footer();
