<?php
// Catálogo fiscal por TIPO DE SERVIÇO (parametros DEISS/Indaiatuba).
// Fonte: documento "Mapeamento de Parametros para Emissao de NFS-e".
//
// >>> VALIDAR TODOS OS CODIGOS/ALIQUOTAS COM A CONTABILIDADE ANTES DE PRODUCAO <<<
//
// A deteccao do tipo de servico é feita por palavra-chave no nome do servico
// que vem do relatorio (sol_detalhes_lancamentos.servico). O operador SEMPRE
// revisa e pode corrigir na tela antes de emitir.

function catalogoServicos() {
    return array(

        'armazenamento' => array(
            'rotulo'                       => 'Armazenamento / Guarda',
            'palavras'                     => array('armazen', 'guarda', 'storage', 'box', 'caixa'),
            'item_lista_servico'           => '11.04',       // LC 116/2003
            'codigo_tributario_municipio'  => '1104',        // codigo DEISS
            'codigo_tributacao_nacional'   => '110401',      // cTribNac 6 dig (CONFIRMAR subitem)
            'codigo_nbs'                   => '106029000',    // NBS armazenagem
            'descricao_padrao'             => 'Servico de armazenagem',
        ),

        'digitalizacao' => array(
            'rotulo'                       => 'Digitalizacao',
            'palavras'                     => array('digitaliz', 'scan', 'microfilm', 'reprografia'),
            'item_lista_servico'           => '13.04',
            'codigo_tributario_municipio'  => '1304',
            'codigo_tributacao_nacional'   => '130401',      // cTribNac 6 dig (CONFIRMAR subitem)
            'codigo_nbs'                   => '',             // CONFIRMAR NBS de digitalizacao
            'descricao_padrao'             => 'Servico de digitalizacao',
        ),

        'mao_de_obra' => array(
            'rotulo'                       => 'Mao de obra / Fornecimento (ex: UNICAMP)',
            'palavras'                     => array('mao de obra', 'mao-de-obra', 'fornecimento de mao'),
            'item_lista_servico'           => '',             // CONFIRMAR
            'codigo_tributario_municipio'  => '',             // CONFIRMAR
            'codigo_tributacao_nacional'   => '',             // CONFIRMAR
            'codigo_nbs'                   => '',             // NBS de fornecimento de mao de obra (CONFIRMAR)
            'descricao_padrao'             => 'Fornecimento de mao de obra',
            'revisar'                      => true,           // sempre exige revisao manual
        ),

    );
}

// Detecta o tipo de servico pelo nome. Default = armazenamento.
function detectarServico($nomeServico) {
    $nome = strtolower($nomeServico);
    foreach (catalogoServicos() as $chave => $cfg) {
        foreach ($cfg['palavras'] as $p) {
            if ($p !== '' && strpos($nome, $p) !== false) {
                return $chave;
            }
        }
    }
    return 'armazenamento';
}

// Aliquota ISS (%) padrao dos rascunhos.
// Excecoes especificas, como UNICAMP(TEMPORARIO), sao aplicadas no helper
// central do relatorio para nao transformar todo tomador de Campinas em 5%.
function aliquotaPorMunicipio($cidade) {
    return 2.5; // Indaiatuba (padrao informado)
}

// Percentuais aproximados (Lei 12.741 - Lei da Transparencia) informados.
function tributosAproximados() {
    return array(
        'federal'   => 11.33,
        'estadual'  => 0.0,
        'municipal' => 2.50,
    );
}

// Retorna o pacote fiscal sugerido para um conjunto de itens + cidade do tomador.
function sugerirFiscal($itens, $cidadeTomador) {
    // tipo de servico: usa o primeiro item (ou o mais frequente)
    $tipo = 'armazenamento';
    if (is_array($itens) && count($itens) > 0) {
        $tipo = detectarServico(isset($itens[0]['servico']) ? $itens[0]['servico'] : '');
    }
    $cat = catalogoServicos();
    $cfg = isset($cat[$tipo]) ? $cat[$tipo] : $cat['armazenamento'];

    return array(
        'tipo_servico'                 => $tipo,
        'rotulo'                       => $cfg['rotulo'],
        'item_lista_servico'           => $cfg['item_lista_servico'],
        'codigo_tributario_municipio'  => $cfg['codigo_tributario_municipio'],
        'codigo_tributacao_nacional'   => isset($cfg['codigo_tributacao_nacional']) ? $cfg['codigo_tributacao_nacional'] : '',
        'codigo_nbs'                   => $cfg['codigo_nbs'],
        'descricao_padrao'             => $cfg['descricao_padrao'],
        'aliquota'                     => aliquotaPorMunicipio($cidadeTomador),
        'revisar'                      => isset($cfg['revisar']) ? $cfg['revisar'] : false,
    );
}
