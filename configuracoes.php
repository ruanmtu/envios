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

    if ($op === 'privacidade') {
        setting_set('priv_empresa', mb_substr(post('priv_empresa'), 0, 120) ?: 'ES Concursos');
        setting_set('priv_documento', mb_substr(post('priv_documento'), 0, 60));
        setting_set('priv_email', mb_substr(post('priv_email'), 0, 120));
        setting_set('priv_site', mb_substr(post('priv_site'), 0, 200));
        setting_set('priv_atualizado', date('Y-m-d'));
        flash('sucesso', 'Política de privacidade atualizada.');
        redirect('configuracoes.php#privacidade');
    }

    if ($op === 'campos') {
        for ($i = 1; $i <= CAMPOS_TOTAL; $i++) {
            setting_set('campo_rotulo_' . $i, mb_substr(trim(post('rotulo_' . $i)), 0, 40));
        }
        flash('sucesso', 'Nomes dos campos salvos. Eles já aparecem no cadastro de contatos, na importação e nas campanhas.');
        redirect('configuracoes.php#campos');
    }

    if ($op === 'envio') {
        setting_set('limite_diario', (string)max(0, (int)post('limite_diario')));
        setting_set('lote_por_minuto', (string)max(1, min(500, (int)post('lote_por_minuto'))));
        setting_set('intervalo_ms', (string)max(0, min(5000, (int)post('intervalo_ms'))));
        setting_set('bloquear_repetido_horas', (string)max(0, min(720, (int)post('bloquear_repetido_horas'))));
        setting_set('palavras_optout', mb_substr(post('palavras_optout'), 0, 500) ?: 'PARAR,SAIR');
        setting_set('optout_resposta', mb_substr(trim((string)($_POST['optout_resposta'] ?? '')), 0, 1000));
        flash('sucesso', 'Configurações de envio salvas.');
        redirect('configuracoes.php');
    }

    if ($op === 'inscrever') {
        $waba = (string)setting('wa_waba_id', '');
        $wa = WhatsApp::fromSettings();
        if ($waba === '' || !$wa->configured()) {
            flash('erro', 'Informe o WABA ID e o token em "1. Conexão" primeiro.');
            redirect('configuracoes.php#webhook');
        }
        $r = $wa->request('POST', $waba . '/subscribed_apps');
        if ($r['ok']) {
            $l = $wa->request('GET', $waba . '/subscribed_apps');
            $apps = array_map(fn($a) => (string)($a['whatsapp_business_api_data']['name'] ?? ($a['name'] ?? '?')), $l['data']['data'] ?? []);
            flash('sucesso', "Conta do WhatsApp conectada ao app. A Meta passa a enviar as respostas e os status para o webhook.\nApps inscritos: " . ($apps ? implode(', ', $apps) : '—'));
        } else {
            flash('erro', 'A Meta recusou (código ' . $r['error']['code'] . '): ' . $r['error']['message']);
        }
        redirect('configuracoes.php#webhook');
    }

    if ($op === 'novo_verify') {
        setting_set('webhook_verify_token', bin2hex(random_bytes(16)));
        flash('aviso', 'Novo token de verificação gerado. Atualize-o também no painel da Meta.');
        redirect('configuracoes.php#webhook');
    }

    if ($op === 'rodar_fila') {
        $GLOBALS['fila_log'] = [];
        $ini = microtime(true);
        try {
            fila_executar(25, false);
        } catch (Throwable $ex) {
            out('Erro: ' . $ex->getMessage());
        }
        $log = $GLOBALS['fila_log'] ?: ['Nada a fazer.'];
        flash('info', "Fila executada em " . number_format(microtime(true) - $ini, 1, ',', '.') . " s:\n" . implode("\n", $log));
        redirect('configuracoes.php#cron');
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

page_header('Configurações', 'configuracoes');
?>
<h1>Configurações</h1>

<div class="card">
  <div class="section-title"><span class="num">1</span><h2>Conexão com a API do WhatsApp (Meta)</h2></div>
  <p class="small muted">Os dados ficam em <a href="https://developers.facebook.com/apps" target="_blank" rel="noopener">developers.facebook.com</a> → seu app → WhatsApp → <strong>Configuração da API</strong>.
    Use um <strong>token permanente</strong> de Usuário do Sistema (Configurações do Negócio → Usuários do sistema), com as permissões
    <code>whatsapp_business_messaging</code> e <code>whatsapp_business_management</code>. O token temporário expira em 24h.</p>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="op" value="api">
    <div class="row">
      <div><label>Phone Number ID (Identificação do número)</label><input type="text" name="wa_phone_id" value="<?= e(setting('wa_phone_id', '')) ?>" placeholder="123456789012345"></div>
      <div><label>WABA ID (Identificação da conta do WhatsApp Business)</label><input type="text" name="wa_waba_id" value="<?= e(setting('wa_waba_id', '')) ?>" placeholder="123456789012345"></div>
    </div>
    <label>Access Token</label>
    <input type="password" name="wa_token" placeholder="<?= $token ? 'Salvo: …' . e(substr($token, -6)) . ' (deixe em branco para manter)' : 'Cole aqui o token' ?>" autocomplete="off">
    <div class="row">
      <div><label>Chave Secreta do App (App Secret), opcional</label>
        <input type="password" name="wa_app_secret" placeholder="<?= setting('wa_app_secret') ? 'Salva (deixe em branco para manter)' : 'Recomendado: valida a assinatura do webhook' ?>" autocomplete="off">
        <div class="help">Fica em Configurações do app → Básico. Com ela, o sistema só aceita notificações realmente vindas da Meta.</div>
        <?php if (setting('wa_app_secret')): ?><label class="check"><input type="checkbox" name="limpar_secret" value="1"> Remover a chave secreta</label><?php endif; ?>
      </div>
      <div><label>Versão da Graph API</label><input type="text" name="graph_version" value="<?= e(setting('graph_version', 'v23.0')) ?>">
        <div class="help">Mantenha a padrão, a menos que a Meta descontinue essa versão.</div></div>
    </div>
    <div class="actions"><button class="btn" type="submit">Salvar</button></div>
  </form>
  <form method="post" style="margin-top:10px">
    <?= csrf_field() ?><input type="hidden" name="op" value="testar">
    <label class="check"><input type="checkbox" name="ajustar_limite" value="1" checked> Ajustar o limite diário do sistema ao limite atual da Meta</label>
    <button class="btn sec" type="submit">Testar conexão</button>
  </form>
</div>

<div class="card" id="webhook">
  <div class="section-title"><span class="num">2</span><h2>Webhook (status de entrega e respostas)</h2></div>
  <p class="small muted">No app da Meta: WhatsApp → <strong>Configuração</strong> → Webhook → Editar. Cole os dados abaixo, clique em "Verificar e salvar" e depois <strong>assine o campo <code>messages</code></strong>.</p>
  <dl class="kv">
    <dt>URL de retorno</dt><dd><code><?= e($webhookUrl) ?></code></dd>
    <dt>Token de verificação</dt><dd><code><?= e(setting('webhook_verify_token', '')) ?></code></dd>
  </dl>
  <?php if (!is_https()): ?><div class="alert aviso" style="margin-top:12px">Você está acessando sem HTTPS. A Meta exige https. Ative o SSL do domínio na Hostinger.</div><?php endif; ?>
  <?php
    $whUlt = setting('webhook_ultimo');
    $whMsg = setting('webhook_ultima_mensagem');
    $whFalha = setting('webhook_assinatura_falha');
  ?>
  <h2 style="margin-top:20px">Diagnóstico</h2>
  <dl class="kv small">
    <dt>Último aviso da Meta</dt><dd><?= $whUlt ? e(fmt_dt($whUlt)) . ' <span class="muted">(' . e(setting('webhook_ultimo_tipo', '')) . ')</span>' : '<span class="badge vermelho">nenhum recebido ainda</span>' ?></dd>
    <dt>Última resposta de contato</dt><dd><?= $whMsg ? e(fmt_dt($whMsg)) : '<span class="muted">nenhuma ainda</span>' ?></dd>
  </dl>
  <?php if ($whFalha && (!$whUlt || strtotime($whFalha) >= strtotime($whUlt))): ?>
    <div class="alert erro" style="margin-top:12px"><span class="alert-ico"><?= icon('alert') ?></span><div>
      A Meta está enviando avisos, mas o painel recusou por <strong>assinatura inválida</strong> (último em <?= e(fmt_dt($whFalha)) ?>).
      Isso acontece quando a <strong>Chave Secreta do App</strong> salva em "1. Conexão" é de outro app. Cole a chave do app atual
      (Configurações do app → Básico) ou marque "Remover a chave secreta".</div></div>
  <?php elseif (!$whUlt): ?>
    <div class="alert aviso" style="margin-top:12px"><span class="alert-ico"><?= icon('alert') ?></span><div>
      Nenhum aviso chegou ainda. Confira: (1) URL e token acima colados no webhook <strong>do app atual</strong> na Meta;
      (2) o campo <code>messages</code> assinado; (3) clique em <strong>Conectar a conta ao webhook</strong> abaixo.</div></div>
  <?php endif; ?>
  <div class="actions">
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="op" value="inscrever">
      <button class="btn sm" type="submit">Conectar a conta ao webhook</button></form>
  </div>
  <form method="post" data-confirm="Gerar um novo token? Você precisará atualizá-lo na Meta." style="margin-top:12px">
    <?= csrf_field() ?><input type="hidden" name="op" value="novo_verify"><button class="btn sec sm" type="submit">Gerar novo token</button></form>
</div>

<div class="card" id="cron">
  <div class="section-title"><span class="num">3</span><h2>Cron Job (envio automático)</h2></div>
  <p class="small">Na Hostinger: <strong>hPanel → Avançado → Cron Jobs</strong> → tipo <strong>PHP</strong> → no campo do comando, informe o caminho abaixo → frequência <strong>a cada minuto</strong> (* * * * *).</p>
  <dl class="kv">
    <dt>Caminho do script</dt><dd><code><?= e($cronPath) ?></code></dd>
    <dt>Alternativa (URL)</dt><dd><code><?= e($cronUrl) ?></code></dd>
    <dt>Última execução</dt><dd><?= $cronUltima ? e(fmt_dt($cronUltima)) . ((time() - strtotime($cronUltima)) > 300 ? ' <span class="badge vermelho">atrasado</span>' : ' <span class="badge verde">ok</span>') : '<span class="badge vermelho">nunca rodou</span>' ?></dd>
  </dl>
  <p class="help">Se o hPanel pedir só o caminho relativo, use algo como <code>domains/SEUDOMINIO/public_html/cron/enviar.php</code>. A URL alternativa serve para serviços externos de cron. Mantenha a chave em segredo.</p>
  <?php
    $imediato = function_exists('litespeed_finish_request') || function_exists('fastcgi_finish_request');
    $loteMin = (int)setting('lote_por_minuto', '30');
    $pend = (int)q("SELECT COUNT(*) FROM campanha_mensagens m JOIN campanhas c ON c.id = m.campanha_id WHERE m.status = 'pendente' AND c.status = 'enviando'")->fetchColumn();
    $env1 = (int)q('SELECT COUNT(*) FROM campanha_mensagens WHERE enviado_em >= (NOW() - INTERVAL 60 SECOND)')->fetchColumn();
  ?>
  <h2 style="margin-top:20px">Diagnóstico do envio</h2>
  <dl class="kv small">
    <dt>Envio imediato ao iniciar</dt><dd><?= $imediato ? '<span class="badge verde">ativo</span> o 1º lote sai no mesmo instante em que você confirma' : '<span class="badge amarelo">indisponível</span> o envio começa na próxima execução do Cron (até 1 min)' ?></dd>
    <dt>Ritmo configurado</dt><dd>até <?= nf($loteMin) ?> mensagens por minuto <span class="muted">(ajuste em "4. Regras de envio")</span></dd>
    <dt>Enviadas no último minuto</dt><dd><?= nf($env1) ?></dd>
    <dt>Na fila agora</dt><dd><?= nf($pend) ?></dd>
    <dt>Servidor PHP</dt><dd><?= e(PHP_SAPI) ?> · PHP <?= e(PHP_VERSION) ?></dd>
  </dl>
  <div class="actions" style="margin-top:12px">
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="op" value="rodar_fila"><button class="btn sm" type="submit">Executar a fila agora</button></form>
    <form method="post" class="inline" data-confirm="Gerar nova chave do Cron?"><?= csrf_field() ?><input type="hidden" name="op" value="nova_chave_cron"><button class="btn sec sm" type="submit">Gerar nova chave</button></form>
  </div>
</div>

<div class="card">
  <div class="section-title"><span class="num">4</span><h2>Regras de envio</h2></div>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="op" value="envio">
    <div class="row">
      <div><label>Limite de contatos únicos a cada 24h</label><input type="number" name="limite_diario" min="0" value="<?= e(setting('limite_diario', '250')) ?>">
        <div class="help">Use o limite da sua conta na Meta: 250 (inicial), 2.000, 10.000, 100.000. 0 = sem limite.</div></div>
      <div><label>Mensagens por minuto (lote do Cron)</label><input type="number" name="lote_por_minuto" min="1" max="500" value="<?= e(setting('lote_por_minuto', '30')) ?>">
        <div class="help">Em hospedagem compartilhada, 30 a 60 é o recomendado.</div></div>
      <div><label>Intervalo entre mensagens (ms)</label><input type="number" name="intervalo_ms" min="0" max="5000" value="<?= e(setting('intervalo_ms', '300')) ?>"></div>
    </div>
    <label>Não reenviar o mesmo template ao mesmo número por (horas)</label>
    <input type="number" name="bloquear_repetido_horas" min="0" max="720" value="<?= e(setting('bloquear_repetido_horas', '24')) ?>" style="max-width:180px">
    <div class="help">Números repetidos dentro da mesma campanha <strong>sempre</strong> recebem uma vez só (inclusive com e sem o 9). Aqui você também evita que alguém receba o mesmo template de novo em outra campanha dentro desse prazo. 0 = só dentro da mesma campanha.</div>
    <label>Palavras de descadastro</label>
    <input type="text" name="palavras_optout" value="<?= e(setting('palavras_optout', 'PARAR,SAIR,STOP,CANCELAR,DESCADASTRAR')) ?>">
    <div class="help">Separadas por vírgula. Se o contato responder exatamente uma delas, ele sai das campanhas.</div>
    <label>Resposta automática ao descadastro (opcional)</label>
    <textarea name="optout_resposta"><?= e(setting('optout_resposta', '')) ?></textarea>
    <div class="actions"><button class="btn" type="submit">Salvar regras</button></div>
  </form>
</div>

<div class="card" id="privacidade">
  <div class="section-title"><span class="num">P</span><h2>Política de privacidade</h2></div>
  <p class="small muted">Página pública exigida pela Meta para publicar o app. Cole esta URL em <strong>Configurações do app → Básico → URL da Política de Privacidade</strong>
    (e também em "URL de instruções de exclusão de dados", se pedir):</p>
  <dl class="kv">
    <dt>Política de privacidade</dt><dd><code><?= e(base_url() . '/privacidade.php') ?></code> <a class="small" href="privacidade.php" target="_blank">abrir</a></dd>
    <dt>Exclusão de dados</dt><dd><code><?= e(base_url() . '/privacidade.php#exclusao') ?></code></dd>
  </dl>
  <form method="post" style="margin-top:8px">
    <?= csrf_field() ?><input type="hidden" name="op" value="privacidade">
    <div class="row">
      <div><label>Nome da empresa</label><input type="text" name="priv_empresa" value="<?= e(setting('priv_empresa', 'ES Concursos')) ?>"></div>
      <div><label>CNPJ ou CPF (opcional)</label><input type="text" name="priv_documento" value="<?= e(setting('priv_documento', '')) ?>"></div>
      <div><label>E-mail de contato</label><input type="text" name="priv_email" value="<?= e(setting('priv_email', '')) ?>" placeholder="contato@seudominio.com.br"></div>
      <div><label>Site (opcional)</label><input type="text" name="priv_site" value="<?= e(setting('priv_site', '')) ?>" placeholder="https://..."></div>
    </div>
    <div class="actions"><button class="btn sec" type="submit">Salvar dados da política</button></div>
  </form>
</div>

<div class="card" id="campos">
  <div class="section-title"><span class="num">5</span><h2>Campos dos contatos</h2></div>
  <p class="small muted">Cada contato tem <?= CAMPOS_TOTAL ?> campos livres para usar como variáveis nas campanhas. Dê um nome para os que você usa:
    ele aparece no cadastro, vira o título da coluna na importação/exportação e ganha uma variável própria (ex.: "Cargo" → <code>{cargo}</code>).
    As variáveis padrão (<code>{campo1}</code> … <code>{campo<?= CAMPOS_TOTAL ?>}</code>) continuam funcionando.</p>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="op" value="campos">
    <div class="campos-grid">
      <?php for ($i = 1; $i <= CAMPOS_TOTAL; $i++): $sl = campo_slug($i); ?>
        <div>
          <label>Campo <?= $i ?> <span class="var-tag"><?= e('{' . ($sl ?? 'campo' . $i) . '}') ?></span></label>
          <input type="text" name="rotulo_<?= $i ?>" maxlength="40" value="<?= e(setting('campo_rotulo_' . $i, '')) ?>" placeholder="<?= e(['Ex.: Cargo', 'Ex.: Modalidade', 'Ex.: Material', 'Ex.: Grupo', 'Ex.: Link do grupo', 'Ex.: Cidade', 'Ex.: Cupom', 'Ex.: Vencimento', 'Ex.: Valor', 'Ex.: Observação'][$i - 1] ?? '') ?>">
        </div>
      <?php endfor; ?>
    </div>
    <div class="actions"><button class="btn" type="submit">Salvar nomes</button></div>
  </form>
</div>

<div class="card">
  <div class="section-title"><span class="num">6</span><h2>Teste rápido</h2></div>
  <p class="small muted">Envia o template padrão <code>hello_world</code> da Meta. Com o número de teste da Meta, o destino precisa estar cadastrado na lista de destinatários do app.</p>
  <form method="post" class="toolbar">
    <?= csrf_field() ?><input type="hidden" name="op" value="teste_hello">
    <div class="grow"><input type="text" name="telefone" placeholder="Seu WhatsApp com DDD" required></div>
    <button class="btn sec" type="submit">Enviar hello_world</button>
  </form>
</div>
<?php page_footer();
