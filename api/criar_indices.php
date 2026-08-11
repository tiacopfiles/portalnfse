<?php
require_once __DIR__ . '/../includes/helpers.php';

// Cria indices de PERFORMANCE nas tabelas do fechamento (autorizado pelo usuario).
// Idempotente: so cria se o indice ainda nao existir. NAO altera dados nem comportamento.
// GET /api/criar_indices.php

$pdo = getDB();
$result = array();

function indiceExiste($pdo, $tabela, $indice) {
    $st = $pdo->prepare("SHOW INDEX FROM `$tabela` WHERE Key_name = ?");
    $st->execute(array($indice));
    return $st->rowCount() > 0;
}

$indices = array(
    array('tabela' => 'sol_lancamentos',           'nome' => 'idx_nfse_emp_data', 'colunas' => '(`id_empresa`, `data_cadastro`)'),
    array('tabela' => 'sol_detalhes_lancamentos',  'nome' => 'idx_nfse_lanc',     'colunas' => '(`id_lancamento`)'),
    array('tabela' => 'sol_contratos',             'nome' => 'idx_nfse_contrato', 'colunas' => '(`id`)'),
);

foreach ($indices as $ix) {
    try {
        if (indiceExiste($pdo, $ix['tabela'], $ix['nome'])) {
            $result[] = $ix['tabela'] . '.' . $ix['nome'] . ' ja existe';
        } else {
            $pdo->exec("ALTER TABLE `{$ix['tabela']}` ADD INDEX `{$ix['nome']}` {$ix['colunas']}");
            $result[] = $ix['tabela'] . '.' . $ix['nome'] . ' CRIADO';
        }
    } catch (Exception $e) {
        $result[] = 'ERRO em ' . $ix['tabela'] . ': ' . $e->getMessage();
    }
}

jsonResponse(array('ok' => true, 'resultado' => $result));
