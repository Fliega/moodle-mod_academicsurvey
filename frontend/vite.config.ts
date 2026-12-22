import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import {defineConfig} from 'vitest/config';

// Every page has a script of its own, so respondents do not have to load the builder or the reports.
const APPS = {
    production: {entry: 'src/main.tsx', name: 'AcademicSurveyApp', file: 'academicsurvey.js', licenses: 'licenses.md'},
    builder: {entry: 'src/builder.tsx', name: 'AcademicSurveyBuilder', file: 'builder.js', licenses: 'licenses-builder.md'},
    report: {entry: 'src/report.tsx', name: 'AcademicSurveyReport', file: 'report.js', licenses: 'licenses-report.md'},
};

// Writes scripts and a stylesheet with fixed names to ../dist, where amd/src/boot.js and the pages expect them. The mode says
// which script ("vite build --mode builder"). All use the same stylesheet, for which Tailwind reads all of src/.
export default defineConfig(({mode}) => {
    const app = APPS[mode as keyof typeof APPS] ?? APPS.production;
    return {
        plugins: [react(), tailwindcss()],
        define: {'process.env.NODE_ENV': JSON.stringify('production')},
        build: {
            outDir: '../dist',
            emptyOutDir: app === APPS.production,
            target: 'es2022',
            // The licences of the bundled libraries have to be distributed with them.
            license: {fileName: app.licenses},
            lib: {
                entry: app.entry,
                // A plain script: an AMD or ES module would get in the way of RequireJS.
                formats: ['iife'],
                name: app.name,
                fileName: () => app.file,
                cssFileName: 'academicsurvey',
            },
        },
        test: {include: ['tests/**/*.test.ts']},
    };
});
