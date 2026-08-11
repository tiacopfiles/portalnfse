<?php
require_once __DIR__ . '/../includes/helpers.php';

// Detalhe de um relatório + empresa + itens + emitentes + payload (do emitente padrão)
// GET /api/buscar_relatorio.php?id={id_relatorio}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$id) {
    jsonResponse(array('ok' => false, 'mensagem' => 'ID invalido'), 400);
}

$dados = carregarRelatorio($id);
if (!$dados) {
    jsonResponse(array('ok' => false, 'mensagem' => 'Relatorio nao encontrado'), 404);
}

$ref = 'REL-' . $id;

$pdo = getDB();

// Grava/atualiza o cache do total (ja calculado em carregarRelatorio)
try {
    $upC = $pdo->prepare("
        INSERT INTO nfse_relatorio_total (id_relatorio, valor_total, calculado_em)
        VALUES (?, ?, NOW())
        ON DUPLICATE KEY UPDATE valor_total = VALUES(valor_total), calculado_em = NOW()
    ");
    $upC->execute(array($id, round((float)$dados['total'], 2)));
} catch (Exception $e) { /* cache opcional */ }
$stN = $pdo->prepare("SELECT * FROM nfse_emissoes WHERE ref = ?");
$stN->execute(array($ref));
$nfse = $stN->fetch();
$rascunho = null;
if ($nfse && !empty($nfse['rascunho_json'])) {
    $rascunhoDecodificado = json_decode($nfse['rascunho_json'], true);
    if (is_array($rascunhoDecodificado)) $rascunho = $rascunhoDecodificado;
}

// Define o emitente automaticamente:
// 1) o que já foi usado na nota (se existir);
// 2) senão, o campo `tipo` da empresa cliente (ACOP / GLOBAL) — regra do fechamento;
// 3) senão, o primeiro emitente cadastrado.
$tipoEmpresa = strtoupper(trim(arr_get($dados['empresa'], 'tipo', '')));
if ($nfse && !empty($nfse['emitente'])) {
    $codigoSel = $nfse['emitente'];
} elseif (getEmitente($tipoEmpresa)) {
    $codigoSel = $tipoEmpresa;
} else {
    $codigoSel = emitentePadrao();
}

$emitenteSel = getEmitente($codigoSel);
if (!$emitenteSel) {
    $codigoSel   = emitentePadrao();
    $emitenteSel = getEmitente($codigoSel);
}

// Indica se a escolha veio automaticamente do cadastro do cliente
$emitenteAuto = (getEmitente($tipoEmpresa) && $codigoSel === $tipoEmpresa);

$payload = montarPayload($dados, $emitenteSel);
$totalExibicao = $dados['total'];
$itensExibicao = $dados['itens'];
// Enquanto a nota estiver em rascunho, o valor salvo pelo operador deve
// prevalecer sobre eventuais reajustes posteriores dos contratos.
if (
    $nfse && $nfse['status'] === 'rascunho' &&
    is_array($rascunho) && isset($rascunho['itens_servico'])
) {
    try {
        $itensExibicao = normalizarItensServicoRascunho($rascunho['itens_servico']);
        $totalExibicao = totalItensServicoRascunho($itensExibicao);
        $payload['servico']['valor_servicos'] = $totalExibicao;
        $payload['servico']['discriminacao'] = montarDiscriminacao($dados['relatorio'], $itensExibicao);
    } catch (InvalidArgumentException $e) {
        // Rascunhos antigos ou invalidos continuam abrindo com os itens originais.
        $itensExibicao = $dados['itens'];
        $totalExibicao = $dados['total'];
    }
}

// Sugestao fiscal (tipo de servico detectado, alíquota por municipio, avisos)
$fiscal = sugerirFiscal($dados['itens'], arr_get($dados['empresa'], 'cidade', ''));
$vencimentoSugerido = sugerirVencimentoCliente($dados['relatorio'], $dados['empresa']);

jsonResponse(array(
    'ok'              => true,
    'ref'             => $ref,
    'relatorio'       => $dados['relatorio'],
    'empresa'         => $dados['empresa'],
    'itens'           => $itensExibicao,
    'total'           => $totalExibicao,
    'nfse'            => $nfse ? $nfse : null,
    'rascunho'        => $rascunho,
    'emitentes'       => emitentesPublicos(),
    'emitente_atual'  => $codigoSel,
    'emitente_auto'   => $emitenteAuto,
    'unicamp_temporario' => isUnicampTemporario($dados['relatorio'], $dados['empresa']),
    'vencimento_sugerido' => $vencimentoSugerido,
    'fiscal'          => $fiscal,
    'payload'         => $payload,
));
