import type { Extension, Mode } from '../api';
import { fits, type Decision } from '../logic';

export type Many = Omit<Decision, 'mode' | 'open' | 'reason'> & { mode: Mode | 'mixed'; open: boolean | 'some'; own: boolean };
type Say = (key: string, values?: Record<string, string | number>) => string;

/** Open where nobody made it for this game. */
export const odd = (extension: Extension, game: string, open: boolean | 'some') => open === true && !fits(extension, game);

/** Which dot stands for it: open, closed, some of each, or open where it may not work. */
export const Sign = ({ open, strange }: { open: boolean | 'some'; strange?: boolean }) => (
    <span aria-hidden className={`plansx-dot ${strange ? 'plansx-dot-odd' : open === 'some' ? 'plansx-dot-some' : open ? 'plansx-dot-open' : 'plansx-dot-closed'}`} />
);

/** In words, short: what is so, and whether somebody said so. */
export function words(t: Say, extension: Extension, game: string, one: Pick<Many, 'mode' | 'open'>): string {
    if (one.mode === 'mixed') return t('cell_mixed');
    if (one.mode === 'open') return odd(extension, game, true) ? t('cell_open_odd') : t('cell_open');
    if (one.mode === 'closed') return t('cell_closed');
    return one.open ? t('cell_auto_open') : game === 'other' ? t('cell_auto_unknown') : t('cell_auto_closed');
}
