<?php

function contasReceberQa() {
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    $arquivo = __DIR__ . '/../config/contasareceber.php';
    if (!is_file($arquivo)) throw new Exception('Configuracao do Contas a Receber nao encontrada.');
    $cfg = require $arquivo;
    if (!is_array($cfg) || empty($cfg['database']) || $cfg['database'] !== 'contasareceber') {
        throw new Exception('A integracao de producao aceita somente o banco contasareceber.');
    }

    $dsn = 'mysql:host=' . $cfg['host'] . ';port=' . (int)$cfg['port'] . ';dbname=' . $cfg['database'] . ';charset=utf8';
    $pdo = new PDO($dsn, $cfg['username'], $cfg['password'], array(
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ));
    return $pdo;
}

function normalizarCnpjContas($valor) {
    return preg_replace('/\D/', '', strip_tags((string)$valor));
}

function formatarCnpjContas($valor) {
    $cnpj = normalizarCnpjContas($valor);
    if (strlen($cnpj) !== 14) return $cnpj;
    return substr($cnpj, 0, 2) . '.' . substr($cnpj, 2, 3) . '.' . substr($cnpj, 5, 3) . '/' . substr($cnpj, 8, 4) . '-' . substr($cnpj, 12, 2);
}

function valorDecimalContas($valor) {
    $valor = trim(str_replace('R$', '', (string)$valor));
    if (strpos($valor, ',') !== false) $valor = str_replace(array('.', ','), array('', '.'), $valor);
    return round((float)$valor, 2);
}

function dataIsoContas($valor) {
    $valor = trim((string)$valor);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) return null;
    $dt = DateTime::createFromFormat('Y-m-d', $valor);
    return ($dt && $dt->format('Y-m-d') === $valor) ? $valor : null;
}

function fornecedoresContasPorCnpj($pdo, $cnpj) {
    $st = $pdo->query('SELECT cnpj, nomefantasia FROM fornecedor');
    $normalizado = normalizarCnpjContas($cnpj);
    $encontrados = array();
    foreach ($st->fetchAll() as $fornecedor) {
        if (normalizarCnpjContas($fornecedor['cnpj']) === $normalizado) $encontrados[] = $fornecedor;
    }
    return $encontrados;
}

function nomeFornecedorVinculadoPorCnpjContas($cnpj) {
    static $vinculos = null;
    if ($vinculos === null) {
        $arquivo = __DIR__ . '/../config/vinculos_fornecedor_duplicado.php';
        $vinculos = is_file($arquivo) ? require $arquivo : array();
        if (!is_array($vinculos)) $vinculos = array();
    }
    $normalizado = normalizarCnpjContas($cnpj);
    return isset($vinculos[$normalizado]) ? trim((string)$vinculos[$normalizado]) : '';
}

function fornecedoresContasResolvidosPorCnpj($pdo, $cnpj) {
    $encontrados = fornecedoresContasPorCnpj($pdo, $cnpj);
    $nomeVinculado = nomeFornecedorVinculadoPorCnpjContas($cnpj);
    if ($nomeVinculado === '') return $encontrados;

    $chaveVinculada = normalizarNomeVinculoContas($nomeVinculado);
    $resolvidos = array();
    foreach ($encontrados as $fornecedor) {
        if (normalizarNomeVinculoContas($fornecedor['nomefantasia']) === $chaveVinculada) {
            $resolvidos[] = $fornecedor;
        }
    }
    return $resolvidos;
}

function fornecedorContasPorCnpj($pdo, $cnpj) {
    $encontrados = fornecedoresContasResolvidosPorCnpj($pdo, $cnpj);
    return count($encontrados) === 1 ? $encontrados[0] : false;
}

function extrairFormaPagamentoObservacaoContas($observacao) {
    $texto = trim(preg_replace('/\s+/u', ' ', (string)$observacao));
    if ($texto === '') return '';

    if (preg_match('/^boleto\b/ui', $texto)) return 'Boleto';
    if (preg_match('/^dep[oó]sito\s+(banco\s+[^(]+)/ui', $texto, $m)) {
        $banco = trim(rtrim($m[1], " \t\n\r\0\x0B,.;-"));
        return $banco !== '' ? "Depósito\n" . $banco : 'Depósito';
    }

    $parentese = strpos($texto, '(');
    if ($parentese !== false) $texto = trim(substr($texto, 0, $parentese));
    return trim(rtrim($texto, " \t\n\r\0\x0B,.;-"));
}

function formaPagamentoUltimoLancamentoContas($pdo, $cnpj, $nomeFantasia = '') {
    static $cacheCnpj = array();
    static $cacheNome = array();
    static $buscarCnpj = null;
    static $buscarNome = null;

    $normalizado = normalizarCnpjContas($cnpj);
    if (!array_key_exists($normalizado, $cacheCnpj)) {
        if ($buscarCnpj === null) {
            $buscarCnpj = $pdo->prepare("SELECT obs FROM lancamentos
                WHERE REPLACE(REPLACE(REPLACE(REPLACE(cnpj, '.', ''), '/', ''), '-', ''), ' ', '') = ?
                  AND COALESCE(TRIM(obs), '') <> ''
                ORDER BY id DESC LIMIT 1");
        }
        $buscarCnpj->execute(array($normalizado));
        $registro = $buscarCnpj->fetch();
        $cacheCnpj[$normalizado] = $registro ? extrairFormaPagamentoObservacaoContas($registro['obs']) : '';
    }
    if ($cacheCnpj[$normalizado] !== '') {
        return array('forma_pagamento' => $cacheCnpj[$normalizado], 'origem' => 'cnpj');
    }

    $chaveNome = normalizarNomeVinculoContas($nomeFantasia);
    if ($chaveNome === '') return array('forma_pagamento' => '', 'origem' => '');
    if (!array_key_exists($chaveNome, $cacheNome)) {
        if ($buscarNome === null) {
            $buscarNome = $pdo->prepare("SELECT obs FROM lancamentos
                WHERE TRIM(nomefantasia) = ?
                  AND COALESCE(TRIM(obs), '') <> ''
                ORDER BY id DESC LIMIT 1");
        }
        $buscarNome->execute(array(trim((string)$nomeFantasia)));
        $registro = $buscarNome->fetch();
        $cacheNome[$chaveNome] = $registro ? extrairFormaPagamentoObservacaoContas($registro['obs']) : '';
    }
    return array(
        'forma_pagamento' => $cacheNome[$chaveNome],
        'origem' => $cacheNome[$chaveNome] !== '' ? 'nome_fantasia' : '',
    );
}

function normalizarNomeVinculoContas($valor) {
    $valor = strtoupper(trim(strip_tags((string)$valor)));
    $convertido = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $valor);
    if ($convertido !== false) $valor = $convertido;
    return trim(preg_replace('/[^A-Z0-9]+/', ' ', $valor));
}

function todosFornecedoresContas($pdo) {
    static $fornecedores = null;
    if ($fornecedores === null) {
        $fornecedores = $pdo->query('SELECT cnpj, nomefantasia FROM fornecedor')->fetchAll();
    }
    return $fornecedores;
}

function nomesDistintosFornecedoresContas($fornecedores) {
    $nomes = array();
    foreach ($fornecedores as $fornecedor) {
        $chave = normalizarNomeVinculoContas($fornecedor['nomefantasia']);
        if ($chave !== '' && !isset($nomes[$chave])) $nomes[$chave] = $fornecedor['nomefantasia'];
    }
    return $nomes;
}

/**
 * Localiza o nome fantasia padronizado sem alterar o CNPJ que sera gravado.
 * O CNPJ da emissao e a referencia principal. Quando o payload mistura o CNPJ
 * do fechamento com outro tomador, um nome cadastrado no final da razao social
 * (ex.: FUNCAMP) prevalece. Filiais sem cadastro exato podem usar a raiz do CNPJ
 * somente quando todas apontam para o mesmo nome fantasia.
 */
function vinculoNomeFantasiaContas($pdo, $cnpjEmissao, $nomeEmissao) {
    $cnpj = normalizarCnpjContas($cnpjEmissao);
    $nomeNormalizado = normalizarNomeVinculoContas($nomeEmissao);
    if (strlen($cnpj) !== 14 || $nomeNormalizado === '') {
        return array('ok' => false, 'motivo' => 'CNPJ ou nome do tomador ausente na emissão');
    }

    $todos = todosFornecedoresContas($pdo);
    $exatos = array();
    $mesmaRaiz = array();
    $terminais = array();
    foreach ($todos as $fornecedor) {
        $cnpjFornecedor = normalizarCnpjContas($fornecedor['cnpj']);
        $nomeFornecedor = normalizarNomeVinculoContas($fornecedor['nomefantasia']);
        if ($cnpjFornecedor === $cnpj) $exatos[] = $fornecedor;
        if (strlen($cnpjFornecedor) === 14 && substr($cnpjFornecedor, 0, 8) === substr($cnpj, 0, 8)) {
            $mesmaRaiz[] = $fornecedor;
        }
        if (strlen($nomeFornecedor) >= 5) {
            $sufixo = ' ' . $nomeFornecedor;
            $texto = ' ' . $nomeNormalizado;
            if (substr($texto, -strlen($sufixo)) === $sufixo) {
                $terminais[$nomeFornecedor] = array(
                    'nomefantasia' => $fornecedor['nomefantasia'],
                    'cnpj' => $cnpjFornecedor,
                );
            }
        }
    }

    $nomeVinculado = nomeFornecedorVinculadoPorCnpjContas($cnpj);
    if ($nomeVinculado !== '' && count($exatos) > 0) {
        $chaveVinculada = normalizarNomeVinculoContas($nomeVinculado);
        foreach ($exatos as $fornecedorExato) {
            if (normalizarNomeVinculoContas($fornecedorExato['nomefantasia']) === $chaveVinculada) {
                return array(
                    'ok' => true,
                    'nomefantasia' => $fornecedorExato['nomefantasia'],
                    'origem' => 'vinculo_manual_cnpj_duplicado'
                );
            }
        }
    }

    if (count($exatos) === 1) {
        $nomeExato = normalizarNomeVinculoContas($exatos[0]['nomefantasia']);
        $relacionado = strpos(' ' . $nomeNormalizado . ' ', ' ' . $nomeExato . ' ') !== false
            || strpos(' ' . $nomeExato . ' ', ' ' . $nomeNormalizado . ' ') !== false;
        similar_text($nomeNormalizado, $nomeExato, $similaridadeExata);
        if (!$relacionado && $similaridadeExata < 50 && count($terminais) === 1) {
            $terminal = reset($terminais);
            if (substr($terminal['cnpj'], 0, 8) !== substr($cnpj, 0, 8)) {
                return array('ok' => true, 'nomefantasia' => $terminal['nomefantasia'], 'origem' => 'nome_final_emissao');
            }
        }
        return array('ok' => true, 'nomefantasia' => $exatos[0]['nomefantasia'], 'origem' => 'cnpj_emissao');
    }
    if (count($exatos) > 1) {
        $nomesExatos = nomesDistintosFornecedoresContas($exatos);
        if (count($nomesExatos) === 1) {
            return array('ok' => true, 'nomefantasia' => reset($nomesExatos), 'origem' => 'cnpj_emissao_repetido_mesmo_nome');
        }
        return array('ok' => false, 'motivo' => 'CNPJ da emissão possui nomes fantasia diferentes no Contas a Receber');
    }

    $nomesRaiz = nomesDistintosFornecedoresContas($mesmaRaiz);
    if (count($nomesRaiz) === 1) {
        return array('ok' => true, 'nomefantasia' => reset($nomesRaiz), 'origem' => 'raiz_cnpj_emissao');
    }
    if (count($terminais) === 1) {
        $terminal = reset($terminais);
        return array('ok' => true, 'nomefantasia' => $terminal['nomefantasia'], 'origem' => 'nome_final_emissao');
    }

    return array('ok' => false, 'motivo' => 'Nome fantasia da emissão sem vínculo único no Contas a Receber');
}

function validarPadroesContas($pdo) {
    $regras = array(array('tipo','Nota Fiscal','Tipo Nota Fiscal não cadastrado'),array('categoria','Guarda de Documentos','Categoria Guarda de Documentos não cadastrada'),array('contas','Acop Files','Conta Acop Files não cadastrada'),array('centrodecusto','Receita','Centro de Custo Receita não cadastrado'),array('situacao','aberto','Situação aberto não cadastrada'));
    $erros = array();
    foreach ($regras as $regra) { $st = $pdo->prepare('SELECT nome FROM `' . $regra[0] . '` WHERE nome = ? LIMIT 1'); $st->execute(array($regra[1])); if (!$st->fetch()) $erros[] = $regra[2]; }
    return $erros;
}
