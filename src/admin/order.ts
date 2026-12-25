import { useEffect, useRef, useState, type PointerEvent as Press, type RefObject } from 'react';

/** Where something is let go: before the line `before`, or at the end of its group. */
export interface Goal {
    group: string;
    before: string | null;
}

/**
 * Dragging a line by its handle. The line follows the finger, a bar shows where it would go; nothing else moves until it is let go.
 * Lines carry data-line and data-group, headings of groups data-head.
 */
export function useDragging(box: RefObject<HTMLElement | null>, onDrop: (id: string, goal: Goal) => void) {
    const [held, setHeld] = useState<{ id: string; goal: Goal | null } | null>(null);
    const drop = useRef(onDrop);
    drop.current = onDrop;
    const stop = useRef<(() => void) | null>(null);
    useEffect(() => () => stop.current?.(), []);

    const start = (id: string) => (event: Press<HTMLElement>) => {
        if (event.button !== 0 || !box.current) return;
        const line = box.current.querySelector<HTMLElement>(`[data-line="${id}"]`);
        if (!line) return;
        const from = event.clientY + scrollY;
        let goal: Goal | null = null;
        let moving = false;
        let y = event.clientY;
        const find = (): Goal | null => {
            const all = [...box.current!.querySelectorAll<HTMLElement>('[data-line], [data-head]')].filter((one) => one !== line);
            let last: Goal | null = null;
            for (const one of all) {
                const { top, height } = one.getBoundingClientRect();
                const head = one.dataset.head;
                if (y < top + height / 2) return head === undefined ? { group: one.dataset.group!, before: one.dataset.line! } : (last ?? { group: head, before: firstOf(head) });
                last = head === undefined ? { group: one.dataset.group!, before: null } : { group: head, before: firstOf(head) };
            }
            return last;
        };
        const firstOf = (group: string) => [...box.current!.querySelectorAll<HTMLElement>(`[data-line][data-group="${group}"]`)].find((one) => one !== line)?.dataset.line ?? null;
        const move = () => {
            if (!moving && Math.abs(y + scrollY - from) < 5) return;
            moving = true;
            line.style.transform = `translateY(${y + scrollY - from}px)`;
            const next = find();
            if (next?.group !== goal?.group || next?.before !== goal?.before || !goal) {
                goal = next;
                setHeld({ id, goal });
            }
        };
        const follow = (next: PointerEvent) => {
            if (next.pointerId !== event.pointerId) return;
            next.preventDefault();
            y = next.clientY;
            move();
        };
        // Held at the edge, the page moves on.
        const edge = setInterval(() => {
            if (!moving) return;
            // Not past the end of the lists: the held line itself would make the page longer and longer.
            const by = y < 90 ? -12 : y > innerHeight - 90 && box.current!.getBoundingClientRect().bottom > innerHeight - 90 ? 12 : 0;
            if (by) (window.scrollBy(0, by), move());
        }, 16);
        const end = (last?: Event) => {
            removeEventListener('pointermove', follow);
            removeEventListener('pointerup', end);
            removeEventListener('pointercancel', cancel);
            removeEventListener('keydown', escape, true);
            clearInterval(edge);
            line.style.transform = '';
            stop.current = null;
            setHeld(null);
            if (last?.type === 'pointerup' && moving && goal) drop.current(id, goal);
        };
        const cancel = () => end();
        const escape = (press: KeyboardEvent) => {
            if (press.key !== 'Escape') return;
            press.stopPropagation();
            end();
        };
        event.preventDefault();
        event.currentTarget.focus();
        addEventListener('pointermove', follow, { passive: false });
        addEventListener('pointerup', end);
        addEventListener('pointercancel', cancel);
        addEventListener('keydown', escape, true);
        stop.current = cancel;
    };
    return { held, start };
}
