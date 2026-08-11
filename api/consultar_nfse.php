<?php
require_once __DIR__ . '/../includes/helpers.php';

// GET /api/consultar_nfse.php?ref=REL-123
// Consulta status na Focus e atualiza banco local

$ref = isset($_GET['ref']) ? $_GET['ref'] : '';
if (!$ref) {
    jsonResponse(array('ok' => false, 'mensagem' => 'Ref ausente'), 400);
}

$r = consultarEAtualizar($ref);
jsonResponse($r, $r['ok'] ? 200 : 500);
