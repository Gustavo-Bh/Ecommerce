<?php
// detalhes.php

// Verifica se o ID foi passado
if (!isset($_GET['id'])) {
    echo "Produto não especificado.";
    exit;
}

// Pega o ID do produto
$id = $_GET['id'];

// Aqui você faria uma consulta no banco com esse ID
// Exemplo fictício (use seu banco de dados real)
$produto = [
    'nome' => 'Sete Encantos',
    'preco' => 'R$ 286,95',
    'descricao' => 'Anel elegante com pedras brilhantes.',
    'codigo' => '753',
];

// Exibe os dados
?>
<h1><?php echo $produto['nome']; ?></h1>
<p><strong>Preço:</strong> <?php echo $produto['preco']; ?></p>
<p><strong>Código:</strong> <?php echo $produto['codigo']; ?></p>
<p><strong>Descrição:</strong> <?php echo $produto['descricao']; ?></p>
<a href="index.php">Voltar</a>
