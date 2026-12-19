CREATE TABLE controle_tentativas_login (
    chave CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    tentativas SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    janela_inicio BIGINT UNSIGNED NOT NULL DEFAULT 0,
    bloqueado_ate BIGINT UNSIGNED NOT NULL DEFAULT 0,
    atualizado_em BIGINT UNSIGNED NOT NULL DEFAULT 0,

    PRIMARY KEY (chave),
    KEY idx_controle_login_atualizado (atualizado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;