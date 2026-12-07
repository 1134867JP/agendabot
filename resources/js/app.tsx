import '../css/app.css';
import '../css/ui.css';
import '../css/motion.css';
import './bootstrap';

import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { ThemeProvider } from '@/Components/ThemeProvider';
import AppErrorBoundary from '@/Components/UI/AppErrorBoundary';
import { tituloDaAba } from '@/lib/tituloAba';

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
        color: '#14b8a6',
        showSpinner: false,
    },
});
