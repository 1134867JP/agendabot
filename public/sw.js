// Service worker do app instalado. Não guarda telas nem dados: tudo vem da
// rede como antes. Só mostra uma página simples quando a internet cai ao abrir
// uma tela e recebe os avisos de agendamento (Web Push) para o celular.
const CACHE = 'agendabot-offline-v1';
const OFFLINE = '/offline.html';

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.add(OFFLINE)));
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((chaves) => Promise.all(chaves.filter((c) => c !== CACHE).map((c) => caches.delete(c))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    if (event.request.mode !== 'navigate') return;
    event.respondWith(fetch(event.request).catch(() => caches.match(OFFLINE)));
});

// Aviso de agendamento vindo do servidor: {title, body, url, tag}.
self.addEventListener('push', (event) => {
    let dados = {};
    try {
        dados = event.data ? event.data.json() : {};
    } catch {
        dados = { body: event.data ? event.data.text() : '' };
    }
    const titulo = dados.title || 'Agendabot';
    event.waitUntil(
        self.registration.showNotification(titulo, {
            body: dados.body || '',
            icon: '/icone-192.png',
            badge: '/icone-192.png',
            tag: dados.tag || undefined,
            renotify: Boolean(dados.tag),
            data: { url: typeof dados.url === 'string' && dados.url.startsWith('/') ? dados.url : '/painel' },
        }),
    );
});

// Toque no aviso: volta para uma aba do painel que já esteja aberta ou abre uma nova.
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const destino = new URL(event.notification.data?.url || '/painel', self.location.origin).href;
    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((abertas) => {
            for (const aba of abertas) {
                if (new URL(aba.url).origin === self.location.origin && 'focus' in aba) {
                    return aba.focus().then((a) => (a && 'navigate' in a ? a.navigate(destino) : a));
                }
            }
            return self.clients.openWindow(destino);
        }),
    );
});
