import type {Config} from '../../types/schema';

/** What the lowest and the highest number of a scale mean. */
export function ScaleLabels({config, fill}: {config: Config | undefined; fill: (text: string) => string}) {
    if (!config?.lowLabel && !config?.highLabel) {
        return null;
    }
    return (
        <div className="as:mt-1 as:flex as:justify-between as:gap-4 as:text-sm as:text-muted">
            <span>{fill(config.lowLabel ?? '')}</span>
            <span className="as:text-end">{fill(config.highLabel ?? '')}</span>
        </div>
    );
}
