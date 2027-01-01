/**
 * Errors of requests. amd/src/request.js gives each a message for people, and a code.
 */

/** Without an answer in time, or if the answers are there already, nobody can say that nothing was stored. */
const UNSURE = ['errortimeout', 'state:submitted'];

export function messageOf(error: unknown): string {
    return error instanceof Object && 'message' in error ? String(error.message) : '';
}

/** What to tell about an action that failed: what did not happen, if that is certain, and why. */
export function explain(failed: string, error: unknown): string {
    const isUnsure = error instanceof Object && 'errorcode' in error && UNSURE.includes(String(error.errorcode));
    return (isUnsure ? messageOf(error) : `${failed} ${messageOf(error)}`).trim();
}
