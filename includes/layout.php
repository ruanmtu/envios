<?php
declare(strict_types=1);

/** Ícones SVG (estilo traço). */
function icon(string $name, int $size = 18): string
{
    $p = [
        'painel' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'contatos' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'campanhas' => '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
        'templates' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M16 13H8"/><path d="M16 17H8"/><path d="M10 9H8"/>',
        'conversas' => '<path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/>',
        'configuracoes' => '<path d="M4 21v-7"/><path d="M4 10V3"/><path d="M12 21v-9"/><path d="M12 8V3"/><path d="M20 21v-5"/><path d="M20 12V3"/><path d="M1 14h6"/><path d="M9 8h6"/><path d="M17 16h6"/>',
        'usuarios' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
        'logs' => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
        'conta' => '<circle cx="12" cy="8" r="4"/><path d="M20 21a8 8 0 0 0-16 0"/>',
        'sair' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
        'menu' => '<path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h16"/>',
        'check' => '<path d="M20 6 9 17l-5-5"/>',
        'clock' => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'eye' => '<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
        'alert' => '<circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/>',
        'inbox' => '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/>',
        'zap' => '<path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/>',
        'moon' => '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>',
        'search' => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'tag' => '<path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r=".5" fill="currentColor"/>',
        'copy' => '<rect x="8" y="8" width="14" height="14" rx="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/>',
        'trash' => '<path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/>',
        'plus' => '<path d="M5 12h14"/><path d="M12 5v14"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/>',
        'upload' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5"/><path d="M12 3v12"/>',
        'refresh' => '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/>',
        'play' => '<path d="m6 3 14 9-14 9V3z"/>',
        'pause' => '<rect x="6" y="4" width="4" height="16" rx="1"/><rect x="14" y="4" width="4" height="16" rx="1"/>',
        'x' => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
        'reply' => '<path d="m9 17-5-5 5-5"/><path d="M20 18v-2a4 4 0 0 0-4-4H4"/>',
        'send' => '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
        'chart' => '<path d="M3 3v18h18"/><path d="M7 16v-5"/><path d="M12 16V8"/><path d="M17 16v-3"/>',
        'edit' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
        'user-x' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="m17 8 5 5"/><path d="m22 8-5 5"/>',
        'bolt' => '<path d="M4 14a1 1 0 0 1-.78-1.63l9.9-10.2a.5.5 0 0 1 .86.46l-1.92 6.02A1 1 0 0 0 13 10h7a1 1 0 0 1 .78 1.63l-9.9 10.2a.5.5 0 0 1-.86-.46l1.92-6.02A1 1 0 0 0 11 14z"/>',
        'lock' => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'eye-off' => '<path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.53 13.53 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><path d="m2 2 20 20"/>',
        'at' => '<circle cx="12" cy="12" r="4"/><path d="M16 8v5a3 3 0 0 0 6 0v-1a10 10 0 1 0-3.92 7.94"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/>',
        'ajuda' => '<circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/>',
        'chevron' => '<path d="m6 9 6 6 6-6"/>',
        'arrow-right' => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        'file' => '<path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><path d="M14 2v6h6"/>',
        'key' => '<circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/>',
        'link' => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
        'info' => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
        'list' => '<path d="M8 6h13"/><path d="M8 12h13"/><path d="M8 18h13"/><path d="M3 6h.01"/><path d="M3 12h.01"/><path d="M3 18h.01"/>',
        'rocket' => '<path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 0 0-2.91-.09z"/><path d="m12 15-3-3a22 22 0 0 1 2-3.95A12.88 12.88 0 0 1 22 2c0 2.72-.78 7.5-6 11a22.35 22.35 0 0 1-4 2z"/><path d="M9 12H4s.55-3.03 2-4c1.62-1.08 5 0 5 0"/><path d="M12 15v5s3.03-.55 4-2c1.08-1.62 0-5 0-5"/>',
    ][$name] ?? '';
    return '<svg class="ico-svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

function brand_logo(int $size = 36): string
{
    return '<span class="logo" style="width:' . $size . 'px;height:' . $size . 'px"><svg viewBox="0 0 24 24" width="' . (int)($size * 0.58) . '" height="' . (int)($size * 0.58) . '" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/><path d="m9 11 2 2 4-4"/></svg></span>';
}

function page_header(string $title, string $active = '', string $extraHead = ''): void
{
    $u = current_user();
    $naoLidas = 0;
    try {
        $naoLidas = (int)q("SELECT COUNT(*) FROM conversas WHERE direcao = 'entrada' AND lida = 0")->fetchColumn();
    } catch (Throwable) {
    }
    $apiOk = setting('wa_token', '') !== '' && setting('wa_phone_id', '') !== '';
    $cronUlt = setting('cron_ultima');
    $cronOk = $cronUlt && (time() - strtotime($cronUlt)) <= 300;

    $items = [
        ['index.php', 'painel', 'Painel', 'Resumo dos envios e atalhos'],
        ['campanhas.php', 'campanhas', 'Campanhas', 'Crie e acompanhe os disparos'],
        ['contatos.php', 'contatos', 'Contatos', 'Sua lista de clientes'],
        ['templates.php', 'templates', 'Templates', 'Modelos aprovados pela Meta'],
        ['conversas.php', 'conversas', 'Conversas', 'Respostas dos clientes'],
    ];
    $admin = [
        ['configuracoes.php', 'configuracoes', 'Configurações', 'Conexão com a Meta e regras'],
        ['usuarios.php', 'usuarios', 'Usuários', 'Quem acessa o painel'],
        ['logs.php', 'logs', 'Logs', 'Histórico de eventos e erros'],
    ];
    $iniciais = '';
    if ($u) {
        $parts = preg_split('/\s+/', trim($u['nome'])) ?: [];
        $iniciais = mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1) . (count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));
    }
    ?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#063b33">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css?v=<?= e(APP_VERSION) ?>">
<script><?= theme_boot_js() ?></script>
<?= $extraHead ?>
</head>
<body>
<div class="loadbar" id="loadbar"></div>
<div class="toasts" id="toasts" aria-live="polite"></div>
<div class="layout">
  <div class="backdrop" onclick="document.getElementById('sidebar').classList.remove('open')"></div>
  <aside class="sidebar" id="sidebar">
    <div class="brand-row">
      <a class="brand" href="index.php"><?= brand_logo() ?><span><strong>Disparador</strong><small>WhatsApp Cloud API</small></span></a>
      <button class="menu-btn" type="button" aria-label="Menu" onclick="document.getElementById('sidebar').classList.toggle('open')"><?= icon('menu', 22) ?></button>
    </div>
    <nav>
      <div class="nav-label">Principal</div>
      <?php foreach ($items as [$href, $key, $label, $desc]): ?>
        <a href="<?= $href ?>" class="<?= $active === $key ? 'active' : '' ?>" title="<?= e($desc) ?>">
          <?= icon($key) ?><span><?= e($label) ?><small><?= e($desc) ?></small></span>
          <?php if ($key === 'conversas' && $naoLidas > 0): ?><span class="pill"><?= $naoLidas ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
      <?php if ($u && $u['perfil'] === 'admin'): ?>
        <div class="nav-label">Administração</div>
        <?php foreach ($admin as [$href, $key, $label, $desc]): ?>
          <a href="<?= $href ?>" class="<?= $active === $key ? 'active' : '' ?>" title="<?= e($desc) ?>"><?= icon($key) ?><span><?= e($label) ?><small><?= e($desc) ?></small></span></a>
        <?php endforeach; ?>
      <?php endif; ?>
      <div class="nav-label">Conta</div>
      <a href="ajuda.php" class="<?= $active === 'ajuda' ? 'active' : '' ?>" title="Guia de uso e perguntas frequentes"><?= icon('ajuda') ?><span>Ajuda<small>Guia e dúvidas frequentes</small></span></a>
      <a href="conta.php" class="<?= $active === 'conta' ? 'active' : '' ?>"><?= icon('conta') ?><span>Minha conta<small>Nome, usuário e senha</small></span></a>
      <a href="logout.php?t=<?= e(csrf_token()) ?>"><?= icon('sair') ?><span>Sair</span></a>
    </nav>
    <?php if ($u): ?>
    <div class="side-user">
      <span class="avatar"><?= e($iniciais) ?></span>
      <span class="who"><strong><?= e($u['nome']) ?></strong><small><?= $u['perfil'] === 'admin' ? 'Administrador' : 'Operador' ?></small></span>
    </div>
    <?php endif; ?>
  </aside>
  <div class="content">
    <header class="topbar">
      <div class="crumb"><a href="index.php"><?= icon('painel', 14) ?></a><span>/</span><?= e($title) ?></div>
      <div class="status-chips">
        <div class="quick" id="quick">
          <button type="button" class="btn sm" id="quickBtn" aria-haspopup="true" aria-expanded="false"><?= icon('plus', 15) ?> Criar</button>
          <div class="quick-menu" role="menu">
            <a href="campanhas.php?acao=nova" role="menuitem"><span class="qi"><?= icon('campanhas', 16) ?></span><span><strong>Nova campanha</strong><small>Enviar um template para seus contatos</small></span></a>
            <a href="contatos.php?acao=novo" role="menuitem"><span class="qi"><?= icon('conta', 16) ?></span><span><strong>Novo contato</strong><small>Cadastrar uma pessoa manualmente</small></span></a>
            <a href="contatos.php?acao=importar" role="menuitem"><span class="qi"><?= icon('upload', 16) ?></span><span><strong>Importar contatos</strong><small>Subir uma planilha CSV</small></span></a>
            <a href="conversas.php?acao=respostas" role="menuitem"><span class="qi"><?= icon('bolt', 16) ?></span><span><strong>Resposta rápida</strong><small>Mensagem pronta para o atendimento</small></span></a>
          </div>
        </div>
        <a href="<?= $u && $u['perfil'] === 'admin' ? 'configuracoes.php' : '#' ?>" class="chip <?= $apiOk ? 'ok' : 'off' ?>" data-tip="<?= $apiOk ? 'O painel está conectado ao WhatsApp da Meta' : 'Falta informar o token e o número em Configurações' ?>"><span class="dot"></span>API <?= $apiOk ? 'conectada' : 'pendente' ?></a>
        <a href="<?= $u && $u['perfil'] === 'admin' ? 'configuracoes.php#cron' : '#' ?>" class="chip <?= $cronOk ? 'ok' : 'off' ?>" data-tip="<?= $cronOk ? 'A fila de mensagens está sendo processada a cada minuto' : 'O Cron Job não rodou nos últimos 5 minutos: as campanhas ficam paradas' ?>"><span class="dot"></span>Envio automático <?= $cronOk ? 'ativo' : 'parado' ?></a>
        <?php if ($u && ($ls = limite_status())['limite'] > 0):
            $lsProx = $ls['minutos'][0] ?? null; ?>
        <a href="index.php#limite" class="chip lim-chip <?= $ls['disponivel'] <= 0 ? 'zero' : '' ?>" data-tip="<?= $lsProx ? e('+' . $lsProx[1] . ' vaga(s) voltam ' . $lsProx[3] . ' às ' . $lsProx[2] . '. A Meta conta 24h corridas a partir de cada envio.') : 'Todas as vagas do limite de 24h estão livres' ?>"><span class="dot"></span><?= $ls['disponivel'] > 0 ? nf($ls['disponivel']) . ' vagas livres' : 'Limite atingido · volta ' . e($lsProx[2] ?? '') ?></a>
        <?php endif; ?>
        <button type="button" class="icon-btn" id="themeBtn" title="Alternar tema claro/escuro" aria-label="Alternar tema"><span class="i-dark"><?= icon('moon', 17) ?></span><span class="i-light"><?= icon('sun', 17) ?></span></button>
        <?php if ($u): ?><a href="conta.php" class="avatar sm" title="<?= e($u['nome']) ?>"><?= e($iniciais) ?></a><?php endif; ?>
      </div>
    </header>
    <main class="main">
    <?php render_flashes(); ?>
<?php
}

function page_footer(): void
{
    ?>
    <footer class="foot"><span><?= e(APP_NAME) ?> v<?= e(APP_VERSION) ?> · API oficial WhatsApp Cloud (Meta)</span><span>Desenvolvido por <strong><?= e(APP_DEV) ?></strong> · © <?= date('Y') ?></span></footer>
    </main>
  </div>
</div>
<script src="assets/app.js?v=<?= e(APP_VERSION) ?>"></script>
</body>
</html>
<?php
}

/** Aplica o tema salvo antes de desenhar a página (evita "piscar"). */
function theme_boot_js(): string
{
    return "(function(){try{var t=localStorage.getItem('tema');if(!t){t=matchMedia('(prefers-color-scheme: dark)').matches?'escuro':'claro'}document.documentElement.setAttribute('data-tema',t)}catch(e){}})();";
}

/** Número no formato brasileiro (1.234). */
function nf(int|float|string|null $n): string
{
    return number_format((float)$n, 0, ',', '.');
}

/** Tempo relativo curto: "agora", "há 5 min", "há 2 h", "ontem", "12/03". */
function tempo_relativo(?string $dt): string
{
    if (!$dt) {
        return '—';
    }
    $t = strtotime($dt);
    if (!$t) {
        return '—';
    }
    $d = time() - $t;
    if ($d < 60) {
        return 'agora';
    }
    if ($d < 3600) {
        return 'há ' . (int)floor($d / 60) . ' min';
    }
    if (date('Y-m-d', $t) === date('Y-m-d')) {
        return date('H:i', $t);
    }
    if (date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day'))) {
        return 'ontem';
    }
    return date($d < 300 * 86400 ? 'd/m' : 'd/m/Y', $t);
}

/** Chips de tags. */
function tag_chips(string $tags, bool $links = false): string
{
    $out = '';
    foreach (array_filter(explode(',', $tags)) as $t) {
        $out .= $links
            ? '<a class="tag" href="contatos.php?tag=' . e(urlencode($t)) . '">' . e($t) . '</a>'
            : '<span class="tag">' . e($t) . '</span>';
    }
    return $out !== '' ? '<span class="tags">' . $out . '</span>' : '';
}

/** Iniciais para avatar. */
function iniciais(string $nome): string
{
    $parts = preg_split('/\s+/', trim($nome)) ?: [];
    $parts = array_values(array_filter($parts, fn($p) => preg_match('/^\p{L}/u', $p) === 1));
    if (!$parts) {
        return '#';
    }
    return mb_strtoupper(mb_substr($parts[0], 0, 1) . (count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));
}

function render_flashes(): void
{
    $ic = ['sucesso' => 'check', 'erro' => 'alert', 'aviso' => 'alert', 'info' => 'info'];
    foreach (flashes() as [$type, $msg]) {
        $toast = in_array($type, ['sucesso', 'info'], true) && mb_strlen($msg) <= 220 && !str_contains($msg, "\n");
        echo '<div class="alert ' . e($type) . ($toast ? ' as-toast' : '') . '"><span class="alert-ico">' . icon($ic[$type] ?? 'alert') . '</span><div>' . nl2br(e($msg)) . '</div></div>';
    }
}

/**
 * Cabeçalho padrão das páginas: ícone, título, uma frase explicando a página,
 * botões de ação e o painel recolhível "Como usar esta página".
 *
 * @param array<int,array{0:string,1:string}> $passos [título, explicação]
 */
function page_intro(string $icone, string $titulo, string $descricao, string $acoes = '', array $passos = [], string $extraTitulo = ''): void
{
    $chave = 'ajuda_' . preg_replace('/\W+/', '_', strtolower(strip_accents($titulo)));
    ?>
    <section class="intro">
      <div class="intro-main">
        <span class="intro-ico"><?= icon($icone, 24) ?></span>
        <div class="intro-txt">
          <h1><?= e($titulo) ?><?= $extraTitulo ?></h1>
          <p><?= $descricao ?></p>
        </div>
        <div class="intro-actions">
          <?php if ($passos): ?><button type="button" class="btn ghost sm help-toggle" data-help="<?= e($chave) ?>" aria-expanded="false"><?= icon('ajuda', 16) ?> Como usar</button><?php endif; ?>
          <?= $acoes ?>
        </div>
      </div>
      <?php if ($passos): ?>
      <div class="help-panel" id="<?= e($chave) ?>" hidden>
        <ol class="help-steps">
          <?php foreach ($passos as $i => [$t, $d]): ?>
            <li style="--i:<?= (int)$i ?>"><span class="hs-n"><?= $i + 1 ?></span><div><strong><?= e($t) ?></strong><span><?= $d ?></span></div></li>
          <?php endforeach; ?>
        </ol>
        <a class="small" href="ajuda.php">Ver o guia completo →</a>
      </div>
      <?php endif; ?>
    </section>
    <?php
}

/** Estado vazio amigável, com ícone, texto e botão. */
function empty_state(string $icone, string $titulo, string $texto = '', string $acoes = ''): string
{
    return '<div class="empty2"><span class="e-ico">' . icon($icone, 30) . '</span><strong>' . e($titulo) . '</strong>'
        . ($texto !== '' ? '<p>' . $texto . '</p>' : '') . ($acoes !== '' ? '<div class="actions" style="justify-content:center;margin-top:14px">' . $acoes . '</div>' : '') . '</div>';
}

function status_label(string $s): array
{
    return [
        // campanhas
        'rascunho' => ['Rascunho', 'cinza'],
        'agendada' => ['Agendada', 'roxo'],
        'enviando' => ['Enviando', 'azul'],
        'pausada' => ['Pausada', 'amarelo'],
        'concluida' => ['Concluída', 'verde'],
        'cancelada' => ['Cancelada', 'vermelho'],
        // mensagens
        'pendente' => ['Na fila', 'cinza'],
        'processando' => ['Processando', 'azul'],
        'enviada' => ['Enviada', 'azul'],
        'entregue' => ['Entregue', 'verde'],
        'lida' => ['Lida', 'verde'],
        'falhou' => ['Falhou', 'vermelho'],
        // templates
        'APPROVED' => ['Aprovado', 'verde'],
        'PENDING' => ['Em análise', 'amarelo'],
        'REJECTED' => ['Rejeitado', 'vermelho'],
        'PAUSED' => ['Pausado', 'amarelo'],
        'DISABLED' => ['Desativado', 'vermelho'],
    ][$s] ?? [$s, 'cinza'];
}

function badge(string $status): string
{
    [$label, $cor] = status_label($status);
    return '<span class="badge ' . $cor . '">' . e($label) . '</span>';
}

function paginate(int $total, int $page, int $per, array $params = []): string
{
    $pages = (int)ceil($total / $per);
    if ($pages <= 1) {
        return '';
    }
    $html = '<div class="pagination">';
    $start = max(1, $page - 3);
    $end = min($pages, $page + 3);
    if ($page > 1) {
        $html .= '<a href="?' . e(http_build_query(array_merge($params, ['p' => $page - 1]))) . '">‹</a>';
    }
    for ($i = $start; $i <= $end; $i++) {
        $html .= $i === $page
            ? '<span class="cur">' . $i . '</span>'
            : '<a href="?' . e(http_build_query(array_merge($params, ['p' => $i]))) . '">' . $i . '</a>';
    }
    if ($page < $pages) {
        $html .= '<a href="?' . e(http_build_query(array_merge($params, ['p' => $page + 1]))) . '">›</a>';
    }
    return $html . '<span class="muted small" style="margin-left:6px">' . number_format($total, 0, ',', '.') . ' registros</span></div>';
}
