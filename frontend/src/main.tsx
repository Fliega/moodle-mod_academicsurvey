import {StrictMode} from 'react';
import {createRoot} from 'react-dom/client';
import {App, type AppProps} from './App';
import './style.css';

/** Start the app in an element. Called by amd/src/boot.js as AcademicSurveyApp.mount(). */
export function mount(element: HTMLElement, props: AppProps): void {
    createRoot(element).render(<StrictMode><App {...props} /></StrictMode>);
}
