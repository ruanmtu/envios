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
?><?php es_head('Entrar', '', true); ?>
<body class="site perfil-visitante">
<?php topo_publico_es('entrar'); ?>
<section class="auth">
  <aside class="auth-arte auth-arte-entrar" aria-label="<?= e(APP_NAME) ?>">
    <div class="auth-arte-texto">
      <p class="auth-arte-titulo">Bom te ver de novo.</p>
      <ul>
        <li><span><?= es_icone('check', 15) ?></span>Campanhas pela API oficial do WhatsApp</li>
        <li><span><?= es_icone('check', 15) ?></span>Importação de contatos por planilha, separados por tag</li>
        <li><span><?= es_icone('check', 15) ?></span>Respostas dos alunos e relatórios em tempo real</li>
      </ul>
    </div>
    <div class="auth-arte-foto auth-arte-marca">
      <span class="auth-arte-brilho" aria-hidden="true"></span>
      <picture>
        <source srcset="assets/es/img/logo.webp?v=3" type="image/webp">
        <img src="assets/es/img/logo.png?v=3" alt="<?= e(APP_NAME) ?>" width="1100" height="546" loading="eager">
      </picture>
    </div>
  </aside>
  <div class="auth-lado">
    <form class="auth-caixa" method="post" id="form-login">
      <h1>Entrar no Disparador</h1>
      <p class="auth-sub">Acesse campanhas, contatos e conversas do WhatsApp.</p>
      <?php if (get('expirou')): ?><div class="alerta alerta-atencao" role="alert">Sua sessão expirou. Entre novamente.</div><?php endif; ?>
      <?php if (get('saiu')): ?><div class="alerta alerta-info" role="status">Você saiu do sistema.</div><?php endif; ?>
      <?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>
      <?= csrf_field() ?>
      <div class="campo"><label for="usuario">Usuário</label>
        <div class="campo-icone"><?= es_icone('usuario', 18) ?><input id="usuario" name="usuario" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" required value="<?= e($usuario) ?>" placeholder="seu.usuario" autofocus></div></div>
      <div class="campo"><label for="senha">Senha</label>
        <div class="campo-icone"><?= es_icone('cadeado', 18) ?><input id="senha" name="senha" type="password" autocomplete="current-password" required placeholder="Sua senha"></div>
        <small id="caps" hidden>Caps Lock está ativado.</small></div>
      <div class="auth-linha">
        <label class="checkbox"><input type="checkbox" id="mostrar-senha" onclick="document.getElementById('senha').type=this.checked?'text':'password'"> Mostrar senha</label>
        <a href="#" onclick="document.getElementById('dica-senha').hidden=false;return false">Esqueci a senha</a>
      </div>
      <p class="alerta alerta-info" id="dica-senha" hidden>Peça ao administrador para redefinir sua senha em <strong>Usuários</strong>.</p>
      <button type="submit" class="btn btn-laranja btn-bloco btn-grande">Entrar</button>
      <p class="auth-rodape">Painel exclusivo da equipe <?= e((string)setting('priv_empresa', 'ES Concursos')) ?>.</p>
    </form>
  </div>
</section>
  </main>
  <?= rodape_es(false) ?>
</div>
<script>
(function () {
  var s = document.getElementById('senha'), caps = document.getElementById('caps');
  ['keydown', 'keyup'].forEach(function (ev) { s.addEventListener(ev, function (e) { if (e.getModifierState) caps.hidden = !e.getModifierState('CapsLock'); }); });
})();
</script>
</body>
</html>
