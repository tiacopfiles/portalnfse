<?php
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/SimpleXlsxWriter.php';

$emitente = isset($_GET['emitente']) ? strtoupper(trim($_GET['emitente'])) : '';
if ($emitente !== 'ACOP' && $emitente !== 'GLOBAL') {
    jsonResponse(array('ok' => false, 'mensagem' => 'Selecione ACOP ou GLOBAL para exportar.'), 400);
}

$pdo = getDB();

$competencias = buscarCompetenciasComparativo($pdo, $emitente);
if (count($competencias) === 0) {
    jsonResponse(array('ok' => false, 'mensagem' => 'Nenhuma competencia encontrada para ' . $emitente . '.'), 404);
}

$competenciaAtual = $competencias[0];
$competenciaAnterior = isset($competencias[1]) ? $competencias[1] : null;
$linhas = buscarLinhasComparativo($pdo, $emitente, $competenciaAtual, $competenciaAnterior);

$tituloAtual = formatarCompetencia($competenciaAtual);
$tituloAnterior = $competenciaAnterior ? formatarCompetencia($competenciaAnterior) : 'Sem competencia anterior';
$tituloEmpresa = $emitente === 'ACOP' ? 'FATURAMENTO ACOPFILES' : 'FATURAMENTO GLOBAL BOX';

$writer = new SimpleXlsxWriter('Comparativo ' . $emitente);
$writer->addRow(array($tituloEmpresa, '', '', ''));
$writer->addRow(array(
    'Empresa(Nome Cliente)',
    'Mes Anterior (' . $tituloAnterior . ')',
    'Mes Atual (' . $tituloAtual . ')',
    'Diferenca',
));

$totalAnterior = 0.0;
$totalAtual = 0.0;
foreach ($linhas as $linha) {
    $valorAnterior = (float) arr_get($linha, 'valor_anterior', 0);
    $valorAtual = (float) arr_get($linha, 'valor_atual', 0);
    $diferenca = round($valorAtual - $valorAnterior, 2);
    $totalAnterior += $valorAnterior;
    $totalAtual += $valorAtual;

    $writer->addRow(array(
        arr_get($linha, 'cliente', '-'),
        round($valorAnterior, 2),
        round($valorAtual, 2),
        $diferenca,
    ));
}

$writer->addRow(array(
    'SUBTOTAL',
    round($totalAnterior, 2),
    round($totalAtual, 2),
    round($totalAtual - $totalAnterior, 2),
));

$filename = 'comparativo_faturamento_' . strtolower($emitente) . '_' . date('Ymd_His') . '.xlsx';
$writer->output($filename);
exit;

function buscarCompetenciasComparativo($pdo, $emitente) {
    $st = $pdo->prepare("
        SELECT DISTINCT CAST(r.ano AS UNSIGNED) AS ano, CAST(r.mes AS UNSIGNED) AS mes
        FROM sol_relatorios r
        JOIN sol_empresas e ON e.id = r.id_empresa
        WHERE r.deleted_at IS NULL
          AND NOT EXISTS (
              SELECT 1
              FROM nfse_emissoes ne
              WHERE ne.id_relatorio = r.id
                AND ne.status = 'cancelada'
          )
          AND e.tipo = ?
          AND e.id <> 6897
        ORDER BY CAST(r.ano AS UNSIGNED) DESC, CAST(r.mes AS UNSIGNED) DESC
        LIMIT 2
    ");
    $st->execute(array($emitente));
    return $st->fetchAll();
}

function buscarLinhasComparativo($pdo, $emitente, $competenciaAtual, $competenciaAnterior) {
    $params = array(
        $emitente,
        (int) $competenciaAtual['ano'],
        (int) $competenciaAtual['mes'],
    );
    $condicoesCompetencia = "(CAST(r.ano AS UNSIGNED) = ? AND CAST(r.mes AS UNSIGNED) = ?)";

    if ($competenciaAnterior) {
        $condicoesCompetencia .= " OR (CAST(r.ano AS UNSIGNED) = ? AND CAST(r.mes AS UNSIGNED) = ?)";
        $params[] = (int) $competenciaAnterior['ano'];
        $params[] = (int) $competenciaAnterior['mes'];
    }

    $sql = "
        SELECT
            e.id AS id_empresa,
            COALESCE(NULLIF(TRIM(e.nome_fantasia), ''), NULLIF(TRIM(e.razao_social), ''), CONCAT('Empresa ', e.id)) AS cliente,
            CAST(r.ano AS UNSIGNED) AS ano,
            CAST(r.mes AS UNSIGNED) AS mes,
            COALESCE(SUM(d.quantidade * c.preco), 0) AS valor_total
        FROM sol_relatorios r
        JOIN sol_empresas e ON e.id = r.id_empresa
        LEFT JOIN sol_lancamentos l
               ON l.id_empresa = r.id_empresa
              AND l.deleted_at IS NULL
              AND l.data_cadastro BETWEEN r.data_inicial AND r.data_final
        LEFT JOIN sol_detalhes_lancamentos d
               ON d.id_lancamento = CAST(l.id AS CHAR)
              AND d.deleted_at IS NULL
        LEFT JOIN sol_contratos c ON c.id = d.servico
        WHERE r.deleted_at IS NULL
          AND NOT EXISTS (
              SELECT 1
              FROM nfse_emissoes ne
              WHERE ne.id_relatorio = r.id
                AND ne.status = 'cancelada'
          )
          AND e.tipo = ?
          AND e.id <> 6897
          AND (" . $condicoesCompetencia . ")
        GROUP BY e.id, cliente, ano, mes
        ORDER BY cliente ASC
    ";

    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll();

    $porCliente = array();
    foreach ($rows as $row) {
        $idEmpresa = (int) $row['id_empresa'];
        if (!isset($porCliente[$idEmpresa])) {
            $porCliente[$idEmpresa] = array(
                'cliente' => $row['cliente'],
                'valor_anterior' => 0.0,
                'valor_atual' => 0.0,
            );
        }

        if ((int) $row['ano'] === (int) $competenciaAtual['ano'] && (int) $row['mes'] === (int) $competenciaAtual['mes']) {
            $porCliente[$idEmpresa]['valor_atual'] += (float) $row['valor_total'];
        } else {
            $porCliente[$idEmpresa]['valor_anterior'] += (float) $row['valor_total'];
        }
    }

    return array_values($porCliente);
}

function formatarCompetencia($competencia) {
    return str_pad((string) (int) $competencia['mes'], 2, '0', STR_PAD_LEFT) . '/' . (int) $competencia['ano'];
}
