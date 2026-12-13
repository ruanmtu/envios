<?php
/**
 * Envio por planilha (.xlsx, .xls, .ods, .csv, .tsv ou .txt), com qualquer modelo de colunas:
 *  1. envia o arquivo e escolhe o template
 *  2. confere o mapeamento coluna → variável (já pré-selecionado)
 *  3. vê o resumo da validação e 3 mensagens de exemplo
 *  4. confirma: cria a campanha e as mensagens entram na fila do Cron
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();

const IMP_DIR = APP_ROOT . '/includes/importacoes';

function imp_path(string $id): string
{
    return IMP_DIR . '/' . preg_replace('/[^a-f0-9]/', '', $id) . '.json';
}

function imp_load(string $id): ?array
{
    $f = imp_path($id);
    if ($id === '' || !is_file($f)) {
        return null;
    }
    $d = json_decode((string)file_get_contents($f), true);
    return is_array($d) && (int)($d['usuario_id'] ?? 0) === (int)$GLOBALS['user']['id'] ? $d : null;
}

function imp_save(string $id, array $d): void
{
    if (!is_dir(IMP_DIR)) {
        @mkdir(IMP_DIR, 0750, true);
    }
    file_put_contents(imp_path($id), json_encode($d, JSON_UNESCAPED_UNICODE));
}

/** Lista as variáveis do template na ordem em que aparecem (cabeçalho, corpo, botões). */
function imp_params(array $f): array
{
    $out = [];
    if (($f['header']['type'] ?? '') === 'text') {
        foreach ($f['header']['params'] as $p) {
            $out[] = ['key' => 'h:' . $p, 'label' => 'Cabeçalho {{' . $p . '}}', 'kind' => 'text', 'name' => $p];
        }
    }
    foreach ($f['body'] as $p) {
        $out[] = ['key' => 'b:' . $p, 'label' => '{{' . $p . '}}', 'kind' => 'text', 'name' => $p];
    }
    foreach ($f['buttons'] as $b) {
        $out[] = ['key' => 'btn:' . $b['index'], 'label' => 'Botão "' . $b['text'] . '" (final do link)', 'kind' => 'button', 'name' => (string)$b['index']];
    }
    return $out;
}

function imp_slug(string $s): string
{
    return trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(strip_accents($s))) ?? '', '_');
}

/** Valor de uma "fonte" para uma linha: primeiro nome formatado, uma coluna ("c:N") ou texto fixo. */
function imp_valor(array $st, array $cells, array $m): string
{
    if ($m['src'] === 'fixo') {
        return trim((string)$m['fixo']);
    }
    if ($m['src'] === 'primeiro_nome') {
        $pn = isset($st['col_primeiro']) && $st['col_primeiro'] !== null ? trim((string)($cells[$st['col_primeiro']] ?? '')) : '';
        $nm = isset($st['col_nome']) && $st['col_nome'] !== null ? trim((string)($cells[$st['col_nome']] ?? '')) : '';
        $base = $pn !== '' ? $pn : (preg_split('/\s+/', $nm)[0] ?? '');
        return primeira_maiuscula($base);
    }
    if (str_starts_with($m['src'], 'c:')) {
        return trim((string)($cells[(int)substr($m['src'], 2)] ?? ''));
    }
    return '';
}

/** Nome legível da fonte, para mensagens e para a tela. */
function imp_fonte_rotulo(array $st, string $src): string
{
    if ($src === 'fixo') {
        return 'texto fixo';
    }
    if ($src === 'primeiro_nome') {
        return 'primeiro nome';
    }
    return 'coluna ' . planilha_col_rotulo($st['headers'], (int)substr($src, 2));
}

/**
 * Mapeamento padrão: variável de nome → primeiro nome; variáveis nomeadas (ex.: {{cargo}}) → coluna
 * de título parecido; as demais, na ordem → "Campo 1…4" e depois as outras colunas, na ordem da planilha.
 */
function imp_default_map(array $params, array $st): array
{
    $headers = $st['headers'];
    $temNome = $st['col_primeiro'] !== null || $st['col_nome'] !== null;
    $identidade = array_filter([$st['col_whats'], $st['col_primeiro'], $st['col_nome']], fn($v) => $v !== null);
    $nomesNome = ['nome', 'name', 'primeiro_nome', 'first_name', 'cliente', 'candidato', 'aluno', 'contato'];
    $map = [];
    $usadas = [];
    $texto = array_values(array_filter($params, fn($p) => $p['kind'] === 'text'));
    $nomeUsado = false;
    foreach ($texto as $p) {
        $n = imp_slug($p['name']);
        if (ctype_digit($n)) {
            continue;
        }
        if (in_array($n, $nomesNome, true) && $temNome && !$nomeUsado) {
            $map[$p['key']] = ['src' => 'primeiro_nome', 'fixo' => ''];
            $nomeUsado = true;
            continue;
        }
        foreach ($headers as $i => $h) {
            $hs = imp_slug((string)$h);
            if ($hs !== '' && !in_array($i, $identidade, true) && !in_array($i, $usadas, true) && ($hs === $n || str_contains($hs, $n))) {
                $map[$p['key']] = ['src' => 'c:' . $i, 'fixo' => ''];
                $usadas[] = $i;
                break;
            }
        }
    }
    // fila de colunas: "Campo 1", "Campo 2"… primeiro; depois as demais, na ordem
    $fila = [];
    for ($k = 1; $k <= 20; $k++) {
        if (isset($st['cols']['campo' . $k]) && !in_array($st['cols']['campo' . $k], $usadas, true)) {
            $fila[] = 'c:' . $st['cols']['campo' . $k];
        }
    }
    if (!$fila) {
        foreach ($headers as $i => $h) {
            if (!in_array($i, $identidade, true) && !in_array($i, $usadas, true)) {
                $fila[] = 'c:' . $i;
            }
        }
    }
    $restantes = array_values(array_filter($texto, fn($p) => !isset($map[$p['key']])));
    // sem variável de nome explícita: com 5+ variáveis (ou mais variáveis que colunas), a 1ª é o nome
    if (!$nomeUsado && $temNome && $restantes && (count($texto) >= 5 || count($restantes) > count($fila))) {
        $map[$restantes[0]['key']] = ['src' => 'primeiro_nome', 'fixo' => ''];
        array_shift($restantes);
    }
    foreach ($restantes as $i => $p) {
        $map[$p['key']] = ['src' => $fila[$i] ?? 'fixo', 'fixo' => ''];
    }
    foreach ($params as $p) {
        if ($p['kind'] === 'button') {
            $map[$p['key']] = ['src' => 'fixo', 'fixo' => ''];
        }
    }
    return $map;
}

/** Valida as linhas com o mapeamento atual. */
function imp_analyze(array $st, array $params): array
{
    $res = ['validas' => [], 'invalidas' => [], 'duplicadas' => [], 'descadastradas' => [], 'erros_mapa' => []];
    $nCols = count($st['headers']);
    if ($st['col_whats'] === null) {
        $res['erros_mapa'][] = 'Escolha qual coluna da planilha tem o número de WhatsApp.';
    }
    foreach ($params as $p) {
        $m = $st['mapa'][$p['key']] ?? ['src' => 'fixo', 'fixo' => ''];
        if ($m['src'] === 'fixo' && trim($m['fixo']) === '') {
            $res['erros_mapa'][] = 'Preencha o texto fixo de ' . $p['label'] . '.';
        } elseif ($m['src'] === 'primeiro_nome' && $st['col_primeiro'] === null && $st['col_nome'] === null) {
            $res['erros_mapa'][] = 'Para usar o primeiro nome em ' . $p['label'] . ', escolha a coluna do nome.';
        } elseif (str_starts_with($m['src'], 'c:') && (int)substr($m['src'], 2) >= $nCols) {
            $res['erros_mapa'][] = 'A coluna escolhida para ' . $p['label'] . ' não existe na planilha.';
        }
    }
    if (in_array($st['header_tipo'] ?? '', ['image', 'video', 'document'], true) && !preg_match('#^https://#i', (string)($st['midia_url'] ?? ''))) {
        $res['erros_mapa'][] = 'Informe o link https:// da mídia do cabeçalho do template.';
    }
    if ($res['erros_mapa'] && $st['col_whats'] === null) {
        return $res;
    }

    $vistos = [];
    foreach ($st['rows'] as [$linha, $cells]) {
        $whats = trim((string)($cells[$st['col_whats']] ?? ''));
        $nome = $st['col_nome'] !== null ? trim((string)($cells[$st['col_nome']] ?? '')) : '';
        $saud = imp_valor($st, $cells, ['src' => 'primeiro_nome', 'fixo' => '']);
        $motivos = [];
        $tel = planilha_phone($whats);
        if ($tel === '') {
            $motivos[] = $whats === '' ? 'WhatsApp vazio' : 'WhatsApp inválido (' . $whats . ')';
        }
        $valores = [];
        foreach ($params as $p) {
            $m = $st['mapa'][$p['key']] ?? ['src' => 'fixo', 'fixo' => ''];
            $v = imp_valor($st, $cells, $m);
            if ($v === '') {
                $motivos[] = 'Variável ' . $p['label'] . ' vazia (' . imp_fonte_rotulo($st, $m['src']) . ')';
            }
            $valores[$p['key']] = $v;
        }
        $item = ['linha' => $linha, 'cells' => $cells, 'whats' => $whats, 'telefone' => $tel, 'saudacao' => $saud, 'nome' => $nome !== '' ? $nome : $saud, 'valores' => $valores];
        if ($motivos) {
            $item['motivo'] = implode('; ', $motivos);
            $res['invalidas'][] = $item;
            continue;
        }
        $dup = false;
        foreach (phone_variants($tel) as $v) {
            if (isset($vistos[$v])) {
                $dup = $vistos[$v];
            }
        }
        if ($dup !== false) {
            $item['motivo'] = 'Telefone duplicado (já aparece na linha ' . $dup . ')';
            $res['duplicadas'][] = $item;
            continue;
        }
        $vistos[$tel] = $linha;
        $res['validas'][] = $item;
    }

    // Lista de descadastro (opt-out)
    if ($res['validas']) {
        $tels = [];
        foreach ($res['validas'] as $it) {
            foreach (phone_variants($it['telefone']) as $v) {
                $tels[] = $v;
            }
        }
        $opt = [];
        foreach (array_chunk(array_unique($tels), 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            foreach (q("SELECT telefone FROM contatos WHERE optout = 1 AND telefone IN ($in)", $chunk)->fetchAll(PDO::FETCH_COLUMN) as $t) {
                $opt[$t] = true;
            }
        }
        if ($opt) {
            $ok = [];
            foreach ($res['validas'] as $it) {
                $fora = false;
                foreach (phone_variants($it['telefone']) as $v) {
                    $fora = $fora || isset($opt[$v]);
                }
                if ($fora) {
                    $it['motivo'] = 'Contato descadastrado (pediu para não receber mensagens)';
                    $res['descadastradas'][] = $it;
                } else {
                    $ok[] = $it;
                }
            }
            $res['validas'] = $ok;
        }
    }
    return $res;
}

function imp_cfg(array $params, array $f, array $st): array
{
    $cfg = ['header' => null, 'body' => [], 'buttons' => [], 'fonte' => 'planilha', 'arquivo' => $st['arquivo'], 'mapa' => $st['mapa']];
    $ht = $f['header']['type'] ?? null;
    if ($ht === 'text') {
        $cfg['header'] = ['type' => 'text', 'params' => array_map(fn($p) => ['name' => $p, 'value' => ''], $f['header']['params'])];
    } elseif ($ht) {
        $cfg['header'] = ['type' => $ht, 'url' => (string)($st['midia_url'] ?? ''), 'filename' => (string)($st['midia_nome'] ?? '')];
    }
    foreach ($f['body'] as $p) {
        $cfg['body'][] = ['name' => $p, 'value' => ''];
    }
    foreach ($f['buttons'] as $b) {
        $cfg['buttons'][] = ['index' => $b['index'], 'value' => ''];
    }
    return $cfg;
}

// =================================================================
$id = preg_replace('/[^a-f0-9]/', '', get('id') ?: post('id')) ?? '';
$st = $id !== '' ? imp_load($id) : null;
if ($id !== '' && !$st) {
    flash('erro', 'Essa importação expirou ou não foi encontrada. Envie a planilha novamente.');
    redirect('planilha.php');
}
$tpl = null;
$fields = null;
$params = [];
if ($st) {
    $tpl = q('SELECT * FROM templates WHERE id = ?', [(int)$st['template_id']])->fetch() ?: null;
    if (!$tpl) {
        flash('erro', 'O template escolhido não está mais disponível. Sincronize os templates e tente de novo.');
        redirect('planilha.php');
    }
    $fields = template_fields(json_decode((string)$tpl['componentes'], true) ?: []);
    $params = imp_params($fields);
}

// ===================== AÇÕES =====================
if (is_post()) {
    csrf_check();
    $op = post('op');

    if ($op === 'analisar') {
        $tplId = (int)post('template_id');
        $t = q("SELECT * FROM templates WHERE id = ? AND status = 'APPROVED'", [$tplId])->fetch();
        $origem = mb_substr(post('optin_origem'), 0, 150);
        $f = $_FILES['arquivo'] ?? null;
        if (!$t) {
            flash('erro', 'Escolha um template aprovado.');
            redirect('planilha.php');
        }
        if (!isset($_POST['confirmo']) || $origem === '') {
            flash('erro', 'Confirme que os contatos autorizaram receber mensagens e informe a origem do opt-in.');
            redirect('planilha.php');
        }
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) {
            flash('erro', 'Selecione o arquivo da planilha (.xlsx, .xls, .ods ou .csv).');
            redirect('planilha.php');
        }
        if ($f['size'] > 15 * 1024 * 1024) {
            flash('erro', 'Arquivo muito grande (máximo 15 MB).');
            redirect('planilha.php');
        }
        @set_time_limit(300);
        try {
            $linhas = planilha_read($f['tmp_name'], (string)$f['name']);
        } catch (Throwable $ex) {
            flash('erro', $ex->getMessage());
            redirect('planilha.php');
        }
        $hdrLinha = planilha_header_row($linhas);
        if ($hdrLinha === null) {
            flash('erro', 'A planilha está vazia.');
            redirect('planilha.php');
        }
        $nCols = 0;
        foreach ($linhas as $n => $cells) {
            if ($n >= $hdrLinha) {
                $nCols = max($nCols, count($cells));
            }
        }
        $nCols = min($nCols, 80);
        $headers = [];
        for ($i = 0; $i < $nCols; $i++) {
            $headers[$i] = trim(preg_replace('/\s+/u', ' ', (string)($linhas[$hdrLinha][$i] ?? '')) ?? '');
        }
        $rows = [];
        foreach ($linhas as $n => $cells) {
            if ($n <= $hdrLinha) {
                continue;
            }
            $vals = [];
            for ($i = 0; $i < $nCols; $i++) {
                $vals[] = trim(preg_replace('/\s+/u', ' ', (string)($cells[$i] ?? '')) ?? '');
            }
            if (implode('', $vals) === '') {
                continue; // linha vazia
            }
            $rows[] = [(int)$n, $vals];
        }
        if (!$rows) {
            flash('erro', 'Não encontrei nenhuma linha de contato abaixo do cabeçalho.');
            redirect('planilha.php');
        }
        $cols = planilha_detect_columns($headers, array_map(fn($r) => $r[1], array_slice($rows, 0, 200)));
        // limpa importações com mais de 1 dia
        foreach (glob(IMP_DIR . '/*.json') ?: [] as $old) {
            if (filemtime($old) < time() - 86400) {
                @unlink($old);
            }
        }
        $fT = template_fields(json_decode((string)$t['componentes'], true) ?: []);
        $novoId = bin2hex(random_bytes(10));
        imp_save($novoId, [
            'usuario_id' => (int)$user['id'],
            'arquivo' => mb_substr((string)$f['name'], 0, 120),
            'template_id' => (int)$t['id'],
            'nome' => mb_substr(post('nome'), 0, 150) ?: 'Planilha ' . date('d/m H:i'),
            'origem' => $origem,
            'cols' => $cols,
            'headers' => $headers,
            'linha_cabecalho' => $hdrLinha,
            'col_whats' => $cols['whatsapp'] ?? null,
            'col_primeiro' => $cols['primeiro_nome'] ?? null,
            'col_nome' => $cols['nome'] ?? null,
            'rows' => $rows,
            'header_tipo' => $fT['header']['type'] ?? null,
            'midia_url' => '',
            'midia_nome' => '',
            'mapa' => [],
        ]);
        $stNovo = imp_load($novoId);
        $stNovo['mapa'] = imp_default_map(imp_params($fT), $stNovo);
        imp_save($novoId, $stNovo);
        redirect('planilha.php?id=' . $novoId);
    }

    if (!$st) {
        redirect('planilha.php');
    }

    if ($op === 'mapear') {
        $nCols = count($st['headers']);
        $colOuNulo = function (string $campo) use ($nCols): ?int {
            $v = post($campo);
            return ($v !== '' && ctype_digit($v) && (int)$v < $nCols) ? (int)$v : null;
        };
        $st['col_whats'] = $colOuNulo('col_whats');
        $st['col_primeiro'] = $colOuNulo('col_primeiro');
        $st['col_nome'] = $colOuNulo('col_nome');
        foreach ($params as $p) {
            $src = post('src_' . md5($p['key']));
            $valido = $src === 'fixo' || $src === 'primeiro_nome' || (str_starts_with($src, 'c:') && ctype_digit(substr($src, 2)) && (int)substr($src, 2) < $nCols);
            $st['mapa'][$p['key']] = [
                'src' => $valido ? $src : 'fixo',
                'fixo' => mb_substr(post('fixo_' . md5($p['key'])), 0, 500),
            ];
        }
        $st['midia_url'] = mb_substr(post('midia_url'), 0, 500);
        $st['midia_nome'] = mb_substr(post('midia_nome'), 0, 120);
        $st['nome'] = mb_substr(post('nome'), 0, 150) ?: $st['nome'];
        imp_save($id, $st);
        flash('sucesso', 'Mapeamento atualizado. Confira o resumo e as mensagens de exemplo.');
        redirect('planilha.php?id=' . $id . '#resumo');
    }

    if ($op === 'confirmar') {
        $res = imp_analyze($st, $params);
        if ($res['erros_mapa']) {
            flash('erro', implode("\n", $res['erros_mapa']));
            redirect('planilha.php?id=' . $id);
        }
        if (!$res['validas']) {
            flash('erro', 'Nenhuma linha válida para enviar.');
            redirect('planilha.php?id=' . $id);
        }
        if (!WhatsApp::fromSettings()->configured()) {
            flash('erro', 'Configure a API da Meta antes de enviar.');
            redirect('planilha.php?id=' . $id);
        }
        @set_time_limit(300);
        $cfg = imp_cfg($params, $fields, $st);
        db()->beginTransaction();
        q("INSERT INTO campanhas (nome, template_id, template_nome, template_idioma, config, status, total, criado_por, criado_em, iniciado_em)
           VALUES (?,?,?,?,?,'enviando',0,?,NOW(),NOW())", [
            $st['nome'], $tpl['id'], $tpl['nome'], $tpl['idioma'],
            json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $user['id'],
        ]);
        $campId = (int)db()->lastInsertId();
        $insContato = db()->prepare("INSERT INTO contatos (nome, telefone, tags, optin, optin_origem, optin_em, criado_em) VALUES (?,?,?,1,?,NOW(),NOW())");
        $insMsg = db()->prepare("INSERT IGNORE INTO campanha_mensagens (campanha_id, contato_id, telefone, nome, variaveis, status, atualizado_em)
                                 VALUES (?,?,?,?,?,'pendente',NOW())");
        $total = 0;
        foreach ($res['validas'] as $it) {
            $nomeContato = $it['nome'] !== '' ? $it['nome'] : $it['saudacao'];
            $nomeContato = $nomeContato !== '' ? $nomeContato : format_phone($it['telefone']);
            $ct = find_contact_by_phone($it['telefone']);
            if ($ct) {
                if ((int)$ct['optout'] === 1) {
                    continue;
                }
                q('UPDATE contatos SET optin = 1, optin_origem = COALESCE(optin_origem, ?), optin_em = COALESCE(optin_em, NOW()),
                   nome = IF(nome = \'\', ?, nome), tags = ? WHERE id = ?',
                    [$st['origem'], $nomeContato, merge_tags((string)$ct['tags'], 'planilha'), $ct['id']]);
                $ctId = (int)$ct['id'];
                $telEnvio = $it['telefone'];
            } else {
                $insContato->execute([mb_substr($nomeContato, 0, 150), $it['telefone'], 'planilha', $st['origem']]);
                $ctId = (int)db()->lastInsertId();
                $telEnvio = $it['telefone'];
            }
            $insMsg->execute([$campId, $ctId, $telEnvio, mb_substr($nomeContato, 0, 150), json_encode($it['valores'], JSON_UNESCAPED_UNICODE)]);
            $total += $insMsg->rowCount();
        }
        $total -= fila_remover_repetidos($campId);
        q('UPDATE campanhas SET total = ? WHERE id = ?', [$total, $campId]);
        db()->commit();
        @unlink(imp_path($id));
        log_event('info', "Envio por planilha \"{$st['nome']}\" ({$st['arquivo']}) iniciado por {$user['usuario']} com $total contatos");
        flash('sucesso', "Envio confirmado para $total contato(s). As primeiras mensagens já estão saindo; o restante segue em lotes, respeitando o limite da sua conta.");
        redirecionar_e_processar('campanha.php?id=' . $campId);
    }

    if ($op === 'descartar') {
        @unlink(imp_path($id));
        flash('info', 'Importação descartada.');
        redirect('planilha.php');
    }
    redirect('planilha.php?id=' . $id);
}

// ===================== PASSO 1: ENVIAR ARQUIVO =====================
if (!$st) {
    $templates = q("SELECT id, nome, idioma, categoria FROM templates WHERE status = 'APPROVED' ORDER BY nome")->fetchAll();
    page_header('Envio por planilha', 'planilha');
    ?>
    <div class="head"><h1>Envio por planilha</h1><a class="btn ghost" href="campanhas.php">← Campanhas</a></div>
    <?php if (!$templates): ?>
      <div class="alert aviso"><span class="alert-ico"><?= icon('alert') ?></span><div>Nenhum template aprovado disponível. Crie o template no WhatsApp Manager e <a href="templates.php">sincronize</a>.</div></div>
    <?php else: ?>
    <div class="card">
      <div class="section-title"><span class="num">1</span><h2>Planilha e modelo de mensagem</h2></div>
      <p class="small muted" style="margin-top:0">Aceita planilhas do <strong>Excel</strong> (.xlsx, .xls), <strong>Google Planilhas / LibreOffice</strong> (.ods) e arquivos de texto <strong>.csv</strong>, .tsv ou .txt (separados por ponto e vírgula, vírgula, tab ou barra).
        Funciona com qualquer modelo: o sistema encontra a linha de títulos e a coluna do WhatsApp sozinho, e na próxima tela você confere qual coluna vai em cada variável.</p>
      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?><input type="hidden" name="op" value="analisar">
        <label>Arquivo da planilha</label>
        <input type="file" name="arquivo" accept=".xlsx,.xlsm,.xls,.ods,.csv,.tsv,.txt" required>
        <div class="row">
          <div><label>Modelo de mensagem (template aprovado)</label>
            <select name="template_id" required>
              <?php foreach ($templates as $t): ?>
                <option value="<?= (int)$t['id'] ?>"><?= e($t['nome']) ?> (<?= e($t['idioma']) ?> · <?= e(strtolower((string)$t['categoria'])) ?>)</option>
              <?php endforeach; ?>
            </select></div>
          <div><label>Nome do envio</label><input type="text" name="nome" placeholder="Ex.: Radar SEDUC – Português" maxlength="150"></div>
        </div>
        <label>Origem do opt-in</label>
        <input type="text" name="optin_origem" value="Consulta ao Radar da Nota de Corte" required maxlength="150">
        <label class="check" style="margin-top:14px"><input type="checkbox" name="confirmo" value="1" required>
          <span>Confirmo que todos os contatos desta planilha autorizaram receber mensagens da minha empresa pelo WhatsApp.</span></label>
        <div class="actions"><button class="btn" type="submit"><?= icon('upload', 16) ?> Analisar planilha</button></div>
      </form>
    </div>
    <?php endif;
    page_footer();
    exit;
}

// ===================== PASSO 2: MAPEAR, CONFERIR E CONFIRMAR =====================
$res = imp_analyze($st, $params);

if (get('baixar')) {
    $titulos = array_map(fn($i) => $st['headers'][$i] !== '' ? $st['headers'][$i] : 'Coluna ' . col_letra($i), array_keys($st['headers']));
    $lista = array_merge($res['invalidas'], $res['duplicadas'], $res['descadastradas']);
    usort($lista, fn($a, $b) => $a['linha'] <=> $b['linha']);
    xlsx_download('linhas-com-problema.xlsx', array_merge(['Linha'], $titulos, ['Motivo']),
        array_map(fn($it) => array_merge([(string)$it['linha']], $it['cells'], [$it['motivo']]), $lista));
}

$totalLinhas = count($st['rows']);
$exemplos = array_slice($res['validas'], 0, 3);
$opColunas = [];
foreach ($st['headers'] as $i => $_) {
    $opColunas['c:' . $i] = planilha_col_rotulo($st['headers'], $i);
}
$amostraCol = function (int $i) use ($st): string {
    foreach ($st['rows'] as [, $cells]) {
        if (trim((string)($cells[$i] ?? '')) !== '') {
            return mb_strimwidth((string)$cells[$i], 0, 28, '…');
        }
    }
    return '';
};
$cfgPrev = imp_cfg($params, $fields, $st);

page_header('Envio por planilha', 'planilha');
?>
<div class="head">
  <h1>Envio por planilha</h1>
  <form method="post" class="inline" data-confirm="Descartar esta importação?"><?= csrf_field() ?><input type="hidden" name="op" value="descartar"><input type="hidden" name="id" value="<?= e($id) ?>">
    <button class="btn ghost" type="submit">Descartar e enviar outra</button></form>
</div>

<div class="card">
  <dl class="kv small">
    <dt>Arquivo</dt><dd><?= e($st['arquivo']) ?></dd>
    <dt>Template</dt><dd><?= e($tpl['nome']) ?> (<?= e($tpl['idioma']) ?>)</dd>
    <dt>Formato</dt><dd><?= e(strtoupper(pathinfo($st['arquivo'], PATHINFO_EXTENSION) ?: 'csv')) ?> · <?= nf(count($st['headers'])) ?> colunas · cabeçalho na linha <?= (int)($st['linha_cabecalho'] ?? 1) ?></dd>
  </dl>
</div>

<form method="post" class="card">
  <?= csrf_field() ?><input type="hidden" name="op" value="mapear"><input type="hidden" name="id" value="<?= e($id) ?>">
  <div class="section-title"><span class="num">2</span><h2>Mapeamento das variáveis</h2></div>
  <p class="small muted" style="margin-top:0">O sistema reconheceu as colunas da sua planilha e já ligou cada variável do modelo. Confira e troque se precisar: qualquer coluna pode ser usada.</p>
  <label>Nome do envio</label>
  <input type="text" name="nome" value="<?= e($st['nome']) ?>" maxlength="150">
  <div class="row">
    <div><label>Coluna do WhatsApp (destino) *</label>
      <select name="col_whats">
        <option value="">Escolha a coluna…</option>
        <?php foreach ($st['headers'] as $i => $_): ?><option value="<?= $i ?>" <?= $st['col_whats'] === $i ? 'selected' : '' ?>><?= e(planilha_col_rotulo($st['headers'], $i)) ?><?= ($a = $amostraCol($i)) !== '' ? ' — ex.: ' . e($a) : '' ?></option><?php endforeach; ?>
      </select></div>
    <div><label>Coluna do primeiro nome</label>
      <select name="col_primeiro">
        <option value="">Não tem</option>
        <?php foreach ($st['headers'] as $i => $_): ?><option value="<?= $i ?>" <?= $st['col_primeiro'] === $i ? 'selected' : '' ?>><?= e(planilha_col_rotulo($st['headers'], $i)) ?><?= ($a = $amostraCol($i)) !== '' ? ' — ex.: ' . e($a) : '' ?></option><?php endforeach; ?>
      </select></div>
    <div><label>Coluna do nome completo</label>
      <select name="col_nome">
        <option value="">Não tem</option>
        <?php foreach ($st['headers'] as $i => $_): ?><option value="<?= $i ?>" <?= $st['col_nome'] === $i ? 'selected' : '' ?>><?= e(planilha_col_rotulo($st['headers'], $i)) ?><?= ($a = $amostraCol($i)) !== '' ? ' — ex.: ' . e($a) : '' ?></option><?php endforeach; ?>
      </select></div>
  </div>
  <div class="table-wrap" style="margin-top:12px"><table>
    <tr><th>Variável do modelo</th><th>Preencher com</th><th>Texto fixo</th></tr>
    <?php foreach ($params as $p): $m = $st['mapa'][$p['key']] ?? ['src' => 'fixo', 'fixo' => '']; $h = md5($p['key']); ?>
      <tr>
        <td><strong><?= e($p['label']) ?></strong></td>
        <td><select name="src_<?= $h ?>" data-fixo="fixo_<?= $h ?>" class="src-sel">
          <option value="primeiro_nome" <?= $m['src'] === 'primeiro_nome' ? 'selected' : '' ?>>Primeiro nome (formatado)</option>
          <optgroup label="Colunas da planilha">
            <?php foreach ($opColunas as $k => $lbl): ?>
              <option value="<?= $k ?>" <?= $m['src'] === $k ? 'selected' : '' ?>><?= e($lbl) ?><?= ($a = $amostraCol((int)substr($k, 2))) !== '' ? ' — ex.: ' . e($a) : '' ?></option>
            <?php endforeach; ?>
          </optgroup>
          <option value="fixo" <?= $m['src'] === 'fixo' ? 'selected' : '' ?>>Texto fixo (igual para todos)</option>
        </select></td>
        <td><input type="text" name="fixo_<?= $h ?>" id="fixo_<?= $h ?>" value="<?= e($m['fixo']) ?>" placeholder="<?= $p['kind'] === 'button' ? 'Final do link do botão' : 'Só se escolher "Texto fixo"' ?>"></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$params): ?><tr><td colspan="3" class="muted">Este modelo não tem variáveis: todos recebem o mesmo texto.</td></tr><?php endif; ?>
  </table></div>
  <?php if (in_array($st['header_tipo'] ?? '', ['image', 'video', 'document'], true)): ?>
    <div class="row">
      <div><label>Link da mídia do cabeçalho (https)</label><input type="url" name="midia_url" value="<?= e($st['midia_url']) ?>" placeholder="https://..."></div>
      <?php if ($st['header_tipo'] === 'document'): ?><div><label>Nome do arquivo exibido</label><input type="text" name="midia_nome" value="<?= e($st['midia_nome']) ?>"></div><?php endif; ?>
    </div>
  <?php endif; ?>
  <p class="help">"Primeiro nome (formatado)" usa a coluna do primeiro nome com só a primeira letra maiúscula; se ela estiver vazia, usa a 1ª palavra do nome completo.</p>
  <div class="actions"><button class="btn sec" type="submit"><?= icon('refresh', 15) ?> Aplicar e revalidar</button></div>
</form>

<div class="card" id="resumo">
  <div class="section-title"><span class="num">3</span><h2>Resumo da validação</h2></div>
  <?php foreach ($res['erros_mapa'] as $em): ?>
    <div class="alert erro"><span class="alert-ico"><?= icon('alert') ?></span><div><?= e($em) ?></div></div>
  <?php endforeach; ?>
  <div class="grid" style="margin-bottom:12px">
    <div class="stat"><div class="n"><?= nf($totalLinhas) ?></div><div class="l">Linhas na planilha</div></div>
    <div class="stat"><div class="n" style="color:var(--primary-600)"><?= nf(count($res['validas'])) ?></div><div class="l">Válidas (serão enviadas)</div></div>
    <div class="stat c4"><div class="n"><?= nf(count($res['invalidas'])) ?></div><div class="l">Inválidas</div></div>
    <div class="stat c2"><div class="n"><?= nf(count($res['duplicadas'])) ?></div><div class="l">Duplicadas removidas</div></div>
    <div class="stat c3"><div class="n"><?= nf(count($res['descadastradas'])) ?></div><div class="l">Descadastradas</div></div>
  </div>

  <?php $problemas = array_merge($res['invalidas'], $res['duplicadas'], $res['descadastradas']); usort($problemas, fn($a, $b) => $a['linha'] <=> $b['linha']); ?>
  <?php if ($problemas): ?>
    <div class="head" style="margin:6px 0 8px"><h2 style="margin:0">Linhas que ficaram de fora</h2>
      <a class="btn sec sm" href="planilha.php?id=<?= e($id) ?>&baixar=1"><?= icon('download', 15) ?> Baixar lista (Excel)</a></div>
    <div class="table-wrap"><table>
      <tr><th>Linha</th><th>WhatsApp</th><th>Nome</th><th>Motivo</th></tr>
      <?php foreach (array_slice($problemas, 0, 50) as $it): ?>
        <tr><td><?= (int)$it['linha'] ?></td><td class="nowrap"><?= e($it['whats']) ?></td><td><?= e($it['nome']) ?></td><td class="small"><?= e($it['motivo']) ?></td></tr>
      <?php endforeach; ?>
    </table></div>
    <?php if (count($problemas) > 50): ?><p class="help">Mostrando 50 de <?= nf(count($problemas)) ?>. Baixe a lista completa.</p><?php endif; ?>
  <?php endif; ?>
</div>

<div class="card">
  <div class="section-title"><span class="num">4</span><h2>Como cada contato vai receber</h2></div>
  <?php if (!$exemplos): ?>
    <p class="muted">Nenhuma linha válida para mostrar.</p>
  <?php else: ?>
    <div class="exemplos">
      <?php foreach ($exemplos as $ex): ?>
        <div>
          <div class="small muted" style="margin-bottom:6px">Linha <?= (int)$ex['linha'] ?> · <strong>+<?= e($ex['telefone']) ?></strong></div>
          <div class="wa-bg"><div class="preview"><?= wa_format_html(preview_message($fields, $cfgPrev, ['nome' => $ex['saudacao'], 'telefone' => $ex['telefone']], $ex['valores'])) ?></div></div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<div class="card">
  <div class="section-title"><span class="num">5</span><h2>Confirmar envio</h2></div>
  <?php $limite = (int)setting('limite_diario', '250'); $nv = count($res['validas']); ?>
  <p style="margin-top:0">Serão enviadas <strong><?= nf($nv) ?></strong> mensagem(ns) com o modelo <strong><?= e($tpl['nome']) ?></strong>.
    O envio acontece em lotes pelo envio automático<?= $limite > 0 ? ', com até ' . nf($limite) . ' contatos a cada 24h' : '' ?>; erros temporários são tentados de novo sozinhos.</p>
  <?php if ($limite > 0 && $nv > 0): $lsP = limite_status(); $prevP = limite_previsao($nv); ?>
    <p class="help"><?= icon('zap', 14) ?> Vagas livres agora: <strong><?= nf($lsP['disponivel']) ?> de <?= nf($limite) ?></strong><?= $prevP ? ' · previsão de término: <strong>' . e(quando($prevP)) . '</strong>' : '' ?><?= $nv > $lsP['disponivel'] ? '. O que passar das vagas livres espera na fila e sai sozinho conforme elas voltam (24h corridas após cada envio).' : '.' ?></p>
  <?php endif; ?>
  <form method="post" data-confirm="Confirmar o envio para <?= $nv ?> contato(s)? Cada mensagem é cobrada pela Meta.">
    <?= csrf_field() ?><input type="hidden" name="op" value="confirmar"><input type="hidden" name="id" value="<?= e($id) ?>">
    <button class="btn" type="submit" <?= ($nv === 0 || $res['erros_mapa']) ? 'disabled' : '' ?>><?= icon('campanhas', 16) ?> Confirmar e iniciar envio (<?= nf($nv) ?>)</button>
  </form>
</div>

<script>
document.querySelectorAll('.src-sel').forEach(function (s) {
  function upd() { var i = document.getElementById(s.dataset.fixo); if (i) { i.disabled = s.value !== 'fixo'; i.style.opacity = s.value === 'fixo' ? 1 : .45; } }
  s.addEventListener('change', upd); upd();
});
</script>
<?php page_footer();
