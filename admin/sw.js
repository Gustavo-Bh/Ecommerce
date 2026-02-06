// /admin/sw.js

// util: parse seguro
async function parsePushData(event) {
  if (!event.data) return {};
  try {
    // tenta JSON direto
    return event.data.json();
  } catch (e) {
    try {
      // tenta como texto -> JSON
      const t = event.data.text();
      return JSON.parse(t);
    } catch (_) {
      // devolve como texto bruto
      return { title: 'Notificação', body: event.data.text() };
    }
  }
}

self.addEventListener('push', event => {
  // LOG no SW (veja em DevTools > Application > Service Workers > "Inspect")
  console.log('[SW] push recebido');

  event.waitUntil((async () => {
    const data = await parsePushData(event);

    const title = data.title || 'Notificação';
    const body  = data.body  || '';
    // caminhos RELATIVOS (seu app está em /LoginAmorAmora/admin/)
    const icon  = data.icon  || '../icon-192.png';
    const url   = data.url   || './';

    await self.registration.showNotification(title, {
      body,
      icon,
      badge: '../badge.png', // ok se não existir; é opcional
      data: { url }
    });
  })());
});

self.addEventListener('notificationclick', event => {
  event.notification.close();
  const url = (event.notification.data && event.notification.data.url) || './';
  event.waitUntil((async () => {
    const all = await clients.matchAll({ type: 'window', includeUncontrolled: true });
    for (const c of all) {
      try { c.navigate(url); return c.focus(); } catch {}
    }
    return clients.openWindow(url);
  })());
});

// DEBUG: botão "Push" do DevTools
self.addEventListener('pushsubscriptionchange', () => {
  console.log('[SW] pushsubscriptionchange');
});
