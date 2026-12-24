import { Button, Card, Input, Select, toast } from '@pterodactyl/sdk';
import { useState } from 'react';
import { GAMES, save, why, type Egg, type Extension, type Level, type Overview } from '../api';
import { bookOf, gamesOf, list, openFor, planOf, versionOf } from '../logic';
import { Dot, Quiet, Tick } from '../parts';
import { useWords } from '../words';
import NewPlan from './NewPlan';

/** "What does this egg get": every egg with its game, and for the chosen one every extension. */
export default function Eggs({ data, onSaved }: { data: Overview; onSaved: (versions: Record<string, number>) => unknown }) {
    const { t } = useWords();
    const [search, setSearch] = useState('');
    const [game, setGame] = useState('');
    const [shownId, setShown] = useState<number | null>(data.eggs[0]?.id ?? null);
    const [chosen, setChosen] = useState<number[]>([]);
    const [planning, setPlanning] = useState(false);
    const wanted = search.trim().toLowerCase();
    const eggs = data.eggs.filter((egg) => (!game || egg.game === game) && (!wanted || egg.name.toLowerCase().includes(wanted)));
    const games = [...new Set(data.eggs.map((egg) => egg.game))].sort((a, b) => t(`game_${a}`).localeCompare(t(`game_${b}`)));
    const egg = data.eggs.find((one) => one.id === shownId);
    const all = eggs.length > 0 && eggs.every((one) => chosen.includes(one.id));

    return (
        <div className='plansx-eggs-tab'>
            <Card className='plansx-egg-list'>
                <div className='plansx:space-y-3'>
                    <Input type='search' className='plansx:min-h-10' aria-label={t('egg_search')} placeholder={t('egg_search')} value={search} onChange={(event) => setSearch(event.target.value)} />
                    <Select aria-describedby='' value={game} options={[{ value: '', label: t('all_games') }, ...games.map((one) => ({ value: one, label: t(`game_${one}`) }))]} onChange={(next) => setGame(String(next))} />
                    <Tick
                        checked={all}
                        some={!all && eggs.some((one) => chosen.includes(one.id))}
                        disabled={!eggs.length}
                        onChange={(on) => setChosen(on ? [...new Set([...chosen, ...eggs.map((one) => one.id)])] : chosen.filter((id) => !eggs.some((one) => one.id === id)))}
                    >
                        {t('choose_all_shown', { count: eggs.length })}
                    </Tick>
                    <div className='plansx-scroll plansx-scroll-tall'>
                        {eggs.length === 0 && <Quiet>{t('egg_none')}</Quiet>}
                        {eggs.map((one) => (
                            <div key={one.id} className='plansx-egg' data-shown={one.id === shownId || undefined}>
                                <label className='plansx-egg-tick'>
                                    <input type='checkbox' aria-label={t('choose_egg', { name: one.name })} checked={chosen.includes(one.id)} onChange={(event) => setChosen(event.target.checked ? [...chosen, one.id] : chosen.filter((id) => id !== one.id))} />
                                </label>
                                <button type='button' className='plansx-egg-open' aria-current={one.id === shownId || undefined} onClick={() => {
                                    setShown(one.id);
                                    // On a narrow screen what it gets stands below the list: go there.
                                    if (matchMedia('(max-width: 899px)').matches) requestAnimationFrame(() => document.querySelector('.plansx-egg-detail')?.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }));
                                }}>
                                    <span className='plansx:block'><bdi>{one.name}</bdi></span>
                                    <span className='plansx-quiet plansx:block plansx:text-xs'>
                                        {t(`game_${one.game}`)}
                                        {one.servers > 0 && <span className='plansx:block plansx:tabular-nums'>{t('servers_count', { count: one.servers })}</span>}
                                    </span>
                                </button>
                            </div>
                        ))}
                    </div>
                    {chosen.length > 0 && (
                        <Button className='plansx:w-full plansx:min-h-10' onClick={() => setPlanning(true)}>
                            {t('plan_for_chosen', { count: chosen.length })}
                        </Button>
                    )}
                </div>
            </Card>
            {egg ? <Detail key={egg.id} data={data} egg={egg} onSaved={onSaved} /> : <Card><Quiet>{t('egg_pick')}</Quiet></Card>}
            {planning && (
                <NewPlan
                    data={data}
                    eggs={chosen}
                    onClose={() => setPlanning(false)}
                    onSaved={(versions) => {
                        setChosen([]);
                        return onSaved(versions);
                    }}
                />
            )}
        </div>
    );
}

function Detail({ data, egg, onSaved }: { data: Overview; egg: Egg; onSaved: (versions: Record<string, number>) => unknown }) {
    const { t, locale } = useWords();
    const [busy, setBusy] = useState(false);
    const write = async (name: string, content: unknown) => {
        setBusy(true);
        try {
            await onSaved(await save({ [name]: { version: versionOf(data, name), data: content } }));
        } catch (error) {
            toast.error(why(error, t('offline')));
        }
        setBusy(false);
    };
    const own = gamesOf(data)[egg.id];
    const setGame = (game: string) => {
        const games = { ...gamesOf(data) };
        if (game === '') delete games[egg.id];
        else games[egg.id] = game;
        void write(GAMES, { games });
    };
    const assign = (extension: Extension, id: string) => {
        const book = bookOf(data, extension.id);
        const plans = book.plans.map((plan) => ({ ...plan, eggs: plan.id === id ? [...new Set([...plan.eggs, egg.id])] : plan.eggs.filter((one) => one !== egg.id) }));
        void write(extension.id, { ...book, plans });
    };
    const value = (extension: Extension, key: string, level: Level) => {
        const limit = extension.limits[key]!;
        const set = level.limits[key] ?? limit.default;
        if (limit.type === 'switch') return set ? t('yes') : t('no');
        if (limit.type === 'choices') return list((set as string[]).map((one) => extension.words[`${key}.${one}`] ?? one), locale) || t('nothing');
        return limit.none === set ? t('no_limit') : `${set}${limit.unit ? ` ${limit.unit}` : ''}`;
    };

    return (
        <div className='plansx-egg-detail plansx:space-y-4'>
            <Card>
                <h2 className='plansx:text-lg plansx:font-medium'><bdi>{egg.name}</bdi></h2>
                <div className='plansx:mt-3 plansx:max-w-md'>
                    <label className='plansx-label' htmlFor='plansx-game'>{t('game')}</label>
                    <Select
                        id='plansx-game'
                        disabled={busy}
                        value={own ?? ''}
                        options={[{ value: '', label: t('game_auto', { game: t(`game_${egg.detected}`) }) }, ...data.games.map((one) => ({ value: one, label: t(`game_${one}`) }))]}
                        onChange={(next) => setGame(String(next))}
                    />
                    {egg.game === 'other' && <Quiet>{t('other_about')}</Quiet>}
                </div>
            </Card>
            <ul className='plansx-list'>
                {data.extensions.map((extension) => {
                    const book = bookOf(data, extension.id);
                    const plan = planOf(book, egg.id);
                    const level = plan ?? book.rest;
                    const open = openFor(extension, book, egg);
                    return (
                        <li key={extension.id} className='plansx-gets'>
                            <div className='plansx:flex plansx:flex-wrap plansx:items-center plansx:justify-between plansx:gap-3'>
                                <div className='plansx:min-w-0 plansx:flex-1'>
                                    <p className='plansx:font-medium'><bdi>{extension.name}</bdi></p>
                                    <p className='plansx:flex plansx:items-center plansx:gap-2 plansx:text-sm'>
                                        <Dot on={open} />
                                        {open ? t('open') : level.mode === 'closed' ? t('closed') : egg.game === 'other' ? t('closed_unknown') : t('closed_unfit')}
                                    </p>
                                </div>
                                {book.plans.length > 0 && (
                                    <div className='plansx-assign'>
                                        <Select
                                            aria-invalid={false}
                                            disabled={busy}
                                            value={plan?.id ?? ''}
                                            options={[{ value: '', label: t('rest_title') }, ...book.plans.map((one) => ({ value: one.id, label: one.name }))]}
                                            onChange={(id) => assign(extension, String(id))}
                                        />
                                    </div>
                                )}
                            </div>
                            {open && Object.keys(extension.limits).length > 0 && (
                                <dl className='plansx-values'>
                                    {Object.keys(extension.limits).map((key) => (
                                        <div key={key}>
                                            <dt className='plansx-quiet'>{extension.words[key] ?? key}</dt>
                                            <dd className='plansx:tabular-nums'><bdi>{value(extension, key, level)}</bdi></dd>
                                        </div>
                                    ))}
                                </dl>
                            )}
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}
