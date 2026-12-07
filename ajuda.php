<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$isAdmin = $user['perfil'] === 'admin';

page_header('Ajuda', 'ajuda');
page_intro('ajuda', 'Central de ajuda', 'Tudo o que você precisa para usar a plataforma, em linguagem simples. Siga os passos abaixo na ordem e você terá sua primeira campanha rodando.');
?>
<h2 class="h-sec"><?= icon('rocket', 20) ?> Passo a passo para a primeira campanha</h2>
<div class="guide">
  <div class="guide-step"><span class="gn">1</span><span class="gi"><?= icon('configuracoes', 20) ?></span><strong>Conecte o WhatsApp</strong>
    <p>Em Configurações, cole o token e os números de identificação que a Meta fornece. Depois clique em "Testar conexão".</p>
    <?php if ($isAdmin): ?><a href="configuracoes.php">Abrir Configurações <?= icon('arrow-right', 14) ?></a><?php else: ?><small class="muted">Feito pelo administrador.</small><?php endif; ?></div>
  <div class="guide-step"><span class="gn">2</span><span class="gi"><?= icon('templates', 20) ?></span><strong>Tenha um template aprovado</strong>
    <p>Crie o modelo da mensagem no WhatsApp Manager da Meta. Quando for aprovado, clique em "Sincronizar" na página Templates.</p>
    <a href="templates.php">Abrir Templates <?= icon('arrow-right', 14) ?></a></div>
  <div class="guide-step"><span class="gn">3</span><span class="gi"><?= icon('contatos', 20) ?></span><strong>Adicione seus contatos</strong>
    <p>Importe uma planilha (CSV) ou cadastre um por um. Só entram nas campanhas os contatos que autorizaram receber mensagens.</p>
    <a href="contatos.php?acao=importar">Importar contatos <?= icon('arrow-right', 14) ?></a></div>
  <div class="guide-step"><span class="gn">4</span><span class="gi"><?= icon('campanhas', 20) ?></span><strong>Crie e envie a campanha</strong>
    <p>Escolha o template, o público e preencha as variáveis. Envie um teste para o seu número e então clique em "Iniciar envio".</p>
    <a href="campanhas.php?acao=nova">Nova campanha <?= icon('arrow-right', 14) ?></a></div>
  <div class="guide-step"><span class="gn">5</span><span class="gi"><?= icon('conversas', 20) ?></span><strong>Responda os clientes</strong>
    <p>As respostas aparecem em Conversas. Você pode responder com texto livre por até 24 horas após a última mensagem do cliente.</p>
    <a href="conversas.php">Abrir Conversas <?= icon('arrow-right', 14) ?></a></div>
</div>

<h2 class="h-sec"><?= icon('info', 20) ?> Palavras que você vai ver por aqui</h2>
<div class="card">
  <div class="gloss">
    <div><strong>Template</strong><span>Modelo de mensagem aprovado pela Meta. É obrigatório para iniciar conversa com quem não te escreveu nas últimas 24h.</span></div>
    <div><strong>Variável</strong><span>Espaço do template que muda para cada pessoa, como o nome. Aparece como {{1}}, {{2}}… e você preenche com <code>{primeiro_nome}</code>, por exemplo.</span></div>
    <div><strong>Opt-in</strong><span>A autorização do cliente para receber suas mensagens. Sem ela, o contato não entra nas campanhas.</span></div>
    <div><strong>Descadastrado (opt-out)</strong><span>Quem pediu para sair, respondendo PARAR, SAIR ou similar. O sistema tira a pessoa das campanhas automaticamente.</span></div>
    <div><strong>Tag</strong><span>Etiqueta para separar grupos de contatos (ex.: vip, fortaleza). Use para mandar a campanha só para um grupo.</span></div>
    <div><strong>Janela de 24h</strong><span>Período depois da última mensagem do cliente em que você pode responder com texto livre, sem template.</span></div>
    <div><strong>Limite diário</strong><span>Quantas pessoas diferentes a Meta deixa você alcançar em 24h (começa em 250). O excedente fica na fila e sai depois, sozinho.</span></div>
    <div><strong>Fila / Envio automático</strong><span>As mensagens saem aos poucos, a cada minuto, por um Cron Job. Se ele parar, as campanhas ficam "Enviando" sem avançar.</span></div>
  </div>
</div>

<h2 class="h-sec"><?= icon('conversas', 20) ?> Perguntas frequentes</h2>
<div class="faq" data-accordion>
  <details open><summary>Por que preciso de um template? Não posso escrever qualquer texto? <?= icon('chevron', 18) ?></summary>
    <div class="fa"><p>É uma regra da Meta para evitar spam: a primeira mensagem para alguém precisa usar um modelo aprovado. Depois que o cliente responde, você tem 24 horas para conversar livremente em <a href="conversas.php">Conversas</a>.</p></div></details>
  <details><summary>Quanto custa cada mensagem? <?= icon('chevron', 18) ?></summary>
    <div class="fa"><p>A cobrança é feita pela Meta, direto na forma de pagamento cadastrada no WhatsApp Manager. Mensagens de marketing custam mais que as de utilidade. Os testes também são cobrados.</p></div></details>
  <details><summary>Minha campanha está "Enviando" mas não sai nada. O que faço? <?= icon('chevron', 18) ?></summary>
    <div class="fa"><p>Quase sempre é o envio automático (Cron Job) parado. Veja o indicador "Envio automático" no topo da tela: se estiver amarelo, o administrador precisa configurar o Cron em <?= $isAdmin ? '<a href="configuracoes.php#cron">Configurações → Cron Job</a>' : 'Configurações → Cron Job' ?>.</p>
      <p>Outra causa é o limite diário: se ele foi atingido, o restante sai sozinho nas próximas 24h.</p></div></details>
  <details><summary>Como monto a planilha de contatos? <?= icon('chevron', 18) ?></summary>
    <div class="fa"><p>No Excel, crie as colunas <code>nome</code>, <code>telefone</code> e, se quiser, <code>tags</code>, <code>campo1</code>, <code>campo2</code>, <code>campo3</code>. Salve como "CSV (separado por ponto e vírgula)". O telefone pode ter DDD com ou sem o 55. <a href="modelo-contatos.csv" download>Baixe o modelo</a>.</p></div></details>
  <details><summary>Um contato pediu para não receber mais. Como tiro ele? <?= icon('chevron', 18) ?></summary>
    <div class="fa"><p>Se ele respondeu PARAR, SAIR ou similar, o sistema já fez isso sozinho. Para fazer manualmente, abra o contato e marque "pediu para não receber", ou selecione vários na lista de <a href="contatos.php">Contatos</a> e clique em "Descadastrar".</p></div></details>
  <details><summary>Posso mandar só para um grupo de pessoas? <?= icon('chevron', 18) ?></summary>
    <div class="fa"><p>Sim. Coloque uma tag nesses contatos (na importação ou selecionando vários na lista) e, ao criar a campanha, escolha "Somente tag". Também dá para excluir quem tem uma tag.</p></div></details>
  <details><summary>Algumas mensagens aparecem como "Falhou". Por quê? <?= icon('chevron', 18) ?></summary>
    <div class="fa"><p>Os motivos mais comuns: o número não tem WhatsApp (131026), a Meta limitou mensagens de marketing para aquela pessoa (131049) ou ela optou por não receber marketing (131050). O motivo aparece na lista de mensagens da campanha. Você pode usar "Reenviar falhas" depois.</p></div></details>
  <details><summary>Como agendo uma campanha? <?= icon('chevron', 18) ?></summary>
    <div class="fa"><p>Na criação da campanha, preencha "Agendar para" com a data e a hora. Depois clique em "Agendar envio" na tela da campanha. Ela começa sozinha no horário marcado.</p></div></details>
  <details><summary>Esqueci minha senha. <?= icon('chevron', 18) ?></summary>
    <div class="fa"><p>Peça a um administrador para redefini-la em <strong>Usuários</strong>. No próximo acesso, o sistema vai pedir para você criar uma senha nova. Para trocar a sua senha estando logado, use <a href="conta.php">Minha conta</a>.</p></div></details>
</div>

<div class="card" style="display:flex;gap:16px;align-items:center;flex-wrap:wrap">
  <span class="intro-ico" style="width:44px;height:44px"><?= icon('reply', 20) ?></span>
  <div style="flex:1;min-width:220px"><strong>Ainda com dúvida?</strong>
    <p class="small muted" style="margin:2px 0 0">Fale com o desenvolvedor da plataforma, <?= e(APP_DEV) ?>.<?= $isAdmin ? ' Se algo der erro, os detalhes técnicos ficam em <a href="logs.php">Logs</a>.' : '' ?></p></div>
</div>
<?php page_footer();
