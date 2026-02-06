<?php
// config/load_env.php
function loadEnv(string $dir): void
{
    // procura um arquivo .env dentro de $dir
    $file = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . '.env';
    if (!is_readable($file)) return;

    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) continue;

        [$k, $v] = array_pad(explode('=', $line, 2), 2, '');
        $k = trim($k);
        $v = trim($v, " \t\n\r\0\x0B\"'");
        if ($k === '') continue;

        // expõe nas superglobais e no getenv()
        putenv("$k=$v");
        $_ENV[$k]    = $v;
        $_SERVER[$k] = $v;
    }
}
