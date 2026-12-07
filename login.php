<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect('index.php');
}

$erro = null;
$usuario = '';
if (is_post()) {
    csrf_check();
    $usuario = post('usuario');
    $r = attempt_login($usuario, (string)($_POST['senha'] ?? ''));
    if ($r === true) {
        redirect('index.php');
    }
    $erro = $r;
}
$h = (int)date('G');
$saudacao = $h < 5 ? 'Boa noite' : ($h < 12 ? 'Bom dia' : ($h < 18 ? 'Boa tarde' : 'Boa noite'));
?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#063b33">
<title>Entrar · <?= e(APP_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css?v=<?= e(APP_VERSION) ?>">
<script><?= theme_boot_js() ?></script>
</head>
<body class="auth-body">
<div class="auth2">
  <section class="a2-hero" id="hero">
    <div class="a2-glow" id="glow"></div>
    <div class="a2-orb o1"></div><div class="a2-orb o2"></div>
    <div class="brand a2-in" style="--d:0s"><?= brand_logo(42) ?><span><strong>Disparador</strong><small>WhatsApp Cloud API</small></span></div>

    <div class="a2-copy">
      <span class="a2-kicker a2-in" style="--d:.05s"><span class="dot"></span> API oficial da Meta</span>
      <h2 class="a2-in" style="--d:.1s">Campanhas no WhatsApp,<br><span class="grad">do jeito certo.</span></h2>
      <p class="a2-in" style="--d:.15s">Envie mensagens em massa com controle de opt-in, fila automática, relatórios de entrega e atendimento das respostas em um só lugar.</p>
      <ul class="a2-feat">
        <li class="a2-in" style="--d:.2s"><span><?= icon('zap') ?></span><div><strong>Fila automática</strong><small>Respeita os limites diários da Meta</small></div></li>
        <li class="a2-in" style="--d:.25s"><span><?= icon('check') ?></span><div><strong>Entrega e leitura</strong><small>Acompanhe cada mensagem em tempo real</small></div></li>
        <li class="a2-in" style="--d:.3s"><span><?= icon('usuarios') ?></span><div><strong>Opt-in e descadastro</strong><small>Quem pede para sair é removido na hora</small></div></li>
      </ul>
    </div>

    <div class="a2-phone a2-in" style="--d:.35s" aria-hidden="true">
      <div class="a2-ph-top"><?= brand_logo(28) ?><span><strong>Sua Empresa</strong><small id="ph-status">online</small></span></div>
      <div class="a2-chat" id="demo"></div>
    </div>
  </section>

  <section class="a2-form">
    <div class="a2-top">
      <span class="auth-mobile-brand"><span class="brand"><?= brand_logo(34) ?><span><strong>Disparador</strong><small>WhatsApp Cloud API</small></span></span></span>
      <button type="button" class="icon-btn" id="themeBtn" title="Alternar tema claro/escuro" aria-label="Alternar tema"><span class="i-dark"><?= icon('moon', 17) ?></span><span class="i-light"><?= icon('sun', 17) ?></span></button>
    </div>

    <div class="inner <?= $erro ? 'shake' : '' ?>">
      <span class="a2-hello"><?= e($saudacao) ?> 👋</span>
      <h1>Bem-vindo de volta</h1>
      <p class="sub">Entre com seu usuário e senha para acessar o painel.</p>
      <?php if (get('expirou')): ?><div class="alert aviso"><span class="alert-ico"><?= icon('clock') ?></span><div>Sua sessão expirou. Entre novamente.</div></div><?php endif; ?>
      <?php if (get('saiu')): ?><div class="alert info"><span class="alert-ico"><?= icon('check') ?></span><div>Você saiu do sistema. Até logo!</div></div><?php endif; ?>
      <?php if ($erro): ?><div class="alert erro"><span class="alert-ico"><?= icon('alert') ?></span><div><?= e($erro) ?></div></div><?php endif; ?>

      <form method="post" id="form-login" novalidate>
        <?= csrf_field() ?>
        <label for="usuario">Usuário</label>
        <div class="field">
          <span class="f-ico"><?= icon('conta', 17) ?></span>
          <input type="text" id="usuario" name="usuario" value="<?= e($usuario) ?>" autocomplete="username" autocapitalize="none" spellcheck="false" required placeholder="seu.usuario">
        </div>
        <label for="senha">Senha</label>
        <div class="field">
          <span class="f-ico"><?= icon('lock', 17) ?></span>
          <input type="password" id="senha" name="senha" autocomplete="current-password" required placeholder="Digite sua senha">
          <button type="button" class="f-btn" id="verSenha" aria-label="Mostrar senha" title="Mostrar senha"><span class="s1"><?= icon('eye', 17) ?></span><span class="s2"><?= icon('eye-off', 17) ?></span></button>
        </div>
        <div class="caps" id="caps"><?= icon('alert', 14) ?> Caps Lock está ativado</div>
        <div class="a2-row">
          <label class="a2-check"><input type="checkbox" id="lembrar"> <span>Lembrar meu usuário</span></label>
          <span class="muted small" title="Peça ao administrador para redefinir sua senha em Usuários">Esqueceu a senha?</span>
        </div>
        <button class="btn a2-submit" type="submit"><span>Entrar no painel</span> <?= icon('sair', 17) ?></button>
      </form>
      <p class="a2-hint muted small" id="hint">Esqueceu a senha? Peça ao administrador para redefini-la em <strong>Usuários</strong>.</p>
    </div>

    <footer class="a2-foot">
      <div class="a2-foot-l"><span class="a2-secure"><?= icon('lock', 13) ?> Conexão protegida</span><span>·</span><span>API oficial WhatsApp Cloud</span></div>
      <div class="a2-foot-r">Desenvolvido por <strong><?= e(APP_DEV) ?></strong> · © <?= date('Y') ?> · v<?= e(APP_VERSION) ?></div>
    </footer>
  </section>
</div>
<script src="assets/app.js?v=<?= e(APP_VERSION) ?>"></script>
<script>
(function () {
  var u = document.getElementById('usuario'), s = document.getElementById('senha'), lembrar = document.getElementById('lembrar');
  // Lembrar usuário
  try { var salvo = localStorage.getItem('login_usuario'); if (salvo && !u.value) { u.value = salvo; lembrar.checked = true; } } catch (e) {}
  (u.value ? s : u).focus();
  // Mostrar/ocultar senha
  var vs = document.getElementById('verSenha');
  vs.addEventListener('click', function () { var on = s.type === 'password'; s.type = on ? 'text' : 'password'; vs.classList.toggle('on', on); vs.setAttribute('aria-label', on ? 'Ocultar senha' : 'Mostrar senha'); s.focus(); });
  // Caps Lock
  var caps = document.getElementById('caps');
  ['keydown', 'keyup'].forEach(function (ev) { s.addEventListener(ev, function (e) { if (e.getModifierState) caps.classList.toggle('show', e.getModifierState('CapsLock')); }); });
  // "Esqueceu a senha?"
  document.querySelector('.a2-row .muted').addEventListener('click', function () { document.getElementById('hint').classList.toggle('show'); });
  // Envio: validação e carregando
  var f = document.getElementById('form-login');
  f.addEventListener('submit', function (ev) {
    var vazio = [u, s].filter(function (i) { return !i.value.trim(); });
    vazio.forEach(function (i) { i.closest('.field').classList.add('invalid'); });
    if (vazio.length) { ev.preventDefault(); vazio[0].focus(); var inner = document.querySelector('.inner'); inner.classList.remove('shake'); void inner.offsetWidth; inner.classList.add('shake'); return; }
    try { if (lembrar.checked) localStorage.setItem('login_usuario', u.value.trim()); else localStorage.removeItem('login_usuario'); } catch (e) {}
  }, true);
  [u, s].forEach(function (i) { i.addEventListener('input', function () { i.closest('.field').classList.remove('invalid'); }); });

  // Brilho que acompanha o mouse
  var hero = document.getElementById('hero'), glow = document.getElementById('glow');
  hero.addEventListener('mousemove', function (e) { var r = hero.getBoundingClientRect(); glow.style.transform = 'translate(' + (e.clientX - r.left - 200) + 'px,' + (e.clientY - r.top - 200) + 'px)'; glow.style.opacity = 1; });
  hero.addEventListener('mouseleave', function () { glow.style.opacity = 0; });

  // Conversa de demonstração animada
  var chat = document.getElementById('demo'), st = document.getElementById('ph-status');
  if (!chat || matchMedia('(prefers-reduced-motion: reduce)').matches) {
    chat.innerHTML = '<div class="b out">Olá, Maria! Sua oferta exclusiva já está disponível 🎉<small>14:32 ✓✓</small></div>'; return;
  }
  var roteiro = [
    { t: 'out', m: 'Olá, Maria! 👋 Sua oferta exclusiva de 20% já está disponível 🎉', h: '14:32' },
    { t: 'in', m: 'Que ótimo! Vale para todos os produtos?', h: '14:33' },
    { t: 'out', m: 'Vale sim! É só usar o cupom MARIA20 até domingo 😉', h: '14:33' },
    { t: 'in', m: 'Perfeito, já vou aproveitar. Obrigada! 💚', h: '14:34' }
  ];
  var i = 0;
  function bolha(item) {
    var b = document.createElement('div'); b.className = 'b ' + item.t;
    b.appendChild(document.createTextNode(item.m));
    var sm = document.createElement('small'); sm.innerHTML = item.h + (item.t === 'out' ? ' <span class="tk">✓</span>' : ''); b.appendChild(sm);
    chat.appendChild(b);
    if (item.t === 'out') { setTimeout(function () { sm.querySelector('.tk').textContent = '✓✓'; }, 700); setTimeout(function () { sm.querySelector('.tk').classList.add('lida'); }, 1500); }
  }
  function passo() {
    if (i >= roteiro.length) { setTimeout(function () { chat.classList.add('sumindo'); setTimeout(function () { chat.innerHTML = ''; chat.classList.remove('sumindo'); i = 0; passo(); }, 500); }, 3200); return; }
    var item = roteiro[i++];
    var dig = document.createElement('div'); dig.className = 'b typing ' + item.t; dig.innerHTML = '<i></i><i></i><i></i>';
    chat.appendChild(dig); st.textContent = item.t === 'in' ? 'Maria está digitando…' : 'online';
    setTimeout(function () { chat.removeChild(dig); st.textContent = 'online'; bolha(item); setTimeout(passo, 1300); }, 1100);
  }
  setTimeout(passo, 600);
})();
</script>
</body>
</html>
