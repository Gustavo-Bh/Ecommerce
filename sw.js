// /sw.js (RAIZ - escopo "/")
async function parsePushData(event) {
  try {
    return event.data ? event.data.json() : {};
  } catch (e) {
    return {};
  }
}

self.addEventListener('push', event => {
  event.waitUntil((async () => {
    const data  = await parsePushData(event);
    const title = data.title || 'Notificação';
    const body  = data.body  || '';
    const icon  = data.icon  || '/assets/icon-192.png';
    const url   = data.url   || '/';
    await self.registration.showNotification(title, {
      body, icon, badge: '/assets/badge.png', data: { url }
    });
  })());
});

self.addEventListener('notificationclick', event => {
  event.notification.close();
  const url = (event.notification.data && event.notification.data.url) || '/';
  event.waitUntil((async () => {
    const all = await clients.matchAll({ type: 'window', includeUncontrolled: true });
    for (const c of all) {
      try { await c.navigate(url); return c.focus(); } catch {}
    }
    return clients.openWindow(url);
  })());
});
