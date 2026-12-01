-- Minos · Sistema de gestão de empréstimos de materiais
-- Esquema do banco de dados (MySQL 5.7+ / MariaDB 10.3+)

CREATE TABLE IF NOT EXISTS usuarios (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(120) NOT NULL,
  email VARCHAR(160) NOT NULL,
  senha_hash VARCHAR(255) NOT NULL,
  perfil ENUM('admin','gestor','estoque','funcionario') NOT NULL DEFAULT 'funcionario',
  setor VARCHAR(80) NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_usuarios_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS materiais (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(40) NOT NULL,
  nome VARCHAR(150) NOT NULL,
  descricao TEXT NULL,
  categoria VARCHAR(80) NULL,
  localizacao VARCHAR(120) NULL,
  quantidade_total INT UNSIGNED NOT NULL DEFAULT 0,
  quantidade_disponivel INT UNSIGNED NOT NULL DEFAULT 0,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_materiais_codigo (codigo),
  KEY idx_materiais_nome (nome),
  KEY idx_materiais_categoria (categoria)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS emprestimos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  material_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  registrado_por INT UNSIGNED NULL,
  quantidade INT UNSIGNED NOT NULL,
  status ENUM('solicitado','ativo','devolvido','recusado','cancelado') NOT NULL,
  via_solicitacao TINYINT(1) NOT NULL DEFAULT 0,
  data_solicitacao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  data_retirada DATETIME NULL,
  prazo_devolucao DATE NOT NULL,
  data_devolucao DATETIME NULL,
  qtd_extraviada INT UNSIGNED NOT NULL DEFAULT 0,
  observacao TEXT NULL,
  obs_devolucao TEXT NULL,
  CONSTRAINT fk_emp_material FOREIGN KEY (material_id) REFERENCES materiais(id),
  CONSTRAINT fk_emp_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
  CONSTRAINT fk_emp_registrador FOREIGN KEY (registrado_por) REFERENCES usuarios(id),
  KEY idx_emp_status_prazo (status, prazo_devolucao),
  KEY idx_emp_retirada (data_retirada),
  KEY idx_emp_devolucao (data_devolucao)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS movimentacoes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  material_id INT UNSIGNED NULL,
  emprestimo_id INT UNSIGNED NULL,
  usuario_id INT UNSIGNED NULL,
  tipo VARCHAR(20) NOT NULL,
  quantidade INT NOT NULL DEFAULT 0,
  descricao VARCHAR(255) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_mov_material FOREIGN KEY (material_id) REFERENCES materiais(id),
  CONSTRAINT fk_mov_emprestimo FOREIGN KEY (emprestimo_id) REFERENCES emprestimos(id),
  CONSTRAINT fk_mov_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
  KEY idx_mov_data (criado_em),
  KEY idx_mov_tipo (tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
