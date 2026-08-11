<?php
require_once __DIR__ . '/../includes/helpers.php';
try {
    $pdo = getDB();
    $st = $pdo->query("SHOW TABLE STATUS WHERE Name LIKE '%backup%' OR Name LIKE '%bak%' OR Name LIKE '%bkp%'");
    $dados = array();
    foreach ($st->fetchAll() as $row) {
        $nome = $row['Name'];
        $q = $pdo->query('SELECT COUNT(*) total FROM `' . str_replace('`','``',$nome) . '`');
        $dados[] = array('tabela' => $nome, 'linhas' => (int)$q->fetch()['total'], 'tamanho_bytes' => (int)$row['Data_length'] + (int)$row['Index_length'], 'atualizada_em' => $row['Update_time']);
    }
    jsonResponse(array('ok' => true, 'data' => $dados));
} catch (Exception $e) { jsonResponse(array('ok' => false, 'mensagem' => $e->getMessage()), 500); }
