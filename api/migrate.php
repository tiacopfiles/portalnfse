<?php
require_once __DIR__ . '/../includes/helpers.php';

// Migracao idempotente: adiciona colunas que faltam em nfse_emissoes.
// Seguro rodar varias vezes. GET /api/migrate.php

$pdo = getDB();
$feitos = array();

// 1) Cria as tabelas base (nfse_emissoes, nfse_ibge_cache) se ainda nao existem.
try {
    $sql = file_get_contents(__DIR__ . '/../sql/setup.sql');
    $stmts = array_filter(array_map('trim', explode(';', $sql)));
    foreach ($stmts as $stmt) {
        if ($stmt !== '') $pdo->exec($stmt);
    }
    $feitos[] = "setup.sql executado (tabelas base)";
} catch (Exception $e) {
    $feitos[] = "ERRO setup.sql: " . $e->getMessage();
}

function colunaExiste($pdo, $tabela, $coluna) {
    $st = $pdo->prepare("SHOW COLUMNS FROM `$tabela` LIKE ?");
    $st->execute(array($coluna));
    return $st->rowCount() > 0;
}

$colunas = array(
    'focus_ref'   => "ADD COLUMN `focus_ref` VARCHAR(100) DEFAULT NULL AFTER `ref`",
    'emitente'    => "ADD COLUMN `emitente` VARCHAR(20) DEFAULT NULL COMMENT 'ACOP / GLOBAL' AFTER `empresa`",
    'competencia' => "ADD COLUMN `competencia` VARCHAR(7) DEFAULT NULL AFTER `emitente`",
    'id_relatorio'=> "ADD COLUMN `id_relatorio` INT NULL",
    'id_empresa'  => "ADD COLUMN `id_empresa` INT NULL",
    'valor_total' => "ADD COLUMN `valor_total` DECIMAL(10,2) NULL",
    'rascunho_json' => "ADD COLUMN `rascunho_json` MEDIUMTEXT NULL AFTER `status`",
    'rascunho_salvo_em' => "ADD COLUMN `rascunho_salvo_em` DATETIME NULL AFTER `rascunho_json`",
    'tentativa' => "ADD COLUMN `tentativa` INT NOT NULL DEFAULT 1 AFTER `focus_status`",
    'reemitido_de_cancelada_id' => "ADD COLUMN `reemitido_de_cancelada_id` BIGINT NULL AFTER `tentativa`",
    'cancelamento_justificativa' => "ADD COLUMN `cancelamento_justificativa` VARCHAR(255) NULL AFTER `reemitido_de_cancelada_id`",
    'cancelada_em' => "ADD COLUMN `cancelada_em` DATETIME NULL AFTER `cancelamento_justificativa`",
);

foreach ($colunas as $col => $ddl) {
    if (!colunaExiste($pdo, 'nfse_emissoes', $col)) {
        try {
            $pdo->exec("ALTER TABLE `nfse_emissoes` $ddl");
            $feitos[] = "coluna '$col' adicionada";
        } catch (Exception $e) {
            $feitos[] = "ERRO ao adicionar '$col': " . $e->getMessage();
        }
    } else {
        $feitos[] = "coluna '$col' ja existe";
    }
}

// Toda tentativa antiga passa a ter uma chave Focus explicita. Isso nao envia,
// cancela ou reemite nota; apenas consolida a chave de idempotencia local.
try {
    $pdo->exec("UPDATE nfse_emissoes SET focus_ref = ref WHERE focus_ref IS NULL OR focus_ref = ''");
    $feitos[] = "focus_ref das emissoes antigas normalizada";
} catch (Exception $e) {
    $feitos[] = "ERRO ao normalizar focus_ref: " . $e->getMessage();
}

// Preserva eventuais cancelamentos que ja existiam antes desta funcionalidade.
try {
    $pdo->exec("
        INSERT INTO nfse_canceladas
            (nfse_emissao_id, ref, focus_ref, id_relatorio, id_empresa, empresa,
             emitente, competencia, valor_total, numero_nfse, url_pdf, url_xml,
             rascunho_json, payload_json, focus_status,
             cancelamento_justificativa, emitida_em, cancelada_em)
        SELECT id, ref, COALESCE(NULLIF(focus_ref, ''), ref), id_relatorio,
               COALESCE(id_empresa, 0), empresa, emitente, competencia, valor_total,
               numero_nfse, url_pdf, url_xml, rascunho_json, payload_json,
               focus_status, cancelamento_justificativa, criado_em,
               COALESCE(cancelada_em, atualizado_em, NOW())
        FROM nfse_emissoes
        WHERE status = 'cancelada'
        ON DUPLICATE KEY UPDATE
            cancelamento_justificativa = COALESCE(
                nfse_canceladas.cancelamento_justificativa,
                VALUES(cancelamento_justificativa)
            )
    ");
    $feitos[] = "historico anterior de canceladas preservado";
} catch (Exception $e) {
    $feitos[] = "ERRO ao preservar canceladas antigas: " . $e->getMessage();
}

// Tabela de cache dos totais por relatorio (performance da listagem)
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `nfse_relatorio_total` (
            `id_relatorio` INT NOT NULL PRIMARY KEY,
            `valor_total`  DECIMAL(12,2) NOT NULL DEFAULT 0,
            `calculado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8
    ");
    $feitos[] = "tabela nfse_relatorio_total ok";
} catch (Exception $e) {
    $feitos[] = "ERRO nfse_relatorio_total: " . $e->getMessage();
}

jsonResponse(array('ok' => true, 'resultado' => $feitos));
