<?php
require_once __DIR__ . '/../includes/helpers.php';

// Receptor de Webhooks da Focus NFe
// POST /api/webhook.php

// Valida segredo
$authHeader = isset($_SERVER['HTTP_AUTHORIZATION']) ? $_SERVER['HTTP_AUTHORIZATION'] : '';
if ($authHeader !== 'Bearer ' . FOCUS_WEBHOOK_SECRET) {
    http_response_code(403);
    echo 'Forbidden';
    exit;
}

$raw  = file_get_contents('php://input');
$body = json_decode($raw, true);
if (!is_array($body)) $body = array();

// Log simples
@file_put_contents(
    __DIR__ . '/../logs/webhook.log',
    date('Y-m-d H:i:s') . ' ' . $raw . "\n",
    FILE_APPEND | LOCK_EX
);

$ref    = isset($body['ref'])    ? $body['ref']    : '';
$status = isset($body['status']) ? $body['status'] : '';
$event  = isset($body['event'])  ? $body['event']  : '';

if (!$ref || $event !== 'nfse') {
    http_response_code(200);
    echo 'OK';
    exit;
}

$pdo = getDB();

if ($status === 'autorizado') {
    $numero = isset($body['numero_nfse']) ? $body['numero_nfse'] : (isset($body['numero']) ? $body['numero'] : null);
    $pdf    = isset($body['url_danfse']) ? $body['url_danfse'] : (isset($body['caminho_pdf_id']) ? $body['caminho_pdf_id'] : (isset($body['url_pdf']) ? $body['url_pdf'] : null));
    $xml    = isset($body['caminho_xml_nota_fiscal']) ? $body['caminho_xml_nota_fiscal'] : (isset($body['caminho_xml_id']) ? $body['caminho_xml_id'] : null);

    $upd = $pdo->prepare("
        UPDATE nfse_emissoes SET
            status        = 'autorizada',
            focus_status  = ?,
            numero_nfse   = ?,
            url_pdf       = ?,
            url_xml       = ?,
            mensagem_erro = NULL,
            atualizado_em = NOW()
        WHERE focus_ref = ?
    ");
    $upd->execute(array($status, $numero, $pdf, $xml, $ref));

} elseif ($status === 'erro_autorizacao') {
    if (isset($body['erros'][0]['mensagem'])) {
        $mensagem = $body['erros'][0]['mensagem'];
    } elseif (isset($body['mensagem_sefaz'])) {
        $mensagem = $body['mensagem_sefaz'];
    } else {
        $mensagem = $raw;
    }
    $upd = $pdo->prepare("
        UPDATE nfse_emissoes SET
            status        = 'erro',
            focus_status  = ?,
            mensagem_erro = ?,
            atualizado_em = NOW()
        WHERE focus_ref = ?
    ");
    $upd->execute(array($status, $mensagem, $ref));

} elseif ($status === 'cancelado') {
    try {
        $pdo->beginTransaction();
        // O webhook identifica uma tentativa pela focus_ref. Nao usamos a ref
        // logica do relatorio aqui, pois um webhook atrasado da tentativa
        // cancelada nao pode alterar uma reemissao mais nova.
        $st = $pdo->prepare("SELECT * FROM nfse_emissoes WHERE focus_ref=? LIMIT 1 FOR UPDATE");
        $st->execute(array($ref));
        $emissao = $st->fetch();
        if ($emissao) {
            arquivarNfseCancelada(
                $pdo,
                $emissao,
                arr_get($emissao, 'cancelamento_justificativa', ''),
                $body
            );
            $upd = $pdo->prepare("
                UPDATE nfse_emissoes
                SET status='cancelada', focus_status=?,
                    cancelada_em=COALESCE(cancelada_em, NOW()), atualizado_em=NOW()
                WHERE id=?
            ");
            $upd->execute(array($status, $emissao['id']));
        }
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        @file_put_contents(
            __DIR__ . '/../logs/webhook.log',
            date('Y-m-d H:i:s') . ' ERRO HISTORICO CANCELAMENTO: ' . $e->getMessage() . "\n",
            FILE_APPEND | LOCK_EX
        );
    }
}

// OBRIGATÓRIO — sem HTTP 200 a Focus reenvia indefinidamente
http_response_code(200);
echo 'OK';
