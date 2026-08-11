<?php
require_once __DIR__ . '/../includes/helpers.php';

$pdo = getDB();
$empresa = isset($_GET['empresa']) ? trim($_GET['empresa']) : '';
$params = array();

$sql = "
    SELECT
        c.id,
        c.ref,
        c.focus_ref,
        c.id_relatorio,
        c.id_empresa,
        c.empresa,
        c.emitente,
        c.competencia,
        c.valor_total,
        c.numero_nfse,
        c.url_pdf,
        c.url_xml,
        c.cancelamento_justificativa,
        c.emitida_em,
        c.cancelada_em,
        c.reemitida_em,
        c.nova_focus_ref,
        e.status AS status_tentativa_atual,
        e.focus_ref AS focus_ref_tentativa_atual,
        CASE
            WHEN e.status = 'cancelada' AND e.focus_ref = c.focus_ref THEN 1
            ELSE 0
        END AS pode_reemitir,
        CASE
            WHEN e.reemitido_de_cancelada_id = c.id
                 AND e.status IN ('rascunho', 'erro') THEN 1
            ELSE 0
        END AS pode_continuar_reemissao
    FROM nfse_canceladas c
    LEFT JOIN nfse_emissoes e ON e.ref = c.ref
    WHERE 1=1
";

if ($empresa !== '') {
    $sql .= " AND c.empresa LIKE ?";
    $params[] = '%' . $empresa . '%';
}

$sql .= " ORDER BY c.cancelada_em DESC, c.id DESC LIMIT 500";

$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

jsonResponse(array('ok' => true, 'total' => count($rows), 'data' => $rows));
