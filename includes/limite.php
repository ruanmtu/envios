<?php
/**
 * Limite de 24h corridas da Meta: cada pessoa alcançada ocupa uma vaga
 * até completar 24h do último envio para ela. Aqui calculamos quando cada vaga volta.
 */
declare(strict_types=1);

/**
 * @return array{limite:int,usados:int,disponivel:int,agora:int,
 *   minutos:list<array{0:int,1:int,2:string,3:string}>,completo_em:?int}
 *   minutos: [segundos a partir de agora, vagas que voltam, "HH:MM", "hoje"|"amanhã"]
 */
function limite_status(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $limite = (int)setting('limite_diario', '250');
    $agora = time();
    $rows = q("SELECT UNIX_TIMESTAMP(MAX(enviado_em)) + 86400 AS libera
               FROM campanha_mensagens
               WHERE wamid IS NOT NULL AND enviado_em >= (NOW() - INTERVAL 24 HOUR)
               GROUP BY telefone ORDER BY libera")->fetchAll(PDO::FETCH_COLUMN);
    $usados = count($rows);
    $hoje = date('Y-m-d', $agora);

    // agrupa por minuto (no máximo 1440 grupos)
    $porMinuto = [];
    foreach ($rows as $ts) {
        $m = (int)(floor((int)$ts / 60) * 60);
        $porMinuto[$m] = [($porMinuto[$m][0] ?? 0) + 1, max($porMinuto[$m][1] ?? 0, (int)$ts)];
    }
    $minutos = [];
    foreach ($porMinuto as $m => [$n, $ultimo]) {
        // o grupo do minuto libera de vez quando a última vaga dele volta
        $minutos[] = [max(0, $ultimo - $agora), $n, date('H:i', $m), date('Y-m-d', $m) === $hoje ? 'hoje' : 'amanhã'];
    }

    return $cache = [
        'limite' => $limite,
        'usados' => $usados,
        'disponivel' => $limite > 0 ? max(0, $limite - $usados) : PHP_INT_MAX,
        'agora' => $agora,
        'minutos' => $minutos,
        'completo_em' => $rows ? (int)end($rows) : null,
    ];
}

/**
 * Previsão de quando a última de $pendentes mensagens poderá sair,
 * considerando as vagas livres agora, as que vão voltar e o ritmo por minuto.
 */
function limite_previsao(int $pendentes): ?int
{
    $st = limite_status();
    if ($pendentes <= 0) {
        return null;
    }
    $lote = max(1, (int)setting('lote_por_minuto', '30'));
    $ritmo = $st['agora'] + (int)ceil($pendentes / $lote) * 60;
    if ($st['limite'] <= 0 || $pendentes <= $st['disponivel']) {
        return $ritmo;
    }
    // simula: cada vaga que volta é usada na hora e volta de novo 24h depois
    $vagas = [];
    foreach ($st['minutos'] as [$seg, $n]) {
        for ($i = 0; $i < $n; $i++) {
            $vagas[] = $st['agora'] + $seg;
        }
    }
    for ($i = 0; $i < $st['disponivel']; $i++) {
        $vagas[] = $st['agora'] + 86400;
    }
    sort($vagas);
    $falta = $pendentes - $st['disponivel'];
    $p = 0;
    $t = $st['agora'];
    for ($k = 0; $k < $falta && $k < 200000; $k++) {
        if (!isset($vagas[$p])) {
            return null;
        }
        $t = $vagas[$p++];
        $vagas[] = $t + 86400;
    }
    return max($t, $ritmo);
}

/** "hoje às 14:30", "amanhã às 09:10" ou "16/12 às 08:00" */
function quando(int $ts): string
{
    $d = date('Y-m-d', $ts);
    $rot = $d === date('Y-m-d') ? 'hoje' : ($d === date('Y-m-d', strtotime('+1 day')) ? 'amanhã' : date('d/m', $ts));
    return $rot . ' às ' . date('H:i', $ts);
}

/** Painel animado do limite. $titulo vazio = versão compacta (sem cabeçalho). */
function limite_widget(string $titulo = 'Seu limite de envios'): string
{
    $st = limite_status();
    if ($st['limite'] <= 0) {
        return '';
    }
    $dados = [
        'limite' => $st['limite'],
        'disp' => $st['disponivel'],
        'min' => $st['minutos'],
    ];
    $json = e(json_encode($dados, JSON_UNESCAPED_UNICODE));
    ob_start(); ?>
<div class="card lim" id="limite" data-lim="<?= $json ?>">
  <?php if ($titulo !== ''): ?>
  <div class="lim-head">
    <h2><?= icon('zap', 18) ?> <?= e($titulo) ?></h2>
    <span class="small muted" data-tip="A Meta conta 24 horas corridas a partir de cada envio, não o dia do calendário."><?= icon('info', 14) ?> Como funciona</span>
  </div>
  <?php endif; ?>
  <div class="lim-body">
    <div class="lim-ring">
      <svg viewBox="0 0 120 120" aria-hidden="true">
        <circle class="lr-bg" cx="60" cy="60" r="52"/>
        <circle class="lr-fg" cx="60" cy="60" r="52" pathLength="100" stroke-dasharray="0 100"/>
      </svg>
      <div class="lr-c"><strong data-l="disp">0</strong><span>de <?= nf($st['limite']) ?><br>vagas livres</span></div>
    </div>
    <div class="lim-info">
      <div class="lim-next" data-l="next"></div>
      <div class="lim-line" data-l="line" aria-hidden="true"><span class="ll-now">agora</span><span class="ll-end">+24h</span></div>
      <ul class="lim-list" data-l="list"></ul>
    </div>
  </div>
  <p class="lim-exp">A Meta conta <strong>24 horas corridas</strong> a partir de cada envio, não o dia do calendário: quem recebeu às 12:00 libera a vaga às 12:00 do dia seguinte. Enquanto não há vaga, a fila espera e continua sozinha.</p>
</div>
<?php
    return (string)ob_get_clean();
}
