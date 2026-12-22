import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import {defineConfig} from 'vitest/config';

// Writes one script and one stylesheet with fixed names to ../dist, where amd/src/boot.js and view.php expect them.
export default defineConfig({
    plugins: [react(), tailwindcss()],
    define: {'process.env.NODE_ENV': JSON.stringify('production')},
    build: {
        outDir: '../dist',
        emptyOutDir: true,
        target: 'es2022',
        // The licences of the bundled libraries have to be distributed with them.
        license: {fileName: 'licenses.md'},
        lib: {
            entry: 'src/main.tsx',
            // A plain script: an AMD or ES module would get in the way of RequireJS.
            formats: ['iife'],
            name: 'AcademicSurveyApp',
            fileName: () => 'academicsurvey.js',
            cssFileName: 'academicsurvey',
        },
    },
    test: {include: ['tests/**/*.test.ts']},
});
