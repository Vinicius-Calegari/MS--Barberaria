<?php

declare(strict_types=1);

/**
 * Additive, idempotent schema upgrades that the app applies by itself.
 * Production (TiDB) is upgraded on the first request after a deploy, so no
 * one needs to run SQL by hand. Nothing here drops or rewrites existing data.
 */

const MS_SCHEMA_VERSION = 9;

function msSchemaColumnExists(PDO $pdo, string $table, string $column): bool
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
    $st->execute([$table, $column]);
    return (int) $st->fetchColumn() > 0;
}

/** Adds a column if missing. Returns true when it was created now. */
function msSchemaAddColumn(PDO $pdo, string $table, string $column, string $definition): bool
{
    if (msSchemaColumnExists($pdo, $table, $column)) {
        return false;
    }
    try {
        $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        return true;
    } catch (PDOException $e) {
        // Another request may have added it at the same moment.
        if ((int) ($e->errorInfo[1] ?? 0) === 1060) {
            return false;
        }
        throw $e;
    }
}

function msEnsureSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $versao = (int) $pdo->query('SELECT MAX(versao) FROM ms_schema_versao')->fetchColumn();
        if ($versao >= MS_SCHEMA_VERSION) {
            return;
        }
    } catch (PDOException) {
        // Table does not exist yet: run the upgrade below.
    }

    try {
        msUpgradeSchemaTo4($pdo);
        msUpgradeSchemaTo5($pdo);
        msUpgradeSchemaTo6($pdo);
        msUpgradeSchemaTo7($pdo);
        msUpgradeSchemaTo8($pdo);
        msUpgradeSchemaTo9($pdo);
        $pdo->exec('CREATE TABLE IF NOT EXISTS ms_schema_versao (versao INT NOT NULL PRIMARY KEY) ENGINE=InnoDB');
        $pdo->exec('INSERT IGNORE INTO ms_schema_versao (versao) VALUES (' . MS_SCHEMA_VERSION . ')');
    } catch (Throwable $e) {
        error_log('Falha ao atualizar o banco: ' . $e->getMessage());
    }
}

function msUpgradeSchemaTo4(PDO $pdo): void
{
    // Coupons. Usage is counted from bookings and orders, so it never drifts.
    $pdo->exec("CREATE TABLE IF NOT EXISTS ms_cupons (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        codigo VARCHAR(30) NOT NULL,
        tipo ENUM('percentual','valor') NOT NULL DEFAULT 'percentual',
        valor DECIMAL(10,2) NOT NULL,
        aplica_em ENUM('tudo','servicos','loja') NOT NULL DEFAULT 'tudo',
        valido_ate DATE NULL,
        usos_max INT UNSIGNED NULL,
        por_cliente TINYINT(1) NOT NULL DEFAULT 0,
        ativo TINYINT(1) NOT NULL DEFAULT 1,
        criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_ms_cupons_codigo (codigo)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // BarberCoins ledger: the balance is the sum of a client's rows.
    $pdo->exec("CREATE TABLE IF NOT EXISTS ms_barbercoins_mov (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        usuario_id INT NOT NULL,
        quantidade INT NOT NULL,
        origem VARCHAR(20) NOT NULL,
        ref_id BIGINT NULL,
        descricao VARCHAR(160) NOT NULL,
        criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_bc_origem_ref (origem, ref_id),
        INDEX idx_bc_usuario (usuario_id, criado_em),
        CONSTRAINT fk_bc_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS ms_barbercoins_resgates (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        usuario_id INT NOT NULL,
        produto_id INT UNSIGNED NOT NULL,
        nome_snapshot VARCHAR(130) NOT NULL,
        custo INT UNSIGNED NOT NULL,
        status ENUM('pendente','entregue','cancelado') NOT NULL DEFAULT 'pendente',
        criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        finalizado_em DATETIME NULL,
        INDEX idx_bc_resgates_status (status, criado_em),
        CONSTRAINT fk_bc_resgate_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
        CONSTRAINT fk_bc_resgate_produto FOREIGN KEY (produto_id) REFERENCES ms_produtos(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Starting values, all editable in the admin: 1 coin per R$ 10 spent on a
    // service, and an item costs about its price in coins (R$ 50 -> 50 coins).
    if (msSchemaAddColumn($pdo, 'servicos', 'bc_ganho', 'INT UNSIGNED NOT NULL DEFAULT 0')) {
        $pdo->exec('UPDATE servicos SET bc_ganho = FLOOR(preco / 10)');
    }
    if (msSchemaAddColumn($pdo, 'servicos', 'bc_custo', 'INT UNSIGNED NULL')) {
        $pdo->exec('UPDATE servicos SET bc_custo = CEIL(preco)');
    }
    if (msSchemaAddColumn($pdo, 'ms_produtos', 'bc_custo', 'INT UNSIGNED NULL')) {
        $pdo->exec("UPDATE ms_produtos SET bc_custo = CEIL(preco) WHERE categoria NOT LIKE '% · DEMO'");
    }

    msSchemaAddColumn($pdo, 'agendamentos', 'cupom_id', 'INT UNSIGNED NULL');
    msSchemaAddColumn($pdo, 'agendamentos', 'desconto', 'DECIMAL(10,2) NOT NULL DEFAULT 0');
    msSchemaAddColumn($pdo, 'agendamentos', 'bc_pago', 'INT UNSIGNED NOT NULL DEFAULT 0');
    msSchemaAddColumn($pdo, 'ms_pedidos', 'cupom_id', 'INT UNSIGNED NULL');
    msSchemaAddColumn($pdo, 'ms_pedidos', 'desconto', 'DECIMAL(10,2) NOT NULL DEFAULT 0');
}

function msUpgradeSchemaTo5(PDO $pdo): void
{
    // Site settings edited in the admin (address and so on).
    $pdo->exec("CREATE TABLE IF NOT EXISTS ms_config (
        chave VARCHAR(40) NOT NULL PRIMARY KEY,
        valor VARCHAR(255) NOT NULL DEFAULT '',
        atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Photos replaced in the admin. A missing row means "use the original file".
    $pdo->exec("CREATE TABLE IF NOT EXISTS ms_imagens (
        chave VARCHAR(80) NOT NULL PRIMARY KEY,
        imagem MEDIUMBLOB NOT NULL,
        tipo VARCHAR(32) NOT NULL,
        alt VARCHAR(160) NOT NULL DEFAULT '',
        atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function msUpgradeSchemaTo6(PDO $pdo): void
{
    // Hours the barbershop closes on a given date. hora_fim is exclusive:
    // 18 to 19 blocks the 18:00 slot; 9 to 19 is the whole day.
    $pdo->exec("CREATE TABLE IF NOT EXISTS ms_bloqueios (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        data DATE NOT NULL,
        hora_inicio TINYINT UNSIGNED NOT NULL,
        hora_fim TINYINT UNSIGNED NOT NULL,
        motivo VARCHAR(120) NOT NULL DEFAULT '',
        criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_bloqueio_data (data)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function msUpgradeSchemaTo7(PDO $pdo): void
{
    // One row per day, locked while a booking is saved, so two bookings that
    // overlap in time on the same day can never be created at the same moment.
    $pdo->exec("CREATE TABLE IF NOT EXISTS ms_dia_lock (
        data DATE NOT NULL PRIMARY KEY,
        v INT UNSIGNED NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // When the barbershop sent the WhatsApp reminder for a booking.
    msSchemaAddColumn($pdo, 'agendamentos', 'lembrete_em', 'DATETIME NULL');
}

function msUpgradeSchemaTo8(PDO $pdo): void
{
    // Password reset links. Only a SHA-256 of the token is kept, so a leaked
    // copy of the table cannot be used to reset anyone's password.
    $pdo->exec("CREATE TABLE IF NOT EXISTS ms_senha_resets (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        usuario_id INT NOT NULL,
        token_hash CHAR(64) NOT NULL,
        expira_em DATETIME NOT NULL,
        usado_em DATETIME NULL,
        ip VARCHAR(45) NOT NULL DEFAULT '',
        criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_senha_resets_token (token_hash),
        INDEX idx_senha_resets_usuario (usuario_id, criado_em),
        INDEX idx_senha_resets_ip (ip, criado_em)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function msUpgradeSchemaTo9(PDO $pdo): void
{
    // When the automatic e-mail reminder went out (the WhatsApp one in the admin is lembrete_em).
    msSchemaAddColumn($pdo, 'agendamentos', 'email_lembrete_em', 'DATETIME NULL');
}
