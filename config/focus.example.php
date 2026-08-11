<?php
// Copie para focus.php e configure somente no servidor.
define('FOCUS_AMBIENTE', 'homologacao');

define(
    'FOCUS_URL_BASE',
    FOCUS_AMBIENTE === 'producao'
        ? 'https://api.focusnfe.com.br/v2/'
        : 'https://homologacao.focusnfe.com.br/v2/'
);

define('FOCUS_WEBHOOK_URL', 'https://exemplo.invalid/nfse/api/webhook.php');
define('FOCUS_WEBHOOK_SECRET', '');
