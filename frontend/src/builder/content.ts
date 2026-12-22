/** Information blocks are stored as HTML. Those with plain paragraphs only can be edited as text. */

const ESCAPES: [RegExp, string][] = [[/&/g, '&amp;'], [/</g, '&lt;'], [/>/g, '&gt;']];

/** Empty lines separate paragraphs. */
export function textToHtml(text: string): string {
    const escaped = ESCAPES.reduce((result, [character, entity]) => result.replace(character, entity), text);
    return escaped === '' ? '' : escaped.split('\n\n').map(part => `<p>${part.replace(/\n/g, '<br>')}</p>`).join('');
}

/** Returns null if the HTML has anything that would get lost. */
export function htmlToText(html: string): string | null {
    const text = html.replace(/<\/p><p>/g, '\n\n').replace(/^<p>|<\/p>$/g, '').replace(/<br>/g, '\n')
        .replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&');
    return textToHtml(text) === html ? text : null;
}

/** Groups of file types that Moodle has. Anything else is an extension. */
const GROUPS = [
    'archive', 'audio', 'document', 'image', 'presentation', 'spreadsheet', 'video', 'web_audio', 'web_file', 'web_image', 'web_video',
];

/** Read file types as people write them: "pdf, .docx" are two extensions. */
export function parseTypes(text: string): string[] {
    const words = text.toLowerCase().split(/[\s,;]+/).map(word => word.replace(/^[*.]+/, '')).filter(word => word !== '');
    return [...new Set(words.map(word => GROUPS.includes(word) ? word : `.${word}`))];
}
