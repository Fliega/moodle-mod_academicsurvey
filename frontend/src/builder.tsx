import {StrictMode} from 'react';
import {createRoot} from 'react-dom/client';
import {BuilderApp, type BuilderAppProps} from './builder/BuilderApp';

/** Start the builder in an element. Called by amd/src/boot.js as AcademicSurveyBuilder.mount(). */
export function mount(element: HTMLElement, props: BuilderAppProps): void {
    createRoot(element).render(<StrictMode><BuilderApp {...props} /></StrictMode>);
}
