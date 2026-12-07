<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();

if (is_post()) {
    csrf_check();
    $op = post('op', 'senha');

    // ----- Dados do perfil (nome e usuário) -----
    if ($op === 'perfil') {
        $nome = mb_substr(post('nome'), 0, 100);
        $login = mb_strtolower(post('usuario'));
        if ($nome === '') {
            flash('erro', 'Informe seu nome.');
        } elseif (!preg_match('/^[a-z0-9._-]{3,60}$/', $login)) {
            flash('erro', 'Usuário inválido. Use de 3 a 60 caracteres: letras minúsculas, números, ponto, hífen ou underline.');
        } elseif ($login !== $user['usuario'] && q('SELECT id FROM usuarios WHERE usuario = ? AND id <> ?', [$login, $user['id']])->fetch()) {
            flash('erro', 'Esse usuário já está em uso. Escolha outro.');
        } elseif ($login !== $user['usuario'] && !password_verify((string)($_POST['senha_confirma'] ?? ''), $user['senha_hash'])) {
            flash('erro', 'Para trocar o usuário de acesso, confirme com a sua senha atual.');
        } else {
            q('UPDATE usuarios SET nome = ?, usuario = ? WHERE id = ?', [$nome, $login, $user['id']]);
            if ($login !== $user['usuario']) {
                log_event('info', "Usuário {$user['usuario']} alterou o login para $login");
                flash('sucesso', 'Dados atualizados. A partir de agora, entre com o usuário "' . $login . '".');
            } else {
                flash('sucesso', 'Dados atualizados.');
            }
        }
        redirect('conta.php');
    }

    // ----- Trocar senha -----
    $atual = (string)($_POST['atual'] ?? '');
    $nova = (string)($_POST['nova'] ?? '');
    $conf = (string)($_POST['confirmar'] ?? '');
    if (!password_verify($atual, $user['senha_hash'])) {
        flash('erro', 'Senha atual incorreta.');
    } elseif ($nova !== $conf) {
        flash('erro', 'A confirmação não confere com a nova senha.');
    } elseif ($nova === $atual) {
        flash('erro', 'A nova senha precisa ser diferente da atual.');
    } elseif ($err = validate_password($nova)) {
        flash('erro', $err);
    } else {
        q('UPDATE usuarios SET senha_hash = ?, trocar_senha = 0 WHERE id = ?', [password_hash($nova, PASSWORD_DEFAULT), $user['id']]);
        session_regenerate_id(true);
        log_event('info', "Usuário {$user['usuario']} alterou a própria senha");
        flash('sucesso', 'Senha alterada com sucesso.');
        redirect((int)$user['trocar_senha'] === 1 ? 'index.php' : 'conta.php');
    }
    redirect('conta.php#senha');
}

$stats = [
    'campanhas' => (int)q('SELECT COUNT(*) FROM campanhas WHERE criado_por = ?', [$user['id']])->fetchColumn(),
    'respostas' => (int)q("SELECT COUNT(*) FROM conversas WHERE usuario_id = ? AND direcao = 'saida'", [$user['id']])->fetchColumn(),
    'atendidos' => (int)q("SELECT COUNT(DISTINCT telefone) FROM conversas WHERE usuario_id = ? AND direcao = 'saida'", [$user['id']])->fetchColumn(),
];
$obrigatorio = (int)$user['trocar_senha'] === 1;

page_header('Minha conta', 'conta');
?>
<section class="profile">
  <span class="avatar"><?= e(iniciais($user['nome'])) ?></span>
  <div>
    <h1><?= e($user['nome']) ?></h1>
    <div class="meta">
      <span><?= icon('at', 15) ?><?= e($user['usuario']) ?></span>
      <span class="badge"><?= $user['perfil'] === 'admin' ? 'Administrador' : 'Operador' ?></span>
      <span><?= icon('clock', 15) ?>Último acesso: <?= e(fmt_dt($user['ultimo_login'])) ?></span>
      <span><?= icon('calendar', 15) ?>Desde <?= e(date('d/m/Y', strtotime((string)$user['criado_em']))) ?></span>
    </div>
  </div>
</section>

<div class="cols">
  <div>
    <?php if (!$obrigatorio): ?>
    <form method="post" class="card" id="perfil">
      <?= csrf_field() ?><input type="hidden" name="op" value="perfil">
      <div class="section-title"><span class="num"><?= icon('conta', 15) ?></span><h2>Dados do perfil</h2></div>
      <div class="row">
        <div><label style="margin-top:0" for="nome">Nome</label>
          <input type="text" id="nome" name="nome" value="<?= e($user['nome']) ?>" maxlength="100" required></div>
        <div><label style="margin-top:0" for="login">Usuário (login)</label>
          <input type="text" id="login" name="usuario" value="<?= e($user['usuario']) ?>" maxlength="60" required autocapitalize="none" spellcheck="false" pattern="[a-z0-9._\-]{3,60}" data-original="<?= e($user['usuario']) ?>">
          <div class="help">Letras minúsculas, números, ponto, hífen ou underline.</div></div>
      </div>
      <div id="confirma-login" style="display:none">
        <label for="senha_confirma">Senha atual (para confirmar a troca do usuário)</label>
        <input type="password" id="senha_confirma" name="senha_confirma" autocomplete="current-password">
      </div>
      <div class="actions"><button class="btn" type="submit"><?= icon('check', 16) ?> Salvar dados</button></div>
    </form>
    <?php endif; ?>

    <form method="post" class="card" id="senha">
      <?= csrf_field() ?><input type="hidden" name="op" value="senha">
      <div class="section-title"><span class="num"><?= icon('lock', 15) ?></span><h2><?= $obrigatorio ? 'Defina uma nova senha' : 'Alterar senha' ?></h2></div>
      <?php if ($obrigatorio): ?><p class="help" style="margin-top:0">Por segurança, troque a senha provisória antes de usar o painel.</p><?php endif; ?>
      <label style="margin-top:0" for="atual">Senha atual</label>
      <div class="field"><span class="f-ico"><?= icon('lock', 16) ?></span>
        <input type="password" id="atual" name="atual" autocomplete="current-password" required>
        <button type="button" class="f-btn" data-ver="atual" aria-label="Mostrar senha"><span class="s1"><?= icon('eye', 16) ?></span><span class="s2"><?= icon('eye-off', 16) ?></span></button></div>
      <div class="row">
        <div><label for="nova">Nova senha</label>
          <div class="field"><span class="f-ico"><?= icon('lock', 16) ?></span>
            <input type="password" id="nova" name="nova" autocomplete="new-password" required>
            <button type="button" class="f-btn" data-ver="nova" aria-label="Mostrar senha"><span class="s1"><?= icon('eye', 16) ?></span><span class="s2"><?= icon('eye-off', 16) ?></span></button></div>
          <div class="strength" id="forca" data-n="0"><i></i><i></i><i></i><i></i></div>
          <ul class="reqs" id="reqs"><li data-r="len">8+ caracteres</li><li data-r="let">letras</li><li data-r="num">números</li><li data-r="esp">símbolo (opcional)</li></ul></div>
        <div><label for="confirmar">Confirmar nova senha</label>
          <div class="field"><span class="f-ico"><?= icon('lock', 16) ?></span>
            <input type="password" id="confirmar" name="confirmar" autocomplete="new-password" required></div>
          <div class="match" id="match"></div></div>
      </div>
      <div class="actions"><button class="btn" type="submit" id="btn-senha"><?= icon('check', 16) ?> Salvar nova senha</button></div>
    </form>
  </div>

  <div>
    <div class="card">
      <h2>Sua atividade</h2>
      <div class="mini-stats">
        <div><strong><?= nf($stats['campanhas']) ?></strong><span>Campanhas criadas</span></div>
        <div><strong><?= nf($stats['respostas']) ?></strong><span>Mensagens enviadas</span></div>
        <div><strong><?= nf($stats['atendidos']) ?></strong><span>Contatos atendidos</span></div>
      </div>
    </div>
    <div class="card">
      <h2>Preferências</h2>
      <p class="small muted" style="margin-top:0">O tema fica salvo neste navegador.</p>
      <div class="actions" style="margin-top:0">
        <button type="button" class="btn sec sm" data-tema-set="claro"><?= icon('sun', 15) ?> Claro</button>
        <button type="button" class="btn sec sm" data-tema-set="escuro"><?= icon('moon', 15) ?> Escuro</button>
      </div>
    </div>
    <div class="card">
      <h2>Sessão</h2>
      <p class="small muted" style="margin-top:0">Por segurança, a sessão expira após 8 horas sem uso.</p>
      <a class="btn sec" href="logout.php?t=<?= e(csrf_token()) ?>"><?= icon('sair', 16) ?> Sair do sistema</a>
    </div>
  </div>
</div>
<script>
(function () {
  // Mostrar/ocultar senhas
  document.querySelectorAll('[data-ver]').forEach(function (b) {
    b.addEventListener('click', function () { var i = document.getElementById(b.getAttribute('data-ver')); var on = i.type === 'password'; i.type = on ? 'text' : 'password'; b.classList.toggle('on', on); });
  });
  // Força da senha e conferência
  var nova = document.getElementById('nova'), conf = document.getElementById('confirmar'), forca = document.getElementById('forca'), match = document.getElementById('match');
  function avaliar() {
    var v = nova.value, r = { len: v.length >= 8, let: /[A-Za-z]/.test(v), num: /\d/.test(v), esp: /[^A-Za-z0-9]/.test(v) };
    document.querySelectorAll('#reqs li').forEach(function (li) { li.classList.toggle('ok', r[li.getAttribute('data-r')]); });
    var n = v ? (r.len + r.let + r.num + (r.esp || v.length >= 12)) : 0;
    forca.setAttribute('data-n', n);
    if (!conf.value) { match.textContent = ''; match.className = 'match'; }
    else if (conf.value === v) { match.textContent = '✓ As senhas conferem'; match.className = 'match ok'; }
    else { match.textContent = 'As senhas não conferem'; match.className = 'match no'; }
  }
  nova.addEventListener('input', avaliar); conf.addEventListener('input', avaliar);
  // Troca de usuário pede a senha atual
  var login = document.getElementById('login');
  if (login) login.addEventListener('input', function () {
    login.value = login.value.toLowerCase().replace(/\s+/g, '');
    var mudou = login.value !== login.getAttribute('data-original');
    document.getElementById('confirma-login').style.display = mudou ? 'block' : 'none';
    document.getElementById('senha_confirma').required = mudou;
  });
  // Tema
  document.querySelectorAll('[data-tema-set]').forEach(function (b) {
    b.addEventListener('click', function () { var t = b.getAttribute('data-tema-set'); document.documentElement.setAttribute('data-tema', t); try { localStorage.setItem('tema', t); } catch (e) {} });
  });
})();
</script>
<?php page_footer();
