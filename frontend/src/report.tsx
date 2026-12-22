import {StrictMode} from 'react';
import {createRoot} from 'react-dom/client';
import {ReportApp, type ReportAppProps} from './report/ReportApp';

/** Start the reports in an element. Called by amd/src/boot.js as AcademicSurveyReport.mount(). */
export function mount(element: HTMLElement, props: ReportAppProps): void {
    createRoot(element).render(<StrictMode><ReportApp {...props} /></StrictMode>);
}
