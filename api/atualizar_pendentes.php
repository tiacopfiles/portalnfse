<?php
require_once __DIR__ . '/../includes/helpers.php';

// Atualiza o status de todas as notas pendentes (enviada/processando) consultando a Focus.
// Respeita um limite por execucao para nao estourar o rate limit (100 req/min por token).
// GET /api/atualizar_pendentes.php

$pdo = getDB();
$LIMITE = 80; // margem dentro do rate limit

$st = $pdo->prepare("
    SELECT ref FROM nfse_emissoes
    WHERE status IN ('enviada','processando')
    ORDER BY atualizado_em ASC
    LIMIT $LIMITE
");
$st->execute();
$refs = $st->fetchAll(PDO::FETCH_COLUMN, 0);

$resumo = array('autorizada' => 0, 'erro' => 0, 'cancelada' => 0, 'processando' => 0, 'falha' => 0);
$detalhe = array();

foreach ($refs as $ref) {
    $r = consultarEAtualizar($ref);
    if (!$r['ok']) {
        $resumo['falha']++;
        $detalhe[] = array('ref' => $ref, 'resultado' => 'falha_consulta');
        continue;
    }
    $s = $r['status'];
    if ($s === 'autorizado')           { $resumo['autorizada']++;  $st2 = 'autorizada'; }
    elseif ($s === 'erro_autorizacao') { $resumo['erro']++;        $st2 = 'erro'; }
    elseif ($s === 'cancelado')        { $resumo['cancelada']++;   $st2 = 'cancelada'; }
    else                               { $resumo['processando']++; $st2 = 'processando'; }
    $detalhe[] = array('ref' => $ref, 'resultado' => $st2);
}

jsonResponse(array(
    'ok'         => true,
    'verificadas' => count($refs),
    'resumo'     => $resumo,
    'detalhe'    => $detalhe,
));
