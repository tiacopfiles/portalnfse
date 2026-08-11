<?php
require_once __DIR__ . '/../includes/helpers.php';

// Lista os relatórios (cada relatório = uma futura NFS-e)
// GET /api/listar_relatorios.php?empresa=&mes=&ano=&status=

$pdo = getDB();

$empresa = isset($_GET['empresa']) ? $_GET['empresa'] : '';
$mes     = isset($_GET['mes'])     ? $_GET['mes']     : '';
$ano     = isset($_GET['ano'])     ? $_GET['ano']     : '';
$status  = isset($_GET['status'])  ? $_GET['status']  : '';
$emissor = isset($_GET['emissor']) ? strtoupper(trim($_GET['emissor'])) : '';

$sql = "
    SELECT
        r.id,
        r.id_empresa,
        r.mes,
        r.ano,
        r.status        AS status_relatorio,
        r.data_inicial,
        r.data_final,
        e.razao_social,
        e.nome_fantasia,
        e.cnpj,
        e.tipo          AS emitente_cliente,
        t.valor_total AS valor_cache,
        n.valor_total AS valor_emitido,
        n.ref         AS nfse_ref,
        n.status      AS nfse_status,
        n.rascunho_salvo_em,
        n.reemitido_de_cancelada_id,
        n.numero_nfse,
        n.url_pdf
    FROM sol_relatorios r
    LEFT JOIN sol_empresas e ON e.id = r.id_empresa
    LEFT JOIN nfse_relatorio_total t ON t.id_relatorio = r.id
    LEFT JOIN nfse_emissoes n ON n.ref = CONCAT('REL-', r.id)
    WHERE r.deleted_at IS NULL
      AND (r.ano > 2026 OR (r.ano = 2026 AND r.mes >= 6))
      AND e.id <> 6897
";

$params = array();

if ($empresa !== '') {
    $sql .= " AND (e.razao_social LIKE ? OR e.nome_fantasia LIKE ?)";
    $params[] = '%' . $empresa . '%';
    $params[] = '%' . $empresa . '%';
}
if ($mes !== '') {
    $sql .= " AND r.mes = ?";
    $params[] = $mes;
}
if ($ano !== '') {
    $sql .= " AND r.ano = ?";
    $params[] = $ano;
}
if ($emissor === 'ACOP' || $emissor === 'GLOBAL') {
    $sql .= " AND e.tipo = ?";
    $params[] = $emissor;
}
if ($status === 'pendente') {
    $sql .= " AND (n.id IS NULL OR n.status IN ('rascunho', 'erro'))";
} elseif ($status !== '') {
    $sql .= " AND n.status = ?";
    $params[] = $status;
}

$sql .= "
    ORDER BY
        CASE
            WHEN n.status = 'rascunho' AND n.reemitido_de_cancelada_id IS NOT NULL THEN 0
            ELSE 1
        END ASC,
        COALESCE(NULLIF(TRIM(e.nome_fantasia), ''), NULLIF(TRIM(e.razao_social), ''), '') ASC,
        r.ano DESC,
        r.mes DESC,
        r.id DESC
    LIMIT 500
";

$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

jsonResponse(array('ok' => true, 'total' => count($rows), 'data' => $rows));
