<?php
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        // Mantém NOW() do MySQL no mesmo fuso do PHP
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute(array_values($params));
    return $st;
}

function setting(string $key, ?string $default = null): ?string
{
    if (!isset($GLOBALS['__settings'])) {
        $GLOBALS['__settings'] = [];
        foreach (q('SELECT chave, valor FROM configuracoes')->fetchAll() as $r) {
            $GLOBALS['__settings'][$r['chave']] = $r['valor'];
        }
    }
    $v = $GLOBALS['__settings'][$key] ?? null;
    return ($v === null || $v === '') ? $default : $v;
}

function setting_set(string $key, ?string $value): void
{
    q('INSERT INTO configuracoes (chave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)', [$key, $value]);
    unset($GLOBALS['__settings']);
}

/** Versão atual da estrutura do banco. Aumente ao incluir uma nova migração abaixo. */
const DB_VERSAO = 6;

/**
 * Aplica alterações de banco pendentes (para quem já tinha o sistema instalado).
 * Roda uma vez por versão; erros de "coluna/tabela já existe" são ignorados.
 */
function migrate(): void
{
    $atual = (int)setting('db_versao', '1');
    if ($atual >= DB_VERSAO) {
        return;
    }
    $migracoes = [
        2 => [
            "ALTER TABLE campanhas ADD COLUMN excluir_tag VARCHAR(100) NULL AFTER filtro_tag",
            "ALTER TABLE contatos ADD COLUMN notas TEXT NULL AFTER campo3",
            "CREATE TABLE IF NOT EXISTS respostas_rapidas (
               id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
               atalho VARCHAR(40) NOT NULL,
               texto TEXT NOT NULL,
               criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ],
        3 => [
            "ALTER TABLE contatos ADD COLUMN campo4 VARCHAR(255) NULL AFTER campo3",
            "ALTER TABLE contatos ADD COLUMN campo5 VARCHAR(255) NULL AFTER campo4",
            "ALTER TABLE contatos ADD COLUMN campo6 VARCHAR(255) NULL AFTER campo5",
            "ALTER TABLE contatos ADD COLUMN campo7 VARCHAR(255) NULL AFTER campo6",
            "ALTER TABLE contatos ADD COLUMN campo8 VARCHAR(255) NULL AFTER campo7",
            "ALTER TABLE contatos ADD COLUMN campo9 VARCHAR(255) NULL AFTER campo8",
            "ALTER TABLE contatos ADD COLUMN campo10 VARCHAR(255) NULL AFTER campo9",
        ],
        4 => [
            "ALTER TABLE campanha_mensagens ADD COLUMN nome VARCHAR(150) NULL AFTER telefone",
            "ALTER TABLE campanha_mensagens ADD COLUMN variaveis TEXT NULL AFTER nome",
            "ALTER TABLE campanha_mensagens ADD COLUMN entregue_em DATETIME NULL AFTER enviado_em",
            "ALTER TABLE campanha_mensagens ADD COLUMN lido_em DATETIME NULL AFTER entregue_em",
            "ALTER TABLE campanha_mensagens ADD COLUMN falhou_em DATETIME NULL AFTER lido_em",
        ],
        5 => [
            "ALTER TABLE conversas ADD COLUMN midia_id VARCHAR(128) NULL AFTER texto",
            "ALTER TABLE conversas ADD COLUMN midia_mime VARCHAR(100) NULL AFTER midia_id",
            "ALTER TABLE conversas ADD COLUMN midia_nome VARCHAR(255) NULL AFTER midia_mime",
            "ALTER TABLE conversas ADD COLUMN midia_arquivo VARCHAR(255) NULL AFTER midia_nome",
            "ALTER TABLE conversas ADD COLUMN midia_tamanho INT UNSIGNED NULL AFTER midia_arquivo",
        ],
        6 => [
            "ALTER TABLE campanha_mensagens ADD INDEX idx_tel (telefone)",
        ],
    ];
    foreach ($migracoes as $v => $sqls) {
        if ($v <= $atual) {
            continue;
        }
        foreach ($sqls as $sql) {
            try {
                db()->exec($sql);
            } catch (PDOException $e) {
                // 1060 = coluna duplicada, 1050 = tabela já existe, 1061 = índice já existe
                if (!in_array((int)($e->errorInfo[1] ?? 0), [1060, 1050, 1061], true)) {
                    throw $e;
                }
            }
        }
        setting_set('db_versao', (string)$v);
    }
}
