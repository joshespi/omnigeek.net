import { defineConfig } from 'vitest/config';

// Separate from vite.config.js so the Laravel plugin is not loaded in tests.
export default defineConfig({
    test: {
        environment: 'jsdom',
        include: ['tests/js/**/*.test.js'],
    },
});
