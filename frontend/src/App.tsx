export interface AppProps {
    /** Text to show until there is a page for answering. */
    message: string;
}

export function App({message}: AppProps) {
    return <p className="ss:m-0 ss:rounded-lg ss:border ss:border-line ss:bg-surface ss:p-4 ss:text-ink">{message}</p>;
}
