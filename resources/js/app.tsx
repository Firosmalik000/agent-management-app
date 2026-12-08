import { createInertiaApp, type ResolvedComponent } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { ThemeProvider } from 'next-themes';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';

const appName = 'Personal AI OS';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: (name) =>
        resolvePageComponent(
            `./pages/${name}.tsx`,
            import.meta.glob<ResolvedComponent>('./pages/**/*.tsx'),
        ),
    setup({ el, App, props }) {
        createRoot(el).render(
            <StrictMode>
                {/* CSR-only: next-themes applies theme via effects; keep its SSR bootstrap inert. */}
                <ThemeProvider attribute="class" defaultTheme="system" enableSystem scriptProps={{ type: 'text/plain' }}>
                    <TooltipProvider>
                        <App {...props} />
                        <Toaster position="top-right" richColors />
                    </TooltipProvider>
                </ThemeProvider>
            </StrictMode>,
        );
    },
    progress: {
        color: '#315bb5',
    },
});
