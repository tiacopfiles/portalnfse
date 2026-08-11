<?php
require_once __DIR__ . '/../includes/helpers.php';

// POST /api/emitir_nfse.php
// Body JSON: { "id": 123, "emitente": "ACOP", "payload": {...} }

header('Content-Type: application/json; charset=utf-8');

$body = json_decode(file_get_contents('php://input'), true);
$id   = (is_array($body) && isset($body['id'])) ? (int)$body['id'] : 0;

if (!$id) {
    jsonResponse(array('ok' => false, 'mensagem' => 'ID invalido'), 400);
}

$ref      = 'REL-' . $id;
$payload  = (is_array($body) && isset($body['payload']))  ? $body['payload']  : null;
$codigoEm = (is_array($body) && isset($body['emitente'])) ? $body['emitente'] : emitentePadrao();
$usarRascunho = (is_array($body) && !empty($body['usar_rascunho']));

$pdo = getDB();

// Evita duplicidade de nota já autorizada
$stCheck = $pdo->prepare("SELECT status, emitente, rascunho_json, focus_ref, mensagem_erro FROM nfse_emissoes WHERE ref = ?");
$stCheck->execute(array($ref));
$existing = $stCheck->fetch();
if ($existing && $existing['status'] === 'autorizada') {
    jsonResponse(array('ok' => false, 'mensagem' => 'NFS-e ja autorizada para este relatorio'), 409);
}
if ($existing && $existing['status'] === 'cancelada') {
    jsonResponse(array(
        'ok' => false,
        'mensagem' => 'NFS-e cancelada. Use a aba Canceladas para preparar uma nova tentativa antes de emitir.',
    ), 409);
}

$focusRef = ($existing && !empty($existing['focus_ref'])) ? $existing['focus_ref'] : $ref;
if ($existing && $existing['status'] === 'erro' && strpos((string) arr_get($existing, 'mensagem_erro', ''), 'nfe_autorizada') !== false) {
    $focusRef = proximaFocusRef($pdo, $ref);
}

if ($usarRascunho) {
    if (!$existing || $existing['status'] !== 'rascunho' || empty($existing['rascunho_json'])) {
        jsonResponse(array('ok' => false, 'mensagem' => 'Rascunho salvo nao encontrado'), 409);
    }
    $payload = json_decode($existing['rascunho_json'], true);
    $codigoEm = $existing['emitente'];
}

if (!$payload || !is_array($payload)) {
    jsonResponse(array('ok' => false, 'mensagem' => 'Payload ausente'), 400);
}

$emitente = getEmitente($codigoEm);
if (!$emitente) {
    jsonResponse(array('ok' => false, 'mensagem' => 'Emitente invalido: ' . $codigoEm), 400);
}

$token = getTokenEmitente($emitente);
if ($token === '') {
    jsonResponse(array('ok' => false, 'mensagem' => 'Emitente ' . $codigoEm . ' sem token para o ambiente atual'), 400);
}

$formularioOriginal = $payload;

// Dados do relatório para registro
$dados = carregarRelatorio($id);
if (!$dados) {
    jsonResponse(array('ok' => false, 'mensagem' => 'Relatorio nao encontrado'), 404);
}
$relatorio   = $dados['relatorio'];
$empresaTom  = $dados['empresa'];
$competencia = arr_get($relatorio, 'mes', '') . '/' . arr_get($relatorio, 'ano', '');
$nomeEmpresa = arr_get($empresaTom, 'razao_social', arr_get($empresaTom, 'nome_fantasia', ''));

// Itens, totais e discriminacao sao recalculados no servidor antes da emissao.
$itensRecebidos = isset($formularioOriginal['itens_servico'])
    ? $formularioOriginal['itens_servico'] : $dados['itens'];
try {
    aplicarItensServicoRascunho($dados, $formularioOriginal, $itensRecebidos);
} catch (InvalidArgumentException $e) {
    jsonResponse(array('ok' => false, 'mensagem' => $e->getMessage()), 422);
}
$payload = $formularioOriginal;

// Se o emitente usa o Ambiente Nacional (nfsen), o payload é reconstruido no servidor
// no formato DPS nacional, aproveitando todos os campos editaveis vindos da tela.
$resourceEmit = getEndpointEmitente($emitente);
$dpsSequencia = null;
if ($resourceEmit === 'nfsen') {
    $payload = montarPayloadNacional($dados, $emitente, $payload);
    $dpsSequencia = prepararSequenciaDps($pdo, $codigoEm);
    if ($dpsSequencia) {
        $payload['serie_dps'] = (int) $dpsSequencia['serie_dps'];
        $payload['numero_dps'] = (int) $dpsSequencia['numero_dps'];
    }
}

$payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE);
$rascunhoJson = json_encode($formularioOriginal, JSON_UNESCAPED_UNICODE);

if ($existing) {
    $upd = $pdo->prepare(
        "UPDATE nfse_emissoes
         SET status='enviada', emitente=?, focus_ref=?, payload_json=?, rascunho_json=?,
             valor_total=?, rascunho_salvo_em=NOW(), mensagem_erro=NULL, atualizado_em=NOW()
         WHERE ref=?"
    );
    $upd->execute(array($codigoEm, $focusRef, $payloadJson, $rascunhoJson, $dados['total'], $ref));
} else {
    $ins = $pdo->prepare("
        INSERT INTO nfse_emissoes
            (ref, focus_ref, id_relatorio, id_empresa, empresa, emitente, competencia, valor_total,
             status, rascunho_json, rascunho_salvo_em, payload_json)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'enviada', ?, NOW(), ?)
    ");
    $ins->execute(array(
        $ref,
        $focusRef,
        $id,
        arr_get($relatorio, 'id_empresa', 0),
        $nomeEmpresa,
        $codigoEm,
        $competencia,
        $dados['total'],
        $rascunhoJson,
        $payloadJson,
    ));
}

// Envia para a Focus NFe com o token e o endpoint (nfse/nfsen) do emitente escolhido
$resource = getEndpointEmitente($emitente);
$focus    = new FocusNfeService($token, $resource);
$result   = $focus->emitir($focusRef, $payload);

if ($result['ok']) {
    if ($dpsSequencia) {
        confirmarSequenciaDps($pdo, $codigoEm, $dpsSequencia['numero_dps']);
    }
    $statusFocus = (is_array($result['data']) && isset($result['data']['status'])) ? $result['data']['status'] : 'processando';
    $upd = $pdo->prepare("UPDATE nfse_emissoes SET status='processando', focus_status=? WHERE ref=?");
    $upd->execute(array($statusFocus, $ref));

    jsonResponse(array(
        'ok'       => true,
        'mensagem' => 'NFS-e enviada para processamento (' . $codigoEm . '). Aguarde o retorno.',
        'ref'      => $ref,
        'focus_ref'=> $focusRef,
        'focus'    => arr_get($result, 'data', null),
    ));
} else {
    $detalhes = arr_get($result, 'data', null);
    $erroRede = arr_get($result, 'mensagem', '');   // mensagem do cURL quando falha de rede
    $erro = ($detalhes !== null) ? json_encode($detalhes, JSON_UNESCAPED_UNICODE) : $erroRede;
    $upd  = $pdo->prepare("UPDATE nfse_emissoes SET status='erro', mensagem_erro=? WHERE ref=?");
    $upd->execute(array($erro, $ref));

    jsonResponse(array(
        'ok'         => false,
        'mensagem'   => 'Erro ao enviar para a Focus NFe',
        'http'       => $result['http'],
        'tipo'       => arr_get($result, 'tipo', ''),
        'erro_rede'  => $erroRede,
        'detalhes'   => $detalhes,
    ), $result['http'] ? $result['http'] : 500);
}
