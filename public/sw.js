// Service worker do app instalado. Não guarda telas nem dados: tudo vem da
// rede como antes. Só mostra uma página simples quando a internet cai ao abrir
// uma tela.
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

// Notificações push do painel (novo agendamento, cancelamento, cliente
// pedindo atendente). O servidor manda { title, body, url, tag }.
self.addEventListener('push', (event) => {
    let dados = {};
    try {
        dados = event.data ? event.data.json() : {};
    } catch {
        dados = { body: event.data ? event.data.text() : '' };
    }

    const titulo = dados.title || 'Agendou';
    event.waitUntil(
        self.registration.showNotification(titulo, {
            body: dados.body || '',
            icon: '/icone-192.png',
            badge: '/icone-192.png',
            tag: dados.tag || undefined,
            renotify: Boolean(dados.tag),
            data: { url: dados.url || '/painel' },
        }),
    );
});

// Tocar na notificação abre (ou traz para frente) o painel na tela certa.
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const destino = new URL(event.notification.data?.url || '/painel', self.location.origin).href;

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((janelas) => {
            for (const janela of janelas) {
                if (new URL(janela.url).origin === self.location.origin && 'focus' in janela) {
                    return janela.focus().then((j) => (j && 'navigate' in j ? j.navigate(destino) : undefined));
                }
            }
            return self.clients.openWindow(destino);
        }),
    );
});
