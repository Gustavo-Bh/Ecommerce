-- Criação do banco de dados
CREATE DATABASE IF NOT EXISTS AmorAmoraEcommerce;
USE AmorAmoraEcommerce;

--------------------------------------------------
-- Tabela: Produtos
--------------------------------------------------
CREATE TABLE IF NOT EXISTS Produtos (
    id INT AUTO_INCREMENT PRIMARY KEY,           
    codigo VARCHAR(50) NOT NULL UNIQUE,          
    nome VARCHAR(255) NOT NULL,                  
    tipo VARCHAR(100) NOT NULL,                  
    tags VARCHAR(255),                           
    preco DECIMAL(10,2) NOT NULL,                
    descricao TEXT                              
);

--------------------------------------------------
-- Tabela: Produto_Imagens
--------------------------------------------------
CREATE TABLE IF NOT EXISTS Produto_Imagens (
    id INT AUTO_INCREMENT PRIMARY KEY,           
    produto_id INT NOT NULL,                     
    imagem_url VARCHAR(255) NOT NULL,            
    tipo VARCHAR(50) DEFAULT 'produto',          
    ordem INT DEFAULT 0,                         
    FOREIGN KEY (produto_id) REFERENCES Produtos(id)
);

--------------------------------------------------
-- Tabela: Produto_Modificacoes
--------------------------------------------------
CREATE TABLE IF NOT EXISTS Produto_Modificacoes (
    id INT AUTO_INCREMENT PRIMARY KEY,           
    produto_id INT NOT NULL,                     
    tamanho VARCHAR(50),                         
    cor VARCHAR(50),                             
    material VARCHAR(100),                       
    quantidade_estoque INT DEFAULT 0,            
    quant_kilates DECIMAL(5,2) DEFAULT 0.00,     
    peso DECIMAL(10,2) DEFAULT 0.00,             
    observacoes TEXT,                            
    FOREIGN KEY (produto_id) REFERENCES Produtos(id)
);

--------------------------------------------------
-- Tabela: Administradores
--------------------------------------------------
CREATE TABLE IF NOT EXISTS Administradores (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario VARCHAR(50) NOT NULL UNIQUE,
    senha VARCHAR(255) NOT NULL,
    nome VARCHAR(100) NOT NULL,
    email VARCHAR(100),
    data_criacao DATETIME DEFAULT CURRENT_TIMESTAMP,
    ultimo_acesso DATETIME,
    ativo TINYINT(1) DEFAULT 1
);

-- Inserir administrador padrão
-- Senha: admin123 (hash gerado com password_hash)
INSERT INTO Administradores (usuario, senha, nome, email)
VALUES ('admin', 'pbkdf2_sha256$200000$n4x6a1xNPi8aKzxNXm9wgQ==$HdoduKyMvumFjR1sxFnymcesR4wanR1Tq75bVt/F54g=', 'Administrador', 'admin@amoraamora.com.br')
ON DUPLICATE KEY UPDATE usuario = usuario;

--------------------------------------------------
-- Tabela: Cupons e Revendedores
--------------------------------------------------
CREATE TABLE IF NOT EXISTS Cupons (
    id INT AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(50) NOT NULL UNIQUE,
    nome_do_dono VARCHAR(255) NOT NULL,
    nome_user VARCHAR(255) NOT NULL,
    senha VARCHAR(255) NOT NULL,
    whatsapp VARCHAR(20) DEFAULT NULL,
    tipo VARCHAR(50) NOT NULL DEFAULT 'percentual',
    valor DECIMAL(10,2) NOT NULL,
    descricao TEXT,
    valor_maximo DECIMAL(10,2) DEFAULT NULL,
    data_validade DATE DEFAULT NULL,
    valor_minimo DECIMAL(10,2) DEFAULT NULL,
    ativo TINYINT(1) DEFAULT 1,
    quantidade_vendas INT DEFAULT 0
);

--------------------------------------------------
-- Tabela: Vendas com Cupom
--------------------------------------------------
CREATE TABLE IF NOT EXISTS Vendas_Cupom (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cupom_id INT NOT NULL,
    valor_venda DECIMAL(10,2) NOT NULL,
    data_venda DATETIME DEFAULT CURRENT_TIMESTAMP,
    detalhes TEXT,
    status ENUM('pendente','aprovado','rejeitado') NOT NULL DEFAULT 'pendente',
    FOREIGN KEY (cupom_id) REFERENCES Cupons(id)
);

CREATE TABLE IF NOT EXISTS Vendas_Cupom_Itens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    venda_cupom_id INT NOT NULL,       -- FK para a venda de cupom
    modificacao_id INT NOT NULL,       -- FK para Produto_Modificacoes
    quantidade INT NOT NULL,
    preco_unitario DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (venda_cupom_id)
      REFERENCES Vendas_Cupom(id)
      ON DELETE CASCADE,
    FOREIGN KEY (modificacao_id)
      REFERENCES Produto_Modificacoes(id)
      ON DELETE RESTRICT
);


--------------------------------------------------
-- Tabela: Vendas sem Cupom
--------------------------------------------------
CREATE TABLE IF NOT EXISTS Vendas_SemCupon (
    id INT AUTO_INCREMENT PRIMARY KEY,
    valor_venda DECIMAL(10,2) NOT NULL,
    data_venda DATETIME DEFAULT CURRENT_TIMESTAMP,
    detalhes TEXT,
    status ENUM('pendente','aprovado','rejeitado') NOT NULL DEFAULT 'pendente'
);

CREATE TABLE IF NOT EXISTS Vendas_SemCupon_Itens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    venda_semcupon_id INT NOT NULL,     -- FK para a venda sem cupom
    modificacao_id INT NOT NULL,        -- FK para Produto_Modificacoes
    quantidade INT NOT NULL,
    preco_unitario DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (venda_semcupon_id)
      REFERENCES Vendas_SemCupon(id)
      ON DELETE CASCADE,
    FOREIGN KEY (modificacao_id)
      REFERENCES Produto_Modificacoes(id)
      ON DELETE RESTRICT
);

ALTER TABLE Vendas_SemCupon_Itens
  CHANGE COLUMN venda_semcupon_id venda_semcupom_id INT NOT NULL;


--------------------------------------------------
-- Tabela: Saques dos Revendedores
--------------------------------------------------
CREATE TABLE IF NOT EXISTS Saques (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cupom_id INT NOT NULL,
    valor DECIMAL(10,2) NOT NULL,
    data_solicitacao DATETIME DEFAULT CURRENT_TIMESTAMP,
    data_processamento DATETIME DEFAULT NULL,
    status ENUM('pendente','aprovado','rejeitado') NOT NULL DEFAULT 'pendente',
    observacoes TEXT,
    FOREIGN KEY (cupom_id) REFERENCES Cupons(id)
);

--------------------------------------------------
-- Tabela: Pedidos (para finalização via WhatsApp)
--------------------------------------------------
CREATE TABLE IF NOT EXISTS Pedidos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    session_id VARCHAR(255) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    data_pedido DATETIME DEFAULT CURRENT_TIMESTAMP,
    nome_cliente VARCHAR(255),
    telefone_cliente VARCHAR(50),
    cupom_id INT DEFAULT NULL,
    status ENUM('pendente','aprovado','rejeitado') NOT NULL DEFAULT 'pendente',
    FOREIGN KEY (cupom_id) REFERENCES Cupons(id)
);

-- Itens de cada pedido
CREATE TABLE IF NOT EXISTS Pedido_Itens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pedido_id INT NOT NULL,
    modificacao_id INT NOT NULL,
    quantidade INT NOT NULL,
    preco_unitario DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (pedido_id) REFERENCES Pedidos(id),
    FOREIGN KEY (modificacao_id) REFERENCES Produto_Modificacoes(id)
);
ALTER TABLE Produtos 
  ADD COLUMN quantidade_vendas INT NOT NULL DEFAULT 0 AFTER descricao;
ALTER TABLE Vendas_SemCupon
  ADD COLUMN data_aprovacao DATETIME     NULL AFTER status,
  ADD COLUMN data_rejeicao  DATETIME     NULL AFTER data_aprovacao,
  ADD COLUMN motivo_rejeicao TEXT        NULL AFTER data_rejeicao;
ALTER TABLE Vendas_Cupom
  ADD COLUMN data_aprovacao    DATETIME    NULL AFTER status,
  ADD COLUMN data_rejeicao     DATETIME    NULL AFTER data_aprovacao,
  ADD COLUMN motivo_rejeicao   TEXT        NULL AFTER data_rejeicao;
