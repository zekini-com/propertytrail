import react from '@vitejs/plugin-react';
import { defineConfig } from 'vitest/config';

export default defineConfig({
    plugins: [react()],
    test: {
        environment: 'jsdom',
        include: ['src/**/*.test.tsx'],
        setupFiles: ['src/test/console-error-guard.setup.ts', 'src/test/wait-timeouts.setup.ts'],
        testTimeout: 15_000,
        coverage: {
            provider: 'v8',
            include: ['src/ItemPhotos.tsx'],
        },
    },
});
