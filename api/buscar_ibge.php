<?php
require_once __DIR__ . '/../includes/helpers.php';

// GET /api/buscar_ibge.php?cep=01310100
$cep  = isset($_GET['cep']) ? $_GET['cep'] : '';
$ibge = buscarIbge($cep);

if ($ibge) {
    $pdo = getDB();
    $st  = $pdo->prepare("SELECT uf FROM nfse_ibge_cache WHERE cep = ?");
    $st->execute(array(preg_replace('/\D/', '', $cep)));
    $row = $st->fetch();
    jsonResponse(array('ok' => true, 'ibge' => $ibge, 'uf' => $row ? $row['uf'] : ''));
} else {
    jsonResponse(array('ok' => false, 'mensagem' => 'CEP nao encontrado'), 404);
}
