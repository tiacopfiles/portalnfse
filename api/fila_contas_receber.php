<?php
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ContasReceberQa.php';

try {
    $origem = getDB();
    $destino = contasReceberQa();
    $competencia = isset($_GET['competencia']) ? trim($_GET['competencia']) : '';
    $emitenteFiltro = isset($_GET['emitente']) ? strtoupper(trim($_GET['emitente'])) : '';
    $statusFiltro = isset($_GET['status']) ? strtolower(trim($_GET['status'])) : 'pendentes';
    if (!in_array($statusFiltro, array('pendentes', 'enviadas', 'todas'), true)) $statusFiltro = 'pendentes';
    $sql = "SELECT n.id, n.id_empresa, n.numero_nfse, n.competencia, n.valor_total, n.atualizado_em, n.emitente,
        n.rascunho_json, n.payload_json,
        COALESCE(e.cnpj, '') AS cnpj, COALESCE(NULLIF(e.nome_fantasia, ''), NULLIF(e.razao_social, ''), n.empresa) AS nome_fantasia
        FROM nfse_emissoes n
        LEFT JOIN sol_empresas e ON e.id = n.id_empresa
        WHERE n.status = 'autorizada' AND COALESCE(n.numero_nfse, '') <> ''
          AND STR_TO_DATE(CONCAT('01/', n.competencia), '%d/%m/%Y') >= '2026-06-01'";
    $params = array();
    if ($competencia !== '') { $sql .= ' AND n.competencia = ?'; $params[] = $competencia; }
    if (in_array($emitenteFiltro, array('ACOP', 'GLOBAL'), true)) {
        $sql .= ' AND UPPER(TRIM(n.emitente)) = ?';
        $params[] = $emitenteFiltro;
    }
    $sql .= ' LIMIT 500';
    $st = $origem->prepare($sql);
    $st->execute($params);
    $notas = $st->fetchAll();

    $lancamentosEnviados = array();
    $stEnviados = $destino->query("SELECT cnpj, ndocumento, conta
        FROM lancamentos WHERE tipo = 'Nota Fiscal' AND conta IN ('Acop Files', 'Global Box')");
    foreach ($stEnviados->fetchAll() as $lancamento) {
        $numeroDocumento = ltrim(trim((string)$lancamento['ndocumento']), '0');
        if ($numeroDocumento === '') $numeroDocumento = '0';
        $chaveEnviada = trim((string)$lancamento['conta']) . '|'
            . normalizarCnpjContas($lancamento['cnpj']) . '|' . $numeroDocumento;
        $lancamentosEnviados[$chaveEnviada] = true;
    }

    $pendentes = array();
    foreach ($notas as $nota) {
        $cnpj = normalizarCnpjContas($nota['cnpj']);
        $contaNota = strtoupper(trim((string)$nota['emitente'])) === 'GLOBAL' ? 'Global Box' : 'Acop Files';
        $numeroNota = ltrim(trim((string)$nota['numero_nfse']), '0');
        if ($numeroNota === '') $numeroNota = '0';
        $chaveNota = $contaNota . '|' . $cnpj . '|' . $numeroNota;
        // A competência 06/2026 foi confirmada como histórico integralmente
        // concluído, inclusive para as três notas antigas sem lançamento localizável.
        $enviada = isset($lancamentosEnviados[$chaveNota])
            || trim((string)$nota['competencia']) === '06/2026';
        if ($statusFiltro === 'pendentes' && $enviada) continue;
        if ($statusFiltro === 'enviadas' && !$enviada) continue;
        $valorNota = valorNfseEmitida($nota);
        $validacao = array();
        $fornecedores = array();
        if (strlen($cnpj) !== 14) {
            $validacao[] = 'CNPJ inválido no cadastro da empresa do Fechamento';
        } else {
            $fornecedores = fornecedoresContasResolvidosPorCnpj($destino, $cnpj);
            if (count($fornecedores) === 0) $validacao[] = 'CNPJ sem cadastro no Contas a Receber';
            if (count($fornecedores) > 1) $validacao[] = 'CNPJ com cadastros duplicados no Contas a Receber';
        }
        if (trim($nota['nome_fantasia']) === '') $validacao[] = 'Cliente ausente';
        if (!$valorNota) $validacao[] = 'Valor não encontrado no payload final da NFS-e';
        $nomeEmissao = nomeTomadorPayloadFocus($nota);
        if (!$nomeEmissao) $validacao[] = 'Nome do tomador não encontrado no payload enviado à Focus';
        $cnpjEmissao = cnpjTomadorPayloadFocus($nota);
        $vinculoNome = $nomeEmissao ? vinculoNomeFantasiaContas($destino, $cnpjEmissao, $nomeEmissao) : array('ok' => false);
        if (empty($vinculoNome['ok'])) {
            $validacao[] = isset($vinculoNome['motivo']) ? $vinculoNome['motivo'] : 'Nome fantasia da emissão sem vínculo';
        }
        $historicoPagamento = formaPagamentoUltimoLancamentoContas(
            $destino,
            $cnpj,
            !empty($vinculoNome['ok']) ? $vinculoNome['nomefantasia'] : ''
        );
        $unidadeObservacao = unidadeObservacaoPorNotaContas(
            $nota['emitente'],
            $nota['id_empresa'],
            $nota['nome_fantasia']
        );
        $observacaoSugerida = montarObservacaoComUnidadeContas(
            $historicoPagamento['forma_pagamento'],
            $unidadeObservacao
        );
        $vencimento = vencimentoNfseEmitida($nota);
        if (!$vencimento) $validacao[] = 'Vencimento não encontrado na NFS-e emitida';
        $pendentes[] = array(
            'id' => (int)$nota['id'], 'cnpj' => formatarCnpjContas($cnpj),
            'nome_fantasia' => !empty($vinculoNome['ok']) ? $vinculoNome['nomefantasia'] : '',
            'cliente_fechamento' => formatarNomeClienteObservacao($nota['nome_fantasia']),
            'numero_nfse' => $nota['numero_nfse'], 'data_emissao' => substr($nota['atualizado_em'], 0, 10),
            'vencimento' => $vencimento ? $vencimento : '', 'competencia' => $nota['competencia'],
            'valor' => $valorNota ? $valorNota : 0, 'categoria' => 'Guarda de Documentos',
            'conta' => $contaNota,
            'emitente' => $nota['emitente'],
            'status_envio' => $enviada ? 'enviada' : 'pendente',
            'observacao_sugerida' => $observacaoSugerida,
            'unidade_observacao' => $unidadeObservacao,
            'origem_forma_pagamento' => $historicoPagamento['origem'],
            'validacao' => $validacao
        );
    }
    usort($pendentes, 'compararOrdemNotasContas');
    foreach ($pendentes as &$pendente) unset($pendente['emitente']);
    unset($pendente);

    jsonResponse(array('ok' => true, 'data' => $pendentes, 'total' => count($pendentes)));
} catch (Exception $e) {
    jsonResponse(array('ok' => false, 'mensagem' => $e->getMessage()), 500);
}
