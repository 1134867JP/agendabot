import '../css/app.css';
import '../css/ui.css';
import '../css/motion.css';
import '../css/marca.css';
import './bootstrap';

import { createInertiaApp, router } from '@inertiajs/react';
import { iniciarAppInstalavel } from './lib/instalarApp';
import { iniciarMonitorErros } from './lib/monitorErros';
import { iniciarTecladoVirtual } from './lib/tecladoVirtual';
import { iniciarPuxarParaAtualizar } from './lib/puxarParaAtualizar';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { ThemeProvider } from '@/Components/ThemeProvider';
import AppErrorBoundary from '@/Components/UI/AppErrorBoundary';
import { tituloDaAba } from '@/lib/tituloAba';

// Ao falhar a validação, leva o usuário ao primeiro campo com erro (o formulário
// pode estar fora da tela, principalmente no celular).
router.on('error', () => {
    requestAnimationFrame(() => requestAnimationFrame(() => {
        const alvo = document.querySelector<HTMLElement>('[aria-invalid="true"], main p.text-red-400');
        if (!alvo) return;
        const rect = alvo.getBoundingClientRect();
        if (rect.top >= 72 && rect.bottom <= window.innerHeight - 120) return;
        const reduzir = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
        alvo.scrollIntoView({ block: 'center', behavior: reduzir ? 'auto' : 'smooth' });
    }));
});

iniciarMonitorErros();
iniciarAppInstalavel();
iniciarTecladoVirtual();
iniciarPuxarParaAtualizar();

createInertiaApp({
    title: tituloDaAba,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.tsx`,
            import.meta.glob('./Pages/**/*.tsx'),
        ),
    setup({ el, App, props }) {
        const root = createRoot(el);

        root.render(
            <AppErrorBoundary>
                <ThemeProvider>
                    <App {...props} />
                </ThemeProvider>
            </AppErrorBoundary>
        );
    },
    progress: {
        // Só aparece se a troca de tela demorar; navegação rápida fica limpa.
        delay: 180,
        color: '#5cc98f',
        showSpinner: false,
    },
});
