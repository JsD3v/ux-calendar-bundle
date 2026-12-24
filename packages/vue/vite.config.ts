import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vitest/config';

export default defineConfig({
    plugins: [vue()],
    build: {
        lib: { entry: 'src/index.ts', formats: ['es'], fileName: 'index', cssFileName: 'style' },
        rolldownOptions: { external: ['vue'] },
    },
    // Away from UTC on purpose: date bugs hide there.
    test: { environment: 'jsdom', env: { TZ: 'America/New_York' } },
});
