-- Minos · esquema para SQLite (versão executável / desktop)

CREATE TABLE IF NOT EXISTS usuarios (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  nome TEXT NOT NULL,
  email TEXT NOT NULL UNIQUE,
  senha_hash TEXT NOT NULL,
  perfil TEXT NOT NULL DEFAULT 'funcionario' CHECK (perfil IN ('admin','gestor','estoque','funcionario')),
  setor TEXT NULL,
  ativo INTEGER NOT NULL DEFAULT 1,
  criado_em TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS materiais (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  codigo TEXT NOT NULL UNIQUE,
  nome TEXT NOT NULL,
  descricao TEXT NULL,
  categoria TEXT NULL,
  localizacao TEXT NULL,
  quantidade_total INTEGER NOT NULL DEFAULT 0 CHECK (quantidade_total >= 0),
  quantidade_disponivel INTEGER NOT NULL DEFAULT 0 CHECK (quantidade_disponivel >= 0),
  ativo INTEGER NOT NULL DEFAULT 1,
  criado_em TEXT NOT NULL DEFAULT (datetime('now','localtime')),
  atualizado_em TEXT NULL
);
CREATE INDEX IF NOT EXISTS idx_materiais_nome ON materiais (nome);
CREATE INDEX IF NOT EXISTS idx_materiais_categoria ON materiais (categoria);

CREATE TABLE IF NOT EXISTS emprestimos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  material_id INTEGER NOT NULL REFERENCES materiais(id),
  usuario_id INTEGER NOT NULL REFERENCES usuarios(id),
  registrado_por INTEGER NULL REFERENCES usuarios(id),
  quantidade INTEGER NOT NULL,
  status TEXT NOT NULL CHECK (status IN ('solicitado','ativo','devolvido','recusado','cancelado')),
  via_solicitacao INTEGER NOT NULL DEFAULT 0,
  data_solicitacao TEXT NOT NULL DEFAULT (datetime('now','localtime')),
  data_retirada TEXT NULL,
  prazo_devolucao TEXT NOT NULL,
  data_devolucao TEXT NULL,
  qtd_extraviada INTEGER NOT NULL DEFAULT 0,
  observacao TEXT NULL,
  obs_devolucao TEXT NULL
);
CREATE INDEX IF NOT EXISTS idx_emp_status_prazo ON emprestimos (status, prazo_devolucao);
CREATE INDEX IF NOT EXISTS idx_emp_retirada ON emprestimos (data_retirada);
CREATE INDEX IF NOT EXISTS idx_emp_devolucao ON emprestimos (data_devolucao);

CREATE TABLE IF NOT EXISTS movimentacoes (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  material_id INTEGER NULL REFERENCES materiais(id),
  emprestimo_id INTEGER NULL REFERENCES emprestimos(id),
  usuario_id INTEGER NULL REFERENCES usuarios(id),
  tipo TEXT NOT NULL,
  quantidade INTEGER NOT NULL DEFAULT 0,
  descricao TEXT NULL,
  criado_em TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);
CREATE INDEX IF NOT EXISTS idx_mov_data ON movimentacoes (criado_em);
CREATE INDEX IF NOT EXISTS idx_mov_tipo ON movimentacoes (tipo);
