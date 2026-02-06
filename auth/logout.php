<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

iniciarSessao();
logoutUser($pdo);

// Evita que a home volte do cache mostrando header antigo
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// Redireciona para a raiz da app (respeitando subpasta)
$base = rtrim(str_replace('\\','/', dirname(dirname($_SERVER['SCRIPT_NAME']))), '/');
if ($base === '/' || $base === '\\' || $base === '') { $base = ''; }
header('Location: ' . $base . '/');
exit;
