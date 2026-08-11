<?php
require_once __DIR__ . '/../includes/helpers.php';

// Prepara uma nota cancelada para nova emissao. Este endpoint NAO envia uma
// NFS-e para a Focus: ele cria uma nova chave idempotente e devolve o relatorio
// ao estado de rascunho para revisao do operador.

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(array('ok' => false, 'mensagem' => 'Metodo nao permitido'), 405);
}

$body = json_decode(file_get_contents('php://input'), true);
$ref = (is_array($body) && isset($body['ref'])) ? trim($body['ref']) : '';

if (!preg_match('/^REL-\d+$/', $ref)) {
    jsonResponse(array('ok' => false, 'mensagem' => 'Referencia invalida'), 400);
}

$pdo = getDB();

try {
    $pdo->beginTransaction();

    $st = $pdo->prepare("SELECT * FROM nfse_emissoes WHERE ref = ? FOR UPDATE");
    $st->execute(array($ref));
    $emissao = $st->fetch();

    if (!$emissao) {
        $pdo->rollBack();
        jsonResponse(array('ok' => false, 'mensagem' => 'NFS-e nao encontrada'), 404);
    }
    if ($emissao['status'] !== 'cancelada') {
        $pdo->rollBack();
        jsonResponse(array(
            'ok' => false,
            'mensagem' => 'Somente uma NFS-e cancelada pode ser preparada para reemissao',
        ), 409);
    }

    // Garante que a tentativa anterior esteja preservada mesmo quando o
    // cancelamento veio por webhook ou consulta de status.
    $idCancelada = arquivarNfseCancelada(
        $pdo,
        $emissao,
        arr_get($emissao, 'cancelamento_justificativa', ''),
        null
    );

    $novaFocusRef = proximaFocusRef($pdo, $ref);
    $tentativa = max(1, (int) arr_get($emissao, 'tentativa', 1)) + 1;

    $upd = $pdo->prepare("
        UPDATE nfse_emissoes
        SET focus_ref=?, status='rascunho', tentativa=?,
            reemitido_de_cancelada_id=?, payload_json=NULL,
            numero_nfse=NULL, url_pdf=NULL, url_xml=NULL,
            mensagem_erro=NULL, focus_status=NULL,
            cancelamento_justificativa=NULL, cancelada_em=NULL,
            rascunho_salvo_em=NOW(), atualizado_em=NOW()
        WHERE ref=?
    ");
    $upd->execute(array($novaFocusRef, $tentativa, $idCancelada, $ref));

    $upHist = $pdo->prepare("
        UPDATE nfse_canceladas
        SET reemitida_em=NOW(), nova_focus_ref=?
        WHERE id=?
    ");
    $upHist->execute(array($novaFocusRef, $idCancelada));

    $pdo->commit();

    jsonResponse(array(
        'ok' => true,
        'mensagem' => 'Reemissao preparada como rascunho. Revise os dados antes de emitir.',
        'ref' => $ref,
        'focus_ref' => $novaFocusRef,
        'id_relatorio' => (int) $emissao['id_relatorio'],
        'tentativa' => $tentativa,
    ));
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonResponse(array(
        'ok' => false,
        'mensagem' => 'Nao foi possivel preparar a reemissao',
        'detalhes' => $e->getMessage(),
    ), 500);
}

