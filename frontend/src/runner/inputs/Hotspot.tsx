import type {MouseEvent} from 'react';
import {format, type Value} from '../../engine/values';
import {useStrings} from '../../strings';
import type {InputProps} from './types';

type Point = {x: number; y: number};

/**
 * Points on an image. A click sets one. Without a mouse, people add a point in the middle and move it with two sliders, for
 * which the image has a description.
 */
export function Hotspot({id, question, value, describedBy, fill, onAnswer}: InputProps) {
    const t = useStrings();
    const points = (Array.isArray(value) ? value : []).filter(isPoint);
    const max = question.validation?.maxPoints ?? 1;
    const isFull = points.length >= max;
    const update = (list: Point[]): void => onAnswer(list.length ? list : null);
    const add = (point: Point): void => {
        if (max === 1) {
            update([point]);
        } else if (!isFull) {
            update([...points, point]);
        }
    };
    const click = (event: MouseEvent<HTMLImageElement>): void => {
        const box = event.currentTarget.getBoundingClientRect();
        add({x: percent(event.clientX - box.left, box.width), y: percent(event.clientY - box.top, box.height)});
    };
    return (
        <div role="group" aria-labelledby={`${id}-label`} aria-describedby={describedBy}>
            <div className="as:relative as:inline-block as:max-w-full as:align-top">
                <img
                    src={question.config?.image} alt={fill(question.config?.imageAlt ?? '')} onClick={click} draggable={false}
                    className={`as:block as:h-auto as:max-w-full ${isFull && max > 1 ? '' : 'as:cursor-crosshair'}`}
                />
                {points.map(({x, y}, i) => (
                    <span key={i} aria-hidden="true" className="academicsurvey-point" style={{left: `${x}%`, top: `${y}%`}}>
                        {max > 1 ? i + 1 : ''}
                    </span>
                ))}
            </div>
            {points.map((point, i) => (
                <div
                    key={i} role="group" aria-label={t('point', i + 1)}
                    className="as:mt-2 as:flex as:flex-wrap as:items-center as:gap-x-4 as:gap-y-1"
                >
                    <span aria-hidden="true" className="as:font-medium">{t('point', i + 1)}</span>
                    {(['x', 'y'] as const).map(axis => (
                        <label key={axis} className="as:mb-0 as:flex as:items-center as:gap-2 as:text-sm">
                            {t(`point_${axis}`)}
                            <input
                                type="range" min={0} max={100} step={1} value={point[axis]} aria-valuetext={`${format(point[axis])} %`}
                                className="as:w-28 as:accent-accent"
                                onChange={event => update(points.with(i, {...point, [axis]: event.target.valueAsNumber}))}
                            />
                        </label>
                    ))}
                    <button
                        type="button" className="btn btn-link btn-sm as:px-0"
                        onClick={() => {
                            update(points.toSpliced(i, 1));
                            document.getElementById(`${id}-add`)?.focus();
                        }}
                    >
                        {t('point_remove', i + 1)}
                    </button>
                </div>
            ))}
            <div>
                <button
                    type="button" id={`${id}-add`} className="btn btn-secondary btn-sm as:mt-2" aria-disabled={isFull}
                    onClick={() => !isFull && add({x: 50, y: 50})}
                >
                    <i className="fa fa-plus as:me-1" aria-hidden="true" />{t('point_add')}
                </button>
            </div>
        </div>
    );
}

function isPoint(value: Value): value is Point {
    return typeof value === 'object' && value !== null && !Array.isArray(value) && typeof value.x === 'number';
}

/** Percent with one decimal, never outside of the image. */
function percent(part: number, whole: number): number {
    return whole > 0 ? Math.min(100, Math.max(0, Math.round(part / whole * 1000) / 10)) : 50;
}
