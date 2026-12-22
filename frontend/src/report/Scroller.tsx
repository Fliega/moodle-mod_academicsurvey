import {useEffect, useRef, useState, type ReactNode} from 'react';

/** A wide table scrolls by itself. Only then it can get the focus, so that it also scrolls with the keyboard. */
export function Scroller({label, children}: {label: string; children: ReactNode}) {
    const ref = useRef<HTMLDivElement>(null);
    const [isWide, setIsWide] = useState(false);
    useEffect(() => {
        const box = ref.current;
        if (!box) {
            return undefined;
        }
        const observer = new ResizeObserver(() => setIsWide(box.scrollWidth > box.clientWidth));
        observer.observe(box);
        if (box.firstElementChild) {
            observer.observe(box.firstElementChild);
        }
        return () => observer.disconnect();
    }, []);
    return (
        <div ref={ref} className="as:overflow-x-auto" {...(isWide ? {role: 'region', tabIndex: 0, 'aria-label': label} : {})}>
            {children}
        </div>
    );
}
