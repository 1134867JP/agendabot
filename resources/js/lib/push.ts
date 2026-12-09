/**
 * Notificações push do painel neste aparelho (Web Push).
 *
 * O service worker (/sw.js) já é registrado por instalarApp.ts. Aqui só se
 * pede permissão, inscreve o aparelho e avisa o servidor.
 */

import { ehIphoneOuIpad, rodandoComoApp } from '@/lib/instalarApp';

/** `iphone-instalar`: o Safari só recebe push com o app na tela de início. */
export type EstadoPush = 'indisponivel' | 'iphone-instalar' | 'bloqueado' | 'desligado' | 'ligado';

function csrf(): string {
    return (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
}

export function suportaPush(): boolean {
    return typeof window !== 'undefined'
        && window.isSecureContext
        && 'serviceWorker' in navigator
        && 'PushManager' in window
        && 'Notification' in window;
}

/** Converte a chave VAPID (base64url) no formato que o PushManager pede. */
export function chaveParaBytes(base64url: string): Uint8Array {
    const preenchida = base64url + '='.repeat((4 - (base64url.length % 4)) % 4);
    const base64 = preenchida.replace(/-/g, '+').replace(/_/g, '/');
    const bruto = atob(base64);
    const bytes = new Uint8Array(bruto.length);
    for (let i = 0; i < bruto.length; i++) bytes[i] = bruto.charCodeAt(i);
    return bytes;
}

async function registro(): Promise<ServiceWorkerRegistration> {
    return (await navigator.serviceWorker.getRegistration('/sw.js'))
        ?? navigator.serviceWorker.register('/sw.js');
}

export async function estadoPush(): Promise<EstadoPush> {
    if (!suportaPush()) return ehIphoneOuIpad() && !rodandoComoApp() ? 'iphone-instalar' : 'indisponivel';
    if (Notification.permission === 'denied') return 'bloqueado';
    const reg = await navigator.serviceWorker.getRegistration('/sw.js');
    const inscricao = await reg?.pushManager.getSubscription();
    return inscricao && Notification.permission === 'granted' ? 'ligado' : 'desligado';
}

async function requisicao(metodo: 'POST' | 'DELETE', url: string, corpo: unknown): Promise<Response> {
    return fetch(url, {
        method: metodo,
        credentials: 'include',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrf(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify(corpo),
    });
}

async function enviar(metodo: 'POST' | 'DELETE', url: string, corpo: unknown): Promise<void> {
    const resposta = await requisicao(metodo, url, corpo);
    if (!resposta.ok) throw new Error(`HTTP ${resposta.status}`);
}

export async function ligarPush(chavePublica: string): Promise<EstadoPush> {
    if (!suportaPush()) return 'indisponivel';
    const permissao = await Notification.requestPermission();
    if (permissao !== 'granted') return permissao === 'denied' ? 'bloqueado' : 'desligado';

    const reg = await registro();
    await navigator.serviceWorker.ready;
    const inscricao = (await reg.pushManager.getSubscription())
        ?? await reg.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: chaveParaBytes(chavePublica) as BufferSource,
        });

    await enviar('POST', route('tenant.push.inscrever'), inscricao.toJSON());
    return 'ligado';
}

export async function desligarPush(): Promise<EstadoPush> {
    if (!suportaPush()) return 'indisponivel';
    const reg = await navigator.serviceWorker.getRegistration('/sw.js');
    const inscricao = await reg?.pushManager.getSubscription();
    if (inscricao) {
        await enviar('DELETE', route('tenant.push.cancelar'), { endpoint: inscricao.endpoint }).catch(() => undefined);
        await inscricao.unsubscribe();
    }
    return 'desligado';
}

/** Manda um aviso de teste para este aparelho. Devolve a mensagem de erro, ou null se foi enviado. */
export async function testarPush(): Promise<string | null> {
    if (!suportaPush()) return 'Este navegador não recebe notificações.';
    const reg = await navigator.serviceWorker.getRegistration('/sw.js');
    const inscricao = await reg?.pushManager.getSubscription();
    if (!inscricao) return 'Ative as notificações neste aparelho primeiro.';

    try {
        const resposta = await requisicao('POST', route('tenant.push.teste'), { endpoint: inscricao.endpoint });
        if (resposta.ok) return null;
        if (resposta.status === 410) await inscricao.unsubscribe().catch(() => undefined);
        if (resposta.status === 429) return 'Muitos testes seguidos. Espere um minuto.';
        const corpo = await resposta.json().catch(() => null) as { message?: string } | null;
        return corpo?.message ?? 'Não deu certo agora. Tente de novo em instantes.';
    } catch {
        return 'Sem conexão agora. Tente de novo em instantes.';
    }
}
