export interface AppProps {
    /** Text to show until there is a page for answering. */
    message: string;
}

export function App({message}: AppProps) {
    return <p className="as:m-0 as:rounded-lg as:border as:border-line as:bg-surface as:p-4 as:text-ink">{message}</p>;
}
