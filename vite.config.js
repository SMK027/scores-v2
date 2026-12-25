import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
    ],
    server: {
        // Le serveur de dev tourne sur l'hôte, l'application dans Docker (port 8082).
        host: 'localhost',
        port: 5173,
        strictPort: true,
    },
});
