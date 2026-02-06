-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3306
-- Tempo de geração: 06/02/2026 às 18:20
-- Versão do servidor: 11.8.3-MariaDB-log
-- Versão do PHP: 7.2.34

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Banco de dados: `u566100020_amoramora`
--

-- --------------------------------------------------------

--
-- Estrutura para tabela `administradores`
--

CREATE TABLE `administradores` (
  `id` int(11) NOT NULL,
  `usuario` varchar(50) NOT NULL,
  `senha` varchar(255) NOT NULL,
  `nome` varchar(100) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `data_criacao` datetime DEFAULT current_timestamp(),
  `ultimo_acesso` datetime DEFAULT NULL,
  `ativo` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `admin_push_subscriptions`
--

CREATE TABLE `admin_push_subscriptions` (
  `id` int(11) NOT NULL,
  `admin_id` int(11) NOT NULL,
  `endpoint` text NOT NULL,
  `p256dh` varchar(255) NOT NULL,
  `auth` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `carrinhos`
--

CREATE TABLE `carrinhos` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `session_id` varchar(255) DEFAULT NULL,
  `status` enum('aberto','fechado') NOT NULL DEFAULT 'aberto',
  `criado_em` datetime DEFAULT current_timestamp(),
  `atualizado_em` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `is_aberto` tinyint(1) GENERATED ALWAYS AS (`status` = 'aberto') STORED,
  `frete_cep` varchar(10) DEFAULT NULL,
  `frete_valor` decimal(10,2) DEFAULT 0.00,
  `frete_servico` varchar(100) DEFAULT NULL,
  `frete_service_id` varchar(50) DEFAULT NULL,
  `frete_cotacoes` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`frete_cotacoes`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Acionadores `carrinhos`
--
DELIMITER $$
CREATE TRIGGER `carrinhos_bi` BEFORE INSERT ON `carrinhos` FOR EACH ROW BEGIN
  /* convidado: session_id obrigatório */
  IF NEW.user_id IS NULL AND (NEW.session_id IS NULL OR NEW.session_id = '') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'session_id obrigatório para carrinho de convidado';
  END IF;

  /* logado: por higiene, zera session_id */
  IF NEW.user_id IS NOT NULL THEN
    SET NEW.session_id = NULL;
  END IF;

  /* garante status válido */
  IF NEW.status IS NULL OR NEW.status = '' THEN
    SET NEW.status = 'aberto';
  END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `carrinhos_bu` BEFORE UPDATE ON `carrinhos` FOR EACH ROW BEGIN
  IF NEW.user_id IS NULL AND (NEW.session_id IS NULL OR NEW.session_id = '') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'session_id obrigatório para carrinho de convidado';
  END IF;

  IF NEW.user_id IS NOT NULL THEN
    SET NEW.session_id = NULL;
  END IF;

  IF NEW.status IS NULL OR NEW.status = '' THEN
    SET NEW.status = 'aberto';
  END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Estrutura para tabela `carrinho_itens`
--

CREATE TABLE `carrinho_itens` (
  `id` int(11) NOT NULL,
  `carrinho_id` int(11) NOT NULL,
  `modificacao_id` int(11) NOT NULL DEFAULT 0,
  `tamanho` varchar(50) NOT NULL DEFAULT '',
  `quantidade` int(11) NOT NULL,
  `preco_unitario` decimal(10,2) NOT NULL,
  `criado_em` datetime DEFAULT current_timestamp(),
  `atualizado_em` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `produto_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `cupons`
--

CREATE TABLE `cupons` (
  `id` int(11) NOT NULL,
  `codigo` varchar(50) NOT NULL,
  `nome_do_dono` varchar(255) NOT NULL,
  `nome_user` varchar(255) NOT NULL,
  `senha` varchar(255) NOT NULL,
  `whatsapp` varchar(20) DEFAULT NULL,
  `tipo` varchar(50) NOT NULL DEFAULT 'percentual',
  `valor` decimal(10,2) NOT NULL,
  `descricao` text DEFAULT NULL,
  `valor_maximo` decimal(10,2) DEFAULT NULL,
  `data_validade` date DEFAULT NULL,
  `valor_minimo` decimal(10,2) DEFAULT NULL,
  `ativo` tinyint(1) DEFAULT 1,
  `quantidade_vendas` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `descontos`
--

CREATE TABLE `descontos` (
  `id` int(11) NOT NULL,
  `nome` varchar(120) NOT NULL,
  `percentual` decimal(5,2) NOT NULL CHECK (`percentual` >= 0 and `percentual` <= 100),
  `data_inicio` datetime NOT NULL,
  `data_fim` datetime NOT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  `atualizado_em` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `pedidos`
--

CREATE TABLE `pedidos` (
  `id` int(11) NOT NULL,
  `session_id` varchar(255) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `data_pedido` datetime DEFAULT current_timestamp(),
  `nome_cliente` varchar(255) DEFAULT NULL,
  `telefone_cliente` varchar(50) DEFAULT NULL,
  `cupom_id` int(11) DEFAULT NULL,
  `status` enum('pendente','aprovado','rejeitado') NOT NULL DEFAULT 'pendente'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `pedido_itens`
--

CREATE TABLE `pedido_itens` (
  `id` int(11) NOT NULL,
  `pedido_id` int(11) NOT NULL,
  `modificacao_id` int(11) NOT NULL,
  `quantidade` int(11) NOT NULL,
  `preco_unitario` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `produtos`
--

CREATE TABLE `produtos` (
  `id` int(11) NOT NULL,
  `codigo` varchar(50) NOT NULL,
  `item_no` varchar(50) NOT NULL,
  `nome` varchar(255) NOT NULL,
  `tipo` varchar(100) NOT NULL,
  `tags` varchar(255) DEFAULT NULL,
  `preco` decimal(10,2) NOT NULL,
  `preco_custo` decimal(10,2) NOT NULL DEFAULT 0.00,
  `descricao` text DEFAULT NULL,
  `quantidade_vendas` int(11) NOT NULL DEFAULT 0,
  `observacoes_padrao` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `produto_imagens`
--

CREATE TABLE `produto_imagens` (
  `id` int(11) NOT NULL,
  `produto_id` int(11) NOT NULL,
  `imagem_url` varchar(255) NOT NULL,
  `tipo` varchar(50) DEFAULT 'produto',
  `ordem` int(11) DEFAULT 0,
  `principal` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `produto_modificacoes`
--

CREATE TABLE `produto_modificacoes` (
  `id` int(11) NOT NULL,
  `produto_id` int(11) NOT NULL,
  `tamanho` varchar(50) DEFAULT NULL,
  `cor` varchar(50) DEFAULT NULL,
  `material` varchar(100) DEFAULT NULL,
  `quantidade_estoque` int(11) DEFAULT 0,
  `observacoes` text DEFAULT NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `produto_mod_tamanhos`
--

CREATE TABLE `produto_mod_tamanhos` (
  `id` int(11) NOT NULL,
  `modificacao_id` int(11) NOT NULL,
  `tamanho` varchar(50) NOT NULL,
  `estoque` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `saques`
--

CREATE TABLE `saques` (
  `id` int(11) NOT NULL,
  `cupom_id` int(11) NOT NULL,
  `valor` decimal(10,2) NOT NULL,
  `data_solicitacao` datetime DEFAULT current_timestamp(),
  `data_processamento` datetime DEFAULT NULL,
  `status` enum('pendente','aprovado','rejeitado') NOT NULL DEFAULT 'pendente',
  `comprovante_pdf` varchar(255) DEFAULT NULL,
  `comprovante_pdf_at` datetime DEFAULT NULL,
  `observacoes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `user_push_subscriptions`
--

CREATE TABLE `user_push_subscriptions` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `endpoint` text NOT NULL,
  `p256dh` varchar(255) NOT NULL,
  `auth` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `usuarios`
--

CREATE TABLE `usuarios` (
  `id` int(11) NOT NULL,
  `nome` varchar(100) NOT NULL,
  `email` varchar(255) NOT NULL,
  `telefone` varchar(20) DEFAULT NULL,
  `telefone_verificado` tinyint(1) NOT NULL DEFAULT 0,
  `senha_hash` varchar(255) DEFAULT NULL,
  `google_sub` varchar(255) DEFAULT NULL,
  `avatar_url` varchar(255) DEFAULT NULL,
  `email_verificado` tinyint(1) DEFAULT 0,
  `ultimo_login` datetime DEFAULT NULL,
  `criado_em` datetime DEFAULT current_timestamp(),
  `atualizado_em` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `ativo` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `vendas_cupom`
--

CREATE TABLE `vendas_cupom` (
  `id` int(11) NOT NULL,
  `cupom_id` int(11) NOT NULL,
  `valor_venda` decimal(10,2) NOT NULL,
  `data_venda` datetime DEFAULT current_timestamp(),
  `detalhes` text DEFAULT NULL,
  `pagamento_obs` text DEFAULT NULL,
  `frete_valor` decimal(10,2) DEFAULT 0.00,
  `frete_servico` varchar(100) DEFAULT NULL,
  `mp_payment_id` bigint(20) DEFAULT NULL,
  `mp_payment_method` varchar(50) DEFAULT NULL,
  `mp_payment_type` varchar(50) DEFAULT NULL,
  `mp_installments` int(11) DEFAULT NULL,
  `mp_status` varchar(50) DEFAULT NULL,
  `mp_status_detail` varchar(100) DEFAULT NULL,
  `mp_net_received_amount` decimal(10,2) DEFAULT NULL,
  `retirada_dia` date DEFAULT NULL,
  `retirada_hora` time DEFAULT NULL,
  `retirada_obs` varchar(255) DEFAULT NULL,
  `status` enum('pendente','aprovado','rejeitado') NOT NULL DEFAULT 'pendente',
  `payment_id` varchar(100) DEFAULT NULL,
  `data_aprovacao` datetime DEFAULT NULL,
  `data_rejeicao` datetime DEFAULT NULL,
  `motivo_rejeicao` text DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `order_token` varchar(64) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `vendas_cupom_itens`
--

CREATE TABLE `vendas_cupom_itens` (
  `id` int(11) NOT NULL,
  `produto_id` int(11) DEFAULT NULL,
  `venda_cupom_id` int(11) NOT NULL,
  `modificacao_id` int(11) DEFAULT NULL,
  `tamanho` varchar(50) DEFAULT NULL,
  `quantidade` int(11) NOT NULL,
  `preco_unitario` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Acionadores `vendas_cupom_itens`
--
DELIMITER $$
CREATE TRIGGER `atualizar_valor_venda_cupom` AFTER INSERT ON `vendas_cupom_itens` FOR EACH ROW BEGIN
  UPDATE vendas_cupom vc
     SET vc.valor_venda = (
       SELECT COALESCE(SUM(quantidade * preco_unitario),0)
         FROM vendas_cupom_itens
        WHERE venda_cupom_id = NEW.venda_cupom_id
     )
   WHERE vc.id = NEW.venda_cupom_id;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `atualizar_valor_venda_cupom_del` AFTER DELETE ON `vendas_cupom_itens` FOR EACH ROW BEGIN
  UPDATE vendas_cupom vc
     SET vc.valor_venda = (
       SELECT COALESCE(SUM(quantidade * preco_unitario),0)
         FROM vendas_cupom_itens
        WHERE venda_cupom_id = OLD.venda_cupom_id
     )
   WHERE vc.id = OLD.venda_cupom_id;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `atualizar_valor_venda_cupom_upd` AFTER UPDATE ON `vendas_cupom_itens` FOR EACH ROW BEGIN
  UPDATE vendas_cupom vc
     SET vc.valor_venda = (
       SELECT COALESCE(SUM(quantidade * preco_unitario),0)
         FROM vendas_cupom_itens
        WHERE venda_cupom_id = NEW.venda_cupom_id
     )
   WHERE vc.id = NEW.venda_cupom_id;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Estrutura para tabela `vendas_semcupon`
--

CREATE TABLE `vendas_semcupon` (
  `id` int(11) NOT NULL,
  `valor_venda` decimal(10,2) NOT NULL,
  `data_venda` datetime DEFAULT current_timestamp(),
  `detalhes` text DEFAULT NULL,
  `pagamento_obs` text DEFAULT NULL,
  `frete_valor` decimal(10,2) DEFAULT 0.00,
  `frete_servico` varchar(100) DEFAULT NULL,
  `mp_payment_id` bigint(20) DEFAULT NULL,
  `mp_payment_method` varchar(50) DEFAULT NULL,
  `mp_payment_type` varchar(50) DEFAULT NULL,
  `mp_installments` int(11) DEFAULT NULL,
  `mp_status` varchar(50) DEFAULT NULL,
  `mp_status_detail` varchar(100) DEFAULT NULL,
  `mp_net_received_amount` decimal(10,2) DEFAULT NULL,
  `retirada_dia` date DEFAULT NULL,
  `retirada_hora` time DEFAULT NULL,
  `retirada_obs` varchar(255) DEFAULT NULL,
  `status` enum('pendente','aprovado','rejeitado') NOT NULL DEFAULT 'pendente',
  `payment_id` varchar(100) DEFAULT NULL,
  `data_aprovacao` datetime DEFAULT NULL,
  `data_rejeicao` datetime DEFAULT NULL,
  `motivo_rejeicao` text DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `order_token` varchar(64) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `vendas_semcupon_itens`
--

CREATE TABLE `vendas_semcupon_itens` (
  `id` int(11) NOT NULL,
  `produto_id` int(11) DEFAULT NULL,
  `venda_semcupom_id` int(11) NOT NULL,
  `modificacao_id` int(11) DEFAULT NULL,
  `tamanho` varchar(50) DEFAULT NULL,
  `quantidade` int(11) NOT NULL,
  `preco_unitario` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Índices para tabelas despejadas
--

--
-- Índices de tabela `administradores`
--
ALTER TABLE `administradores`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `usuario` (`usuario`);

--
-- Índices de tabela `admin_push_subscriptions`
--
ALTER TABLE `admin_push_subscriptions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_endpoint` (`endpoint`(255)),
  ADD KEY `idx_admin` (`admin_id`);

--
-- Índices de tabela `carrinhos`
--
ALTER TABLE `carrinhos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_session_id` (`session_id`),
  ADD UNIQUE KEY `uq_user_um_aberto` (`user_id`,`is_aberto`),
  ADD KEY `idx_carrinhos_user_status` (`user_id`,`status`),
  ADD KEY `idx_carrinhos_session_status` (`session_id`,`status`);

--
-- Índices de tabela `carrinho_itens`
--
ALTER TABLE `carrinho_itens`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_cart_prod_mod_tam` (`carrinho_id`,`produto_id`,`modificacao_id`,`tamanho`),
  ADD KEY `fk_ci_mod` (`modificacao_id`),
  ADD KEY `fk_ci_prod` (`produto_id`);

--
-- Índices de tabela `cupons`
--
ALTER TABLE `cupons`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `codigo` (`codigo`);

--
-- Índices de tabela `descontos`
--
ALTER TABLE `descontos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_periodo` (`data_inicio`,`data_fim`);

--
-- Índices de tabela `pedidos`
--
ALTER TABLE `pedidos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `cupom_id` (`cupom_id`);

--
-- Índices de tabela `pedido_itens`
--
ALTER TABLE `pedido_itens`
  ADD PRIMARY KEY (`id`),
  ADD KEY `pedido_id` (`pedido_id`),
  ADD KEY `modificacao_id` (`modificacao_id`);

--
-- Índices de tabela `produtos`
--
ALTER TABLE `produtos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `codigo` (`codigo`);

--
-- Índices de tabela `produto_imagens`
--
ALTER TABLE `produto_imagens`
  ADD PRIMARY KEY (`id`),
  ADD KEY `produto_id` (`produto_id`);

--
-- Índices de tabela `produto_modificacoes`
--
ALTER TABLE `produto_modificacoes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `produto_id` (`produto_id`),
  ADD KEY `idx_pm_produto` (`produto_id`);

--
-- Índices de tabela `produto_mod_tamanhos`
--
ALTER TABLE `produto_mod_tamanhos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_mod_tam` (`modificacao_id`,`tamanho`);

--
-- Índices de tabela `saques`
--
ALTER TABLE `saques`
  ADD PRIMARY KEY (`id`),
  ADD KEY `cupom_id` (`cupom_id`);

--
-- Índices de tabela `user_push_subscriptions`
--
ALTER TABLE `user_push_subscriptions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_endpoint` (`endpoint`(255)),
  ADD KEY `idx_user` (`user_id`);

--
-- Índices de tabela `usuarios`
--
ALTER TABLE `usuarios`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `google_sub` (`google_sub`);

--
-- Índices de tabela `vendas_cupom`
--
ALTER TABLE `vendas_cupom`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_vc_order_token` (`order_token`),
  ADD KEY `cupom_id` (`cupom_id`),
  ADD KEY `fk_vc_user` (`user_id`),
  ADD KEY `idx_vendas_cupom_payment_id` (`payment_id`),
  ADD KEY `idx_vendas_cupom_order_token` (`order_token`),
  ADD KEY `idx_vendas_cupom_mp_payment_id` (`mp_payment_id`),
  ADD KEY `idx_vendas_cupom_status` (`status`);

--
-- Índices de tabela `vendas_cupom_itens`
--
ALTER TABLE `vendas_cupom_itens`
  ADD PRIMARY KEY (`id`),
  ADD KEY `venda_cupom_id` (`venda_cupom_id`),
  ADD KEY `modificacao_id` (`modificacao_id`),
  ADD KEY `fk_vci_produto` (`produto_id`);

--
-- Índices de tabela `vendas_semcupon`
--
ALTER TABLE `vendas_semcupon`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_vsc_order_token` (`order_token`),
  ADD KEY `fk_vsc_user` (`user_id`),
  ADD KEY `idx_vendas_semcupon_payment_id` (`payment_id`),
  ADD KEY `idx_vendas_semcupon_order_token` (`order_token`),
  ADD KEY `idx_vendas_semcupon_mp_payment_id` (`mp_payment_id`),
  ADD KEY `idx_vendas_semcupon_status` (`status`);

--
-- Índices de tabela `vendas_semcupon_itens`
--
ALTER TABLE `vendas_semcupon_itens`
  ADD PRIMARY KEY (`id`),
  ADD KEY `venda_semcupon_id` (`venda_semcupom_id`),
  ADD KEY `modificacao_id` (`modificacao_id`),
  ADD KEY `fk_vsi_produto` (`produto_id`);

--
-- AUTO_INCREMENT para tabelas despejadas
--

--
-- AUTO_INCREMENT de tabela `administradores`
--
ALTER TABLE `administradores`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `admin_push_subscriptions`
--
ALTER TABLE `admin_push_subscriptions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `carrinhos`
--
ALTER TABLE `carrinhos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `carrinho_itens`
--
ALTER TABLE `carrinho_itens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `cupons`
--
ALTER TABLE `cupons`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `descontos`
--
ALTER TABLE `descontos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `pedidos`
--
ALTER TABLE `pedidos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `pedido_itens`
--
ALTER TABLE `pedido_itens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `produtos`
--
ALTER TABLE `produtos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `produto_imagens`
--
ALTER TABLE `produto_imagens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `produto_modificacoes`
--
ALTER TABLE `produto_modificacoes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `produto_mod_tamanhos`
--
ALTER TABLE `produto_mod_tamanhos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `saques`
--
ALTER TABLE `saques`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `user_push_subscriptions`
--
ALTER TABLE `user_push_subscriptions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `usuarios`
--
ALTER TABLE `usuarios`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `vendas_cupom`
--
ALTER TABLE `vendas_cupom`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `vendas_cupom_itens`
--
ALTER TABLE `vendas_cupom_itens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `vendas_semcupon`
--
ALTER TABLE `vendas_semcupon`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `vendas_semcupon_itens`
--
ALTER TABLE `vendas_semcupon_itens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Restrições para tabelas despejadas
--

--
-- Restrições para tabelas `admin_push_subscriptions`
--
ALTER TABLE `admin_push_subscriptions`
  ADD CONSTRAINT `fk_admin` FOREIGN KEY (`admin_id`) REFERENCES `administradores` (`id`) ON DELETE CASCADE;

--
-- Restrições para tabelas `carrinhos`
--
ALTER TABLE `carrinhos`
  ADD CONSTRAINT `fk_carrinho_usuario` FOREIGN KEY (`user_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL;

--
-- Restrições para tabelas `pedidos`
--
ALTER TABLE `pedidos`
  ADD CONSTRAINT `Pedidos_ibfk_1` FOREIGN KEY (`cupom_id`) REFERENCES `cupons` (`id`);

--
-- Restrições para tabelas `pedido_itens`
--
ALTER TABLE `pedido_itens`
  ADD CONSTRAINT `Pedido_Itens_ibfk_1` FOREIGN KEY (`pedido_id`) REFERENCES `pedidos` (`id`),
  ADD CONSTRAINT `Pedido_Itens_ibfk_2` FOREIGN KEY (`modificacao_id`) REFERENCES `produto_modificacoes` (`id`);

--
-- Restrições para tabelas `produto_imagens`
--
ALTER TABLE `produto_imagens`
  ADD CONSTRAINT `Produto_Imagens_ibfk_1` FOREIGN KEY (`produto_id`) REFERENCES `produtos` (`id`);

--
-- Restrições para tabelas `produto_modificacoes`
--
ALTER TABLE `produto_modificacoes`
  ADD CONSTRAINT `Produto_Modificacoes_ibfk_1` FOREIGN KEY (`produto_id`) REFERENCES `produtos` (`id`),
  ADD CONSTRAINT `fk_pm_produto` FOREIGN KEY (`produto_id`) REFERENCES `produtos` (`id`) ON DELETE CASCADE;

--
-- Restrições para tabelas `produto_mod_tamanhos`
--
ALTER TABLE `produto_mod_tamanhos`
  ADD CONSTRAINT `fk_pmt_mod` FOREIGN KEY (`modificacao_id`) REFERENCES `produto_modificacoes` (`id`) ON DELETE CASCADE;

--
-- Restrições para tabelas `saques`
--
ALTER TABLE `saques`
  ADD CONSTRAINT `Saques_ibfk_1` FOREIGN KEY (`cupom_id`) REFERENCES `cupons` (`id`);

--
-- Restrições para tabelas `vendas_cupom`
--
ALTER TABLE `vendas_cupom`
  ADD CONSTRAINT `Vendas_Cupom_ibfk_1` FOREIGN KEY (`cupom_id`) REFERENCES `cupons` (`id`),
  ADD CONSTRAINT `fk_vc_user` FOREIGN KEY (`user_id`) REFERENCES `usuarios` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
