import { Alert, Button, Card, Input, NamedIcon, Select, Switch } from '@pterodactyl/sdk';
import { ChevronDown, GripVertical } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { GAMES, type Extension, type Item, type Mode, type Named, type Overview, type Place as Where, type Who } from '../api';
import { bookOf, decide, fits, gamesOf, next, planOf, setEgg, setGame, setServer, type Decision } from '../logic';
import { chain, LANGUAGES, lookOf, nameOf, PLACES, resolve, usualPlace, withField, withOrder, type Target } from '../looks';
import { Modes, Quiet, Segments, Values } from '../parts';
import { useWords } from '../words';
import { odd, Sign, words, type Many } from './Cell';
import Icons from './Icons';
import { useDragging, type Goal } from './order';
import Preview from './Preview';
import Same from './Same';
import { ofGame } from './Table';

interface Props {
    data: Overview;
    at: Target;
    server?: Named;
    put: (changes: Record<string, unknown>) => void;
    onBack: () => void;
    onPlans: (extension: string) => void;
}

/** Everything about one place: what is open there, how it appears, in which order, and what people see of it. */
export default function Place({ data, at, server, put, onBack, onPlans }: Props) {
    const { t, locale } = useWords();
    const [open, setOpen] = useState<string | null>(null);
    const [closedToo, setClosedToo] = useState(false);
    const [same, setSame] = useState(false);
    const [said, setSaid] = useState('');
    const box = useRef<HTMLDivElement>(null);
    const name = nameOf(at);
    const look = lookOf(data, name);
    const game = at.kind === 'all' ? '' : at.game;
    const eggs = at.kind === 'game' ? data.eggs.filter((egg) => egg.game === at.game) : [];
    const egg = at.kind === 'egg' ? data.eggs.find((one) => one.id === at.id) : at.kind === 'server' ? data.eggs.find((one) => one.id === at.egg) : undefined;
    const title = at.kind === 'all' ? t('everywhere') : at.kind === 'game' ? t(`game_${game}`) : at.kind === 'egg' ? (egg?.name ?? '') : (server?.name ?? '');

    const state = (one: Extension): Many & Partial<Pick<Decision, 'reason'>> => {
        const book = bookOf(data, one.id);
        if (at.kind === 'all') return { mode: 'auto', open: true, own: false };
        if (at.kind === 'game') return ofGame(one, book, game, eggs);
        const decided = decide(one, book, { id: at.kind === 'egg' ? at.id : at.egg, game }, at.kind === 'server' ? at.id : undefined);
        return { ...decided, own: at.kind === 'server' ? decided.reason === 'exception' : decided.mode !== 'auto' };
    };
    const change = (one: Extension, mode: Mode) => {
        const book = bookOf(data, one.id);
        if (at.kind === 'game') put({ [one.id]: setGame(book, game, eggs, mode) });
        if (at.kind === 'egg') put({ [one.id]: setEgg(book, at, mode) });
        if (at.kind === 'server') put({ [one.id]: setServer(book, { id: at.egg, game }, at.id, mode, one) });
    };
    const why = (one: Extension, now: ReturnType<typeof state>) =>
        at.kind === 'all' ? '' : now.reason === 'exception' ? t(`why_exception_${now.mode as Mode}`) : now.reason === 'plan' && now.mode !== 'auto' ? t(`why_plan_${now.mode as Mode}`, { plan: now.plan?.name ?? '' }) : now.reason === 'game' && now.mode !== 'auto' ? t(`why_game_${now.mode as Mode}`, { game: t(`game_${game}`) }) : words(t, one, game, now);

    const level = (one: Extension) => {
        const book = bookOf(data, one.id);
        return (at.kind === 'server' && book.servers[at.id]) || (planOf(book, at.kind === 'egg' ? at.id : at.kind === 'server' ? at.egg : 0) ?? book.rest);
    };

    // In the order people get: an administrator sees all that anybody sees, and what is not shown keeps its place here.
    const levels = chain(at).map((one) => lookOf(data, nameOf(one)));
    const drawn = data.extensions.filter((one) => one.menu);
    const everything = levels.map((level) => ({ ...level, items: Object.fromEntries(Object.entries(level.items).map(([id, { shown, who, ...item }]) => [id, item as Item])) }));
    const arranged = resolve(drawn, everything, game, 'admin', 'en').items;
    const usable = arranged.filter((one) => state(data.extensions.find((x) => x.id === one.id)!).open !== false);
    const closed = data.extensions.filter((one) => state(one).open === false);
    const others = data.extensions.filter((one) => !one.menu && state(one).open !== false);
    const groups = PLACES.map((place) => ({ place, ids: usable.filter((one) => one.place === place).map((one) => one.id) })).filter((one) => one.place !== 'tab' || game !== 'other');

    const extension = (id: string) => data.extensions.find((one) => one.id === id)!;
    const labelled = (id: string) => {
        const language = locale.startsWith('zh') ? 'zh-Hans' : locale.slice(0, 2);
        return levels.map((level) => level.items[id]?.names?.[language]).find((one) => one !== undefined) ?? extension(id).name;
    };
    const goTo = (id: string, goal: Goal) => {
        // The whole list as it lies, the closed ones among it, so that they have a place when they are opened.
        const ids = arranged.map((one) => one.id).filter((one) => one !== id);
        const group = groups.find((one) => one.place === goal.group)!.ids.filter((one) => one !== id);
        const last = group[group.length - 1];
        const place = goal.before ? ids.indexOf(goal.before) : last ? ids.indexOf(last) + 1 : ids.length;
        ids.splice(place, 0, id);
        const was = arranged.find((one) => one.id === id)!.place;
        const moved = was === goal.group ? look : withField(look, id, 'place', goal.group as Where);
        if (was === goal.group && ids.join() === arranged.map((one) => one.id).join()) return;
        put({ [name]: withOrder(moved, ids) });
        const now = [...group];
        now.splice(goal.before ? now.indexOf(goal.before) : now.length, 0, id);
        setSaid(t('moved', { name: labelled(id), place: t(`place_${goal.group}`), number: now.indexOf(id) + 1, all: now.length }));
    };
    const { held, start } = useDragging(box, goTo);
    const step = (id: string, by: -1 | 1) => {
        const at = groups.findIndex((one) => one.ids.includes(id));
        const { place, ids } = groups[at]!;
        const now = ids.indexOf(id);
        if (by === -1 && now > 0) return goTo(id, { group: place, before: ids[now - 1]! });
        if (by === 1 && now < ids.length - 1) return goTo(id, { group: place, before: ids[now + 2] ?? null });
        const beside = groups[at + by];
        if (beside) goTo(id, { group: beside.place, before: by === 1 ? (beside.ids[0] ?? null) : null });
    };
    // A line that moved to another group is a new element: its handle keeps the keyboard.
    const focus = useRef<string | null>(null);
    useEffect(() => {
        if (focus.current) box.current?.querySelector<HTMLElement>(`[data-line="${focus.current}"] .plansx-grip`)?.focus();
        focus.current = null;
    });

    const row = (id: string, group?: Where) => {
        const one = extension(id);
        const now = state(one);
        const goal = held?.goal;
        return (
            <li key={id} data-line={group && id} data-group={group} data-held={held?.id === id || undefined} data-goal={(goal && goal.before === id && goal.group === group) || undefined} className='plansx-item'>
                <div className='plansx-item-line'>
                    {group && (
                        <button
                            type='button'
                            className='plansx-grip'
                            aria-label={t('move', { name: labelled(id) })}
                            onPointerDown={start(id)}
                            onKeyDown={(event) => {
                                if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') return;
                                event.preventDefault();
                                focus.current = id;
                                step(id, event.key === 'ArrowUp' ? -1 : 1);
                            }}
                        >
                            <GripVertical size={16} aria-hidden />
                        </button>
                    )}
                    <button type='button' className='plansx-item-open' aria-expanded={open === id} onClick={() => setOpen(open === id ? null : id)}>
                        <NamedIcon name={levels.map((level) => level.items[id]?.icon).find((icon) => icon !== undefined) ?? one.menu?.icon ?? 'puzzle'} size={18} aria-hidden />
                        <span className='plansx-item-name'>
                            <bdi>{labelled(id)}</bdi>
                            <span className='plansx-quiet plansx-item-more'>{summary(id) || why(one, now)}</span>
                        </span>
                        <ChevronDown size={16} aria-hidden className='plansx-item-fold' />
                    </button>
                    {at.kind !== 'all' && (
                        <button type='button' className='plansx-state' data-own={now.own || undefined} aria-label={t('cell_says', { extension: one.name, where: title, state: words(t, one, game, now) })} onClick={() => change(one, now.mode === 'mixed' ? 'auto' : next(now.mode, fits(one, game)))}>
                            <Sign open={now.open} strange={odd(one, game, now.open)} />
                            <span>{now.mode === 'mixed' ? t('mixed') : now.mode === 'auto' ? t('mode_auto') : t(`mode_${now.mode}`)}</span>
                        </button>
                    )}
                </div>
                {open === id && (
                    <div className='plansx-item-body plansx-rise'>
                        {at.kind !== 'all' && (
                            <>
                                <Modes label={t('availability')} value={now.mode === 'mixed' ? ('' as Mode) : now.mode} onChange={(mode) => change(one, mode)} />
                                {odd(one, game, now.open) && <Alert type='warning'>{t('odd_about', { game: t(`game_${game}`) })}</Alert>}
                                <Quiet>{why(one, now)}</Quiet>
                                {now.open === true && (at.kind === 'egg' || at.kind === 'server') && <Values extension={one} level={level(one)} />}
                            </>
                        )}
                        {one.menu ? <Fields data={data} at={at} extension={one} put={put} /> : <Quiet>{t('no_entry')}</Quiet>}
                        <Button.Text onClick={() => onPlans(id)}>{t('whole_plans')}</Button.Text>
                    </div>
                )}
            </li>
        );
    };
    const summary = (id: string) => {
        const say = <T,>(take: (item: Item) => T | undefined) => levels.map((level) => level.items[id] && take(level.items[id])).find((one) => one !== undefined);
        if (say((one) => one.shown) === false) return t('not_shown');
        const who = say((one) => one.who) ?? 'all';
        return who === 'all' ? '' : t(`who_${who}_short`);
    };

    const own = gamesOf(data)[egg?.id ?? 0];
    const looked = Object.keys(look.items).length + look.order.length > 0;
    return (
        <div className='plansx-place-tab plansx:space-y-5'>
            <div className='plansx:flex plansx:flex-wrap plansx:items-center plansx:gap-3'>
                <Button.Text className='plansx:min-h-10' onClick={onBack}>{at.kind === 'server' ? t('back_servers') : t('back_table')}</Button.Text>
                <div className='plansx:min-w-0 plansx:flex-1 plansx:basis-64'>
                    <h2 className='plansx:text-xl plansx:font-medium plansx:break-words'><bdi>{title}</bdi></h2>
                    <Quiet>
                        {at.kind === 'all' ? t('everywhere_about') : at.kind === 'game' ? t('game_about', { count: eggs.length }) : at.kind === 'egg' ? t('egg_about', { game: t(`game_${game}`), count: egg?.servers ?? 0 }) : t('runs', { egg: egg?.name ?? '', game: t(`game_${game}`) })}
                    </Quiet>
                </div>
                {at.kind === 'egg' && <Button isSecondary className='plansx:min-h-10' onClick={() => setSame(true)}>{t('same_as')}</Button>}
                {looked && <Button.Text className='plansx:min-h-10' onClick={() => put({ [name]: { items: {}, order: [] } })}>{t('look_reset')}</Button.Text>}
            </div>
            {data.theme?.draws !== true && <Alert type='info'>{data.theme ? t('theme_not', { theme: data.theme.name }) : t('theme_none')}</Alert>}
            <div className='plansx-place'>
                <div ref={box} className='plansx:space-y-5 plansx:min-w-0'>
                    {at.kind === 'egg' && egg && (
                        <Card>
                            <label className='plansx-label' htmlFor='plansx-game'>{t('game')}</label>
                            <Select
                                id='plansx-game'
                                value={own ?? ''}
                                options={[{ value: '', label: t('game_auto', { game: t(`game_${egg.detected}`) }) }, ...data.games.map((one) => ({ value: one, label: t(`game_${one}`) }))]}
                                onChange={(value) => {
                                    const { [egg.id]: was, ...games } = gamesOf(data);
                                    put({ [GAMES]: { games: value === '' ? games : { ...games, [egg.id]: String(value) } } });
                                }}
                            />
                            {game === 'other' && <Quiet>{t('other_about')}</Quiet>}
                        </Card>
                    )}
                    {groups.map(({ place, ids }) => (
                        <section key={place} aria-label={t(`place_${place}`)}>
                            <div data-head={place} className='plansx-head'>
                                <h3 className='plansx:font-medium'>{t(`place_${place}`)}</h3>
                                <Quiet>{t(`place_${place}_about`)}</Quiet>
                            </div>
                            <ul className='plansx-items' data-goal={(held?.goal?.group === place && held.goal.before === null) || undefined}>
                                {ids.map((id) => row(id, place))}
                                {!ids.length && <li className='plansx-item-none plansx-quiet'>{t('place_empty')}</li>}
                            </ul>
                        </section>
                    ))}
                    {others.length > 0 && at.kind !== 'all' && (
                        <section aria-label={t('place_none')}>
                            <div className='plansx-head'><h3 className='plansx:font-medium'>{t('place_none')}</h3><Quiet>{t('no_entry')}</Quiet></div>
                            <ul className='plansx-items'>{others.map((one) => row(one.id))}</ul>
                        </section>
                    )}
                    {closed.length > 0 && (
                        <section aria-label={t('closed_here', { count: closed.length })}>
                            <button type='button' className='plansx-head plansx-head-fold' aria-expanded={closedToo} onClick={() => setClosedToo(!closedToo)}>
                                <span className='plansx:font-medium'>{t('closed_here', { count: closed.length })}</span>
                                <ChevronDown size={16} aria-hidden className='plansx-item-fold' />
                                <span className='plansx-quiet plansx-item-more'>{t('closed_here_about')}</span>
                            </button>
                            {closedToo && <ul className='plansx-items plansx-rise'>{closed.map((one) => row(one.id))}</ul>}
                        </section>
                    )}
                </div>
                <Preview data={data} at={at} />
            </div>
            <p role='status' className='plansx:sr-only'>{said}</p>
            {same && egg && <Same data={data} egg={egg} put={put} onClose={() => setSame(false)} />}
        </div>
    );
}

/** How one extension appears. Beside each field: where it comes from, and the way back. */
function Fields({ data, at, extension, put }: { data: Overview; at: Target; extension: Extension; put: Props['put'] }) {
    const { t, locale } = useWords();
    const id = extension.id;
    const name = nameOf(at);
    const own = locale.startsWith('zh') ? 'zh-Hans' : locale.slice(0, 2);
    const [language, setLanguage] = useState<string>(own);
    const [picking, setPicking] = useState(false);
    const places = chain(at);
    const look = lookOf(data, name);
    const set = <K extends keyof Item>(field: K, value: Item[K] | undefined) => put({ [name]: withField(look, id, field, value) });

    /** The value that counts and the place it was said at: 0 is here, -1 nowhere. */
    const say = <T,>(take: (item: Item) => T | undefined): { value: T | undefined; from: number } => {
        const from = places.findIndex((one) => take(lookOf(data, nameOf(one)).items[id] ?? {}) !== undefined);
        return { from, value: from < 0 ? undefined : take(lookOf(data, nameOf(places[from]!)).items[id]!) };
    };
    const origin = (from: number, back: () => void): ReactNode => {
        if (from < 0) return null;
        const place = places[from]!;
        if (from > 0) return <Quiet>{place.kind === 'all' ? t('from_all') : place.kind === 'game' ? t('from_place', { place: t(`game_${place.game}`) }) : t('from_place', { place: data.eggs.find((egg) => egg.id === (place as { id: number }).id)?.name ?? '' })}</Quiet>;
        return (
            <p className='plansx-quiet plansx:text-sm'>
                {t('from_here')}{' '}
                <button type='button' className='plansx-link' onClick={back}>{t('take_back')}</button>
            </p>
        );
    };
    const names = (value: string): Item['names'] => {
        const { [language]: was, ...rest } = look.items[id]?.names ?? {};
        const all = value ? { ...rest, [language]: value } : rest;
        return Object.keys(all).length ? all : undefined;
    };
    const shown = say((one) => one.shown);
    const called = say((one) => one.names?.[language]);
    const icon = say((one) => one.icon);
    const place = say((one) => one.place);
    const who = say((one) => one.who);
    const typed = look.items[id]?.names?.[language] ?? '';
    const iconName = icon.value ?? extension.menu?.icon ?? 'puzzle';

    return (
        <div className='plansx-fields'>
            <div className='plansx-field plansx-field-wide'>
                <Switch checked={shown.value !== false} onChange={(on) => set('shown', on)} label={t('shown')} description={t('shown_about')} controlPosition='end' />
                {origin(shown.from, () => set('shown', undefined))}
            </div>
            <div className='plansx-field plansx-field-wide'>
                <label className='plansx-label' htmlFor={`plansx-name-${id}`}>{t('own_name')}</label>
                <div className='plansx-named'>
                    <Input
                        id={`plansx-name-${id}`}
                        className='plansx:min-h-10'
                        maxLength={40}
                        dir={language === 'ar' ? 'rtl' : 'ltr'}
                        placeholder={called.from > 0 ? called.value : language === own ? extension.name : t('own_name_empty')}
                        value={typed}
                        onChange={(event) => set('names', names(event.target.value.replace(/^\s+/, '')))}
                        onBlur={() => typed !== typed.trim() && set('names', names(typed.trim()))}
                    />
                    <Select value={language} options={LANGUAGES.map(([value, label]) => ({ value, label: look.items[id]?.names?.[value] ? `${label} *` : label }))} onChange={(value) => setLanguage(String(value))} />
                </div>
                {origin(called.from, () => set('names', names('')))}
                {typed.trim() && LANGUAGES.some(([one]) => look.items[id]?.names?.[one] !== typed) && (
                    <button type='button' className='plansx-link plansx:text-sm' onClick={() => set('names', Object.fromEntries(LANGUAGES.map(([one]) => [one, typed.trim()])))}>{t('name_everywhere')}</button>
                )}
            </div>
            <div className='plansx-field'>
                <p className='plansx-label'>{t('own_icon')}</p>
                <button type='button' className='plansx-iconbutton' onClick={() => setPicking(true)}>
                    <NamedIcon name={iconName} size={18} aria-hidden /> <span>{t('icon_choose')}</span>
                </button>
                {origin(icon.from, () => set('icon', undefined))}
            </div>
            <div className='plansx-field plansx-field-wide'>
                <Segments title={t('place')} label={t('place')} value={place.value ?? usualPlace(extension)} all={PLACES.map((one) => ({ id: one, name: t(`place_${one}`) }))} onChange={(value: Where) => set('place', value)} />
                {at.kind !== 'all' && at.game === 'other' && (place.value ?? usualPlace(extension)) === 'tab' && <Quiet>{t('tab_unknown')}</Quiet>}
                {origin(place.from, () => set('place', undefined))}
            </div>
            <div className='plansx-field plansx-field-wide'>
                <Segments title={t('who')} label={t('who')} value={who.value ?? 'all'} all={(['all', 'owner', 'admin'] as const).map((one) => ({ id: one, name: t(`who_${one}`) }))} onChange={(value: Who) => set('who', value)} />
                {origin(who.from, () => set('who', undefined))}
            </div>
            {picking && <Icons now={iconName} onClose={() => setPicking(false)} onPick={(value) => (setPicking(false), set('icon', value))} />}
        </div>
    );
}
