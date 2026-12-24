import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import { compileScript, parse } from '@vue/compiler-sfc';

function vueSfc() {
    return {
        name: 'local-vue-sfc',
        transform(source, id) {
            if (!id.endsWith('.vue')) return null;
            const { descriptor, errors } = parse(source, { filename: id });
            if (errors.length) throw errors[0];
            const compiled = compileScript(descriptor, {
                id,
                inlineTemplate: true,
            });
            return { code: compiled.content, map: null };
        },
    };
}

export default defineConfig({
    plugins: [
        vueSfc(),
        laravel({
            input: ['resources/js/app.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        host: '127.0.0.1',
        port: 5173,
        strictPort: true,
        cors: true,
        hmr: { host: '127.0.0.1' },
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
