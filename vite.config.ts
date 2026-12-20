import tailwindcss from '@tailwindcss/vite'
import { defineConfig } from 'vite-plus'

const origin = process.env.DDEV_PRIMARY_URL ? `${process.env.DDEV_PRIMARY_URL}:5173` : 'http://localhost:5173'

const ignored = [
    '.ddev/**',
    '.github/**',
    'vendor/**',
    'webroot/**',
    'tmp/**',
    'logs/**',
    'test-results/**',
    'playwright-report/**',
]

export default defineConfig({
    fmt: {
        printWidth: 110,
        tabWidth: 4,
        singleQuote: true,
        semi: false,
        trailingComma: 'all',
        sortImports: {},
        ignorePatterns: [...ignored, '**/*.md', 'composer.json'],
    },
    lint: {
        plugins: ['typescript'],
        categories: { correctness: 'error' },
        options: { typeAware: true, typeCheck: true },
        rules: {
            'typescript/no-explicit-any': 'error',
            'typescript/no-floating-promises': 'error',
            'typescript/no-non-null-assertion': 'error',
        },
        ignorePatterns: ignored,
    },
    test: {
        include: ['tests/js/**/*.test.ts'],
        environment: 'jsdom',
    },
    base: './',
    publicDir: false,
    plugins: [tailwindcss()],
    server: {
        host: '0.0.0.0',
        port: 5173,
        strictPort: true,
        origin,
        cors: {
            origin: process.env.DDEV_PRIMARY_URL || /^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?$/,
        },
        watch: {
            ignored: ['**/webroot/**', '**/vendor/**', '**/tmp/**', '**/logs/**'],
        },
    },
    build: {
        outDir: 'webroot/build',
        manifest: true,
        rolldownOptions: {
            input: ['resources/ts/app.ts', 'resources/css/style.css'],
        },
    },
})
