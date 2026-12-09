<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$user = require_admin();

if (is_post()) {
    csrf_check();
    $op = post('op');

    if ($op === 'api') {
        setting_set('wa_phone_id', preg_replace('/\D+/', '', post('wa_phone_id')));
        setting_set('wa_waba_id', preg_replace('/\D+/', '', post('wa_waba_id')));
        $ver = post('graph_version');
        setting_set('graph_version', preg_match('/^v\d+\.\d+$/', $ver) ? $ver : 'v23.0');
        if (post('wa_token') !== '') {
            setting_set('wa_token', preg_replace('/\s+/', '', post('wa_token')));
        }
        if (post('wa_app_secret') !== '') {
            setting_set('wa_app_secret', post('wa_app_secret'));
        }
        if (isset($_POST['limpar_secret'])) {
            setting_set('wa_app_secret', '');
        }
        log_event('info', "Configurações da API alteradas por {$user['usuario']}");
        flash('sucesso', 'Dados da API salvos. Clique em "Testar conexão" para conferir.');
        redirect('configuracoes.php');
    }

    if ($op === 'testar') {
        $wa = WhatsApp::fromSettings();
        if (!$wa->configured()) {
            flash('erro', 'Informe o Phone Number ID e o Token primeiro.');
            redirect('configuracoes.php');
        }
        $r = $wa->phoneInfo();
        if (!$r['ok']) {
            flash('erro', 'Falha na conexão (código ' . $r['error']['code'] . '): ' . $r['error']['message']);
            redirect('configuracoes.php');
        }
        $d = $r['data'];
        $msg = "Conexão OK!\nNúmero: " . ($d['display_phone_number'] ?? '?')
            . "\nNome verificado: " . ($d['verified_name'] ?? '?')
            . "\nQualidade: " . ($d['quality_rating'] ?? '?');
        $lim = $wa->messagingLimit();
        $tier = (string)($lim['data']['whatsapp_business_manager_messaging_limit'] ?? '');
        if ($lim['ok'] && $tier !== '') {
            $num = tier_to_number($tier);
            $msg .= "\nLimite da Meta: " . $tier . ($num !== null ? ' (' . ($num === 0 ? 'ilimitado' : number_format($num, 0, ',', '.') . ' contatos/24h') . ')' : '');
            if ($num !== null && isset($_POST['ajustar_limite'])) {
                setting_set('limite_diario', (string)$num);
                $msg .= "\nO limite diário do sistema foi ajustado automaticamente.";
            }
        }
        $wr = $wa->listTemplates();
        $msg .= $wr['ok'] ? "\nWABA OK (" . count($wr['data']) . ' templates encontrados).' : "\nWABA ID: erro — " . $wr['error']['message'];
        flash('sucesso', $msg);
        redirect('configuracoes.php');
    }

    if ($op === 'envio') {
        setting_set('limite_diario', (string)max(0, (int)post('limite_diario')));
        setting_set('lote_por_minuto', (string)max(1, min(500, (int)post('lote_por_minuto'))));
        setting_set('intervalo_ms', (string)max(0, min(5000, (int)post('intervalo_ms'))));
        setting_set('palavras_optout', mb_substr(post('palavras_optout'), 0, 500) ?: 'PARAR,SAIR');
        setting_set('optout_resposta', mb_substr(trim((string)($_POST['optout_resposta'] ?? '')), 0, 1000));
        flash('sucesso', 'Configurações de envio salvas.');
        redirect('configuracoes.php');
    }

    if ($op === 'novo_verify') {
        setting_set('webhook_verify_token', bin2hex(random_bytes(16)));
        flash('aviso', 'Novo token de verificação gerado. Atualize-o também no painel da Meta.');
        redirect('configuracoes.php#webhook');
    }

    if ($op === 'assinar_waba') {
        $wa = WhatsApp::fromSettings();
        $waba = (string)setting('wa_waba_id', '');
        if (!$wa->configured() || $waba === '') {
            flash('erro', 'Preencha o token e a Identificação da conta (WABA ID) na etapa 1 antes.');
            redirect('configuracoes.php#webhook');
        }
        $antes = $wa->request('GET', $waba . '/subscribed_apps');
        if (!$antes['ok']) {
            flash('erro', 'Não consegui consultar a conta do WhatsApp: ' . explain_meta_error((string)$antes['error']['code'], (string)$antes['error']['message'])
                . ' Confira se o WABA ID está certo e se o token tem acesso a essa conta.');
            redirect('configuracoes.php#webhook');
        }
        $ja = !empty($antes['data']['data']);
        $res = $wa->request('POST', $waba . '/subscribed_apps');
        if ($res['ok']) {
            log_event('info', "Conta do WhatsApp $waba assinada no webhook do app" . ($ja ? ' (já estava assinada)' : ''));
            flash('sucesso', $ja
                ? 'A conta do WhatsApp já estava ligada ao webhook; a ligação foi renovada. Mande uma mensagem de teste para o número e veja se chega em Conversas.'
                : 'Pronto! A conta do WhatsApp foi ligada ao webhook. Mande uma mensagem para o número e ela deve aparecer em Conversas em segundos.');
        } else {
            flash('erro', 'A Meta recusou a ligação: ' . explain_meta_error((string)$res['error']['code'], (string)$res['error']['message']));
        }
        redirect('configuracoes.php#webhook');
    }

    if ($op === 'nova_chave_cron') {
        setting_set('cron_chave', bin2hex(random_bytes(20)));
        flash('aviso', 'Nova chave do Cron gerada. Se você usa o Cron por URL, atualize o link.');
        redirect('configuracoes.php#cron');
    }

    if ($op === 'teste_hello') {
        $tel = normalize_phone(post('telefone'));
        if ($tel === '') {
            flash('erro', 'Número inválido.');
            redirect('configuracoes.php');
        }
        $r = WhatsApp::fromSettings()->sendTemplate($tel, 'hello_world', 'en_US');
        if ($r['ok']) {
            $wamid = $r['data']['messages'][0]['id'] ?? null;
            $waId = (string)($r['data']['contacts'][0]['wa_id'] ?? '');
            q('INSERT IGNORE INTO conversas (contato_id, telefone, direcao, tipo, texto, wamid, status, lida, usuario_id, criado_em)
               VALUES (NULL, ?, ?, ?, ?, ?, ?, 1, ?, NOW())', [$tel, 'saida', 'template', '[Teste] hello_world', $wamid, 'enviada', $user['id']]);
            log_event('info', 'Teste hello_world aceito pela Meta para ' . format_phone($tel) . ($waId !== '' && $waId !== $tel ? " (WhatsApp ID: $waId)" : ''), ['wamid' => $wamid]);
            flash('sucesso', 'A Meta aceitou o hello_world para ' . format_phone($tel) . ".\nSe não chegar em 1 minuto, veja o motivo em Logs (precisa do webhook configurado).");
        } else {
            flash('erro', 'Falha (código ' . $r['error']['code'] . '): ' . $r['error']['message']);
        }
        redirect('configuracoes.php');
    }
}

$base = base_url();
$webhookUrl = $base . '/webhook.php';
$cronPath = APP_ROOT . '/cron/enviar.php';
$cronUrl = $base . '/cron/enviar.php?chave=' . setting('cron_chave', '');
$token = (string)setting('wa_token', '');
$cronUltima = setting('cron_ultima');

$apiOk = $token !== '' && setting('wa_phone_id', '') !== '';
$webhookUlt = setting('webhook_ultimo');
$cronOk = $cronUltima && (time() - strtotime($cronUltima)) <= 300;
$copiar = fn(string $v): string => '<div class="copy-row"><code>' . e($v) . '</code><button type="button" class="btn sec sm" data-copy="' . e($v) . '">' . icon('copy', 14) . ' Copiar</button></div>';
$estado = fn(bool $ok, string $sim = 'Concluído', string $nao = 'Pendente'): string => '<span class="state ' . ($ok ? 'ok' : 'pend') . '">' . ($ok ? icon('check', 12) . ' ' . $sim : $nao) . '</span>';

page_header('Configurações', 'configuracoes');
page_intro('configuracoes', 'Configurações', 'Conecte o painel ao WhatsApp da Meta e ajuste as regras de envio. Faça as etapas na ordem; a bolinha ao lado de cada uma fica verde quando estiver pronta.', '', [
    ['Conexão', 'Cole o token e os IDs que a Meta fornece e clique em "Testar conexão".'],
    ['Webhook', 'Copie a URL e o token para a Meta. Assim você recebe entregas, leituras e respostas.'],
    ['Envio automático', 'Crie o Cron Job na Hostinger para a fila andar a cada minuto.'],
    ['Teste', 'Mande o hello_world para o seu número e confirme que chegou.'],
]);
?>
<div class="cfg-layout">
  <nav class="cfg-nav">
    <a href="#conexao"><?= icon('link', 16) ?> Conexão <span class="st <?= $apiOk ? 'ok' : '' ?>"></span></a>
    <a href="#webhook"><?= icon('zap', 16) ?> Webhook <span class="st <?= $webhookUlt ? 'ok' : '' ?>"></span></a>
    <a href="#cron"><?= icon('clock', 16) ?> Envio automático <span class="st <?= $cronOk ? 'ok' : '' ?>"></span></a>
    <a href="#regras"><?= icon('configuracoes', 16) ?> Regras de envio <span class="st ok"></span></a>
    <a href="#teste"><?= icon('send', 16) ?> Teste rápido <span class="st na"></span></a>
  </nav>
  <div>

<div class="card step-card" id="conexao">
  <div class="section-title"><span class="num">1</span><h2>Conexão com a Meta</h2><?= $estado($apiOk, 'Conectado') ?></div>
  <p class="small muted" style="margin-top:0">Onde achar: <a href="https://developers.facebook.com/apps" target="_blank" rel="noopener">developers.facebook.com</a> → seu app → WhatsApp → <strong>Configuração da API</strong>.</p>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="op" value="api">
    <div class="row">
      <div><label>Identificação do número (Phone Number ID)</label><input type="text" name="wa_phone_id" value="<?= e(setting('wa_phone_id', '')) ?>" placeholder="123456789012345" inputmode="numeric"></div>
      <div><label>Identificação da conta (WABA ID)</label><input type="text" name="wa_waba_id" value="<?= e(setting('wa_waba_id', '')) ?>" placeholder="123456789012345" inputmode="numeric"></div>
    </div>
    <label>Token de acesso permanente</label>
    <input type="password" name="wa_token" placeholder="<?= $token ? 'Salvo: …' . e(substr($token, -6)) . ' (deixe em branco para manter)' : 'Cole aqui o token' ?>" autocomplete="off">
    <div class="help">Use o token de um <strong>Usuário do Sistema</strong> (Configurações do Negócio → Usuários do sistema → Gerar token, expiração "Nunca"), com as permissões <code>whatsapp_business_messaging</code> e <code>whatsapp_business_management</code>. O token temporário expira em 24h.</div>
    <details class="more"><summary><?= icon('chevron', 16) ?> Opções avançadas</summary>
      <div class="row">
        <div><label>Chave Secreta do App (App Secret)</label>
          <input type="password" name="wa_app_secret" placeholder="<?= setting('wa_app_secret') ? 'Salva (deixe em branco para manter)' : 'Recomendado' ?>" autocomplete="off">
          <div class="help">Configurações do app → Básico. Garante que só a Meta consiga enviar notificações para o painel.</div>
          <?php if (setting('wa_app_secret')): ?><label class="check"><input type="checkbox" name="limpar_secret" value="1"> Remover a chave secreta</label><?php endif; ?></div>
        <div><label>Versão da Graph API</label><input type="text" name="graph_version" value="<?= e(setting('graph_version', 'v23.0')) ?>">
          <div class="help">Só mude se a Meta descontinuar a versão atual.</div></div>
      </div>
    </details>
    <div class="actions"><button class="btn" type="submit"><?= icon('check', 16) ?> Salvar</button></div>
  </form>
  <form method="post" style="margin-top:14px;padding-top:14px;border-top:1px solid var(--border)">
    <?= csrf_field() ?><input type="hidden" name="op" value="testar">
    <div class="toolbar" style="margin:0;align-items:center">
      <button class="btn sec" type="submit"><?= icon('refresh', 16) ?> Testar conexão</button>
      <label class="a2-check"><input type="checkbox" name="ajustar_limite" value="1" checked> <span>Ajustar o limite diário ao limite atual da Meta</span></label>
    </div>
  </form>
</div>

<div class="card step-card" id="webhook">
  <div class="section-title"><span class="num">2</span><h2>Webhook: entregas e respostas</h2><?= $estado((bool)$webhookUlt, 'Recebendo') ?></div>
  <p class="small muted" style="margin-top:0">No app da Meta: WhatsApp → <strong>Configuração</strong> → Webhook → Editar. Cole os dois valores, clique em "Verificar e salvar" e depois <strong>assine o campo <code>messages</code></strong>.</p>
  <label>URL de retorno</label><?= $copiar($webhookUrl) ?>
  <label>Token de verificação</label><?= $copiar((string)setting('webhook_verify_token', '')) ?>
  <p class="help"><?= $webhookUlt ? 'Última notificação recebida da Meta: ' . e(tempo_relativo($webhookUlt)) . '.' : 'Ainda não recebemos nenhuma notificação da Meta.' ?></p>
  <div class="next azul" style="margin-top:14px;padding:14px 16px">
    <div class="nx-t"><strong>As respostas dos clientes não aparecem em Conversas?</strong>
      <p class="small" style="margin:2px 0 0">Depois de conectar um número novo (ou usar a coexistência com o app WhatsApp Business), a conta do WhatsApp precisa ser ligada ao webhook deste app. Clique no botão para fazer isso automaticamente.</p></div>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="op" value="assinar_waba">
      <button class="btn sec sm" type="submit"><?= icon('link', 15) ?> Ligar conta ao webhook</button></form>
  </div>
  <?php if (!is_https()): ?><div class="alert aviso" style="margin-top:12px"><span class="alert-ico"><?= icon('alert') ?></span><div>Você está acessando sem HTTPS. A Meta exige https: ative o SSL do domínio na Hostinger.</div></div><?php endif; ?>
  <details class="more"><summary><?= icon('chevron', 16) ?> Gerar outro token</summary>
    <form method="post" data-confirm="Gerar um novo token? Você precisará atualizá-lo na Meta." style="margin-top:10px">
      <?= csrf_field() ?><input type="hidden" name="op" value="novo_verify"><button class="btn sec sm" type="submit">Gerar novo token</button></form>
  </details>
</div>

<div class="card step-card" id="cron">
  <div class="section-title"><span class="num">3</span><h2>Envio automático (Cron Job)</h2><?= $estado((bool)$cronOk, 'Rodando', 'Parado') ?></div>
  <ol class="small" style="margin:0 0 12px;padding-left:18px;line-height:1.8">
    <li>Na Hostinger, abra <strong>hPanel → Avançado → Cron Jobs</strong>.</li>
    <li>Escolha o tipo <strong>PHP</strong> e cole o caminho abaixo no campo do comando.</li>
    <li>Frequência: <strong>a cada minuto</strong> (<code>* * * * *</code>) e salve.</li>
  </ol>
  <label>Caminho do script</label><?= $copiar($cronPath) ?>
  <p class="help">Última execução: <?= $cronUltima ? e(fmt_dt($cronUltima)) . ' (' . e(tempo_relativo($cronUltima)) . ')' : '<strong>nunca rodou</strong>' ?>. Se o hPanel pedir caminho relativo, use algo como <code>domains/SEUDOMINIO/public_html/cron/enviar.php</code>.</p>
  <details class="more"><summary><?= icon('chevron', 16) ?> Alternativa por URL (serviços externos de cron)</summary>
    <div style="margin-top:10px"><?= $copiar($cronUrl) ?></div>
    <p class="help">Mantenha este link em segredo.</p>
    <form method="post" data-confirm="Gerar nova chave do Cron?"><?= csrf_field() ?><input type="hidden" name="op" value="nova_chave_cron"><button class="btn sec sm" type="submit">Gerar nova chave</button></form>
  </details>
</div>

<div class="card step-card" id="regras">
  <div class="section-title"><span class="num">4</span><h2>Regras de envio</h2></div>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="op" value="envio">
    <div class="row">
      <div><label style="margin-top:0">Pessoas diferentes a cada 24h</label><input type="number" name="limite_diario" min="0" value="<?= e(setting('limite_diario', '250')) ?>">
        <div class="help">O limite da sua conta na Meta: 250 (inicial), 2.000, 10.000, 100.000. Use 0 para sem limite.</div></div>
      <div><label style="margin-top:0">Mensagens por minuto</label><input type="number" name="lote_por_minuto" min="1" max="500" value="<?= e(setting('lote_por_minuto', '30')) ?>">
        <div class="help">Em hospedagem compartilhada, 30 a 60 é o ideal.</div></div>
      <div><label style="margin-top:0">Pausa entre mensagens (ms)</label><input type="number" name="intervalo_ms" min="0" max="5000" value="<?= e(setting('intervalo_ms', '300')) ?>">
        <div class="help">1000 ms = 1 segundo.</div></div>
    </div>
    <label>Palavras que descadastram</label>
    <input type="text" name="palavras_optout" value="<?= e(setting('palavras_optout', 'PARAR,SAIR,STOP,CANCELAR,DESCADASTRAR')) ?>">
    <div class="help">Separadas por vírgula. Se o cliente responder exatamente uma delas, ele sai das campanhas.</div>
    <label>Resposta automática para quem se descadastrar (opcional)</label>
    <textarea name="optout_resposta"><?= e(setting('optout_resposta', '')) ?></textarea>
    <div class="actions"><button class="btn" type="submit"><?= icon('check', 16) ?> Salvar regras</button></div>
  </form>
</div>

<div class="card step-card" id="teste">
  <div class="section-title"><span class="num">5</span><h2>Teste rápido</h2></div>
  <p class="small muted" style="margin-top:0">Envia o template padrão <code>hello_world</code> da Meta para confirmar que tudo funciona. Com o número de teste da Meta, o destino precisa estar na lista de destinatários do app.</p>
  <form method="post" class="toolbar" style="margin:0">
    <?= csrf_field() ?><input type="hidden" name="op" value="teste_hello">
    <div class="grow"><input type="text" name="telefone" placeholder="Seu WhatsApp com DDD" required inputmode="tel"></div>
    <button class="btn" type="submit"><?= icon('send', 16) ?> Enviar hello_world</button>
  </form>
</div>

  </div>
</div>
<?php page_footer();
