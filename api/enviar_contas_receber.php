<?php
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ContasReceberQa.php';

$body = json_decode(file_get_contents('php://input'), true);
$itens = is_array($body) && isset($body['itens']) && is_array($body['itens']) ? $body['itens'] : array();
if (!$itens) jsonResponse(array('ok' => false, 'mensagem' => 'Selecione ao menos uma NFS-e.'), 400);

try {
    $origem = getDB();
    $destino = contasReceberQa();
    $buscar = $origem->prepare("SELECT n.id, n.id_empresa, n.numero_nfse, n.competencia, n.valor_total, n.atualizado_em, n.emitente,
        n.rascunho_json, n.payload_json, COALESCE(e.cnpj, '') cnpj,
        COALESCE(NULLIF(e.nome_fantasia, ''), NULLIF(e.razao_social, ''), n.empresa) nome_fantasia
        FROM nfse_emissoes n LEFT JOIN sol_empresas e ON e.id = n.id_empresa WHERE n.id = ? AND n.status = 'autorizada'");
    $duplicado = $destino->prepare("SELECT id, cnpj FROM lancamentos WHERE tipo='Nota Fiscal' AND ndocumento=?");
    $inserir = $destino->prepare("INSERT INTO lancamentos
        (cnpj,nomefantasia,ndocumento,tipo,dataemissao,vencimento,categoria,parcela,nparcela,conta,competencia,centrocusto,obs,situacao,datapgto,valor,acrescimo,desconto,valortotal)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,NULL,?,?,?,?)");
    $inserirComId = $destino->prepare("INSERT INTO lancamentos
        (id,cnpj,nomefantasia,ndocumento,tipo,dataemissao,vencimento,categoria,parcela,nparcela,conta,competencia,centrocusto,obs,situacao,datapgto,valor,acrescimo,desconto,valortotal)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NULL,?,?,?,?)");
    $buscarIdRollback = $destino->prepare("SELECT id, cnpj FROM lancamentos_backup_codex_20260806_46_acop_jul
        WHERE tipo='Nota Fiscal' AND conta='Acop Files' AND competencia='07/2026' AND ndocumento=?");
    $idEmUso = $destino->prepare("SELECT id FROM lancamentos WHERE id=? LIMIT 1");
    $resultado = array('enviados' => 0, 'ignorados' => 0, 'ids_reutilizados' => array(), 'erros' => array());
    $processar = array();
    foreach ($itens as $item) {
        $id = isset($item['id']) ? (int)$item['id'] : 0;
        $buscar->execute(array($id)); $nota = $buscar->fetch();
        if (!$nota || empty($nota['numero_nfse'])) { $resultado['erros'][] = "NFS-e $id nao encontrada ou nao autorizada."; continue; }
        $cnpjNota = normalizarCnpjContas($nota['cnpj']);
        if (strlen($cnpjNota) !== 14) {
            $resultado['erros'][] = 'NFS-e ' . $nota['numero_nfse'] . ' com CNPJ inválido no cadastro da empresa do Fechamento.';
            continue;
        }
        $fornecedoresNota = fornecedoresContasResolvidosPorCnpj($destino, $cnpjNota);
        if (count($fornecedoresNota) === 0) {
            $resultado['erros'][] = 'NFS-e ' . $nota['numero_nfse'] . ' sem cadastro correspondente no Contas a Receber.';
            continue;
        }
        if (count($fornecedoresNota) > 1) {
            $resultado['erros'][] = 'NFS-e ' . $nota['numero_nfse'] . ' com CNPJ duplicado no cadastro do Contas a Receber.';
            continue;
        }
        $nomeEmissao = nomeTomadorPayloadFocus($nota);
        if (!$nomeEmissao) {
            $resultado['erros'][] = 'NFS-e ' . $nota['numero_nfse'] . ' sem nome do tomador no payload enviado à Focus.';
            continue;
        }
        $vinculoNome = vinculoNomeFantasiaContas($destino, cnpjTomadorPayloadFocus($nota), $nomeEmissao);
        if (empty($vinculoNome['ok'])) {
            $resultado['erros'][] = 'NFS-e ' . $nota['numero_nfse'] . ': ' . $vinculoNome['motivo'] . '.';
            continue;
        }
        $nota['nome_emissao'] = $vinculoNome['nomefantasia'];
        $observacaoInformada = trim(isset($item['obs']) ? (string)$item['obs'] : '');
        if ($observacaoInformada === '') {
            $historicoPagamento = formaPagamentoUltimoLancamentoContas($destino, $cnpjNota, $nota['nome_emissao']);
            $observacaoInformada = $historicoPagamento['forma_pagamento'];
        }
        if ($observacaoInformada === '') {
            $resultado['erros'][] = 'NFS-e ' . $nota['numero_nfse'] . ' sem forma de pagamento no histórico do cliente.';
            continue;
        }
        $item['obs'] = $observacaoInformada;
        $fornecedorNota = $fornecedoresNota[0];
        $processar[] = array('item' => $item, 'nota' => $nota, 'fornecedor' => $fornecedorNota);
    }
    usort($processar, function($a, $b) {
        return compararOrdemNotasContas($a['nota'], $b['nota']);
    });

    $destino->beginTransaction();
    foreach ($processar as $registroEnvio) {
        $item = $registroEnvio['item'];
        $nota = $registroEnvio['nota'];
        $fornecedor = $registroEnvio['fornecedor'];
        $cnpj = normalizarCnpjContas($nota['cnpj']);
        $vencimento = vencimentoNfseEmitida($nota);
        if (strlen($cnpj) !== 14 || !$vencimento) { $resultado['erros'][] = 'NFS-e ' . $nota['numero_nfse'] . ' sem CNPJ valido ou vencimento registrado na nota emitida.'; continue; }
        // A competencia do Contas a Receber e sempre a competencia da emissao
        // (mes anterior ao lote), nunca o mes da data em que o envio e executado.
        $competenciaDestino = trim((string)$nota['competencia']);
        if (!preg_match('/^(0[1-9]|1[0-2])\/\d{4}$/', $competenciaDestino)) {
            $resultado['erros'][] = 'NFS-e ' . $nota['numero_nfse'] . ' sem competência válida na emissão.';
            continue;
        }
        $valorNota = valorNfseEmitida($nota);
        if (!$valorNota) {
            $resultado['erros'][] = 'NFS-e ' . $nota['numero_nfse'] . ' sem valor no payload final enviado à Focus.';
            continue;
        }
        $duplicado->execute(array($nota['numero_nfse']));
        $existe = false;
        foreach ($duplicado->fetchAll() as $registro) {
            if (normalizarCnpjContas($registro['cnpj']) === $cnpj) { $existe = true; break; }
        }
        if ($existe) { $resultado['ignorados']++; continue; }
        $categoria = trim(isset($item['categoria']) ? $item['categoria'] : '');
        if ($categoria === '') $categoria = 'Guarda de Documentos';
        $acrescimo = valorDecimalContas(isset($item['acrescimo']) ? $item['acrescimo'] : 0);
        $desconto = valorDecimalContas(isset($item['desconto']) ? $item['desconto'] : 0);
        $valor = $valorNota;
        $nomeFantasia = $nota['nome_emissao'];
        $cnpjDestino = formatarCnpjContas($cnpj);
        $conta = strtoupper(trim((string)$nota['emitente'])) === 'GLOBAL' ? 'Global Box' : 'Acop Files';
        $unidadeObservacao = unidadeObservacaoPorNotaContas(
            $nota['emitente'],
            $nota['id_empresa'],
            $nota['nome_fantasia']
        );
        $observacao = montarObservacaoComUnidadeContas(
            isset($item['obs']) ? $item['obs'] : '',
            $unidadeObservacao
        );
        $parametros = array($cnpjDestino, $nomeFantasia, $nota['numero_nfse'], 'Nota Fiscal', substr($nota['atualizado_em'],0,10), $vencimento,
            $categoria, '', '', $conta, $competenciaDestino, 'Receita', $observacao, 'aberto',
            $valor, $acrescimo, $desconto, round($valor + $acrescimo - $desconto, 2));

        $idRollback = null;
        if ($conta === 'Acop Files' && $competenciaDestino === '07/2026') {
            $buscarIdRollback->execute(array($nota['numero_nfse']));
            foreach ($buscarIdRollback->fetchAll() as $registroBackup) {
                $idCandidato = (int) $registroBackup['id'];
                if ($idCandidato >= 116212 && $idCandidato <= 116257 && normalizarCnpjContas($registroBackup['cnpj']) === $cnpj) {
                    $idEmUso->execute(array($idCandidato));
                    if (!$idEmUso->fetch()) $idRollback = $idCandidato;
                    break;
                }
            }
        }

        if ($idRollback !== null) {
            array_unshift($parametros, $idRollback);
            $inserirComId->execute($parametros);
            $resultado['ids_reutilizados'][] = $idRollback;
        } else {
            $inserir->execute($parametros);
        }
        $resultado['enviados']++;
    }
    $destino->commit();
    jsonResponse(array('ok' => true, 'resultado' => $resultado));
} catch (Exception $e) {
    if (isset($destino) && $destino->inTransaction()) $destino->rollBack();
    jsonResponse(array('ok' => false, 'mensagem' => $e->getMessage()), 500);
}
