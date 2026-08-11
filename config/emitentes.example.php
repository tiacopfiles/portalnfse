<?php
// Copie para emitentes.php e preencha os dados/tokens somente no servidor.
function getEmitentes() {
    return array(
        'EMPRESA' => array(
            'nome' => 'EMPRESA EXEMPLO',
            'razao_social' => 'EMPRESA EXEMPLO LTDA',
            'token_homologacao' => '',
            'token_producao' => '',
            'cnpj' => '',
            'inscricao_municipal' => '',
            'codigo_municipio' => '',
            'simples_nacional' => false,
            'regime_especial' => '',
            'natureza_operacao' => 1,
            'endpoint' => 'nfsen',
        ),
    );
}

function getEndpointEmitente($emitente) {
    $ep = is_array($emitente) && isset($emitente['endpoint']) ? $emitente['endpoint'] : 'nfse';
    return ($ep === 'nfsen') ? 'nfsen' : 'nfse';
}

function getEmitente($codigo) {
    $todos = getEmitentes();
    return isset($todos[$codigo]) ? $todos[$codigo] : null;
}

function emitentePadrao() {
    foreach (getEmitentes() as $codigo => $emitente) {
        return $codigo;
    }
    return null;
}

function getTokenEmitente($emitente) {
    if (defined('FOCUS_AMBIENTE') && FOCUS_AMBIENTE === 'producao') {
        return $emitente['token_producao'];
    }
    return $emitente['token_homologacao'];
}

function tokenQualquerEmitente() {
    foreach (getEmitentes() as $emitente) {
        $token = getTokenEmitente($emitente);
        if ($token !== '') return $token;
    }
    return '';
}

function emitentesPublicos() {
    $publicos = array();
    foreach (getEmitentes() as $codigo => $emitente) {
        $publicos[] = array(
            'codigo' => $codigo,
            'nome' => $emitente['nome'],
            'razao_social' => $emitente['razao_social'],
            'cnpj' => $emitente['cnpj'],
            'inscricao_municipal' => $emitente['inscricao_municipal'],
            'codigo_municipio' => $emitente['codigo_municipio'],
            'simples_nacional' => $emitente['simples_nacional'],
            'natureza_operacao' => $emitente['natureza_operacao'],
        );
    }
    return $publicos;
}
