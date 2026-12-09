/**
 * Notificações no celular (Web Push) para quem usa o painel.
 *
 * Cada aparelho se inscreve uma vez: o navegador gera o endereço de entrega
 * e as chaves, e o servidor guarda para avisar de agendamento novo,
 * cancelado ou remarcado. No iPhone só funciona com o app na tela inicial
 * (iOS 16.4 ou mais novo).
 */
import axios from 'axios';
import { ehIphoneOuIpad, rodandoComoApp } from '@/lib/instalarApp';

export type EstadoPush =
    | 'sem-suporte'      // navegador não tem push
    | 'iphone-instalar'  // iPhone fora da tela inicial: precisa instalar primeiro
    | 'bloqueado'        // a pessoa negou a permissão no navegador
    | 'desativado'
    | 'ativado';

function temSuporte(): boolean {
    return typeof window !== 'undefined'
        && window.isSecureContext
        && 'serviceWorker' in navigator
        && 'PushManager' in window
        && 'Notification' in window;
}

function chaveParaBytes(base64url: string): Uint8Array {
    const base64 = (base64url + '='.repeat((4 - (base64url.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
    const bruto = atob(base64);
    const bytes = new Uint8Array(bruto.length);
    for (let i = 0; i < bruto.length; i++) bytes[i] = bruto.charCodeAt(i);
    return bytes;
}

async function registro(): Promise<ServiceWorkerRegistration> {
    const atual = await navigator.serviceWorker.getRegistration('/');
    if (atual) return atual;
    await navigator.serviceWorker.register('/sw.js');
    return navigator.serviceWorker.ready;
}

function nomeDoAparelho(): string {
    const ua = navigator.userAgent;
    const sistema = /iPhone|iPad|iPod/.test(ua) ? 'iPhone'
        : /Android/.test(ua) ? 'Android'
        : /Mac/.test(ua) ? 'Mac'
        : /Windows/.test(ua) ? 'Windows'
        : 'Navegador';
    const navegador = /Edg\//.test(ua) ? 'Edge'
        : /Firefox\//.test(ua) ? 'Firefox'
        : /Chrome\//.test(ua) ? 'Chrome'
        : /Safari\//.test(ua) ? 'Safari'
        : '';
    return navegador ? `${sistema} · ${navegador}` : sistema;
}

export async function estadoDoPush(): Promise<EstadoPush> {
    if (!temSuporte()) {
        return ehIphoneOuIpad() && !rodandoComoApp() ? 'iphone-instalar' : 'sem-suporte';
    }
    if (Notification.permission === 'denied') return 'bloqueado';
    try {
        const reg = await navigator.serviceWorker.getRegistration('/');
        const inscricao = reg ? await reg.pushManager.getSubscription() : null;
        return inscricao && Notification.permission === 'granted' ? 'ativado' : 'desativado';
    } catch {
        return 'desativado';
    }
}

/** Pede permissão, inscreve este aparelho e avisa o servidor. */
export async function ativarPush(chavePublica: string): Promise<EstadoPush> {
    const permissao = await Notification.requestPermission();
    if (permissao !== 'granted') return permissao === 'denied' ? 'bloqueado' : 'desativado';

    const reg = await registro();
    let inscricao = await reg.pushManager.getSubscription();

    // Chave do servidor trocou: a inscrição antiga não recebe mais nada.
    const chaveNova = chaveParaBytes(chavePublica);
    const chaveAtual = inscricao?.options.applicationServerKey;
    if (inscricao && chaveAtual && !iguais(new Uint8Array(chaveAtual), chaveNova)) {
        await inscricao.unsubscribe();
        inscricao = null;
    }

    if (!inscricao) {
        inscricao = await reg.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: chaveNova as BufferSource,
        });
    }

    await axios.post(route('tenant.push.store'), { ...inscricao.toJSON(), dispositivo: nomeDoAparelho() });
    return 'ativado';
}

export async function desativarPush(): Promise<EstadoPush> {
    const reg = await navigator.serviceWorker.getRegistration('/');
    const inscricao = reg ? await reg.pushManager.getSubscription() : null;
    if (inscricao) {
        await axios.delete(route('tenant.push.destroy'), { data: { endpoint: inscricao.endpoint } }).catch(() => undefined);
        await inscricao.unsubscribe();
    }
    return 'desativado';
}

/** Manda um aviso de teste só para este aparelho. Devolve a mensagem de erro, se houver. */
export async function testarPush(): Promise<string | null> {
    const reg = await navigator.serviceWorker.getRegistration('/');
    const inscricao = reg ? await reg.pushManager.getSubscription() : null;
    if (!inscricao) return 'Ative as notificações neste aparelho primeiro.';
    try {
        await axios.post(route('tenant.push.teste'), { endpoint: inscricao.endpoint });
        return null;
    } catch (e) {
        const resposta = (e as { response?: { data?: { erro?: string } } }).response;
        return resposta?.data?.erro ?? 'Não deu para enviar o teste agora.';
    }
}

function iguais(a: Uint8Array, b: Uint8Array): boolean {
    if (a.length !== b.length) return false;
    for (let i = 0; i < a.length; i++) if (a[i] !== b[i]) return false;
    return true;
}
