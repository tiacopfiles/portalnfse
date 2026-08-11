<?php
require_once __DIR__ . '/../includes/helpers.php';

// POST /api/salvar_rascunho.php
// Body JSON: { "id": 123, "emitente": "ACOP", "payload": {...} }

$body = json_decode(file_get_contents('php://input'), true);
$id   = (is_array($body) && isset($body['id'])) ? (int) $body['id'] : 0;
$payload = (is_array($body) && isset($body['payload']) && is_array($body['payload']))
    ? $body['payload'] : array();
$codigoEm = (is_array($body) && isset($body['emitente']))
    ? strtoupper(trim($body['emitente'])) : '';

if (!$id) {
    jsonResponse(array('ok' => false, 'mensagem' => 'ID invalido'), 400);
}
if (!getEmitente($codigoEm)) {
    jsonResponse(array('ok' => false, 'mensagem' => 'Emitente invalido'), 400);
}

$dados = carregarRelatorio($id);
if (!$dados) {
    jsonResponse(array('ok' => false, 'mensagem' => 'Relatorio nao encontrado'), 404);
}

$pdo = getDB();
$ref = 'REL-' . $id;
$st = $pdo->prepare("SELECT status FROM nfse_emissoes WHERE ref = ?");
$st->execute(array($ref));
$existing = $st->fetch();

if ($existing && in_array($existing['status'], array('enviada', 'processando', 'autorizada', 'cancelada'), true)) {
    jsonResponse(array(
        'ok' => false,
        'mensagem' => $existing['status'] === 'cancelada'
            ? 'Use a aba Canceladas para preparar a reemissao antes de salvar um novo rascunho'
            : 'Esta nota ja foi enviada e nao pode ser sobrescrita como rascunho',
    ), 409);
}

$relatorio  = $dados['relatorio'];
$empresaTom = $dados['empresa'];
$itensRecebidos = isset($payload['itens_servico']) ? $payload['itens_servico'] : $dados['itens'];
try {
    $itensNormalizados = aplicarItensServicoRascunho($dados, $payload, $itensRecebidos);
} catch (InvalidArgumentException $e) {
    jsonResponse(array('ok' => false, 'mensagem' => $e->getMessage()), 422);
}
$json = json_encode($payload, JSON_UNESCAPED_UNICODE);
$nomeEmpresa = arr_get($empresaTom, 'razao_social', arr_get($empresaTom, 'nome_fantasia', ''));
$competencia = arr_get($relatorio, 'mes', '') . '/' . arr_get($relatorio, 'ano', '');
$valor = totalItensServicoRascunho($itensNormalizados);

if ($existing) {
    $up = $pdo->prepare("
        UPDATE nfse_emissoes
        SET status='rascunho', emitente=?, valor_total=?, rascunho_json=?,
            rascunho_salvo_em=NOW(), mensagem_erro=NULL, atualizado_em=NOW()
        WHERE ref=?
    ");
    $up->execute(array($codigoEm, $valor, $json, $ref));
} else {
    $ins = $pdo->prepare("
        INSERT INTO nfse_emissoes
            (ref, id_relatorio, id_empresa, empresa, emitente, competencia,
             valor_total, status, rascunho_json, rascunho_salvo_em)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'rascunho', ?, NOW())
    ");
    $ins->execute(array(
        $ref,
        $id,
        arr_get($relatorio, 'id_empresa', 0),
        $nomeEmpresa,
        $codigoEm,
        $competencia,
        $valor,
        $json,
    ));
}

jsonResponse(array(
    'ok' => true,
    'mensagem' => 'Rascunho salvo com sucesso',
    'ref' => $ref,
    'valor_total' => $valor,
    'itens_servico' => $itensNormalizados,
));
