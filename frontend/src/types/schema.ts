/**
 * Questions of a survey, as stored in academicsurvey_versions.schema_json.
 *
 * The server checks them with classes/local/schema/validator.php. Keep both in step.
 */

export type Scalar = string | number | boolean | null;
export type Rule = Scalar | Scalar[] | {[operator: string]: Rule | Rule[]};

export type QuestionType =
    | 'single_choice' | 'multi_choice' | 'likert_matrix' | 'nps' | 'slider' | 'short_text' | 'long_text'
    | 'repeating_table' | 'ranked_choice' | 'hotspot' | 'file_upload' | 'section_info';

export interface Option {
    key: string;
    label: string;
    code?: number;
    hasTextInput?: boolean;
}

export interface Row {
    key: string;
    label: string;
}

export interface Column {
    key: string;
    label: string;
    type: 'text' | 'number' | 'date' | 'choice';
    required?: boolean;
    options?: Option[];
}

export interface Config {
    display?: 'radio' | 'dropdown';
    multiple?: boolean;
    min?: number;
    max?: number;
    step?: number;
    lowLabel?: string;
    highLabel?: string;
    placeholder?: string;
    image?: string;
    imageAlt?: string;
    maxFiles?: number;
    maxBytes?: number;
    types?: string[];
}

export interface Validation {
    minSelected?: number;
    maxSelected?: number;
    format?: 'text' | 'email' | 'number' | 'date';
    minLength?: number;
    maxLength?: number;
    minWords?: number;
    maxWords?: number;
    min?: string;
    max?: string;
    mask?: string;
    pattern?: string;
    patternMessage?: string;
    minRows?: number;
    maxRows?: number;
    minPoints?: number;
    maxPoints?: number;
}

export interface Question {
    key: string;
    type: QuestionType;
    label: string;
    helpText?: string;
    required?: boolean;
    logic?: {visibleIf?: Rule};
    config?: Config;
    validation?: Validation;
    options?: Option[];
    randomizeOptions?: boolean;
    anchorLastOptions?: string[];
    rows?: Row[];
    columns?: Column[];
    content?: string;
}

export interface Page {
    id: string;
    title?: string;
    visibleIf?: Rule;
    questions: Question[];
}

export interface Settings {
    renderMode?: 'classic' | 'conversational';
    allowModeSwitch?: boolean;
    showProgressBar?: boolean;
    autoSaveDrafts?: boolean;
    sendReceipt?: boolean;
}

export interface HiddenVariable {
    key: string;
    source: 'url_param' | 'moodle_context';
    param?: string;
    field?: string;
    default?: string;
}

export interface CalculatedField {
    key: string;
    formula: Rule;
}

export interface MessageAction {
    id: string;
    type: 'moodle_message';
    triggerIf?: Rule;
    targetRole: string;
    subject: string;
    body: string;
}

export interface WebhookAction {
    id: string;
    type: 'webhook';
    triggerIf?: Rule;
    url: string;
}

/** A limit for the number of responses. */
export interface Quota {
    key: string;
    label: string;
    /** Which responses count. All without it. */
    rule?: Rule;
    target: number;
    action: 'close_survey' | 'skip_to_end' | 'hide_branch';
    /** Page to hide. */
    page?: string;
}

export interface Survey {
    schemaVersion: 1;
    settings?: Settings;
    hiddenVariables?: HiddenVariable[];
    calculatedFields?: CalculatedField[];
    pages: Page[];
    actions?: (MessageAction | WebhookAction)[];
    quotas?: Quota[];
}
