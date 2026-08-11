<?php
require_once __DIR__ . '/../includes/helpers.php';

// POST /api/cancelar_nfse.php
// Body JSON: { "ref": "REL-123", "justificativa": "Motivo..." }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(array('ok' => false, 'mensagem' => 'Metodo nao permitido'), 405);
}

$body          = json_decode(file_get_contents('php://input'), true);
$ref           = (is_array($body) && isset($body['ref'])) ? $body['ref'] : '';
$justificativa = (is_array($body) && isset($body['justificativa'])) ? trim($body['justificativa']) : '';

if (!$ref || !preg_match('/^REL-\d+$/', $ref)) {
    jsonResponse(array('ok' => false, 'mensagem' => 'Ref ausente'), 400);
}

$len = mb_strlen($justificativa);
if ($len < 15 || $len > 255) {
    jsonResponse(array('ok' => false, 'mensagem' => 'Justificativa deve ter entre 15 e 255 caracteres (atual: ' . $len . ')'), 400);
}

$pdo = getDB();

// Usa o token do MESMO emissor que gerou a nota e so aceita uma nota
// efetivamente autorizada. Repetir o cancelamento nao pode atingir outra
// tentativa do mesmo relatorio.
$stE = $pdo->prepare("SELECT * FROM nfse_emissoes WHERE ref = ?");
$stE->execute(array($ref));
$rowE = $stE->fetch();
$statusAtual = $rowE ? arr_get($rowE, 'status', '') : '';
if (!$rowE) {
    jsonResponse(array('ok' => false, 'mensagem' => 'NFS-e nao encontrada'), 404);
}
if ($statusAtual !== 'autorizada') {
    jsonResponse(array(
        'ok' => false,
        'mensagem' => 'Somente uma NFS-e autorizada pode ser cancelada (status atual: ' . $statusAtual . ')',
    ), 409);
}

$emitente = ($rowE && !empty($rowE['emitente'])) ? getEmitente($rowE['emitente']) : null;
$token = $emitente ? getTokenEmitente($emitente) : null;
$resource = $emitente ? getEndpointEmitente($emitente) : 'nfse';

if (!$emitente || !$token) {
    jsonResponse(array('ok' => false, 'mensagem' => 'Emitente ou token da nota nao configurado'), 409);
}

$focusRef = ($rowE && !empty($rowE['focus_ref'])) ? $rowE['focus_ref'] : $ref;

$focus  = new FocusNfeService($token, $resource);
$result = $focus->cancelar($focusRef, $justificativa);

if ($result['ok']) {
    try {
        $pdo->beginTransaction();
        $stLock = $pdo->prepare("SELECT * FROM nfse_emissoes WHERE ref = ? FOR UPDATE");
        $stLock->execute(array($ref));
        $emissao = $stLock->fetch();

        if (!$emissao || !in_array($emissao['status'], array('autorizada', 'cancelada'), true)) {
            throw new Exception('O status local da NFS-e mudou durante o cancelamento. Atualize a tela.');
        }

        $idCancelada = arquivarNfseCancelada($pdo, $emissao, $justificativa, $result['data']);
        $focusStatus = is_array($result['data'])
            ? arr_get($result['data'], 'status', 'cancelado')
            : 'cancelado';

        $upd = $pdo->prepare("
            UPDATE nfse_emissoes
            SET status='cancelada', focus_status=?, cancelamento_justificativa=?,
                cancelada_em=COALESCE(cancelada_em, NOW()), atualizado_em=NOW()
            WHERE ref=?
        ");
        $upd->execute(array($focusStatus, $justificativa, $ref));
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        jsonResponse(array(
            'ok' => false,
            'mensagem' => 'Cancelamento aceito pela Focus, mas houve falha ao preservar o historico local. Atualize o status antes de tentar novamente.',
            'detalhes' => $e->getMessage(),
        ), 500);
    }

    jsonResponse(array(
        'ok' => true,
        'mensagem' => 'NFS-e cancelada e preservada no historico.',
        'cancelada_id' => $idCancelada,
        'data' => $result['data'],
    ));
} else {
    $detalhes = isset($result['data']) ? $result['data'] : null;
    $mensagem = isset($result['mensagem']) && $result['mensagem'] !== ''
        ? $result['mensagem']
        : 'Erro devolvido pela Focus ao cancelar';

    jsonResponse(array(
        'ok'       => false,
        'mensagem' => $mensagem,
        'tipo'     => isset($result['tipo']) ? $result['tipo'] : 'erro_focus',
        'http'     => isset($result['http']) ? $result['http'] : 0,
        'detalhes' => $detalhes,
    ), !empty($result['http']) ? $result['http'] : 500);
}
