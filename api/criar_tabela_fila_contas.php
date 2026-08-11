<?php
require_once __DIR__ . '/../includes/helpers.php';

try {
    $pdo = getDB();
    $pdo->exec("CREATE TABLE IF NOT EXISTS `nfse_contas_receber_fila` (
        `id_nfse_emissao` INT NOT NULL,
        `vencimento` DATE DEFAULT NULL,
        `categoria` VARCHAR(200) DEFAULT NULL,
        `observacao` TEXT DEFAULT NULL,
        `acrescimo` DECIMAL(12,2) NOT NULL DEFAULT 0,
        `desconto` DECIMAL(12,2) NOT NULL DEFAULT 0,
        `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id_nfse_emissao`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Dados editaveis da fila de integracao NFS-e para Contas a Receber'");
    jsonResponse(array('ok' => true, 'mensagem' => 'Tabela nfse_contas_receber_fila criada ou ja existente.'));
} catch (Exception $e) { jsonResponse(array('ok' => false, 'mensagem' => $e->getMessage()), 500); }
