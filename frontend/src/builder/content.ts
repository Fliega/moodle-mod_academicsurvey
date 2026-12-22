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
