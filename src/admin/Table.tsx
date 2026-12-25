import { Button, Input, NamedIcon } from '@pterodactyl/sdk';
import { ChevronRight, Ellipsis } from 'lucide-react';
import { memo, useMemo, useRef, useState, type KeyboardEvent } from 'react';
import type { Book, Egg, Extension, Mode, Overview } from '../api';
import { bookOf, decide, fits, next, setAll, setEgg, setGame } from '../logic';
import { lookOf, type Target } from '../looks';
import { Ask, Modes, Quiet, useWide } from '../parts';
import { useWords } from '../words';
import { odd, Sign, words, type Many } from './Cell';

type View = 'games' | 'every' | 'own';
/** One line at once, or one extension at once. */
type Whole = { row: Row } | { extension: Extension };
interface Row {
    key: string;
    game: string;
    egg?: Egg;
    eggs: Egg[];
}

export function ofGame(extension: Extension, book: Book, game: string, eggs: Egg[]): Many {
    const all = eggs.map((egg) => decide(extension, book, egg));
    const open = all.filter((one) => one.open).length;
    const mode = all.every((one) => one.mode === all[0]?.mode) ? (all[0]?.mode ?? 'auto') : 'mixed';
    return { mode, open: open === 0 ? false : open === all.length ? true : 'some', own: game in book.modes.games || all.some((one) => one.reason !== 'rest') };
}
export function ofEgg(extension: Extension, book: Book, egg: Egg): Many {
    const one = decide(extension, book, egg);
    return { ...one, own: one.mode !== 'auto' };
}

export default function Table({ data, put, onOpen, onPlans }: { data: Overview; put: (changes: Record<string, unknown>) => void; onOpen: (at: Target) => void; onPlans: (extension: string) => void }) {
    const { t } = useWords();
    const wide = useWide(820);
    const [search, setSearch] = useState('');
    const [view, setView] = useState<View>('games');
    const [open, setOpen] = useState<string[]>([]);
    const [at, setAt] = useState<{ row: string; extension: string } | null>(null);
    const [whole, setWhole] = useState<Whole | null>(null);
    const books = useMemo(() => Object.fromEntries(data.extensions.map((one) => [one.id, bookOf(data, one.id)])), [data]);

    const games = useMemo(() => {
        const found = [...new Set(data.eggs.map((egg) => egg.game))].map((game): Row => ({ key: `g${game}`, game, eggs: data.eggs.filter((egg) => egg.game === game) }));
        return found.sort((a, b) => Number(a.game === 'other') - Number(b.game === 'other') || t(`game_${a.game}`).localeCompare(t(`game_${b.game}`)));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [data.eggs]);
    const mine = (one: Extension) => {
        const { modes, rest, servers, plans } = books[one.id]!;
        return Object.keys(modes.eggs).length + Object.keys(modes.games).length + Object.keys(servers).length > 0 || rest.mode !== 'auto' || plans.some((plan) => plan.mode !== 'auto' && plan.eggs.length);
    };

    // One field finds all three: what it finds of extensions narrows the columns, what it finds of games and eggs the lines.
    const wanted = search.trim().toLowerCase();
    const named = (text: string) => text.toLowerCase().includes(wanted);
    const foundColumns = wanted ? data.extensions.filter((one) => named(one.name)) : [];
    const foundGames = games
        .map((row) => (!wanted || named(t(`game_${row.game}`)) ? row : { ...row, eggs: row.eggs.filter((egg) => named(egg.name)) }))
        .filter((row) => row.eggs.length);
    const columns = foundColumns.length ? foundColumns : data.extensions.filter((one) => (view === 'own' ? mine(one) : (view === 'games') === (one.games !== 'all')));
    const lines = foundGames.length || !foundColumns.length ? foundGames : games;
    // An egg that was looked for is not left inside a folded game.
    const unfolded = (row: Row) => open.includes(row.game) || (!!wanted && foundGames.length > 0 && !named(t(`game_${row.game}`)));
    const rows = lines.flatMap((row) => [row, ...(unfolded(row) ? row.eggs.map((egg): Row => ({ key: `e${egg.id}`, game: row.game, egg, eggs: [egg] })) : [])]);
    /** All eggs of a game, also those the search left out. */
    const every = (game: string) => games.find((row) => row.game === game)?.eggs ?? [];

    const press = (row: Row, extension: Extension) => {
        const book = books[extension.id]!;
        const now = row.egg ? ofEgg(extension, book, row.egg).mode : ofGame(extension, book, row.game, every(row.game)).mode;
        const mode: Mode = now === 'mixed' ? 'auto' : next(now, fits(extension, row.game));
        put({ [extension.id]: row.egg ? setEgg(book, row.egg, mode) : setGame(book, row.game, every(row.game), mode) });
    };
    const apply = (mode: Mode) => {
        if (!whole) return;
        if ('extension' in whole) put({ [whole.extension.id]: setAll(books[whole.extension.id]!, data.eggs, mode) });
        else put(Object.fromEntries(data.extensions.map((one) => [one.id, whole.row.egg ? setEgg(books[one.id]!, whole.row.egg, mode) : setGame(books[one.id]!, whole.row.game, every(whole.row.game), mode)])));
        setWhole(null);
    };
    const target = (row: Row): Target => (row.egg ? { kind: 'egg', id: row.egg.id, game: row.game } : { kind: 'game', game: row.game });
    const looked = (row: Row) => {
        const look = lookOf(data, row.egg ? `@look:e:${row.egg.id}` : `@look:g:${row.game}`);
        return Object.keys(look.items).length + look.order.length > 0;
    };

    const shown = at && { row: rows.find((row) => row.key === at.row), extension: columns.find((one) => one.id === at.extension) };
    const line = shown?.row && shown.extension ? { row: shown.row, extension: shown.extension } : null;
    const say = (row: Row, extension: Extension) =>
        t('cell_says', { extension: extension.name, where: row.egg?.name ?? t(`game_${row.game}`), state: words(t, extension, row.game, row.egg ? ofEgg(extension, books[extension.id]!, row.egg) : ofGame(extension, books[extension.id]!, row.game, every(row.game))) });

    const chips: { id: View; name: string }[] = [
        { id: 'games', name: t('view_games') },
        { id: 'every', name: t('view_every') },
        { id: 'own', name: t('view_own') },
    ];

    return (
        <div className='plansx-table-tab plansx:space-y-4'>
            <div className='plansx:flex plansx:flex-wrap plansx:items-center plansx:gap-3'>
                <div className='plansx-find'>
                    <Input type='search' className='plansx:min-h-10' aria-label={t('table_search')} placeholder={t('table_search')} value={search} onChange={(event) => setSearch(event.target.value)} />
                </div>
                {wide && !foundColumns.length && (
                    <div role='group' aria-label={t('view')} className='plansx-segments'>
                        {chips.map((one) => (
                            <button key={one.id} type='button' aria-pressed={view === one.id} className='plansx-segment' onClick={() => setView(one.id)}>
                                {one.name}
                            </button>
                        ))}
                    </div>
                )}
                <Button.Text className={`plansx:min-h-10 ${wide ? 'plansx:ms-auto' : 'plansx:w-full'}`} onClick={() => onOpen({ kind: 'all' })}>
                    {t('everywhere')}
                </Button.Text>
            </div>
            {rows.length === 0 ? (
                <Quiet>{t('egg_none')}</Quiet>
            ) : !wide ? (
                <Narrow data={data} games={lines} unfolded={unfolded} onFold={(game) => setOpen(open.includes(game) ? open.filter((one) => one !== game) : [...open, game])} books={books} looked={looked} onOpen={(row) => onOpen(target(row))} />
            ) : columns.length === 0 ? (
                <Quiet>{t('view_own_none')}</Quiet>
            ) : (
                <div className='plansx-table-box'>
                    <Grid
                        rows={rows}
                        columns={columns}
                        books={books}
                        every={every}
                        unfolded={unfolded}
                        looked={looked}
                        say={say}
                        at={line ? { row: line.row.key, extension: line.extension.id } : null}
                        onAt={(row, extension) => setAt({ row, extension })}
                        onPress={press}
                        onFold={(game) => setOpen(open.includes(game) ? open.filter((one) => one !== game) : [...open, game])}
                        onOpen={(row) => onOpen(target(row))}
                        onWhole={setWhole}
                    />
                    <div className='plansx-says' aria-hidden>
                        {line ? (
                            <p>{say(line.row, line.extension)}</p>
                        ) : (
                            <p className='plansx-legend'>
                                <span><Sign open /> {t('open')}</span>
                                <span><Sign open={false} /> {t('closed')}</span>
                                <span><Sign open='some' /> {t('legend_some')}</span>
                                <span><Sign open strange /> {t('legend_odd')}</span>
                                <span><span className='plansx-cell plansx-cell-small' data-own /> {t('legend_own')}</span>
                            </p>
                        )}
                    </div>
                </div>
            )}
            {whole && (
                <Whole
                    title={'extension' in whole ? whole.extension.name : (whole.row.egg?.name ?? t(`game_${whole.row.game}`))}
                    about={'extension' in whole ? t('whole_extension') : whole.row.egg ? t('whole_egg') : t('whole_game')}
                    onClose={() => setWhole(null)}
                    onApply={apply}
                    more={'extension' in whole ? { name: t('whole_plans'), go: () => (setWhole(null), onPlans(whole.extension.id)) } : { name: t('whole_look'), go: () => (setWhole(null), onOpen(target(whole.row))) }}
                />
            )}
        </div>
    );
}

function Whole({ title, about, onClose, onApply, more }: { title: string; about: string; onClose: () => void; onApply: (mode: Mode) => void; more: { name: string; go: () => void } }) {
    const { t } = useWords();
    const [mode, setMode] = useState<Mode>('auto');
    return (
        <Ask
            title={title}
            onClose={onClose}
            footer={
                <>
                    <Button.Text onClick={onClose}>{t('cancel')}</Button.Text>
                    <Button onClick={() => onApply(mode)}>{t('whole_apply')}</Button>
                </>
            }
        >
            <Quiet>{about}</Quiet>
            <Modes label={t('availability')} value={mode} onChange={setMode} />
            <Button.Text onClick={more.go}>{more.name}</Button.Text>
        </Ask>
    );
}

interface GridProps {
    rows: Row[];
    columns: Extension[];
    books: Record<string, Book>;
    every: (game: string) => Egg[];
    unfolded: (row: Row) => boolean;
    looked: (row: Row) => boolean;
    say: (row: Row, extension: Extension) => string;
    at: { row: string; extension: string } | null;
    onAt: (row: string, extension: string) => void;
    onPress: (row: Row, extension: Extension) => void;
    onFold: (game: string) => void;
    onOpen: (row: Row) => void;
    onWhole: (whole: Whole) => void;
}

function Grid(props: GridProps) {
    const { t } = useWords();
    const { rows, columns, at } = props;
    const box = useRef<HTMLTableElement>(null);
    // The newest of all handlers, so that a line that did not change is not drawn again.
    const live = useRef(props);
    live.current = props;

    const keys = (event: KeyboardEvent<HTMLElement>) => {
        const cell = (event.target as HTMLElement).closest<HTMLElement>('[data-cell]');
        if (!cell) return;
        const rtl = getComputedStyle(cell).direction === 'rtl';
        const step = { ArrowUp: [-1, 0], ArrowDown: [1, 0], ArrowLeft: [0, rtl ? 1 : -1], ArrowRight: [0, rtl ? -1 : 1], Home: [0, -999], End: [0, 999] }[event.key];
        if (!step) return;
        event.preventDefault();
        const [row, column] = cell.dataset.cell!.split(':').map(Number) as [number, number];
        const to = [Math.max(0, Math.min(rows.length - 1, row + step[0]!)), Math.max(0, Math.min(columns.length - 1, column + step[1]!))];
        const goal = box.current?.querySelector<HTMLElement>(`[data-cell="${to[0]}:${to[1]}"]`);
        goal?.focus();
        goal?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    };
    const row = Math.max(0, rows.findIndex((one) => one.key === at?.row));
    const column = Math.max(0, columns.findIndex((one) => one.id === at?.extension));

    return (
        <div className='plansx-table-scroll'>
            <table ref={box} role='grid' aria-label={t('tab_eggs')} className='plansx-table' onKeyDown={keys}>
                <thead>
                    <tr>
                        <th scope='col' className='plansx-corner'>{t('table_corner')}</th>
                        {columns.map((one) => (
                            <th key={one.id} scope='col' data-at={one.id === at?.extension || undefined}>
                                <button type='button' className='plansx-column' title={one.name} onClick={() => props.onWhole({ extension: one })}>
                                    <span className='plansx-column-name'><bdi>{one.name}</bdi></span>
                                    <NamedIcon name={one.menu?.icon ?? 'puzzle'} size={16} aria-hidden />
                                </button>
                            </th>
                        ))}
                        <th aria-hidden className='plansx-filler' />
                    </tr>
                </thead>
                <tbody>
                    {rows.map((one, place) => (
                        <Line
                            key={one.key}
                            row={one}
                            place={place}
                            stop={place === row ? column : -1}
                            hot={one.key === at?.row}
                            columns={columns}
                            books={props.books}
                            unfolded={!one.egg && props.unfolded(one)}
                            looked={props.looked(one)}
                            size={one.egg ? 1 : props.every(one.game).length}
                            live={live}
                        />
                    ))}
                </tbody>
            </table>
        </div>
    );
}

interface LineProps {
    row: Row;
    place: number;
    /** The one cell of the grid that Tab stops at. */
    stop: number;
    hot: boolean;
    columns: Extension[];
    books: Record<string, Book>;
    unfolded: boolean;
    looked: boolean;
    size: number;
    live: { current: GridProps };
}

const Line = memo(
    function Line({ row, place, stop, hot, columns, books, unfolded, looked, size, live }: LineProps) {
        const { t, comma } = useWords();
        const name = row.egg?.name ?? t(`game_${row.game}`);
        return (
            <tr data-game={!row.egg || undefined} data-at={hot || undefined}>
                <th scope='row'>
                    <div className='plansx-name'>
                        {!row.egg && (
                            <button type='button' className='plansx-fold' aria-expanded={unfolded} aria-label={t(unfolded ? 'fold' : 'unfold', { name })} onClick={() => live.current.onFold(row.game)}>
                                <ChevronRight size={16} aria-hidden />
                            </button>
                        )}
                        <button type='button' className='plansx-open' onClick={() => live.current.onOpen(row)}>
                            <span className='plansx-open-name'><bdi>{name}</bdi></span>
                            {(!row.egg || looked) && <span className='plansx-quiet plansx-open-more'>{[!row.egg && t('eggs_count', { count: size }), looked && t('own_look')].filter(Boolean).join(comma)}</span>}
                        </button>
                        <button type='button' className='plansx-more' aria-label={t('whole_of', { name })} onClick={() => live.current.onWhole({ row })}>
                            <Ellipsis size={16} aria-hidden />
                        </button>
                    </div>
                </th>
                {columns.map((one, column) => {
                    const state = row.egg ? ofEgg(one, books[one.id]!, row.egg) : ofGame(one, books[one.id]!, row.game, live.current.every(row.game));
                    return (
                        <td key={one.id} role='gridcell'>
                            <button
                                type='button'
                                className='plansx-cell'
                                data-cell={`${place}:${column}`}
                                data-own={state.mode !== 'auto' || undefined}
                                data-quiet={(state.mode === 'auto' && state.open === false) || undefined}
                                tabIndex={stop === column ? 0 : -1}
                                aria-label={live.current.say(row, one)}
                                onMouseEnter={() => live.current.onAt(row.key, one.id)}
                                onFocus={() => live.current.onAt(row.key, one.id)}
                                onClick={() => live.current.onPress(row, one)}
                            >
                                <Sign open={state.open} strange={odd(one, row.game, state.open)} />
                            </button>
                        </td>
                    );
                })}
                <td aria-hidden className='plansx-filler' />
            </tr>
        );
    },
    (a, b) =>
        a.place === b.place && a.stop === b.stop && a.hot === b.hot && a.unfolded === b.unfolded && a.looked === b.looked && a.size === b.size && a.books === b.books &&
        a.row.key === b.row.key && a.row.egg === b.row.egg && a.columns.length === b.columns.length && a.columns.every((one, n) => one === b.columns[n]),
);

/** On a phone: games and eggs to choose from, each opens its own list. */
function Narrow({ data, games, unfolded, onFold, books, looked, onOpen }: { data: Overview; games: Row[]; unfolded: (row: Row) => boolean; onFold: (game: string) => void; books: Record<string, Book>; looked: (row: Row) => boolean; onOpen: (row: Row) => void }) {
    const { t, comma } = useWords();
    const line = (row: Row, count: number) => {
        const egg = row.egg ?? row.eggs[0]!;
        const open = data.extensions.filter((one) => decide(one, books[one.id]!, egg).open).length;
        return [!row.egg && t('eggs_count', { count }), row.egg && t('open_count', { count: open }), looked(row) && t('own_look')].filter(Boolean).join(comma);
    };
    const button = (row: Row, count = 1) => (
        <button type='button' className='plansx-open' onClick={() => onOpen(row)}>
            <span className='plansx-open-name'><bdi>{row.egg?.name ?? t(`game_${row.game}`)}</bdi></span>
            <span className='plansx-quiet plansx-open-more'>{line(row, count)}</span>
        </button>
    );
    return (
        <ul className='plansx-list'>
            {games.map((row) => (
                <li key={row.key} className='plansx-folder'>
                    <div className='plansx-name'>
                        <button type='button' className='plansx-fold' aria-expanded={unfolded(row)} aria-label={t(unfolded(row) ? 'fold' : 'unfold', { name: t(`game_${row.game}`) })} onClick={() => onFold(row.game)}>
                            <ChevronRight size={18} aria-hidden />
                        </button>
                        {button(row, row.eggs.length)}
                    </div>
                    {unfolded(row) && (
                        <ul className='plansx-folder-eggs plansx-rise'>
                            {row.eggs.map((egg) => (
                                <li key={egg.id}>{button({ key: `e${egg.id}`, game: row.game, egg, eggs: [egg] })}</li>
                            ))}
                        </ul>
                    )}
                </li>
            ))}
        </ul>
    );
}
