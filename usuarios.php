<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$user = require_admin();

if (is_post()) {
    csrf_check();
    $op = post('op');

    if ($op === 'criar') {
        $nome = mb_substr(post('nome'), 0, 100);
        $login = mb_strtolower(post('usuario'));
        $senha = (string)($_POST['senha'] ?? '');
        $perfil = post('perfil') === 'admin' ? 'admin' : 'operador';
        if ($nome === '' || !preg_match('/^[a-z0-9._-]{3,60}$/', $login)) {
            flash('erro', 'Informe o nome e um usuário válido (letras minúsculas, números, ponto, hífen ou underline; mínimo 3).');
        } elseif ($err = validate_password($senha)) {
            flash('erro', $err);
        } elseif (q('SELECT id FROM usuarios WHERE usuario = ?', [$login])->fetch()) {
            flash('erro', 'Esse usuário já existe.');
        } else {
            q('INSERT INTO usuarios (nome, usuario, senha_hash, perfil, ativo, trocar_senha, criado_em) VALUES (?,?,?,?,1,1,NOW())',
                [$nome, $login, password_hash($senha, PASSWORD_DEFAULT), $perfil]);
            log_event('info', "Usuário $login criado por {$user['usuario']}");
            flash('sucesso', "Usuário $login criado. Ele deverá trocar a senha no primeiro acesso.");
        }
        redirect('usuarios.php');
    }

    $id = (int)post('id');
    $alvo = q('SELECT * FROM usuarios WHERE id = ?', [$id])->fetch();
    if (!$alvo) {
        redirect('usuarios.php');
    }
    $admins = (int)q("SELECT COUNT(*) FROM usuarios WHERE perfil = 'admin' AND ativo = 1")->fetchColumn();
    $ultimoAdmin = $alvo['perfil'] === 'admin' && (int)$alvo['ativo'] === 1 && $admins <= 1;

    if ($op === 'senha') {
        $senha = (string)($_POST['senha'] ?? '');
        if ($err = validate_password($senha)) {
            flash('erro', $err);
        } else {
            q('UPDATE usuarios SET senha_hash = ?, trocar_senha = 1 WHERE id = ?', [password_hash($senha, PASSWORD_DEFAULT), $id]);
            flash('sucesso', "Senha de {$alvo['usuario']} redefinida. Ele deverá trocá-la no próximo acesso.");
        }
    } elseif ($op === 'ativo') {
        if ($id === (int)$user['id'] || $ultimoAdmin) {
            flash('erro', 'Você não pode desativar a si mesmo nem o último administrador.');
        } else {
            q('UPDATE usuarios SET ativo = 1 - ativo WHERE id = ?', [$id]);
            flash('sucesso', 'Situação do usuário alterada.');
        }
    } elseif ($op === 'perfil') {
        $novo = $alvo['perfil'] === 'admin' ? 'operador' : 'admin';
        if ($novo === 'operador' && ($ultimoAdmin || $id === (int)$user['id'])) {
            flash('erro', 'Você não pode rebaixar a si mesmo nem o último administrador.');
        } else {
            q('UPDATE usuarios SET perfil = ? WHERE id = ?', [$novo, $id]);
            flash('sucesso', 'Perfil alterado.');
        }
    } elseif ($op === 'excluir') {
        if ($id === (int)$user['id'] || $ultimoAdmin) {
            flash('erro', 'Você não pode excluir a si mesmo nem o último administrador.');
        } else {
            q('DELETE FROM usuarios WHERE id = ?', [$id]);
            log_event('info', "Usuário {$alvo['usuario']} excluído por {$user['usuario']}");
            flash('sucesso', 'Usuário excluído.');
        }
    }
    redirect('usuarios.php');
}

$rows = q('SELECT * FROM usuarios ORDER BY ativo DESC, nome')->fetchAll();
page_header('Usuários', 'usuarios');
page_intro('usuarios', 'Usuários', 'Pessoas que podem entrar no painel. Cada uma tem seu próprio login, e você define o que ela pode fazer.',
    '<a class="btn" href="#novo">' . icon('plus', 16) . ' Novo usuário</a>', [
    ['Crie o acesso', 'Em "Novo usuário", informe nome, login e uma senha inicial. Envie esses dados para a pessoa.'],
    ['Primeiro acesso', 'No primeiro login, o sistema obriga a pessoa a criar uma senha própria.'],
    ['Esqueceu a senha?', 'Clique em "Redefinir senha" no cartão dela e informe uma senha provisória.'],
    ['Saiu da equipe?', 'Use "Desativar": o acesso é bloqueado, mas o histórico continua guardado.'],
]);
?>
<div class="ugrid" style="margin-bottom:22px">
  <?php foreach ($rows as $u): $eu = (int)$u['id'] === (int)$user['id']; ?>
    <div class="ucard <?= $u['ativo'] ? '' : 'inativo' ?>">
      <div class="uh"><span class="avatar"><?= e(iniciais($u['nome'])) ?></span>
        <div><strong><?= e($u['nome']) ?><?= $eu ? ' <span class="muted small">(você)</span>' : '' ?></strong><small>@<?= e($u['usuario']) ?></small></div></div>
      <div class="ub">
        <?= $u['perfil'] === 'admin' ? '<span class="badge azul">Administrador</span>' : '<span class="badge">Operador</span>' ?>
        <?= $u['ativo'] ? '<span class="badge verde">Ativo</span>' : '<span class="badge vermelho">Desativado</span>' ?>
        <?php if ((int)$u['trocar_senha'] === 1): ?><span class="badge amarelo">Senha provisória</span><?php endif; ?>
      </div>
      <div class="um"><?= icon('clock', 13) ?> Último acesso: <?= e($u['ultimo_login'] ? tempo_relativo($u['ultimo_login']) : 'nunca entrou') ?></div>
      <div class="ua">
        <button type="button" class="btn sec sm" onclick="this.closest('.ucard').querySelector('form.reset').classList.toggle('show')"><?= icon('key', 14) ?> Redefinir senha</button>
        <?php if (!$eu): ?>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="op" value="perfil"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <button class="btn ghost sm" type="submit" title="<?= $u['perfil'] === 'admin' ? 'Perde o acesso a Configurações, Usuários e Logs' : 'Passa a acessar tudo, inclusive Configurações' ?>"><?= $u['perfil'] === 'admin' ? 'Tornar operador' : 'Tornar admin' ?></button></form>
          <form method="post" class="inline" <?= $u['ativo'] ? 'data-confirm="Desativar ' . e($u['nome']) . '? Ele não conseguirá mais entrar."' : '' ?>><?= csrf_field() ?><input type="hidden" name="op" value="ativo"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <button class="btn ghost sm" type="submit"><?= $u['ativo'] ? 'Desativar' : 'Reativar' ?></button></form>
          <form method="post" class="inline" data-confirm="Excluir o usuário <?= e($u['usuario']) ?> definitivamente?"><?= csrf_field() ?><input type="hidden" name="op" value="excluir"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <button class="btn ghost sm" type="submit" title="Excluir" aria-label="Excluir" style="color:var(--danger)"><?= icon('trash', 14) ?></button></form>
        <?php endif; ?>
        <form method="post" class="reset"><?= csrf_field() ?><input type="hidden" name="op" value="senha"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
          <input type="text" name="senha" placeholder="Senha provisória" required minlength="8" autocomplete="off">
          <button class="btn sm" type="submit">Salvar</button></form>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="cols">
  <div class="card" id="novo">
    <div class="section-title"><span class="num"><?= icon('plus', 15) ?></span><h2>Novo usuário</h2></div>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="op" value="criar">
      <div class="row">
        <div><label style="margin-top:0">Nome</label><input type="text" name="nome" required placeholder="Maria Souza"></div>
        <div><label style="margin-top:0">Usuário (login)</label><input type="text" name="usuario" required placeholder="maria" autocapitalize="none" spellcheck="false"></div>
      </div>
      <div class="row">
        <div><label>Senha inicial</label>
          <div style="display:flex;gap:6px"><input type="text" name="senha" id="senha-nova" required minlength="8" autocomplete="off">
            <button type="button" class="btn sec" onclick="gerarSenha()" title="Gerar senha"><?= icon('refresh', 15) ?></button></div>
          <div class="help">Mín. 8 caracteres com letras e números. A pessoa troca no 1º acesso.</div></div>
        <div><label>O que ela pode fazer</label>
          <select name="perfil"><option value="operador">Operador: contatos, campanhas e conversas</option><option value="admin">Administrador: tudo, inclusive configurações</option></select></div>
      </div>
      <div class="actions"><button class="btn" type="submit"><?= icon('check', 16) ?> Criar usuário</button></div>
    </form>
  </div>
  <div class="card">
    <h2>Tipos de acesso</h2>
    <div class="roles" style="grid-template-columns:1fr">
      <div><strong>Operador</strong>Cria e envia campanhas, cuida dos contatos, templates e responde as conversas.</div>
      <div><strong>Administrador</strong>Tudo o que o operador faz, mais: conexão com a Meta, regras de envio, usuários e logs.</div>
    </div>
  </div>
</div>
<script>
function gerarSenha() {
  var c = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ', n = '23456789', s = '';
  var r = function (t) { var a = new Uint32Array(1); crypto.getRandomValues(a); return t[a[0] % t.length]; };
  for (var i = 0; i < 7; i++) s += r(c); s += r(n) + r(n) + r(n);
  document.getElementById('senha-nova').value = s;
}
</script>
<?php page_footer();
