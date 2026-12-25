import { Button, Checkbox, Dialog, Input, Switch } from '@pterodactyl/sdk';
import { useId, useRef, useState, useSyncExternalStore, type KeyboardEvent, type ReactNode } from 'react';
import type { Egg, Extension, Level, Mode, Value } from './api';
import { list } from './logic';
import { useWords } from './words';

export const Dot = ({ on }: { on: boolean }) => <span aria-hidden className={`plansx-dot ${on ? 'plansx-dot-open' : 'plansx-dot-closed'}`} />;

export const Quiet = ({ children, id }: { children: ReactNode; id?: string }) => (
    <p id={id} className='plansx-quiet plansx:text-sm plansx:text-muted-foreground'>
        {children}
    </p>
);

export function Title({ children }: { children: ReactNode }) {
    const { dir } = useWords();
    return (
        <span dir={dir} className='plansx-title'>
            {children}
        </span>
    );
}

/** A dialog that runs the way its words run. */
export function Ask({ title, onClose, busy, children, footer }: { title: string; onClose: () => void; busy?: boolean; children: ReactNode; footer: ReactNode }) {
    const { dir } = useWords();
    return (
        <Dialog open onClose={onClose} preventExternalClose={busy} title={<Title>{title}</Title>}>
            <div dir={dir} className='plansx-ask plansx:space-y-4'>
                {children}
            </div>
            <Dialog.Footer>{footer}</Dialog.Footer>
        </Dialog>
    );
}

export function Tabs<T extends string>({ all, now, label, onChange }: { all: { id: T; name: string }[]; now: T; label: string; onChange: (id: T) => void }) {
    const list = useRef<HTMLDivElement>(null);
    const keys = (event: KeyboardEvent, place: number) => {
        if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
        const forward = event.key === (getComputedStyle(event.currentTarget).direction === 'rtl' ? 'ArrowLeft' : 'ArrowRight');
        const next = (place + (forward ? 1 : -1) + all.length) % all.length;
        onChange(all[next]!.id);
        list.current?.querySelectorAll<HTMLElement>('[role=tab]')[next]?.focus();
    };
    return (
        <div ref={list} role='tablist' aria-label={label} className='plansx-tabs plansx:flex plansx:gap-6 plansx:border-b plansx:border-border'>
            {all.map((tab, place) => (
                <button key={tab.id} type='button' role='tab' id={`plansx-tab-${tab.id}`} aria-controls='plansx-panel' aria-selected={tab.id === now} tabIndex={tab.id === now ? 0 : -1} className='plansx-tab' onClick={() => onChange(tab.id)} onKeyDown={(event) => keys(event, place)}>
                    {tab.name}
                </button>
            ))}
        </div>
    );
}

/** A tick box with its words beside it, the whole line can be pressed. */
export function Tick({ checked, onChange, disabled, some, children }: { checked: boolean; onChange: (on: boolean) => void; disabled?: boolean; some?: boolean; children: ReactNode }) {
    return (
        <label className={`plansx-tick ${disabled ? 'plansx-tick-off' : ''}`}>
            <Checkbox checked={checked} indeterminate={some} disabled={disabled} onChange={onChange} />
            <span className='plansx:min-w-0 plansx:flex-1'>{children}</span>
        </label>
    );
}

/**
 * Eggs grouped by their game, with search and "all of this game". `taken` names the plan an egg is already in: it cannot be
 * chosen then, unless moving is allowed.
 */
export function EggList({ eggs, chosen, onChange, taken, move }: { eggs: Egg[]; chosen: number[]; onChange: (eggs: number[]) => void; taken?: (egg: number) => string | undefined; move?: boolean }) {
    const { t } = useWords();
    const [search, setSearch] = useState('');
    const wanted = search.trim().toLowerCase();
    const shown = eggs.filter((egg) => !wanted || egg.name.toLowerCase().includes(wanted) || t(`game_${egg.game}`).toLowerCase().includes(wanted));
    const games = [...new Set(shown.map((egg) => egg.game))].sort((a, b) => Number(a === 'other') - Number(b === 'other') || t(`game_${a}`).localeCompare(t(`game_${b}`)));
    const free = (egg: Egg) => move || !taken?.(egg.id);
    return (
        <div className='plansx-egglist plansx:space-y-3'>
            <Input type='search' className='plansx:min-h-10' aria-label={t('egg_search')} placeholder={t('egg_search')} value={search} onChange={(event) => setSearch(event.target.value)} />
            <div className='plansx-scroll'>
                {shown.length === 0 && <Quiet>{t('egg_none')}</Quiet>}
                {games.map((game) => {
                    const group = shown.filter((egg) => egg.game === game);
                    const can = group.filter(free).map((egg) => egg.id);
                    const on = can.filter((id) => chosen.includes(id)).length;
                    return (
                        <fieldset key={game} className='plansx-group'>
                            <legend className='plansx:sr-only'>{t(`game_${game}`)}</legend>
                            <Tick checked={on > 0 && on === can.length} some={on > 0 && on < can.length} disabled={!can.length} onChange={(all) => onChange(all ? [...new Set([...chosen, ...can])] : chosen.filter((id) => !can.includes(id)))}>
                                <strong>{t(`game_${game}`)}</strong> <span className='plansx-quiet plansx:text-sm plansx:tabular-nums'>{t('eggs_count', { count: group.length })}</span>
                            </Tick>
                            <div className='plansx-members'>
                                {group.map((egg) => (
                                    <Tick key={egg.id} checked={chosen.includes(egg.id)} disabled={!free(egg)} onChange={(yes) => onChange(yes ? [...chosen, egg.id] : chosen.filter((id) => id !== egg.id))}>
                                        <bdi>{egg.name}</bdi>
                                        {taken?.(egg.id) && <span className='plansx-quiet plansx:block plansx:text-xs'>{t('in_plan', { name: taken(egg.id)! })}</span>}
                                    </Tick>
                                ))}
                            </div>
                        </fieldset>
                    );
                })}
            </div>
        </div>
    );
}

/** The chosen eggs as tags that can be taken off, and a button that opens the list. */
export function EggTags({ eggs, chosen, onChange, taken }: { eggs: Egg[]; chosen: number[]; onChange: (eggs: number[]) => void; taken: (egg: number) => string | undefined }) {
    const { t } = useWords();
    const [open, setOpen] = useState(false);
    const mine = eggs.filter((egg) => chosen.includes(egg.id));
    return (
        <div className='plansx-eggtags plansx:flex plansx:flex-wrap plansx:items-center plansx:gap-2'>
            {mine.map((egg) => (
                <span key={egg.id} className='plansx-tag'>
                    <bdi>{egg.name}</bdi>
                    <button type='button' className='plansx-remove' aria-label={t('egg_remove', { name: egg.name })} onClick={() => onChange(chosen.filter((id) => id !== egg.id))}>
                        <svg viewBox='0 0 16 16' width='14' height='14' aria-hidden>
                            <path d='M4.5 4.5l7 7m0-7l-7 7' stroke='currentColor' strokeWidth='1.6' strokeLinecap='round' />
                        </svg>
                    </button>
                </span>
            ))}
            {!mine.length && <Quiet>{t('no_eggs')}</Quiet>}
            <Button.Text className='plansx:min-h-10' onClick={() => setOpen(true)}>
                {t('choose_eggs')}
            </Button.Text>
            {open && (
                <Ask title={t('choose_eggs')} onClose={() => setOpen(false)} footer={<Button onClick={() => setOpen(false)}>{t('done')}</Button>}>
                    <EggList eggs={eggs} chosen={chosen} onChange={onChange} taken={taken} />
                </Ask>
            )}
        </div>
    );
}

export function Modes({ value, onChange, label }: { value: Mode; onChange: (mode: Mode) => void; label: string }) {
    const { t } = useWords();
    const name = useId();
    return (
        <fieldset className='plansx-modes'>
            <legend className='plansx:sr-only'>{label}</legend>
            {(['auto', 'open', 'closed'] as const).map((mode) => (
                <label key={mode} className='plansx-mode' data-picked={value === mode || undefined}>
                    <input type='radio' className='plansx:sr-only' name={name} checked={value === mode} onChange={() => onChange(mode)} />
                    <span className='plansx:block plansx:font-medium'>{t(`mode_${mode}`)}</span>
                    <span className='plansx-quiet plansx:block plansx:text-xs'>{t(`mode_${mode}_help`)}</span>
                </label>
            ))}
        </fieldset>
    );
}

/** Many extensions explain in their own words already what stands for no limit. */
const saysIt = (help: string | undefined, none: number) => new RegExp(`(^|\\D)${none}(\\D|$)`).test(help ?? '');

/** The limits of one extension as form fields. Only what was touched is stored; the rest follows plans.json. */
export function Limits({ extension, values, onChange }: { extension: Extension; values: Record<string, Value>; onChange: (values: Record<string, Value>) => void }) {
    const { t } = useWords();
    const id = useId();
    const entries = Object.entries(extension.limits);
    if (!entries.length) return null;
    const word = (key: string) => extension.words[key] ?? key;
    return (
        <div className='plansx-limits plansx:grid plansx:gap-x-6 plansx:gap-y-5 plansx:sm:grid-cols-2'>
            {entries.map(([key, limit]) => {
                const set = (value: Value) => onChange({ ...values, [key]: value });
                const help = extension.words[`${key}_help`];
                if (limit.type === 'switch')
                    return (
                        <div key={key} className='plansx-limit'>
                            <Switch checked={(values[key] as boolean | undefined) ?? limit.default} onChange={set} label={word(key)} description={help} controlPosition='end' />
                        </div>
                    );
                if (limit.type === 'choices') {
                    const on = (values[key] as string[] | undefined) ?? limit.default;
                    return (
                        <fieldset key={key} className='plansx-limit plansx:sm:col-span-2'>
                            <legend className='plansx-label'>{word(key)}</legend>
                            {help && <Quiet>{help}</Quiet>}
                            <div className='plansx-choices'>
                                {limit.of.map((one) => (
                                    <Tick key={one} checked={on.includes(one)} onChange={(yes) => set(limit.of.filter((o) => (o === one ? yes : on.includes(o))))}>
                                        {word(`${key}.${one}`)}
                                    </Tick>
                                ))}
                            </div>
                        </fieldset>
                    );
                }
                const value = values[key] ?? limit.default;
                const wrong = typeof value !== 'number' || !Number.isInteger(value) || value < limit.min || value > limit.max;
                const hint = `${id}-${key}`;
                return (
                    <div key={key} className='plansx-limit'>
                        <label htmlFor={`${hint}-input`} className='plansx-label'>
                            {word(key)}
                            {limit.unit && <span className='plansx-quiet'> ({limit.unit})</span>}
                        </label>
                        <Input
                            id={`${hint}-input`}
                            type='number'
                            inputMode='numeric'
                            className='plansx-number plansx:min-h-10'
                            min={limit.min}
                            max={limit.max}
                            value={typeof value === 'number' && !Number.isNaN(value) ? value : ''}
                            aria-invalid={wrong}
                            aria-describedby={hint}
                            onChange={(event) => set(event.target.value === '' ? Number.NaN : Number(event.target.value))}
                        />
                        <p id={hint} className={`plansx:mt-1 plansx:text-sm ${wrong ? 'plansx-wrong' : 'plansx-quiet'}`}>
                            {wrong ? t('range', { min: limit.min, max: limit.max }) : [help, limit.none !== null && !saysIt(help, limit.none) ? t('none_means', { value: limit.none }) : ''].filter(Boolean).join(' ')}
                        </p>
                    </div>
                );
            })}
        </div>
    );
}

/** What a level says about each limit, to read only. */
export function Values({ extension, level }: { extension: Extension; level: Level }) {
    const { t, locale } = useWords();
    const say = (key: string) => {
        const limit = extension.limits[key]!;
        const set = level.limits[key] ?? limit.default;
        if (limit.type === 'switch') return set ? t('yes') : t('no');
        if (limit.type === 'choices') return list((set as string[]).map((one) => extension.words[`${key}.${one}`] ?? one), locale) || t('nothing');
        return limit.none === set ? t('no_limit') : `${set}${limit.unit ? ` ${limit.unit}` : ''}`;
    };
    if (!Object.keys(extension.limits).length) return null;
    return (
        <dl className='plansx-values'>
            {Object.keys(extension.limits).map((key) => (
                <div key={key}>
                    <dt className='plansx-quiet'>{extension.words[key] ?? key}</dt>
                    <dd className='plansx:tabular-nums'><bdi>{say(key)}</bdi></dd>
                </div>
            ))}
        </dl>
    );
}

/** Whether every number of these values is inside its bounds. */
export const sound = (extension: Extension, values: Record<string, Value>) =>
    Object.entries(values).every(([key, value]) => {
        const limit = extension.limits[key];
        return !limit || limit.type !== 'number' || (Number.isInteger(value) && (value as number) >= limit.min && (value as number) <= limit.max);
    });

/** Whether the window is at least this wide. */
export function useWide(from: number): boolean {
    const query = `(min-width: ${from}px)`;
    return useSyncExternalStore((changed) => {
        const list = matchMedia(query);
        list.addEventListener('change', changed);
        return () => list.removeEventListener('change', changed);
    }, () => matchMedia(query).matches);
}

/** A few words of which one counts. */
export function Segments<T extends string>({ label, title, value, all, onChange }: { label: string; title?: string; value: T; all: { id: T; name: string }[]; onChange: (id: T) => void }) {
    const group = useId();
    return (
        <fieldset aria-label={label}>
            {title && <legend className='plansx-label'>{title}</legend>}
            <div className='plansx-segments'>
                {all.map((one) => (
                    <label key={one.id} className='plansx-segment' data-on={one.id === value || undefined}>
                        <input type='radio' name={group} className='plansx:sr-only' checked={one.id === value} onChange={() => onChange(one.id)} />
                        {one.name}
                    </label>
                ))}
            </div>
        </fieldset>
    );
}
