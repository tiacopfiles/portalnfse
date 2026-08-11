-- Execute no banco 'solicitacoesnovo' para criar a tabela de controle das NFS-e
-- A nota corresponde a um RELATORIO (sol_relatorios)

CREATE TABLE IF NOT EXISTS `nfse_emissoes` (
    `id`             INT AUTO_INCREMENT PRIMARY KEY,
    `ref`            VARCHAR(50) NOT NULL UNIQUE COMMENT 'Chave idempotencia (ex: REL-123)',
    `focus_ref`      VARCHAR(100) DEFAULT NULL COMMENT 'Chave unica enviada a Focus em cada tentativa',
    `id_relatorio`   INT NOT NULL,
    `id_empresa`     INT NOT NULL,
    `empresa`        VARCHAR(200),
    `emitente`       VARCHAR(20) DEFAULT NULL COMMENT 'Empresa emissora: ACOP / GLOBAL',
    `competencia`    VARCHAR(7) COMMENT 'mes/ano ex: 06/2026',
    `valor_total`    DECIMAL(10,2),
    `status`         ENUM('rascunho','enviada','processando','autorizada','erro','cancelada')
                     NOT NULL DEFAULT 'rascunho',
    `rascunho_json`  MEDIUMTEXT COMMENT 'Formulario editavel salvo pelo operador',
    `rascunho_salvo_em` DATETIME DEFAULT NULL,
    `payload_json`   MEDIUMTEXT COMMENT 'JSON exato enviado para a Focus NFe',
    `numero_nfse`    VARCHAR(50)  DEFAULT NULL,
    `url_pdf`        VARCHAR(500) DEFAULT NULL,
    `url_xml`        VARCHAR(500) DEFAULT NULL,
    `mensagem_erro`  TEXT         DEFAULT NULL,
    `focus_status`   VARCHAR(100) DEFAULT NULL,
    `tentativa`      INT NOT NULL DEFAULT 1,
    `reemitido_de_cancelada_id` BIGINT DEFAULT NULL,
    `cancelamento_justificativa` VARCHAR(255) DEFAULT NULL,
    `cancelada_em`   DATETIME DEFAULT NULL,
    `criado_em`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `atualizado_em`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX (`id_relatorio`),
    INDEX (`id_empresa`),
    INDEX (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Controle de emissao NFS-e via Focus NFe';

-- Arquivo imutavel das tentativas canceladas. A linha ativa de nfse_emissoes
-- pode voltar a rascunho para reemissao, mas a nota cancelada continua aqui.
CREATE TABLE IF NOT EXISTS `nfse_canceladas` (
    `id`              BIGINT AUTO_INCREMENT PRIMARY KEY,
    `nfse_emissao_id` INT DEFAULT NULL,
    `ref`             VARCHAR(50) NOT NULL,
    `focus_ref`       VARCHAR(100) NOT NULL,
    `id_relatorio`    INT NOT NULL,
    `id_empresa`      INT NOT NULL,
    `empresa`         VARCHAR(200) DEFAULT NULL,
    `emitente`        VARCHAR(20) DEFAULT NULL,
    `competencia`     VARCHAR(7) DEFAULT NULL,
    `valor_total`     DECIMAL(10,2) DEFAULT NULL,
    `numero_nfse`     VARCHAR(50) DEFAULT NULL,
    `url_pdf`         VARCHAR(500) DEFAULT NULL,
    `url_xml`         VARCHAR(500) DEFAULT NULL,
    `rascunho_json`   MEDIUMTEXT,
    `payload_json`    MEDIUMTEXT,
    `focus_status`    VARCHAR(100) DEFAULT NULL,
    `cancelamento_justificativa` VARCHAR(255) DEFAULT NULL,
    `focus_cancelamento_json` MEDIUMTEXT,
    `emitida_em`      DATETIME DEFAULT NULL,
    `cancelada_em`    DATETIME NOT NULL,
    `reemitida_em`    DATETIME DEFAULT NULL,
    `nova_focus_ref`  VARCHAR(100) DEFAULT NULL,
    UNIQUE KEY `uq_nfse_canceladas_focus_ref` (`focus_ref`),
    INDEX `idx_nfse_canceladas_ref` (`ref`),
    INDEX `idx_nfse_canceladas_relatorio` (`id_relatorio`),
    INDEX `idx_nfse_canceladas_data` (`cancelada_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Historico preservado de NFS-e canceladas';

-- Cache de IBGE por CEP (evita chamadas repetidas à API Focus)
CREATE TABLE IF NOT EXISTS `nfse_ibge_cache` (
    `cep`             CHAR(8)   NOT NULL PRIMARY KEY,
    `codigo_municipio` CHAR(7)  NOT NULL,
    `municipio`       VARCHAR(100),
    `uf`              CHAR(2),
    `atualizado_em`   DATETIME  NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
