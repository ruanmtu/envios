<?php
/**
 * Página pública de Política de Privacidade (exigida pela Meta para publicar o app).
 * Os dados da empresa são editados em Configurações → Política de privacidade.
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$empresa = (string)setting('priv_empresa', 'ES Concursos');
$doc = (string)setting('priv_documento', '');
$email = (string)setting('priv_email', '');
$site = (string)setting('priv_site', '');
$atualizado = (string)setting('priv_atualizado', date('Y-m-d'));
$contato = $email !== '' ? '<a href="mailto:' . e($email) . '">' . e($email) . '</a>' : 'respondendo a qualquer mensagem nossa no WhatsApp';
?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Política de Privacidade · <?= e($empresa) ?></title>
<link rel="stylesheet" href="assets/style.css?v=<?= e(APP_VERSION) ?>">
<style>
  .doc{max-width:820px;margin:0 auto;padding:40px 22px 60px;line-height:1.7}
  .doc h1{font-size:30px;margin-bottom:4px}
  .doc h2{font-size:18px;margin:30px 0 8px}
  .doc p,.doc li{color:var(--text-2)}
  .doc ul{padding-left:22px}
</style>
</head>
<body>
<main class="doc">
  <h1>Política de Privacidade</h1>
  <p class="muted small">Última atualização: <?= e(date('d/m/Y', strtotime($atualizado) ?: time())) ?></p>

  <p>Esta política explica como <strong><?= e($empresa) ?></strong><?= $doc !== '' ? ' (' . e($doc) . ')' : '' ?> coleta, usa e protege
    os dados pessoais das pessoas que recebem nossas mensagens pelo WhatsApp, em conformidade com a Lei Geral de Proteção de Dados
    (Lei nº 13.709/2018 – LGPD).</p>

  <h2>1. Quais dados coletamos</h2>
  <ul>
    <li>Nome e número de WhatsApp informados por você em nossos formulários, sites ou atendimentos;</li>
    <li>Informações relacionadas à consulta ou serviço solicitado (por exemplo, cargo, modalidade e materiais de interesse);</li>
    <li>Mensagens que você nos envia pelo WhatsApp e o status de entrega e leitura das mensagens que enviamos.</li>
  </ul>

  <h2>2. Para que usamos os dados</h2>
  <ul>
    <li>Enviar avisos e informações relacionadas às consultas e serviços que você solicitou;</li>
    <li>Responder suas mensagens e prestar atendimento;</li>
    <li>Enviar comunicações e conteúdos de seu interesse, apenas quando você autorizou receber;</li>
    <li>Cumprir obrigações legais e manter registros de autorização (opt-in) e de descadastro (opt-out).</li>
  </ul>

  <h2>3. Base legal</h2>
  <p>Tratamos seus dados com base no seu <strong>consentimento</strong>, na <strong>execução do serviço</strong> que você solicitou e no
    nosso <strong>legítimo interesse</strong> em atendê-lo, sempre dentro dos limites da LGPD.</p>

  <h2>4. Compartilhamento</h2>
  <p>Não vendemos seus dados. Para enviar as mensagens, usamos a plataforma oficial do WhatsApp Business (Meta Platforms), que processa
    os dados conforme a própria política de privacidade. Os dados ficam armazenados em servidores contratados por nós, com acesso restrito.</p>

  <h2>5. Por quanto tempo guardamos</h2>
  <p>Mantemos os dados enquanto houver relação com você ou pelo tempo necessário para cumprir as finalidades acima e obrigações legais.
    Depois disso, os dados são excluídos ou anonimizados.</p>

  <h2>6. Como parar de receber mensagens</h2>
  <p>Responda <strong>PARAR</strong> ou <strong>SAIR</strong> a qualquer mensagem nossa no WhatsApp. Seu número é descadastrado
    automaticamente e você não receberá novas mensagens promocionais.</p>

  <h2 id="exclusao">7. Seus direitos e exclusão de dados</h2>
  <p>Você pode, a qualquer momento, pedir acesso, correção ou <strong>exclusão dos seus dados</strong>, ou revogar o consentimento.
    Para isso, entre em contato <?= $contato ?>, informando o número de WhatsApp. Atendemos em até 15 dias.</p>

  <h2>8. Segurança</h2>
  <p>Adotamos medidas técnicas e administrativas para proteger seus dados contra acesso não autorizado, perda ou alteração,
    como conexão criptografada (HTTPS) e acesso restrito por usuário e senha.</p>

  <h2>9. Contato</h2>
  <p><?= e($empresa) ?><?= $doc !== '' ? ' · ' . e($doc) : '' ?><?= $site !== '' ? ' · <a href="' . e($site) . '">' . e($site) . '</a>' : '' ?><br>
    Contato: <?= $contato ?></p>

  <p class="muted small" style="margin-top:36px">Podemos atualizar esta política. A versão vigente estará sempre disponível nesta página.</p>
</main>
</body>
</html>
