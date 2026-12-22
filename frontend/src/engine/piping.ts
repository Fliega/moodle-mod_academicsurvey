/**
 * Placeholders such as {{q_name}} or {{course.fullname}} in texts.
 *
 * The server has the same rules in classes/local/logic/piping.php. The cases in tests/fixtures/engine check both.
 */

const PLACEHOLDER = /\{\{[ ]*([a-z][a-z0-9_]{0,63}(?:[:.][a-z][a-z0-9_]{0,63})?)[ ]*\}\}/g;
const ENTITIES: {[character: string]: string} = {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'};

/** Fill in the placeholders. Values are escaped if the text is HTML. */
export function fill(text: string, lookup: (name: string) => string, html = false): string {
    return text.replace(PLACEHOLDER, (_, name: string) => {
        const value = lookup(name);
        return html ? value.replace(/[&<>"']/g, character => ENTITIES[character]!) : value;
    });
}
