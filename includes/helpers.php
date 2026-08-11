<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/emitentes.php';
require_once __DIR__ . '/../config/servicos_fiscais.php';
require_once __DIR__ . '/../config/vencimentos_clientes.php';
require_once __DIR__ . '/FocusNfeService.php';

// Acesso seguro a chave de array (substitui o operador ?? do PHP 7)
function arr_get($arr, $key, $default = '') {
    return (is_array($arr) && isset($arr[$key]) && $arr[$key] !== null) ? $arr[$key] : $default;
}

function jsonResponse($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function apenasNumeros($v) {
    return preg_replace('/\D/', '', $v);
}

// Busca ou cria cache do IBGE para um CEP (usa o token de qualquer emitente)
function buscarIbge($cep) {
    $cep = apenasNumeros($cep);
    if (strlen($cep) !== 8) return null;

    $pdo = getDB();
    $st  = $pdo->prepare("SELECT codigo_municipio FROM nfse_ibge_cache WHERE cep = ?");
    $st->execute(array($cep));
    $row = $st->fetch();
    if ($row) return $row['codigo_municipio'];

    $focus = new FocusNfeService();
    $resp  = $focus->buscarIbgePorCep($cep);
    if ($resp['ok'] && is_array($resp['data']) && !empty($resp['data']['municipio']['codigo_ibge'])) {
        $ibge = $resp['data']['municipio']['codigo_ibge'];
        $muni = isset($resp['data']['municipio']['nome']) ? $resp['data']['municipio']['nome'] : '';
        $uf   = isset($resp['data']['estado']['sigla']) ? $resp['data']['estado']['sigla'] : '';
        gravarCacheIbge($pdo, $cep, $ibge, $muni, $uf);
        return $ibge;
    }

    // Fallback: o endpoint de CEP da Focus pode nao responder em homologacao.
    // ViaCEP tambem devolve o codigo IBGE e evita omitir o endereco do tomador.
    $ch = curl_init();
    curl_setopt_array($ch, array(
        CURLOPT_URL            => 'https://viacep.com.br/ws/' . $cep . '/json/',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_CAINFO         => __DIR__ . '/../config/cacert.pem',
    ));
    $body = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http >= 200 && $http < 300 && $body) {
        $viaCep = json_decode($body, true);
        if (is_array($viaCep) && empty($viaCep['erro']) && !empty($viaCep['ibge'])) {
            $ibge = apenasNumeros($viaCep['ibge']);
            $muni = arr_get($viaCep, 'localidade', '');
            $uf   = arr_get($viaCep, 'uf', '');
            gravarCacheIbge($pdo, $cep, $ibge, $muni, $uf);
            return $ibge;
        }
    }

    return null;
}

function gravarCacheIbge($pdo, $cep, $ibge, $municipio, $uf) {
    $ins = $pdo->prepare(
        "INSERT INTO nfse_ibge_cache (cep, codigo_municipio, municipio, uf) VALUES (?,?,?,?)
         ON DUPLICATE KEY UPDATE
            codigo_municipio=VALUES(codigo_municipio),
            municipio=VALUES(municipio),
            uf=VALUES(uf)"
    );
    $ins->execute(array($cep, $ibge, $municipio, $uf));
}

function isUnicampTemporario($relatorio, $empresa) {
    return (int) arr_get($relatorio, 'id_empresa', arr_get($empresa, 'id', 0)) === 6882;
}

function isPreventSedeDigitalizacao($relatorio, $empresa) {
    return (int) arr_get($relatorio, 'id_empresa', arr_get($empresa, 'id', 0)) === 6842;
}

function aplicarFiscalUnicampTemporario(&$fiscal) {
    $fiscal['item_lista_servico'] = '17.05';
    $fiscal['codigo_tributario_municipio'] = '1705';
    $fiscal['codigo_tributacao_nacional'] = '170501';
    $fiscal['codigo_nbs'] = '118012100';
    $fiscal['aliquota'] = 5.0;
}

function valoresRetencoesUnicampTemporario($valorTotal) {
    $valor = (float) $valorTotal;
    return array(
        'valor_irrf' => round($valor * 0.048, 2),
        'valor_issqn_apurado' => round($valor * 0.05, 2),
        'valor_cp' => round($valor * 0.11, 2),
    );
}

function aplicarRegraCampinasMaoObra(&$payload, $codNac, $codigoMunicipioPrestacao, $codigoMunicipioTomador) {
    if (
        apenasNumeros($codigoMunicipioPrestacao) === '3509502' &&
        apenasNumeros($codigoMunicipioTomador) === '3509502' &&
        apenasNumeros($codNac) === '170501'
    ) {
        $payload['codigo_tributacao_municipal_iss'] = '001';
        $payload['codigo_nbs'] = '118012100';
        return true;
    }
    return false;
}

function normalizarBairroFuncamp($empresa, $complemento, $bairro) {
    $razao = mb_strtoupper(arr_get($empresa, 'razao_social', '') . ' ' . arr_get($empresa, 'nome_fantasia', ''), 'UTF-8');
    if (strpos($razao, 'FUNCAMP') === false) {
        return array('complemento' => $complemento, 'bairro' => $bairro);
    }

    $bairroCompleto = 'PARQUE II DO POLO DE ALTA TECNOLOGIA CAMPINAS';
    $compNorm = mb_strtoupper(trim($complemento), 'UTF-8');
    $bairroNorm = mb_strtoupper(trim($bairro), 'UTF-8');
    if ($compNorm === $bairroCompleto || strpos($bairroNorm, 'PARQUE II DO POLO DE ALTA TECN') === 0) {
        return array('complemento' => '', 'bairro' => $bairroCompleto);
    }

    return array('complemento' => $complemento, 'bairro' => $bairro);
}

function regrasVencimentosClientes() {
    static $regras = null;
    if ($regras === null) {
        $regras = require __DIR__ . '/../config/vencimentos_clientes.php';
        if (!is_array($regras)) $regras = array();
    }
    return $regras;
}

function dataBaseEmissaoVencimento() {
    try {
        return new DateTime('now', new DateTimeZone('America/Sao_Paulo'));
    } catch (Exception $e) {
        return new DateTime();
    }
}

function ultimoDiaUtilMes($data) {
    $dt = clone $data;
    $dt->modify('last day of this month');
    while ((int) $dt->format('N') >= 6) {
        $dt->modify('-1 day');
    }
    return $dt;
}

function calcularDataVencimentoRegra($regra, $base = null) {
    if (!is_array($regra)) return null;
    $base = $base instanceof DateTime ? clone $base : dataBaseEmissaoVencimento();
    $tipo = arr_get($regra, 'tipo', '');

    if ($tipo === 'dias') {
        $dias = (int) arr_get($regra, 'dias', 0);
        if ($dias <= 0) return null;
        $base->modify('+' . $dias . ' days');
        return $base;
    }

    if ($tipo === 'ultimo_dia_util') {
        return ultimoDiaUtilMes($base);
    }

    if ($tipo === 'dia_fixo') {
        $dia = (int) arr_get($regra, 'dia', 0);
        if ($dia <= 0) return null;

        $ano = (int) $base->format('Y');
        $mes = (int) $base->format('m');
        if ($dia >= 1 && $dia <= 3) {
            $mes++;
            if ($mes > 12) {
                $mes = 1;
                $ano++;
            }
        }

        $ultimoDia = cal_days_in_month(CAL_GREGORIAN, $mes, $ano);
        if ($dia > $ultimoDia) {
            $dt = new DateTime(sprintf('%04d-%02d-01', $ano, $mes), $base->getTimezone());
            $dt->modify('first day of next month');
            return $dt;
        }

        return new DateTime(sprintf('%04d-%02d-%02d', $ano, $mes, $dia), $base->getTimezone());
    }

    return null;
}

function sugerirVencimentoCliente($relatorio, $empresa) {
    $idEmpresa = (int) arr_get($relatorio, 'id_empresa', arr_get($empresa, 'id', 0));
    if ($idEmpresa <= 0) return null;

    $regras = regrasVencimentosClientes();
    if (!isset($regras[$idEmpresa])) return null;

    $dt = calcularDataVencimentoRegra($regras[$idEmpresa]);
    if (!$dt) return null;

    return array(
        'data' => $dt->format('Y-m-d'),
        'data_br' => $dt->format('d/m/Y'),
        'regra' => $regras[$idEmpresa],
    );
}

// Extrai a data que foi efetivamente enviada e impressa na NFS-e.
// O formulario grava "Vencimento: dd/mm/aaaa" nas informacoes complementares
// tanto do rascunho quanto do payload usado na emissao.
function extrairVencimentoNfse($valor) {
    if (is_array($valor)) {
        foreach ($valor as $item) {
            $data = extrairVencimentoNfse($item);
            if ($data) return $data;
        }
        return null;
    }

    if (!is_string($valor) || $valor === '') return null;
    if (!preg_match('/Vencimento\s*:\s*(\d{2})\/(\d{2})\/(\d{4})/i', $valor, $m)) return null;

    $dia = (int) $m[1];
    $mes = (int) $m[2];
    $ano = (int) $m[3];
    if (!checkdate($mes, $dia, $ano)) return null;

    return sprintf('%04d-%02d-%02d', $ano, $mes, $dia);
}

function vencimentoNfseEmitida($emissao) {
    foreach (array('rascunho_json', 'payload_json') as $campo) {
        $json = arr_get($emissao, $campo, '');
        if (!is_string($json) || trim($json) === '') continue;

        $dados = json_decode($json, true);
        $data = is_array($dados) ? extrairVencimentoNfse($dados) : extrairVencimentoNfse($json);
        if ($data) return $data;
    }

    return null;
}

// Retorna o CNPJ do tomador exatamente do payload final enviado a Focus.
// NFS-e municipal usa tomador.cnpj; Ambiente Nacional usa cnpj_tomador.
function cnpjTomadorPayloadFocus($emissao) {
    $json = arr_get($emissao, 'payload_json', '');
    if (!is_string($json) || trim($json) === '') return null;

    $payload = json_decode($json, true);
    if (!is_array($payload)) return null;

    $candidatos = array(arr_get($payload, 'cnpj_tomador', ''));
    $tomador = arr_get($payload, 'tomador', array());
    if (is_array($tomador)) $candidatos[] = arr_get($tomador, 'cnpj', '');

    foreach ($candidatos as $candidato) {
        $cnpj = preg_replace('/\D/', '', (string) $candidato);
        if (strlen($cnpj) === 14) return $cnpj;
    }

    return null;
}

function nomeTomadorPayloadFocus($emissao) {
    $json = arr_get($emissao, 'payload_json', '');
    if (!is_string($json) || trim($json) === '') return null;

    $payload = json_decode($json, true);
    if (!is_array($payload)) return null;

    $candidatos = array(arr_get($payload, 'razao_social_tomador', ''));
    $tomador = arr_get($payload, 'tomador', array());
    if (is_array($tomador)) $candidatos[] = arr_get($tomador, 'razao_social', '');

    foreach ($candidatos as $candidato) {
        $nome = trim(preg_replace('/\s+/u', ' ', (string) $candidato));
        if ($nome !== '') return $nome;
    }

    return null;
}

// Valor que efetivamente compoe a NFS-e enviada a Focus.
// Nao usa o total do Fechamento nem o valor auxiliar de nfse_emissoes.
function valorNfseEmitida($emissao) {
    $json = arr_get($emissao, 'payload_json', '');
    if (!is_string($json) || trim($json) === '') return null;

    $payload = json_decode($json, true);
    if (!is_array($payload)) return null;

    $candidatos = array(arr_get($payload, 'valor_servico', null));
    $servico = arr_get($payload, 'servico', array());
    if (is_array($servico)) $candidatos[] = arr_get($servico, 'valor_servicos', null);

    foreach ($candidatos as $candidato) {
        if ($candidato === null || $candidato === '') continue;
        $texto = trim((string)$candidato);
        if (strpos($texto, ',') !== false) {
            $texto = str_replace(array('.', ','), array('', '.'), $texto);
        }
        if (!is_numeric($texto)) continue;
        $valor = round((float)$texto, 2);
        if ($valor > 0) return $valor;
    }
    return null;
}

function formatarNomeClienteObservacao($nome) {
    $nome = trim(preg_replace('/\s+/u', ' ', (string) $nome));
    if ($nome === '') return '';

    $formatado = mb_convert_case(mb_strtolower($nome, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
    $formatado = preg_replace_callback('/\b(Da|Das|De|Do|Dos|E)\b/u', function($m) {
        return mb_strtolower($m[1], 'UTF-8');
    }, $formatado);
    $formatado = preg_replace(
        array('/\bAbc\b/u', '/\bHsm\b/u', '/\bPa\b/u'),
        array('ABC', 'HSM', 'PA'),
        $formatado
    );
    return $formatado;
}

function montarObservacaoComUnidadeContas($observacao, $unidade) {
    $base = trim(str_replace(array("\r\n", "\r"), "\n", (string) $observacao));
    $unidade = trim((string) $unidade);
    if ($unidade === '') return $base;

    $sufixo = '(' . $unidade . ')';
    if ($base === '') return $sufixo;
    if (substr($base, -strlen($sufixo)) === $sufixo) {
        $base = rtrim(substr($base, 0, -strlen($sufixo)));
    }
    return $base === '' ? $sufixo : $base . "\n" . $sufixo;
}

function unidadeObservacaoPorNotaContas($emitente, $idEmpresa, $clienteFechamento) {
    if (strtoupper(trim((string) $emitente)) !== 'GLOBAL') {
        return formatarNomeClienteObservacao($clienteFechamento);
    }

    static $unidadesGlobal = null;
    if ($unidadesGlobal === null) {
        $arquivo = __DIR__ . '/../config/observacoes_unidade_global.php';
        $unidadesGlobal = file_exists($arquivo) ? require $arquivo : array();
        if (!is_array($unidadesGlobal)) $unidadesGlobal = array();
    }

    $idEmpresa = (int) $idEmpresa;
    return isset($unidadesGlobal[$idEmpresa]) ? $unidadesGlobal[$idEmpresa] : '';
}

function montarObservacaoContas($observacao, $clienteFechamento) {
    return montarObservacaoComUnidadeContas(
        $observacao,
        formatarNomeClienteObservacao($clienteFechamento)
    );
}

function chaveAlfabeticaContas($valor) {
    $chave = mb_strtoupper(trim((string) $valor), 'UTF-8');
    $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $chave);
    return $ascii !== false ? $ascii : $chave;
}

function ehPreventGlobalContas($nota) {
    $emitente = chaveAlfabeticaContas(arr_get($nota, 'emitente', ''));
    $nome = chaveAlfabeticaContas(arr_get($nota, 'nome_fantasia', ''));
    return $emitente === 'GLOBAL' && strpos($nome, 'PREVENT') === 0;
}

function chaveFilialPreventContas($nome) {
    $nome = trim((string) $nome);
    if (preg_match('/\(([^)]*)\)/u', $nome, $m)) return chaveAlfabeticaContas($m[1]);
    return chaveAlfabeticaContas(preg_replace('/^PREVENT(?:\s+SENIOR)?\s*/i', '', $nome));
}

function compararOrdemNotasContas($a, $b) {
    $numeroA = (int) preg_replace('/\D/', '', (string) arr_get($a, 'numero_nfse', ''));
    $numeroB = (int) preg_replace('/\D/', '', (string) arr_get($b, 'numero_nfse', ''));
    if ($numeroA !== $numeroB) return $numeroA < $numeroB ? -1 : 1;

    $cmp = strcmp(
        chaveAlfabeticaContas(arr_get($a, 'emitente', '')),
        chaveAlfabeticaContas(arr_get($b, 'emitente', ''))
    );
    if ($cmp !== 0) return $cmp;

    return strcmp(
        chaveAlfabeticaContas(arr_get($a, 'nome_fantasia', '')),
        chaveAlfabeticaContas(arr_get($b, 'nome_fantasia', ''))
    );
}

// Retorna a proxima DPS configurada para o emitente. A sequencia so avanca
// depois que a Focus aceita o envio, evitando pular numero em erro de validacao.
function prepararSequenciaDps($pdo, $emitente) {
    $st = $pdo->prepare("SELECT serie_dps, proximo_numero_dps FROM nfse_dps_sequencias WHERE emitente = ?");
    $st->execute(array($emitente));
    $row = $st->fetch();
    if (!$row) return null;

    return array(
        'serie_dps'  => (int) $row['serie_dps'],
        'numero_dps' => (int) $row['proximo_numero_dps'],
    );
}

function confirmarSequenciaDps($pdo, $emitente, $numeroDpsUsado) {
    $st = $pdo->prepare(
        "UPDATE nfse_dps_sequencias
         SET proximo_numero_dps = ?, atualizado_em = NOW()
         WHERE emitente = ? AND proximo_numero_dps <= ?"
    );
    $proximo = ((int) $numeroDpsUsado) + 1;
    $st->execute(array($proximo, $emitente, (int) $numeroDpsUsado));
}

function proximaFocusRef($pdo, $refBase) {
    $st = $pdo->prepare("SELECT focus_ref FROM nfse_emissoes WHERE ref = ? OR focus_ref LIKE ?");
    $st->execute(array($refBase, $refBase . '-R%'));
    $maior = 1;
    $refs = $st->fetchAll();

    // Inclui as tentativas arquivadas para jamais reutilizar uma chave que ja
    // representou outra NFS-e na Focus.
    try {
        $stHist = $pdo->prepare("SELECT focus_ref FROM nfse_canceladas WHERE ref = ? OR focus_ref LIKE ?");
        $stHist->execute(array($refBase, $refBase . '-R%'));
        $refs = array_merge($refs, $stHist->fetchAll());
    } catch (Exception $e) {
        // Compatibilidade durante a migracao: a tabela pode ainda nao existir.
    }

    foreach ($refs as $row) {
        $focusRef = arr_get($row, 'focus_ref', '');
        if ($focusRef === $refBase) {
            $maior = max($maior, 1);
        } elseif (preg_match('/^' . preg_quote($refBase, '/') . '-R(\d+)$/', $focusRef, $m)) {
            $maior = max($maior, (int) $m[1]);
        }
    }
    return $refBase . '-R' . ($maior + 1);
}

// Copia todos os dados relevantes de uma tentativa cancelada para um arquivo
// separado. Isso permite preparar uma nova emissao sem apagar numero, PDF, XML
// ou chave Focus da nota anterior.
function arquivarNfseCancelada($pdo, $emissao, $justificativa, $focusCancelamento) {
    $focusRef = arr_get($emissao, 'focus_ref', '');
    if ($focusRef === '') $focusRef = arr_get($emissao, 'ref', '');

    $focusJson = $focusCancelamento === null
        ? null
        : json_encode($focusCancelamento, JSON_UNESCAPED_UNICODE);

    $ins = $pdo->prepare("
        INSERT INTO nfse_canceladas
            (nfse_emissao_id, ref, focus_ref, id_relatorio, id_empresa, empresa,
             emitente, competencia, valor_total, numero_nfse, url_pdf, url_xml,
             rascunho_json, payload_json, focus_status,
             cancelamento_justificativa, focus_cancelamento_json,
             emitida_em, cancelada_em)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE
            cancelamento_justificativa = COALESCE(
                VALUES(cancelamento_justificativa),
                nfse_canceladas.cancelamento_justificativa
            ),
            focus_cancelamento_json = COALESCE(
                VALUES(focus_cancelamento_json),
                nfse_canceladas.focus_cancelamento_json
            )
    ");
    $ins->execute(array(
        arr_get($emissao, 'id', null),
        arr_get($emissao, 'ref', ''),
        $focusRef,
        (int) arr_get($emissao, 'id_relatorio', 0),
        (int) arr_get($emissao, 'id_empresa', 0),
        arr_get($emissao, 'empresa', null),
        arr_get($emissao, 'emitente', null),
        arr_get($emissao, 'competencia', null),
        arr_get($emissao, 'valor_total', null),
        arr_get($emissao, 'numero_nfse', null),
        arr_get($emissao, 'url_pdf', null),
        arr_get($emissao, 'url_xml', null),
        arr_get($emissao, 'rascunho_json', null),
        arr_get($emissao, 'payload_json', null),
        arr_get($emissao, 'focus_status', null),
        $justificativa !== '' ? $justificativa : null,
        $focusJson,
        arr_get($emissao, 'criado_em', null),
    ));

    $st = $pdo->prepare("SELECT id FROM nfse_canceladas WHERE focus_ref = ?");
    $st->execute(array($focusRef));
    return (int) $st->fetchColumn();
}

// Consulta o status de uma nota na Focus (usando o token do emissor dela) e
// atualiza o registro local em nfse_emissoes. Retorna array com ok/status.
function consultarEAtualizar($ref) {
    $pdo = getDB();

    $stE = $pdo->prepare("SELECT * FROM nfse_emissoes WHERE ref = ?");
    $stE->execute(array($ref));
    $rowE = $stE->fetch();
    if (!$rowE) {
        return array('ok' => false, 'ref' => $ref, 'mensagem' => 'Ref nao encontrado no banco');
    }
    $emitente = !empty($rowE['emitente']) ? getEmitente($rowE['emitente']) : null;
    $token    = $emitente ? getTokenEmitente($emitente) : null;
    $resource = $emitente ? getEndpointEmitente($emitente) : 'nfse';

    $focusRef = !empty($rowE['focus_ref']) ? $rowE['focus_ref'] : $ref;

    $focus  = new FocusNfeService($token, $resource);
    $result = $focus->consultar($focusRef);

    if (!$result['ok']) {
        return array(
            'ok'       => false,
            'ref'      => $ref,
            'focus_ref'=> $focusRef,
            'http'     => $result['http'],
            'detalhes' => $result['data'],
        );
    }

    $d      = is_array($result['data']) ? $result['data'] : array();
    $status = arr_get($d, 'status', 'desconhecido');
    // Campos variam entre NFS-e municipal e Nacional
    $numero = arr_get($d, 'numero_nfse', arr_get($d, 'numero', null));
    $pdf    = arr_get($d, 'url_danfse', arr_get($d, 'caminho_pdf_id', arr_get($d, 'url_pdf', null)));
    $xml    = arr_get($d, 'caminho_xml_nota_fiscal', arr_get($d, 'caminho_xml_id', null));
    $msgErr = arr_get($d, 'mensagem_sefaz', arr_get($d, 'erros', null));
    if (is_array($msgErr)) $msgErr = json_encode($msgErr, JSON_UNESCAPED_UNICODE);

    if ($status === 'cancelado') {
        try {
            $pdo->beginTransaction();
            $stLock = $pdo->prepare("SELECT * FROM nfse_emissoes WHERE ref = ? FOR UPDATE");
            $stLock->execute(array($ref));
            $emissao = $stLock->fetch();
            if ($emissao) {
                arquivarNfseCancelada($pdo, $emissao, '', $d);
                $upd = $pdo->prepare("
                    UPDATE nfse_emissoes
                    SET status='cancelada', focus_status=?, cancelada_em=COALESCE(cancelada_em, NOW()),
                        atualizado_em=NOW()
                    WHERE ref=?
                ");
                $upd->execute(array($status, $ref));
            }
            $pdo->commit();
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }

        return array('ok' => true, 'ref' => $ref, 'focus_ref' => $focusRef, 'status' => $status, 'data' => $d);
    }

    $upd = $pdo->prepare("
        UPDATE nfse_emissoes
        SET focus_status = ?,
            status       = CASE
                WHEN ? = 'autorizado'        THEN 'autorizada'
                WHEN ? = 'erro_autorizacao'  THEN 'erro'
                ELSE status
            END,
            numero_nfse   = COALESCE(?, numero_nfse),
            url_pdf       = COALESCE(?, url_pdf),
            url_xml       = COALESCE(?, url_xml),
            mensagem_erro = CASE WHEN ? = 'erro_autorizacao' THEN ? ELSE mensagem_erro END,
            atualizado_em = NOW()
        WHERE ref = ?
    ");
    $upd->execute(array(
        $status, $status, $status,
        $numero, $pdf, $xml,
        $status, $msgErr,
        $ref,
    ));

    return array('ok' => true, 'ref' => $ref, 'focus_ref' => $focusRef, 'status' => $status, 'data' => $d);
}

// Calcula o valor total de UM relatrio (soma quantidade x contrato.preco) e grava no cache.
function calcularEGravarTotal($idRelatorio) {
    $pdo = getDB();
    $st = $pdo->prepare("SELECT id_empresa, data_inicial, data_final FROM sol_relatorios WHERE id = ?");
    $st->execute(array($idRelatorio));
    $rel = $st->fetch();
    if (!$rel) return null;

    $q = $pdo->prepare("
        SELECT COALESCE(SUM(d.quantidade * c.preco), 0) AS total
        FROM sol_lancamentos l
        JOIN sol_detalhes_lancamentos d ON d.id_lancamento = CAST(l.id AS CHAR) AND d.deleted_at IS NULL
        LEFT JOIN sol_contratos c ON c.id = d.servico
        WHERE l.id_empresa = ?
          AND l.deleted_at IS NULL
          AND l.data_cadastro BETWEEN ? AND ?
    ");
    $q->execute(array($rel['id_empresa'], $rel['data_inicial'], $rel['data_final']));
    $total = round((float) $q->fetch()['total'], 2);

    $up = $pdo->prepare("
        INSERT INTO nfse_relatorio_total (id_relatorio, valor_total, calculado_em)
        VALUES (?, ?, NOW())
        ON DUPLICATE KEY UPDATE valor_total = VALUES(valor_total), calculado_em = NOW()
    ");
    $up->execute(array($idRelatorio, $total));
    return $total;
}

// Carrega um relatrio completo: cabealho + empresa (tomador) + lanamentos com itens + total
function carregarRelatorio($idRelatorio) {
    $pdo = getDB();

    $st = $pdo->prepare("SELECT * FROM sol_relatorios WHERE id = ? AND deleted_at IS NULL");
    $st->execute(array($idRelatorio));
    $relatorio = $st->fetch();
    if (!$relatorio) return null;

    $stE = $pdo->prepare("SELECT * FROM sol_empresas WHERE id = ?");
    $stE->execute(array($relatorio['id_empresa']));
    $empresa = $stE->fetch();

    $stL = $pdo->prepare("
        SELECT * FROM sol_lancamentos
        WHERE id_empresa = ?
          AND deleted_at IS NULL
          AND data_cadastro BETWEEN ? AND ?
        ORDER BY requisicao ASC, id ASC
    ");
    $stL->execute(array(
        $relatorio['id_empresa'],
        $relatorio['data_inicial'],
        $relatorio['data_final'],
    ));
    $lancamentos = $stL->fetchAll();

    $itens = array();
    $total = 0.0;
    // IMPORTANTE: detalhe.servico  o ID do CONTRATO (sol_contratos).
    // O preo e o nome do servio vm de sol_contratos; total = quantidade x contrato.preco.
    // (mesma regra usada pela tela "visualizar" do fechamento)
    $stD = $pdo->prepare("
        SELECT d.quantidade, d.servico AS id_contrato,
               c.servico AS nome_servico, c.preco AS preco_contrato
        FROM sol_detalhes_lancamentos d
        LEFT JOIN sol_contratos c ON c.id = d.servico
        WHERE d.id_lancamento = ? AND d.deleted_at IS NULL
        ORDER BY d.id ASC
    ");
    foreach ($lancamentos as $lanc) {
        $stD->execute(array($lanc['id']));
        $detalhes = $stD->fetchAll();
        foreach ($detalhes as $d) {
            $qtd       = (float) arr_get($d, 'quantidade', 0);
            $preco     = (float) arr_get($d, 'preco_contrato', 0);
            $totalItem = $qtd * $preco;
            $itens[] = array(
                'requisicao' => arr_get($lanc, 'requisicao', ''),
                'servico'    => arr_get($d, 'nome_servico', arr_get($d, 'id_contrato', '')),
                'preco'      => $preco,
                'quantidade' => $qtd,
                'total'      => round($totalItem, 2),
            );
            $total += $totalItem;
        }
    }

    return array(
        'relatorio'   => $relatorio,
        'empresa'     => $empresa ? $empresa : array(),
        'lancamentos' => $lancamentos,
        'itens'       => $itens,
        'total'       => round($total, 2),
    );
}

// Valida e normaliza os itens editaveis de um rascunho. O total de cada linha
// sempre e recalculado no servidor; valores enviados pelo navegador nao sao
// considerados fonte de verdade.
function normalizarItensServicoRascunho($itens) {
    if (!is_array($itens) || count($itens) < 1) {
        throw new InvalidArgumentException('Adicione pelo menos um servico ao rascunho');
    }
    if (count($itens) > 100) {
        throw new InvalidArgumentException('O rascunho aceita no maximo 100 servicos');
    }

    $normalizados = array();
    foreach ($itens as $indice => $item) {
        if (!is_array($item)) {
            throw new InvalidArgumentException('Item de servico invalido na linha ' . ($indice + 1));
        }

        $requisicao = trim((string) arr_get($item, 'requisicao', ''));
        $servico = trim((string) arr_get($item, 'servico', ''));
        $quantidade = filter_var(arr_get($item, 'quantidade', null), FILTER_VALIDATE_FLOAT);
        $preco = filter_var(arr_get($item, 'preco', null), FILTER_VALIDATE_FLOAT);

        if ($servico === '') {
            throw new InvalidArgumentException('Informe o nome do servico na linha ' . ($indice + 1));
        }
        if (mb_strlen($servico, 'UTF-8') > 500) {
            throw new InvalidArgumentException('O nome do servico da linha ' . ($indice + 1) . ' excede 500 caracteres');
        }
        if ($quantidade === false || !is_finite((float) $quantidade) || (float) $quantidade <= 0 || (float) $quantidade > 999999999) {
            throw new InvalidArgumentException('Informe uma quantidade valida na linha ' . ($indice + 1));
        }
        if ($preco === false || !is_finite((float) $preco) || (float) $preco < 0 || (float) $preco > 999999999) {
            throw new InvalidArgumentException('Informe um preco valido na linha ' . ($indice + 1));
        }

        $quantidade = round((float) $quantidade, 4);
        $preco = round((float) $preco, 2);
        $normalizados[] = array(
            'requisicao' => limitarTextoUtf8($requisicao, 100),
            'servico' => $servico,
            'quantidade' => $quantidade,
            'preco' => $preco,
            'total' => round($quantidade * $preco, 2),
        );
    }

    return $normalizados;
}

function totalItensServicoRascunho($itens) {
    $total = 0.0;
    foreach ($itens as $item) $total += (float) arr_get($item, 'total', 0);
    return round($total, 2);
}

// Aplica os itens validados ao formulario e aos dados usados para emissao.
function aplicarItensServicoRascunho(&$dados, &$formulario, $itens) {
    $normalizados = normalizarItensServicoRascunho($itens);
    $total = totalItensServicoRascunho($normalizados);
    if ($total <= 0) {
        throw new InvalidArgumentException('O valor total dos servicos deve ser maior que zero');
    }

    if (!isset($formulario['servico']) || !is_array($formulario['servico'])) {
        $formulario['servico'] = array();
    }
    $formulario['itens_servico'] = $normalizados;
    $formulario['servico']['valor_servicos'] = $total;
    $discriminacaoInformada = trim((string) arr_get($formulario['servico'], 'discriminacao', ''));
    $formulario['servico']['discriminacao'] = $discriminacaoInformada !== ''
        ? limitarTextoUtf8($discriminacaoInformada, 2000)
        : montarDiscriminacao($dados['relatorio'], $normalizados);
    $dados['itens'] = $normalizados;
    $dados['total'] = $total;

    return $normalizados;
}

// Gera a discriminaao textual a partir dos itens do relatrio
function montarDiscriminacao($relatorio, $itens) {
    $comp = arr_get($relatorio, 'mes', '') . '/' . arr_get($relatorio, 'ano', '');
    $linhas = array();
    $linhas[] = 'Prestacao de servicos referente a competencia ' . $comp . '.';

    // Consolida itens iguais para evitar repetir o mesmo servico dezenas de vezes.
    // O Ambiente Nacional limita descricao_servico a 2.000 caracteres.
    $agrupados = array();
    foreach ($itens as $it) {
        $preco = (float) arr_get($it, 'preco', 0);
        $chave = arr_get($it, 'servico', '') . '|' . number_format($preco, 2, '.', '');
        if (!isset($agrupados[$chave])) {
            $agrupados[$chave] = array(
                'servico'    => arr_get($it, 'servico', ''),
                'quantidade' => 0,
                'preco'      => $preco,
                'total'      => 0,
            );
        }
        $agrupados[$chave]['quantidade'] += (float) arr_get($it, 'quantidade', 0);
        $agrupados[$chave]['total']      += (float) arr_get($it, 'total', 0);
    }

    foreach ($agrupados as $it) {
        $linhas[] = sprintf(
            '- %s: %s x R$ %s = R$ %s',
            $it['servico'],
            rtrim(rtrim(number_format($it['quantidade'], 2, '.', ''), '0'), '.'),
            number_format($it['preco'], 2, '.', ''),
            number_format($it['total'], 2, '.', '')
        );
    }

    return limitarTextoUtf8(implode("\n", $linhas), 2000);
}

// Limita texto sem cortar caracteres UTF-8 no meio.
function limitarTextoUtf8($texto, $limite) {
    if (mb_strlen($texto, 'UTF-8') <= $limite) return $texto;

    $sufixo = "\nDemais itens conforme relatorio de fechamento.";
    $disponivel = $limite - mb_strlen($sufixo, 'UTF-8');
    return rtrim(mb_substr($texto, 0, $disponivel, 'UTF-8')) . $sufixo;
}

// Separa cadastros antigos em que endereco foi gravado como
// "LOGRADOURO,NUMERO,COMPLEMENTO,BAIRRO", embora esses dados tambem existam
// em colunas proprias. Evita DANFSe com numero e bairro duplicados.
function normalizarEnderecoTomador($logradouro, $numero, $complemento, $bairro) {
    $logradouro = trim($logradouro);
    $numero = trim($numero);
    $complemento = trim($complemento);
    $bairro = trim($bairro);

    $partesBrutas = explode(',', $logradouro);
    $partes = array();
    foreach ($partesBrutas as $parte) {
        $parte = trim($parte);
        if ($parte !== '') $partes[] = $parte;
    }

    if (count($partes) < 2) {
        return array(
            'logradouro' => $logradouro,
            'complemento' => $complemento,
        );
    }

    $normalizar = function($valor) {
        $valor = mb_strtoupper(trim($valor), 'UTF-8');
        $valor = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $valor);
        return preg_replace('/[^A-Z0-9]/', '', $valor);
    };

    $numeroNormalizado = $normalizar($numero);
    $bairroNormalizado = $normalizar($bairro);
    $indiceNumero = -1;
    $indiceBairro = -1;

    foreach ($partes as $i => $parte) {
        $parteNormalizada = $normalizar($parte);
        if ($i > 0 && $indiceNumero < 0 && $numeroNormalizado !== '' && $parteNormalizada === $numeroNormalizado) {
            $indiceNumero = $i;
        }
        if ($i > 0 && $bairroNormalizado !== '' && $parteNormalizada === $bairroNormalizado) {
            $indiceBairro = $i;
        }
    }

    if ($indiceNumero > 0) {
        $logradouroLimpo = implode(', ', array_slice($partes, 0, $indiceNumero));

        // Recupera complemento embutido quando a coluna propria estiver vazia.
        if ($complemento === '') {
            $fimComplemento = ($indiceBairro > $indiceNumero) ? $indiceBairro : count($partes);
            $partesComplemento = array_slice($partes, $indiceNumero + 1, $fimComplemento - $indiceNumero - 1);
            if (!empty($partesComplemento)) $complemento = implode(', ', $partesComplemento);
        }

        return array(
            'logradouro' => $logradouroLimpo,
            'complemento' => $complemento,
        );
    }

    return array(
        'logradouro' => $logradouro,
        'complemento' => $complemento,
    );
}

// Monta o payload da NFS-e NACIONAL (DPS) - formato simplificado da Focus (/v2/nfsen).
// Tomador identificado por CNPJ; local da prestacao = municipio do prestador (Indaiatuba).
// $formulario = formulario editavel completo vindo da tela.
function montarPayloadNacional($dados, $emitente, $formulario = array()) {
    $relatorio = $dados['relatorio'];
    $empresa   = $dados['empresa'];
    $itens     = $dados['itens'];
    $total     = $dados['total'];
    $fiscal    = sugerirFiscal($itens, arr_get($empresa, 'cidade', ''));
    if (isUnicampTemporario($relatorio, $empresa)) aplicarFiscalUnicampTemporario($fiscal);
    $prestador = (isset($formulario['prestador']) && is_array($formulario['prestador']))
        ? $formulario['prestador'] : array();
    $tomador = (isset($formulario['tomador']) && is_array($formulario['tomador']))
        ? $formulario['tomador'] : array();
    $endereco = (isset($tomador['endereco']) && is_array($tomador['endereco']))
        ? $tomador['endereco'] : array();
    $servico = (isset($formulario['servico']) && is_array($formulario['servico']))
        ? $formulario['servico'] : array();

    $ano = (int) arr_get($relatorio, 'ano', date('Y'));
    $mes = (int) arr_get($relatorio, 'mes', date('n'));
    $competencia = sprintf('%04d-%02d-01', $ano, $mes);

    $aliquota = isset($servico['aliquota']) ? (float) $servico['aliquota'] : (float) $fiscal['aliquota'];
    $valorIssqnApurado = isset($servico['valor_issqn_apurado']) ? (float) $servico['valor_issqn_apurado'] : 0.0;
    // Codigo de tributacao nacional do ISSQN: 6 digitos (cTribNac)
    $codNac = '';
    if (!empty($servico['codigo_tributacao_nacional_iss'])) {
        $codNac = apenasNumeros($servico['codigo_tributacao_nacional_iss']);
    } elseif (!empty($servico['item_lista_servico'])) {
        $codBase = apenasNumeros($servico['item_lista_servico']);
        $codNac = strlen($codBase) === 4 ? $codBase . '01' : $codBase;
    }
    if ($codNac === '') $codNac = $fiscal['codigo_tributacao_nacional'];
    if (isUnicampTemporario($relatorio, $empresa)) $codNac = '170501';
    if (isPreventSedeDigitalizacao($relatorio, $empresa)) $codNac = '130401';
    $descr = (isset($servico['discriminacao']) && $servico['discriminacao'] !== '')
                ? $servico['discriminacao'] : montarDiscriminacao($relatorio, $itens);
    $descr = limitarTextoUtf8($descr, 2000);
    $valor = isset($servico['valor_servicos']) ? (float) $servico['valor_servicos'] : (float) $total;
    if ($valorIssqnApurado > 0 && $valor > 0) {
        $aliquota = round(($valorIssqnApurado / $valor) * 100, 4);
    }
    // Retencao: 1=Nao Retido, 2=Retido Tomador, 3=Retido Intermediario
    $issRetido = isset($servico['iss_retido']) ? (bool) $servico['iss_retido'] : false;
    $tipoRetencao = $issRetido ? '2' : '1';
    $finalidadeEmissao = apenasNumeros(arr_get($servico, 'finalidade_emissao', '0'));
    if ($finalidadeEmissao === '') $finalidadeEmissao = '0';
    $consumidorFinal = apenasNumeros(arr_get($servico, 'consumidor_final', '0'));
    if ($consumidorFinal === '') $consumidorFinal = '0';
    // Campo RT do Ambiente Nacional: cIndOp deve ter 6 digitos.
    // Rascunhos antigos guardavam somente indicador_destinatario (indDest).
    $codigoIndicadorOperacao = apenasNumeros(arr_get($servico, 'codigo_indicador_operacao', '030101'));
    if ($codigoIndicadorOperacao === '' || $codigoIndicadorOperacao === '000000') $codigoIndicadorOperacao = '030101';
    $indicadorDestinatario = apenasNumeros(arr_get($servico, 'indicador_destinatario', '0'));
    if ($indicadorDestinatario === '') $indicadorDestinatario = '0';
    $ibsCbsCst = apenasNumeros(arr_get($servico, 'ibs_cbs_situacao_tributaria', '000'));
    if ($ibsCbsCst === '') $ibsCbsCst = '000';
    $ibsCbsClass = apenasNumeros(arr_get($servico, 'ibs_cbs_classificacao_tributaria', '000001'));
    if ($ibsCbsClass === '') $ibsCbsClass = '000001';
    $codigoNbs = apenasNumeros(arr_get($servico, 'codigo_nbs', ''));
    if (isPreventSedeDigitalizacao($relatorio, $empresa)) {
        $codigoNbs = '118065100';
        $codigoIndicadorOperacao = '100301';
        $ibsCbsCst = '000';
        $ibsCbsClass = '000001';
    }
    $pisCofinsCst = apenasNumeros(arr_get($servico, 'situacao_tributaria_pis_cofins', '00'));
    if ($pisCofinsCst === '') $pisCofinsCst = '00';
    $tipoRetencaoPisCofins = apenasNumeros(arr_get($servico, 'tipo_retencao_pis_cofins', '0'));
    if ($tipoRetencaoPisCofins === '') $tipoRetencaoPisCofins = '0';
    $valorIrrf = isset($servico['valor_irrf']) ? (float) $servico['valor_irrf'] : 0.0;
    $valorCsll = isset($servico['valor_csll']) ? (float) $servico['valor_csll'] : 0.0;
    $valorCp = isset($servico['valor_cp']) ? (float) $servico['valor_cp'] : 0.0;
    if (isUnicampTemporario($relatorio, $empresa)) {
        $retencoesUnicamp = valoresRetencoesUnicampTemporario($valor);
        if ($valorIrrf <= 0) $valorIrrf = $retencoesUnicamp['valor_irrf'];
        if ($valorIssqnApurado <= 0) $valorIssqnApurado = $retencoesUnicamp['valor_issqn_apurado'];
        if ($valorCp <= 0) $valorCp = $retencoesUnicamp['valor_cp'];
        $aliquota = 5.0;
    }

    $razaoTom = arr_get($tomador, 'razao_social', arr_get($empresa, 'razao_social', ''));
    if ($razaoTom === '') $razaoTom = arr_get($empresa, 'nome_fantasia', '');
    $cepTomador = apenasNumeros(arr_get($endereco, 'cep', arr_get($empresa, 'cep', '')));
    $ibgeTomador = apenasNumeros(arr_get($endereco, 'codigo_municipio', ''));
    if ($ibgeTomador === '') $ibgeTomador = buscarIbge($cepTomador);
    $municipioIncidenciaOpcao = arr_get($servico, 'municipio_incidencia_opcao', isUnicampTemporario($relatorio, $empresa) ? 'tomador' : 'prestador');
    $codigoMunicipioPrestacao = apenasNumeros(arr_get($servico, 'codigo_municipio_prestacao', ''));
    if ($municipioIncidenciaOpcao === 'tomador') {
        $codigoMunicipioPrestacao = $ibgeTomador !== '' ? $ibgeTomador : buscarIbge($cepTomador);
    } elseif ($municipioIncidenciaOpcao === 'prestador') {
        $codigoMunicipioPrestacao = apenasNumeros(arr_get($prestador, 'codigo_municipio', arr_get($emitente, 'codigo_municipio', '')));
    }
    if ($codigoMunicipioPrestacao === '' && isUnicampTemporario($relatorio, $empresa)) $codigoMunicipioPrestacao = '3509502';
    if ($codigoMunicipioPrestacao === '') $codigoMunicipioPrestacao = apenasNumeros(arr_get($prestador, 'codigo_municipio', arr_get($emitente, 'codigo_municipio', '')));

    // data_emissao recuada alguns minutos para evitar erro E0008 (relogio adiantado
    // em relacao a SEFAZ). Timezone explicito de Sao Paulo.
    try {
        $dtEmissao = new DateTime('now', new DateTimeZone('America/Sao_Paulo'));
        $dtEmissao->modify('-5 minutes');
        $dataEmissao = $dtEmissao->format('c');
    } catch (Exception $e) {
        $dataEmissao = date('c', time() - 300);
    }

    $p = array(
        'data_emissao'                          => $dataEmissao,
        'data_competencia'                      => $competencia,
        'codigo_municipio_emissora'             => (int) arr_get($prestador, 'codigo_municipio', arr_get($emitente, 'codigo_municipio', 0)),
        'cnpj_prestador'                        => apenasNumeros(arr_get($prestador, 'cnpj', arr_get($emitente, 'cnpj', ''))),
        'codigo_opcao_simples_nacional'         => arr_get($emitente, 'simples_nacional', false) ? '3' : '1', // 1=Nao optante
        'regime_especial_tributacao'            => '0', // 0=Nenhum (Regime Normal)
        'razao_social_tomador'                  => $razaoTom,
        'codigo_municipio_prestacao'            => $codigoMunicipioPrestacao,
        'codigo_tributacao_nacional_iss'        => $codNac,
        'descricao_servico'                     => $descr,
        'valor_servico'                         => $valor,
        'tributacao_iss'                        => '1',           // 1=Operacao tributavel (enum)
        'tipo_retencao_iss'                     => $tipoRetencao, // 1=Nao retido
        'situacao_tributaria_pis_cofins'        => str_pad($pisCofinsCst, 2, '0', STR_PAD_LEFT),
        'tipo_retencao_pis_cofins'              => $tipoRetencaoPisCofins, // 0=PIS/COFINS/CSLL Nao Retidos
        'valor_irrf'                            => number_format($valorIrrf, 2, '.', ''),
        'valor_csll'                            => number_format($valorCsll, 2, '.', ''),
        'valor_cp'                              => number_format($valorCp, 2, '.', ''),

        // Campos da Reforma Tributaria / DANFSe v2.0.
        // CST 000 + cClassTrib 000001 representam tributacao regular;
        // em 2026 o Ambiente Nacional aplica as aliquotas de teste:
        // IBS 0,10% e CBS 0,90%.
        'finalidade_emissao'                    => $finalidadeEmissao,      // 0=NFS-e regular
        'consumidor_final'                      => $consumidorFinal,        // 0=Nao
        'codigo_indicador_operacao'             => str_pad($codigoIndicadorOperacao, 6, '0', STR_PAD_LEFT), // cIndOp
        'indicador_destinatario'                => $indicadorDestinatario,  // indDest
        'ibs_cbs_situacao_tributaria'           => str_pad($ibsCbsCst, 3, '0', STR_PAD_LEFT),
        'ibs_cbs_classificacao_tributaria'      => str_pad($ibsCbsClass, 6, '0', STR_PAD_LEFT),

    );
    if ($codigoNbs !== '') $p['codigo_nbs'] = $codigoNbs;
    $regraCampinasMaoObra = aplicarRegraCampinasMaoObra($p, $codNac, $codigoMunicipioPrestacao, $ibgeTomador);

    if (arr_get($emitente, 'simples_nacional', false)) {
        // OPTANTE do Simples: informa a aliquota; a SEFAZ usa o percentual do Simples.
        $p['percentual_aliquota_relativa_municipio'] = $aliquota;
    } elseif ($valorIssqnApurado > 0 && !$regraCampinasMaoObra) {
        // ISSQN Apurado e exibido no DANFSe e calculado a partir da aliquota.
        $p['percentual_aliquota_relativa_municipio'] = $aliquota;
    } else {
        // NAO OPTANTE (Regime Normal): nao pode informar percentual do Simples.
        // Tributos aproximados em PERCENTUAL para aparecerem no quadro proprio
        // "TOTAIS APROXIMADOS DOS TRIBUTOS" do DANFSe Nacional.
        $trib = tributosAproximados(); // federal, estadual, municipal (%)
        $p['percentual_total_tributos_federais']   = number_format($trib['federal'], 2, '.', '');
        $p['percentual_total_tributos_estaduais']  = number_format($trib['estadual'], 2, '.', '');
        $p['percentual_total_tributos_municipais'] = number_format($trib['municipal'], 2, '.', '');
    }

    $cnpjTom = apenasNumeros(arr_get($tomador, 'cnpj', arr_get($empresa, 'cnpj', '')));
    if ($cnpjTom !== '') $p['cnpj_tomador'] = $cnpjTom;

    // Endereco do tomador no formato achatado exigido pelo Ambiente Nacional.
    if ($ibgeTomador) $p['codigo_municipio_tomador'] = (int) $ibgeTomador;
    if (strlen($cepTomador) === 8) $p['cep_tomador'] = $cepTomador;

    $logradouroTomador = trim(arr_get($endereco, 'logradouro', arr_get($empresa, 'endereco', '')));
    $numeroTomador     = trim(arr_get($endereco, 'numero', arr_get($empresa, 'numero', '')));
    $complementoTomador = trim(arr_get($endereco, 'complemento', arr_get($empresa, 'complemento', '')));
    $bairroTomador      = trim(arr_get($endereco, 'bairro', arr_get($empresa, 'bairro', '')));
    $enderecoNormalizado = normalizarEnderecoTomador(
        $logradouroTomador,
        $numeroTomador,
        $complementoTomador,
        $bairroTomador
    );
    $logradouroTomador = $enderecoNormalizado['logradouro'];
    $complementoTomador = $enderecoNormalizado['complemento'];
    $bairroFuncamp = normalizarBairroFuncamp($empresa, $complementoTomador, $bairroTomador);
    $complementoTomador = $bairroFuncamp['complemento'];
    $bairroTomador = $bairroFuncamp['bairro'];
    if ($logradouroTomador !== '') $p['logradouro_tomador'] = limitarTextoUtf8($logradouroTomador, 255);
    if ($numeroTomador !== '') $p['numero_tomador'] = limitarTextoUtf8($numeroTomador, 60);
    if ($complementoTomador !== '') $p['complemento_tomador'] = limitarTextoUtf8($complementoTomador, 156);
    if ($bairroTomador !== '') $p['bairro_tomador'] = limitarTextoUtf8($bairroTomador, 60);

    $telefoneTomador = apenasNumeros(arr_get($empresa, 'telefone', ''));
    if (strlen($telefoneTomador) >= 6 && strlen($telefoneTomador) <= 20) {
        $p['telefone_tomador'] = $telefoneTomador;
    }
    $emailTomador = trim(arr_get($empresa, 'email', ''));
    if ($emailTomador !== '') $p['email_tomador'] = limitarTextoUtf8($emailTomador, 80);
    $infoComplementares = trim(arr_get($servico, 'informacoes_complementares', ''));
    if ($infoComplementares !== '') {
        $p['informacoes_complementares'] = limitarTextoUtf8($infoComplementares, 2000);
    }

    return $p;
}

// Monta o payload NFS-e a partir de um relatrio carregado + a empresa emissora escolhida
function montarPayload($dados, $emitente) {
    $relatorio = $dados['relatorio'];
    $empresa   = $dados['empresa'];
    $itens     = $dados['itens'];
    $total     = $dados['total'];

    $cep  = apenasNumeros(arr_get($empresa, 'cep', ''));
    $ibge = buscarIbge($cep);

    $razao = arr_get($empresa, 'razao_social', '');
    if ($razao === '') $razao = arr_get($empresa, 'nome_fantasia', '');

    // Pacote fiscal sugerido pelo catalogo (tipo de servico + municipio do tomador)
    $fiscal = sugerirFiscal($itens, arr_get($empresa, 'cidade', ''));
    if (isUnicampTemporario($relatorio, $empresa)) aplicarFiscalUnicampTemporario($fiscal);
    $municipioIncidenciaOpcao = isUnicampTemporario($relatorio, $empresa) ? 'tomador' : 'prestador';
    $codigoMunicipioPrestacao = isUnicampTemporario($relatorio, $empresa)
        ? ($ibge !== null ? $ibge : '3509502')
        : arr_get($emitente, 'codigo_municipio', '');
    $enderecoNormalizado = normalizarEnderecoTomador(
        arr_get($empresa, 'endereco', ''),
        arr_get($empresa, 'numero', 'S/N'),
        arr_get($empresa, 'complemento', ''),
        arr_get($empresa, 'bairro', '')
    );
    $bairroFuncamp = normalizarBairroFuncamp($empresa, $enderecoNormalizado['complemento'], arr_get($empresa, 'bairro', ''));
    $retencoesUnicamp = isUnicampTemporario($relatorio, $empresa)
        ? valoresRetencoesUnicampTemporario($total)
        : array('valor_irrf' => 0.0, 'valor_issqn_apurado' => '', 'valor_cp' => 0.0);

    $payload = array(
        'data_emissao'             => date('c'),
        'natureza_operacao'        => arr_get($emitente, 'natureza_operacao', 1),
        'optante_simples_nacional' => (bool) arr_get($emitente, 'simples_nacional', false),

        'prestador' => array(
            'cnpj'                => apenasNumeros(arr_get($emitente, 'cnpj', '')),
            'inscricao_municipal' => arr_get($emitente, 'inscricao_municipal', ''),
            'codigo_municipio'    => arr_get($emitente, 'codigo_municipio', ''),
        ),

        'tomador' => array(
            'cnpj'         => apenasNumeros(arr_get($empresa, 'cnpj', '')),
            'razao_social' => $razao,
            'endereco'     => array(
                'logradouro'       => $enderecoNormalizado['logradouro'],
                'numero'           => arr_get($empresa, 'numero', 'S/N'),
                'complemento'      => $bairroFuncamp['complemento'],
                'bairro'           => $bairroFuncamp['bairro'],
                'codigo_municipio' => $ibge !== null ? $ibge : '',
                'uf'               => strtoupper(arr_get($empresa, 'uf', '')),
                'cep'              => $cep,
            ),
        ),

        'servico' => array(
            'valor_servicos'              => (float) $total,
            'aliquota'                    => (float) $fiscal['aliquota'],
            'valor_issqn_apurado'         => $retencoesUnicamp['valor_issqn_apurado'],
            'iss_retido'                  => false,   // regra geral: tomador NAO retem (revisar excecoes)
            'item_lista_servico'          => $fiscal['item_lista_servico'],
            'codigo_tributario_municipio' => $fiscal['codigo_tributario_municipio'],
            'codigo_tributacao_nacional_iss' => $fiscal['codigo_tributacao_nacional'],
            'municipio_incidencia_opcao'  => $municipioIncidenciaOpcao,
            'codigo_municipio_prestacao'  => $codigoMunicipioPrestacao,
            'codigo_nbs'                  => $fiscal['codigo_nbs'],
            'codigo_cnae'                 => '',
            'finalidade_emissao'           => '0',
            'consumidor_final'             => '0',
            'indicador_destinatario'       => '0',
            'situacao_tributaria_pis_cofins' => '00',
            'tipo_retencao_pis_cofins'     => '0',
            'valor_irrf'                   => number_format($retencoesUnicamp['valor_irrf'], 2, '.', ''),
            'valor_csll'                   => '0.00',
            'valor_cp'                     => number_format($retencoesUnicamp['valor_cp'], 2, '.', ''),
            'ibs_cbs_situacao_tributaria'  => '000',
            'ibs_cbs_classificacao_tributaria' => '000001',
            'discriminacao'               => montarDiscriminacao($relatorio, $itens),
        ),
    );

    if (isPreventSedeDigitalizacao($relatorio, $empresa)) {
        $payload['servico']['item_lista_servico'] = '13.04';
        $payload['servico']['codigo_tributacao_nacional_iss'] = '130401';
        $payload['servico']['codigo_nbs'] = '118065100';
        $payload['servico']['codigo_indicador_operacao'] = '100301';
        $payload['servico']['ibs_cbs_situacao_tributaria'] = '000';
        $payload['servico']['ibs_cbs_classificacao_tributaria'] = '000001';
        unset($payload['servico']['codigo_tributario_municipio']);
        unset($payload['servico']['codigo_cnae']);
    }
    if (arr_get($payload['servico'], 'codigo_cnae', '') === '') {
        unset($payload['servico']['codigo_cnae']);
    }

    // Regime especial s  enviado quando houver (Regime Normal => nao enviar)
    $regime = arr_get($emitente, 'regime_especial', '');
    if ($regime !== '' && $regime !== 0) {
        $payload['regime_especial_tributacao'] = $regime;
    }

    return $payload;
}











