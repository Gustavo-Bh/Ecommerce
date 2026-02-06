<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/database.php';
require __DIR__ . '/includes/push.php';

$vapid = ['VAPID' => [
  'subject'    => 'mailto:suporte@seusite.com',
  'publicKey'  => 'BNHupN3ZWkX1pRbWmmFbHmKeJr_exfkirkUIJUi6Iq8XAVihBahsCwARFLDBt6xo5tlWUkvYDqrlhbobq_wHa6s',
  'privateKey' => '0Y2-ILas03bmUyAhxP7sbcqqnP8GbJFmYY5hURyjztM',
]];

$payload = [
  'title' => 'Teste via WEB ✅',
  'body'  => 'Chamado por admin/push-test.php (Apache)',
  'icon'  => '../icon-192.png',
  'url'   => './'
];

push_to_all_admins($pdo, $payload, $vapid);

echo "OK (veja o toast e o php_error_log)";
