-- Catálogo VB: esquema MySQL para quando sair do armazenamento em JSON.
-- Os nomes seguem a documentação do design system (classe_atributo.ordem, ncm_sugestao, ncm_vigente).

CREATE TABLE usuario (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(120) NOT NULL,
  email VARCHAR(160) NOT NULL UNIQUE,
  senha_hash VARCHAR(255) NULL,
  perfil ENUM('solicitante','aprovador','fiscal','admin') NOT NULL DEFAULT 'solicitante',
  setor VARCHAR(120) NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1
);

CREATE TABLE classe (
  id INT AUTO_INCREMENT PRIMARY KEY,
  grupo VARCHAR(80) NOT NULL,
  subgrupo VARCHAR(80) NOT NULL,
  nome VARCHAR(120) NOT NULL,
  prefixo VARCHAR(40) NOT NULL,
  unidade VARCHAR(6) NOT NULL,
  palavras_chave JSON NULL
);

CREATE TABLE classe_atributo (
  id INT AUTO_INCREMENT PRIMARY KEY,
  classe_id INT NOT NULL,
  chave VARCHAR(40) NOT NULL,
  nome VARCHAR(80) NOT NULL,
  ordem INT NOT NULL,
  obrigatorio TINYINT(1) NOT NULL DEFAULT 0,
  livre TINYINT(1) NOT NULL DEFAULT 0,
  abrev_prefixo VARCHAR(10) NULL,
  sugestao_ia VARCHAR(80) NULL,
  fora_da_descricao TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY (classe_id, chave),
  FOREIGN KEY (classe_id) REFERENCES classe(id)
);

CREATE TABLE classe_atributo_opcao (
  id INT AUTO_INCREMENT PRIMARY KEY,
  atributo_id INT NOT NULL,
  valor VARCHAR(80) NOT NULL,
  abreviacao VARCHAR(20) NOT NULL,
  FOREIGN KEY (atributo_id) REFERENCES classe_atributo(id)
);

CREATE TABLE ncm_vigente (
  ncm CHAR(10) PRIMARY KEY,           -- 9999.99.99
  descricao VARCHAR(255) NOT NULL,
  caminho JSON NOT NULL,
  vigente TINYINT(1) NOT NULL DEFAULT 1,
  atualizado_em DATETIME NOT NULL
);

CREATE TABLE material (
  id INT AUTO_INCREMENT PRIMARY KEY,
  classe_id INT NOT NULL,
  status ENUM('rascunho','em_aprovacao','devolvida','aprovada','descartada','enviado_rm','erro_integracao') NOT NULL DEFAULT 'rascunho',
  descricao_curta VARCHAR(40) NOT NULL DEFAULT '',
  descricao_longa TEXT NULL,
  unidade VARCHAR(6) NOT NULL,
  codigo_erp VARCHAR(20) NULL,
  solicitante_id INT NOT NULL,
  aprovado_por INT NULL,
  motivo_devolucao TEXT NULL,
  criado_em DATETIME NOT NULL,
  atualizado_em DATETIME NOT NULL,
  FOREIGN KEY (classe_id) REFERENCES classe(id),
  FOREIGN KEY (solicitante_id) REFERENCES usuario(id)
);

CREATE TABLE material_atributo (
  material_id INT NOT NULL,
  chave VARCHAR(40) NOT NULL,
  valor VARCHAR(120) NOT NULL,
  origem ENUM('usuario','ia','manual') NOT NULL,
  revisado TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (material_id, chave),
  FOREIGN KEY (material_id) REFERENCES material(id)
);

CREATE TABLE ncm_sugestao (
  id INT AUTO_INCREMENT PRIMARY KEY,
  material_id INT NOT NULL,
  ncm_sugerido CHAR(10) NULL,
  confianca DECIMAL(3,2) NOT NULL,
  selo ENUM('automatico','revisar','revisao_obrigatoria','manual','extinto') NOT NULL,
  rgi JSON NULL,
  justificativa TEXT NULL,
  alternativas JSON NULL,
  modelo VARCHAR(60) NOT NULL,
  versao_tabela VARCHAR(60) NOT NULL,
  ncm_final CHAR(10) NULL,
  decidido_por INT NULL,
  decidido_em DATETIME NULL,
  criado_em DATETIME NOT NULL,
  FOREIGN KEY (material_id) REFERENCES material(id)
);

CREATE TABLE material_historico (
  id INT AUTO_INCREMENT PRIMARY KEY,
  material_id INT NOT NULL,
  quando DATETIME NOT NULL,
  quem VARCHAR(120) NOT NULL,
  acao VARCHAR(120) NOT NULL,
  detalhe TEXT NULL,
  FOREIGN KEY (material_id) REFERENCES material(id)
);

CREATE TABLE conversa (
  id INT AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT NOT NULL,
  material_id INT NULL,
  titulo VARCHAR(160) NOT NULL,
  pendente_atributo VARCHAR(40) NULL,
  criada_em DATETIME NOT NULL,
  atualizada_em DATETIME NOT NULL
);

CREATE TABLE conversa_mensagem (
  id INT AUTO_INCREMENT PRIMARY KEY,
  conversa_id INT NOT NULL,
  papel ENUM('usuario','hermes') NOT NULL,
  texto TEXT NOT NULL,
  opcoes JSON NULL,
  ferramentas JSON NULL,
  quando DATETIME NOT NULL,
  FOREIGN KEY (conversa_id) REFERENCES conversa(id)
);

CREATE TABLE integracao_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  quando DATETIME NOT NULL,
  material_id INT NOT NULL,
  sistema ENUM('TOTVS RM','uMov') NOT NULL,
  resultado ENUM('sucesso','erro') NOT NULL,
  mensagem TEXT NOT NULL,
  usuario VARCHAR(120) NOT NULL,
  modo ENUM('real','simulado') NOT NULL
);
