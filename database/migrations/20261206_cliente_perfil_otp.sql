-- Migração: Meu Perfil do Cliente + OTP
-- Banco: saas_barbearia
-- Data: 06/12/2026
-- Executar antes da publicação do código.

-- 1. Novos campos do cadastro de clientes
ALTER TABLE clientes
    ADD COLUMN data_nascimento DATE NULL,
    ADD COLUMN lembrete_retorno_autorizado TINYINT(1)
        NOT NULL DEFAULT 0,
    ADD COLUMN lembrete_retorno_autorizado_em DATETIME NULL;

-- 2. Códigos de acesso por WhatsApp
CREATE TABLE cliente_codigos_acesso (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    barbearia_id INT NOT NULL,
    cliente_id INT NOT NULL,
    codigo_hash VARCHAR(255) NOT NULL,
    status_envio ENUM('pendente', 'enviado', 'falhou')
        NOT NULL DEFAULT 'pendente',
    enviado_em DATETIME DEFAULT NULL,
    expira_em DATETIME NOT NULL,
    tentativas TINYINT UNSIGNED NOT NULL DEFAULT 0,
    utilizado_em DATETIME DEFAULT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    KEY idx_cliente_acesso (
        barbearia_id,
        cliente_id,
        criado_em
    ),
    KEY idx_expiracao (expira_em),
    KEY cliente_id (cliente_id),

    CONSTRAINT cliente_codigos_acesso_ibfk_1
        FOREIGN KEY (barbearia_id)
        REFERENCES barbearias (id),

    CONSTRAINT cliente_codigos_acesso_ibfk_2
        FOREIGN KEY (cliente_id)
        REFERENCES clientes (id)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;

-- 3. Controle de solicitações e limites de acesso
CREATE TABLE cliente_acesso_solicitacoes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    origem_hash CHAR(64) NOT NULL,
    barbearia_id INT NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    KEY idx_origem_data (
        origem_hash,
        criado_em
    ),
    KEY idx_barbearia_data (
        barbearia_id,
        criado_em
    ),

    CONSTRAINT cliente_acesso_solicitacoes_ibfk_1
        FOREIGN KEY (barbearia_id)
        REFERENCES barbearias (id)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;