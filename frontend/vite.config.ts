import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import {defineConfig} from 'vitest/config';

// Writes scripts and a stylesheet with fixed names to ../dist, where amd/src/boot.js and the pages expect them. The builder has
// a script of its own ("vite build --mode builder"), so respondents do not have to load it. It uses the same stylesheet, for
// which Tailwind reads all of src/.
export default defineConfig(({mode}) => {
    const isBuilder = mode === 'builder';
    return {
        plugins: [react(), tailwindcss()],
        define: {'process.env.NODE_ENV': JSON.stringify('production')},
        build: {
            outDir: '../dist',
            emptyOutDir: !isBuilder,
            target: 'es2022',
            // The licences of the bundled libraries have to be distributed with them.
            license: {fileName: isBuilder ? 'licenses-builder.md' : 'licenses.md'},
            lib: {
                entry: isBuilder ? 'src/builder.tsx' : 'src/main.tsx',
                // A plain script: an AMD or ES module would get in the way of RequireJS.
                formats: ['iife'],
                name: isBuilder ? 'AcademicSurveyBuilder' : 'AcademicSurveyApp',
                fileName: () => isBuilder ? 'builder.js' : 'academicsurvey.js',
                cssFileName: 'academicsurvey',
            },
        },
        test: {include: ['tests/**/*.test.ts']},
    };
});
