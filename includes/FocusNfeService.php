<?php
require_once __DIR__ . '/../config/focus.php';
require_once __DIR__ . '/../config/emitentes.php';

class FocusNfeService {

    private $baseUrl;
    private $token;
    private $resource;   // 'nfse' (municipal) ou 'nfsen' (Ambiente Nacional)

    // $token    = token da empresa emissora (obtido via getTokenEmitente()).
    // $resource = endpoint da Focus: 'nfse' ou 'nfsen'.
    public function __construct($token = null, $resource = 'nfse') {
        $this->baseUrl  = FOCUS_URL_BASE;
        $this->token    = ($token !== null && $token !== '') ? $token : tokenQualquerEmitente();
        $this->resource = ($resource === 'nfsen') ? 'nfsen' : 'nfse';
    }

    public function emitir($ref, $payload) {
        return $this->request('POST', $this->resource, $payload, array('ref' => $ref));
    }

    public function consultar($ref) {
        return $this->request('GET', $this->resource . '/' . urlencode($ref));
    }

    public function cancelar($ref, $justificativa) {
        return $this->request('DELETE', $this->resource . '/' . urlencode($ref), array('justificativa' => $justificativa));
    }

    public function buscarIbgePorCep($cep) {
        $cep = preg_replace('/\D/', '', $cep);
        return $this->request('GET', 'ceps/' . $cep);
    }

    // Registra o webhook para um CNPJ emissor específico
    public function registrarWebhook($cnpj) {
        return $this->request('POST', 'hooks', array(
            'cnpj'                 => preg_replace('/\D/', '', $cnpj),
            'event'                => 'nfse',
            'url'                  => FOCUS_WEBHOOK_URL,
            'authorization_header' => 'Authorization',
            'authorization'        => 'Bearer ' . FOCUS_WEBHOOK_SECRET,
        ));
    }

    private function request($method, $endpoint, $body = array(), $query = array()) {
        $url = $this->baseUrl . $endpoint;
        if (!empty($query)) {
            $url .= '?' . http_build_query($query);
        }

        $credentials = base64_encode($this->token . ':');

        $opts = array(
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 45,
            CURLOPT_HTTPHEADER     => array(
                'Authorization: Basic ' . $credentials,
                'Content-Type: application/json',
                'Accept: application/json',
            ),
            CURLOPT_CUSTOMREQUEST  => $method,
            // Verificacao SSL com o pacote de certificados CA (XAMPP nao tem por padrao)
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CAINFO         => __DIR__ . '/../config/cacert.pem',
        );

        if (($method === 'POST' || $method === 'DELETE') && !empty($body)) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($body);
        }

        $respBody = false;
        $httpCode = 0;
        $curlErr = '';
        $curlErrno = 0;

        // Falhas DNS acontecem antes de a requisicao chegar a Focus, portanto
        // podem ser repetidas sem risco de duplicar uma emissao.
        for ($tentativa = 1; $tentativa <= 3; $tentativa++) {
            $ch = curl_init();
            curl_setopt_array($ch, $opts);
            $respBody = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($ch);
            $curlErrno = curl_errno($ch);
            curl_close($ch);

            if ($curlErrno !== CURLE_COULDNT_RESOLVE_HOST || $tentativa === 3) {
                break;
            }
            usleep($tentativa * 500000);
        }

        if ($curlErrno) {
            return array('ok' => false, 'http' => 0, 'tipo' => 'erro_rede', 'mensagem' => $curlErr);
        }

        $json = json_decode($respBody, true);
        $ok = ($httpCode >= 200 && $httpCode < 300);
        return array('ok' => $ok, 'http' => $httpCode, 'data' => $json);
    }
}
