<?php
require __DIR__ . '/../vendor/autoload.php';

use Minishlink\WebPush\VAPID;

$keys = VAPID::createVapidKeys();

echo "PUBLIC:\n{$keys['publicKey']}\n\n";
echo "PRIVATE:\n{$keys['privateKey']}\n";
