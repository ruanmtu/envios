<?php
declare(strict_types=1);

/** Ícones SVG (estilo traço). */
function icon(string $name, int $size = 18): string
{
    $p = [
        'painel' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'contatos' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'campanhas' => '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
        'planilha' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="M3 15h18"/><path d="M9 3v18"/>',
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
        'list' => '<path d="M8 6h13"/><path d="M8 12h13"/><path d="M8 18h13"/><path d="M3 6h.01"/><path d="M3 12h.01"/><path d="M3 18h.01"/>',
        'rocket' => '<path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 0 0-2.91-.09z"/><path d="m12 15-3-3a22 22 0 0 1 2-3.95A12.88 12.88 0 0 1 22 2c0 2.72-.78 7.5-6 11a22.35 22.35 0 0 1-4 2z"/><path d="M9 12H4s.55-3.03 2-4c1.62-1.08 5 0 5 0"/><path d="M12 15v5s3.03-.55 4-2c1.08-1.62 0-5 0-5"/>',
    ][$name] ?? '';
    return '<svg class="ico-svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

function brand_logo(int $size = 36): string
{
    return '<span class="logo" style="width:' . $size . 'px;height:' . $size . 'px"><svg viewBox="0 0 24 24" width="' . (int)($size * 0.58) . '" height="' . (int)($size * 0.58) . '" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/><path d="m9 11 2 2 4-4"/></svg></span>';
}

function es_icone(string $nome, int $tam = 20): string
{
    $p = [
        'inicio'     => '<path d="M3 10l9-7 9 7v10a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/>',
        'livro'      => '<path d="M2 4h7a3 3 0 0 1 3 3v13a2 2 0 0 0-2-2H2zM22 4h-7a3 3 0 0 0-3 3v13a2 2 0 0 1 2-2h8z"/>',
        'grade'      => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'questoes'   => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/>',
        'grafico'    => '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 6-6"/>',
        'pdf'        => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M12 13v5M9.5 15.5L12 18l2.5-2.5"/>',
        'ranking'    => '<path d="M3 17l3-10 6 5 6-5 3 10z"/><path d="M3 21h18"/>',
        'cartao'     => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
        'usuario'    => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'usuarios'   => '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M16 3.5a4 4 0 0 1 0 9M22 21a7 7 0 0 0-4-6.3"/>',
        'video'      => '<rect x="2" y="5" width="15" height="14" rx="2"/><path d="M17 10l5-3v10l-5-3z"/>',
        'carrinho'   => '<circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/><path d="M2.5 3.5h2.6l2.3 11.2a1.6 1.6 0 0 0 1.6 1.3h8.6a1.6 1.6 0 0 0 1.6-1.2L21 7.5H6.1"/>',
        'lapis'      => '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'copiar'     => '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1"/>',
        'link'       => '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
        'lixo'       => '<path d="M4 7h16M9 7V4.5h6V7M6.5 7l1 13h9l1-13"/>',
        'sino'       => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
        'aviso'      => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
        'config'     => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'sair'       => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'menu'       => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'play'       => '<path d="M8 5v14l11-7z" fill="currentColor"/>',
        'check'      => '<path d="M20 6L9 17l-5-5"/>',
        'busca'      => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
        'whatsapp'   => '<path d="M21 11.5a8.4 8.4 0 0 1-12.4 7.4L3 21l2.1-5.5A8.4 8.4 0 1 1 21 11.5z"/>',
        'live'       => '<circle cx="12" cy="12" r="2"/><path d="M16.2 7.8a6 6 0 0 1 0 8.4M7.8 16.2a6 6 0 0 1 0-8.4M19.1 4.9a10 10 0 0 1 0 14.2M4.9 19.1a10 10 0 0 1 0-14.2"/>',
        'certificado'=> '<circle cx="12" cy="9" r="6"/><path d="M8.5 13.9L7 22l5-3 5 3-1.5-8.1"/>',
        'chave'      => '<circle cx="7.5" cy="15.5" r="4.5"/><path d="M10.7 12.3L21 2M17 6l3 3M14 9l2 2"/>',
        'ia'         => '<path d="M12 3l1.8 4.6L18.5 9.4l-4.7 1.8L12 16l-1.8-4.8L5.5 9.4l4.7-1.8z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/>',
        'enviar'     => '<path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4z"/>',
        'relogio'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'alvo'       => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/>',
        'calendario' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'escudo'     => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/>',
        'telefone'   => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.5c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/>',
        'email'      => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="M22 6l-10 7L2 6"/>',
        'local'      => '<path d="M12 22s7-6.2 7-12a7 7 0 0 0-14 0c0 5.8 7 12 7 12z"/><circle cx="12" cy="10" r="2.5"/>',
        'camera'     => '<path d="M4 7h3l2-3h6l2 3h3a1 1 0 0 1 1 1v11a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V8a1 1 0 0 1 1-1z"/><circle cx="12" cy="13" r="4"/>',
        'instagram'  => '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".8" fill="currentColor"/>',
        'seta'       => '<path d="M6 9l6 6 6-6"/>',
        'cadeado'    => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'ajuda'      => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 0 1 4.9.8c0 1.7-2.4 2.2-2.4 3.7M12 17h.01"/>',
        'entrar'     => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3"/>',
        'usuario-mais'=> '<circle cx="10" cy="8" r="4"/><path d="M3 21a7 7 0 0 1 14 0M19 8v6M16 11h6"/>',
        'turma'      => '<circle cx="12" cy="7" r="3"/><circle cx="5" cy="10" r="2.5"/><circle cx="19" cy="10" r="2.5"/><path d="M6 21a6 6 0 0 1 12 0M1 20a4.5 4.5 0 0 1 5.5-4.4M23 20a4.5 4.5 0 0 0-5.5-4.4"/>',
        'caixa'      => '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.5 5.1L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.5-6.9A2 2 0 0 0 16.8 4H7.2a2 2 0 0 0-1.7 1.1z"/>',
        'olho'       => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'seta-esq'   => '<path d="M15 18l-6-6 6-6"/>',
        'seta-dir'   => '<path d="M9 18l6-6-6-6"/>',
        'youtube'    => '<rect x="2" y="5" width="20" height="14" rx="4"/><path d="M10 9.2v5.6l5-2.8z" fill="currentColor"/>',
        'pasta'      => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
        'venda'      => '<path d="M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
    ][$nome] ?? '';
    $tam = max(12, (int)round($tam * 0.92)); // traço fino e um pouco menores
    return '<svg width="' . $tam . '" height="' . $tam . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

/** Itens do menu lateral (mesma estrutura do ES Concursos): [grupo => [[chave, ícone, rótulo, link, bolha?], ...]] */
function menu_lateral_painel(?array $u, int $naoLidas): array
{
    $m = [
        '' => [['painel', 'inicio', 'Visão geral', 'index.php']],
        'Envios' => [
            ['campanhas', 'enviar', 'Campanhas', 'campanhas.php'],
            ['planilha', 'questoes', 'Envio por planilha', 'planilha.php'],
            ['conversas', 'whatsapp', 'Conversas', 'conversas.php', $naoLidas],
        ],
        'Base' => [
            ['contatos', 'usuarios', 'Contatos', 'contatos.php'],
            ['templates', 'pasta', 'Templates', 'templates.php'],
        ],
    ];
    if ($u && $u['perfil'] === 'admin') {
        $m['Sistema'] = [
            ['configuracoes', 'config', 'Configurações', 'configuracoes.php'],
            ['usuarios', 'usuario-mais', 'Usuários', 'usuarios.php'],
            ['logs', 'grafico', 'Logs', 'logs.php'],
        ];
    }
    $m['Conta'] = [['conta', 'usuario', 'Minha conta', 'conta.php']];
    return $m;
}

/** <head> igual ao do ES Concursos (fontes, favicon, folhas de estilo). */
function es_head(string $title, string $extraHead = '', bool $publica = false): void
{
    ?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<link rel="icon" type="image/png" sizes="32x32" href="assets/es/img/favicon-32.png?v=2">
<link rel="icon" type="image/png" sizes="192x192" href="assets/es/img/favicon.png?v=2">
<link rel="shortcut icon" href="favicon.ico?v=2">
<link rel="apple-touch-icon" href="assets/es/img/apple-touch-icon.png?v=2">
<meta name="theme-color" content="#0B1631">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/es/style.css?v=74">
<link rel="stylesheet" href="assets/es/painel-extra.css?v=8">
<?php if (!$publica): ?><link rel="stylesheet" href="assets/style.css?v=<?= e(APP_VERSION) ?>"><?php endif; ?>
<link rel="stylesheet" href="assets/es-ponte.css?v=<?= e(APP_VERSION) ?>">
<script src="assets/es/shell.js?v=<?= e(APP_VERSION) ?>" defer></script>
<script src="assets/es/painel-extra.js?v=1" defer></script>
<?= $extraHead ?>
</head>
<?php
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
    $ehAdmin = $u && $u['perfil'] === 'admin';
    $menu = menu_lateral_painel($u, $naoLidas);
    es_head($title, $extraHead);
    ?>
<body class="site perfil-professor app app-professor">
<a class="pular" href="#conteudo">Pular para o conteúdo</a>
<div class="casca app-prof" data-casca>
  <aside class="lateral" id="menu-lateral" aria-label="Menu principal">
    <a class="lateral-marca" href="index.php" aria-label="<?= e(APP_NAME) ?> – início">
      <img class="lateral-icone" src="assets/es/img/favicon.png?v=2" alt="">
      <img class="lateral-logo" src="assets/es/img/logo.webp?v=3" alt="">
    </a>
    <?php if ($u): ?>
      <a class="lateral-perfil" href="conta.php" title="<?= e($u['nome']) ?>">
        <span class="lateral-perfil-foto lateral-perfil-iniciais" aria-hidden="true"><?= e(iniciais($u['nome'])) ?></span>
        <span class="lateral-perfil-txt"><strong><?= e($u['nome']) ?></strong><small><?= $ehAdmin ? 'Administrador' : 'Operador' ?></small></span>
      </a>
    <?php endif; ?>
    <div class="lateral-busca" role="search">
      <label class="lateral-busca-caixa">
        <span class="lateral-ic"><?= es_icone('busca', 19) ?></span>
        <input type="search" placeholder="Procurar no menu..." aria-label="Procurar no menu" autocomplete="off" spellcheck="false" data-busca-menu>
      </label>
    </div>
    <nav class="lateral-nav">
      <p class="lateral-busca-vazio" data-busca-vazio hidden>Nada encontrado no menu.</p>
      <?php foreach ($menu as $grupo => $itens): ?>
        <?php if ($grupo !== ''): ?><p class="lateral-grupo"><span><?= e($grupo) ?></span></p><?php endif; ?>
        <ul>
          <?php foreach ($itens as $it): [$k, $ic, $rot, $link] = $it; $bolha = (int)($it[4] ?? 0); $on = $k === $active; ?>
            <li><a class="lateral-item <?= $on ? 'ativo' : '' ?>" href="<?= e($link) ?>" <?= $on ? 'aria-current="page"' : '' ?>>
              <span class="lateral-ic"><?= es_icone($ic, 20) ?><?php if ($bolha): ?><span class="lateral-ponto" aria-hidden="true"></span><?php endif; ?></span>
              <span class="lateral-rot"><?= e($rot) ?></span>
              <?php if ($bolha): ?><span class="bolha" aria-label="<?= $bolha ?> novas"><?= $bolha ?></span><?php endif; ?>
            </a></li>
          <?php endforeach; ?>
        </ul>
      <?php endforeach; ?>
    </nav>
    <?php if ($u): ?>
      <a class="lateral-item lateral-sair" href="logout.php?t=<?= e(csrf_token()) ?>"><span class="lateral-ic"><?= es_icone('sair', 20) ?></span><span class="lateral-rot">Sair</span></a>
    <?php endif; ?>
  </aside>
  <div class="lateral-fundo" data-fechar-lateral hidden></div>

  <div class="casca-principal">
    <header class="topo">
      <button type="button" class="topo-menu" aria-label="Abrir menu" aria-expanded="false" aria-controls="menu-lateral" data-abrir-lateral><?= es_icone('menu', 22) ?></button>
      <a class="topo-logo" href="index.php"><img src="assets/es/img/logo.webp?v=3" alt="<?= e(APP_NAME) ?>"></a>
      <span class="topo-area topo-area-professor"><?= es_icone('whatsapp', 15) ?>Disparador WhatsApp</span>
      <div class="topo-direita">
        <a class="topo-acao topo-status <?= $apiOk ? 'ok' : 'off' ?>" href="<?= $ehAdmin ? 'configuracoes.php' : '#' ?>" title="API da Meta <?= $apiOk ? 'conectada' : 'pendente' ?>"><span class="status-ponto" aria-hidden="true"></span><span>API <?= $apiOk ? 'conectada' : 'pendente' ?></span></a>
        <a class="topo-acao topo-status <?= $cronOk ? 'ok' : 'off' ?>" href="<?= $ehAdmin ? 'configuracoes.php#cron' : '#' ?>" title="Envio automático <?= $cronOk ? 'ativo' : 'parado' ?>"><span class="status-ponto" aria-hidden="true"></span><span>Envio <?= $cronOk ? 'ativo' : 'parado' ?></span></a>
        <?php if ($u && ($ls = limite_status())['limite'] > 0): $lsProx = $ls['minutos'][0] ?? null; ?>
        <a class="topo-acao topo-status lim-chip <?= $ls['disponivel'] <= 0 ? 'zero' : 'ok' ?>" href="index.php#limite" title="<?= $lsProx ? e('+' . $lsProx[1] . ' vaga(s) voltam ' . $lsProx[3] . ' às ' . $lsProx[2] . ' (a Meta conta 24h corridas a partir de cada envio)') : 'Todas as vagas do limite de 24h estão livres' ?>"><span class="status-ponto" aria-hidden="true"></span><span><?= $ls['disponivel'] > 0 ? nf($ls['disponivel']) . ' vagas' : 'Volta ' . e($lsProx[2] ?? '') ?></span></a>
        <?php endif; ?>
        <a class="topo-caixa" href="conversas.php" aria-label="Conversas<?= $naoLidas ? ': ' . $naoLidas . ' novas' : '' ?>"><?= es_icone('whatsapp', 20) ?><?php if ($naoLidas): ?><span class="sino-bolha"><?= $naoLidas ?></span><?php endif; ?></a>
        <?php if ($u): ?>
        <details class="menu-drop menu-conta">
          <summary class="conta-botao" aria-label="Menu da conta">
            <span class="avatar avatar-p" aria-hidden="true"><?= e(iniciais($u['nome'])) ?></span>
            <span class="conta-nome"><?= e(explode(' ', trim($u['nome']))[0]) ?></span><span class="menu-seta"><?= es_icone('seta', 15) ?></span>
          </summary>
          <div class="drop drop-direita conta-painel conta-painel-v2">
            <div class="conta-cab">
              <span class="avatar avatar-g avatar-redondo" aria-hidden="true"><?= e(iniciais($u['nome'])) ?></span>
              <span class="conta-cab-txt"><strong><?= e($u['nome']) ?></strong><small><?= e($u['usuario']) ?></small><em class="conta-papel"><?= $ehAdmin ? 'Administrador' : 'Operador' ?></em></span>
            </div>
            <?php
            $itensConta = [['grade', 'Visão geral', 'Indicadores e campanhas', 'index.php'], ['whatsapp', 'Conversas', 'Respostas dos contatos', 'conversas.php'], ['usuario', 'Minha conta', 'Dados e senha', 'conta.php']];
            if ($ehAdmin) {
                $itensConta[] = ['config', 'Configurações', 'API da Meta, webhook e envio', 'configuracoes.php'];
            }
            ?>
            <nav class="conta-itens" aria-label="Conta">
              <?php foreach ($itensConta as [$ic, $rot, $desc, $link]): ?>
                <a href="<?= e($link) ?>"><span class="conta-ic"><?= es_icone($ic, 18) ?></span><span class="conta-txt"><strong><?= e($rot) ?></strong><small><?= e($desc) ?></small></span><span class="conta-seta"><?= es_icone('seta-dir', 16) ?></span></a>
              <?php endforeach; ?>
            </nav>
            <a class="conta-sair" href="logout.php?t=<?= e(csrf_token()) ?>"><?= es_icone('sair', 18) ?>Sair da conta</a>
          </div>
        </details>
        <?php endif; ?>
      </div>
    </header>
    <main id="conteudo" class="app-main app-main-prof">
<?php
    ob_start();
    render_flashes();
}

/** Transforma o primeiro título da página na faixa de título do ES Concursos. */
function es_faixa_titulo(string $html): string
{
    $n = 0;
    $html = preg_replace('/<div class="head">/', '<div class="head cabecalho-pagina">', $html, 1, $n) ?? $html;
    if ($n === 0) {
        $html = preg_replace_callback(
            '/^(\s*(?:<div class="alerta[^"]*"[^>]*>(?:(?!<\/div>).)*<\/div>\s*)*)<h1>(.*?)<\/h1>(\s*<p class="muted small"[^>]*>.*?<\/p>)?/su',
            fn($m) => $m[1] . '<div class="cabecalho-pagina"><div><h1>' . $m[2] . '</h1>' . (isset($m[3]) ? str_replace('class="muted small"', 'class="cab-sub"', $m[3]) : '') . '</div></div>',
            $html,
            1
        ) ?? $html;
    }
    return $html;
}

function page_footer(): void
{
    $conteudo = (string)ob_get_clean();
    echo es_faixa_titulo($conteudo);
    $u = current_user();
    $ehAdmin = $u && $u['perfil'] === 'admin';
    ?>
    </main>
    <?= rodape_es($ehAdmin) ?>
  </div>
</div>
<script src="assets/app.js?v=<?= e(APP_VERSION) ?>"></script>
</body>
</html>
<?php
}

/** Cabeçalho das páginas públicas (login, privacidade), igual ao do ES Concursos. */
function topo_publico_es(string $ativo): void
{
    $empresa = (string)setting('priv_empresa', 'ES Concursos');
    ?>
<a class="pular" href="#conteudo">Pular para o conteúdo</a>
<div class="pagina-publica">
  <header class="topo-publico">
    <div class="topo-publico-linha">
      <a class="topo-publico-logo" href="login.php"><img src="assets/es/img/logo.webp?v=3" alt="<?= e($empresa) ?>"></a>
      <nav class="topo-publico-menu" aria-label="Páginas">
        <a href="login.php" class="<?= $ativo === 'entrar' ? 'ativo' : '' ?>" <?= $ativo === 'entrar' ? 'aria-current="page"' : '' ?>>Disparador WhatsApp</a>
        <a href="privacidade.php" class="<?= $ativo === 'privacidade' ? 'ativo' : '' ?>" <?= $ativo === 'privacidade' ? 'aria-current="page"' : '' ?>>Privacidade</a>
      </nav>
      <nav class="topo-publico-acoes" aria-label="Conta">
        <a class="topo-publico-entrar <?= $ativo === 'entrar' ? 'ativo' : '' ?>" href="<?= current_user() ? 'index.php' : 'login.php' ?>"><?= es_icone('entrar', 18) ?><?= current_user() ? 'Abrir o painel' : 'Entrar' ?></a>
      </nav>
    </div>
  </header>
  <main id="conteudo" class="principal-publico">
<?php
}

/** Rodapé com a mesma estrutura do ES Concursos. */
function rodape_es(bool $ehAdmin = false): string
{
    $cols = [
        'Links rápidos' => [['inicio', 'Visão geral', 'index.php'], ['enviar', 'Campanhas', 'campanhas.php'], ['questoes', 'Envio por planilha', 'planilha.php'], ['whatsapp', 'Conversas', 'conversas.php']],
        'Ferramentas' => array_values(array_filter([['usuarios', 'Contatos', 'contatos.php'], ['pasta', 'Templates', 'templates.php'], $ehAdmin ? ['config', 'Configurações', 'configuracoes.php'] : ['usuario', 'Minha conta', 'conta.php']])),
        'Suporte' => array_values(array_filter([['escudo', 'Política de privacidade', 'privacidade.php'], ['link', 'WhatsApp Manager', 'https://business.facebook.com/wa/manage/home/'], $ehAdmin ? ['grafico', 'Logs do sistema', 'logs.php'] : null])),
    ];
    $doc = (string)setting('priv_documento', '');
    $empresa = (string)setting('priv_empresa', 'ES Concursos');
    ob_start();
    ?>
<footer class="rodape">
  <div class="container rodape-grade rodape-4">
    <div class="rodape-marca">
      <a href="index.php"><img src="assets/es/img/logo.webp?v=3" alt="<?= e($empresa) ?>" class="rodape-logo"></a>
      <p class="rodape-texto">Painel de envio de mensagens pelo WhatsApp do <?= e($empresa) ?>, com a API oficial da Meta.</p>
    </div>
    <?php foreach ($cols as $titulo => $links): ?>
      <nav class="rodape-col" aria-label="<?= e($titulo) ?>">
        <h2><?= e($titulo) ?></h2>
        <?php foreach ($links as [$ic, $rot, $href]): $ext = str_starts_with($href, 'http'); ?>
          <a href="<?= e($href) ?>"<?= $ext ? ' target="_blank" rel="noopener"' : '' ?>><span class="rodape-ic"><?= es_icone($ic, 16) ?></span><?= e($rot) ?></a>
        <?php endforeach; ?>
      </nav>
    <?php endforeach; ?>
  </div>
  <div class="container rodape-base">
    <p>© <?= date('Y') ?> <strong><?= e($empresa) ?></strong>. Todos os direitos reservados.<?= $doc !== '' ? ' CNPJ ' . e($doc) . '.' : '' ?> · <?= e(APP_NAME) ?> v<?= e(APP_VERSION) ?></p>
    <p class="rodape-dev">Desenvolvido por <a href="https://www.instagram.com/ruanmtu_" target="_blank" rel="noopener"><?= e(APP_DEV) ?></a></p>
  </div>
</footer>
<?php
    return (string)ob_get_clean();
}

/** Mantido por compatibilidade: o tema agora é sempre o claro do ES Concursos. */
function theme_boot_js(): string
{
    return "try{document.documentElement.removeAttribute('data-tema');localStorage.removeItem('tema')}catch(e){}";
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
    $map = ['sucesso' => 'alerta-ok', 'erro' => 'alerta-erro', 'aviso' => 'alerta-atencao', 'info' => 'alerta-info'];
    foreach (flashes() as [$type, $msg]) {
        echo '<div class="alerta ' . ($map[$type] ?? 'alerta-info') . ' alerta-flash" role="status"><span>' . nl2br(e($msg)) . '</span></div>';
    }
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
