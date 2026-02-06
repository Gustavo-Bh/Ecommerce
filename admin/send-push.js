// admin/send-push.js
const webpush = require('web-push');

const VAPID_PUBLIC  = 'BNHupN3ZWkX1pRbWmmFbHmKeJr_exfkirkUIJUi6Iq8XAVihBahsCwARFLDBt6xo5tlWUkvYDqrlhbobq_wHa6s';
const VAPID_PRIVATE = '0Y2-ILas03bmUyAhxP7sbcqqnP8GbJFmYY5hURyjztM';

webpush.setVapidDetails('mailto:suporte@seusite.com', VAPID_PUBLIC, VAPID_PRIVATE);

// args: endpoint p256dh auth payloadJson
const [endpoint, p256dh, auth, payloadStr] = process.argv.slice(2);
const sub = { endpoint, keys: { p256dh, auth } };
const payload = payloadStr || JSON.stringify({
  title: 'Teste via Node ✅',
  body: 'Enviado pelo web-push (node)',
  icon: '../icon-192.png',
  url: './'
});

webpush.sendNotification(sub, payload)
  .then(r => { console.log('OK'); process.exit(0); })
  .catch(e => { console.error('FAIL', e.body || e.message); process.exit(1); });
