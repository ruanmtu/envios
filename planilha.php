<?php
/**
 * O envio direto por planilha foi desativado (v1.11).
 * Para enviar: importe os contatos com uma tag em Contatos → Importar
 * e crie a campanha escolhendo "Somente tag".
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require_login();
flash('info', 'O envio direto por planilha foi desativado. Importe os contatos com uma tag e depois crie uma campanha para essa tag.');
redirect('contatos.php?acao=importar');
