<?php
require_once __DIR__ . '/../includes/helpers.php';

$pdo    = getDB();
$sql    = "SELECT * FROM nfse_emissoes WHERE 1=1";
$params = array();

if (!empty($_GET['status'])) {
    $sql .= " AND status = ?";
    $params[] = $_GET['status'];
} else {
    // Canceladas possuem uma aba e um arquivo proprios, preservados mesmo
    // depois que o relatorio for preparado para reemissao.
    $sql .= " AND status <> 'cancelada'";
}
if (!empty($_GET['empresa'])) {
    $sql .= " AND empresa LIKE ?";
    $params[] = '%' . $_GET['empresa'] . '%';
}

$sql .= " ORDER BY criado_em DESC LIMIT 500";

$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

jsonResponse(array('ok' => true, 'total' => count($rows), 'data' => $rows));
