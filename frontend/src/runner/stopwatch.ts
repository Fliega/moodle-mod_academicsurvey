/** Counts the seconds the page is visible. */
export class Stopwatch {
    private since: number | null = null;

    /**
     * @param seconds Seconds from before.
     * @param now Returns the time in milliseconds.
     */
    constructor(private seconds: number, private readonly now: () => number = () => performance.now()) {
    }

    start(): void {
        this.since ??= this.now();
    }

    pause(): void {
        this.seconds = this.read();
        this.since = null;
    }

    read(): number {
        return this.seconds + (this.since === null ? 0 : (this.now() - this.since) / 1000);
    }
}
