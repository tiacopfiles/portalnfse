<?php
require_once __DIR__ . '/../includes/helpers.php';

// Calcula e grava no cache o total dos relatorios SEM cache, de um filtro.
// Processa em lotes para nao estourar o tempo de execucao.
// GET /api/calcular_totais.php?mes=&ano=&empresa=&limit=40

$mes     = isset($_GET['mes'])     ? $_GET['mes']     : '';
$ano     = isset($_GET['ano'])     ? $_GET['ano']     : '';
$empresa = isset($_GET['empresa']) ? $_GET['empresa'] : '';
$emissor = isset($_GET['emissor']) ? strtoupper(trim($_GET['emissor'])) : '';
$limit   = isset($_GET['limit'])   ? (int)$_GET['limit'] : 40;
if ($limit < 1 || $limit > 100) $limit = 40;

@set_time_limit(120);

$pdo = getDB();

// Seleciona relatorios do filtro que ainda nao tem total no cache
$sql = "
    SELECT r.id
    FROM sol_relatorios r
    LEFT JOIN sol_empresas e ON e.id = r.id_empresa
    LEFT JOIN nfse_relatorio_total t ON t.id_relatorio = r.id
    WHERE r.deleted_at IS NULL AND t.id_relatorio IS NULL
      AND e.id <> 6897
";
$params = array();
if ($empresa !== '') { $sql .= " AND (e.razao_social LIKE ? OR e.nome_fantasia LIKE ?)"; $params[] = "%$empresa%"; $params[] = "%$empresa%"; }
if ($mes !== '')     { $sql .= " AND r.mes = ?"; $params[] = $mes; }
if ($ano !== '')     { $sql .= " AND r.ano = ?"; $params[] = $ano; }
if ($emissor === 'ACOP' || $emissor === 'GLOBAL') { $sql .= " AND e.tipo = ?"; $params[] = $emissor; }

// Conta quantos faltam no total
$stC = $pdo->prepare(str_replace('SELECT r.id', 'SELECT COUNT(*) c', $sql));
$stC->execute($params);
$restantesAntes = (int) $stC->fetch()['c'];

$sql .= " ORDER BY r.id DESC LIMIT $limit";
$st = $pdo->prepare($sql);
$st->execute($params);
$ids = $st->fetchAll(PDO::FETCH_COLUMN, 0);

$processados = 0;
foreach ($ids as $id) {
    calcularEGravarTotal($id);
    $processados++;
}

jsonResponse(array(
    'ok'          => true,
    'processados' => $processados,
    'restantes'   => max(0, $restantesAntes - $processados),
));
