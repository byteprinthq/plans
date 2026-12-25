import { Alert, Button, Card, http, Input, Select, toast, useDebouncedCallback, useNavigationBlocker } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { address, save, status, useReload, why, type Book, type Extension as One, type Level, type Named, type Overview } from '../api';
import { bookOf, fits, freeName, list, newId, planOf, versionOf } from '../logic';
import { Ask, EggTags, Limits, Modes, Quiet, sound } from '../parts';
import { useWords } from '../words';

interface Props {
    data: Overview;
    extension: One;
    onBack: () => void;
    onDirty: (dirty: boolean) => void;
    onSaved: (versions: Record<string, number>) => unknown;
}

/** The plans of one extension, changed as a whole and saved over the version they were opened with. */
export default function Extension({ data, extension, onBack, onDirty, onSaved }: Props) {
    const { t, locale } = useWords();
    const reload = useReload();
    const [base, setBase] = useState(() => ({ book: bookOf(data, extension.id), version: versionOf(data, extension.id) }));
    const [book, setBook] = useState<Book>(base.book);
    const [busy, setBusy] = useState(false);
    const [trouble, setTrouble] = useState<{ text: string; stale: boolean } | null>(null);
    const [names, setNames] = useState<Record<string, Named>>(data.servers);
    const [taking, setTaking] = useState(false);
    const dirty = JSON.stringify(book) !== JSON.stringify(base.book);

    useEffect(() => onDirty(dirty), [dirty, onDirty]);
    useNavigationBlocker(dirty);
    // Somebody else's copy arrives only when nothing is typed here.
    useEffect(() => {
        if (!dirty && versionOf(data, extension.id) !== base.version) {
            const next = bookOf(data, extension.id);
            setBase({ book: next, version: versionOf(data, extension.id) });
            setBook(next);
        }
    }, [data, extension.id, dirty, base.version]);

    const set = (next: Partial<Book>) => {
        setBook({ ...book, ...next });
        setTrouble(null);
    };
    const plan = (id: string, next: Partial<Book['plans'][number]>) => set({ plans: book.plans.map((one) => (one.id === id ? { ...one, ...next } : one)) });
    const fine = book.plans.every((one) => one.name.trim() && sound(extension, one.limits)) && sound(extension, book.rest.limits) && Object.values(book.servers).every((one) => sound(extension, one.limits));

    const send = async () => {
        setBusy(true);
        setTrouble(null);
        try {
            const versions = await save({ [extension.id]: { version: base.version, data: book } });
            setBase({ book, version: versions[extension.id]! });
            await onSaved(versions);
        } catch (error) {
            setTrouble({ text: why(error, t('offline')), stale: status(error) === 409 });
        }
        setBusy(false);
    };
    const takeSaved = async () => {
        await reload();
        setBook(base.book);
        setTrouble(null);
    };

    const warning = (level: Level, eggs: number[]) => {
        const wrong = level.mode === 'open' ? data.eggs.filter((egg) => eggs.includes(egg.id) && !fits(extension, egg.game)) : [];
        return wrong.length ? <Alert type='warning'>{t('may_not_work', { eggs: list(wrong.map((egg) => egg.name), locale) })}</Alert> : null;
    };
    /** The table can say something else than the plan: said here, with the way back to the plan. */
    const tabled = (eggs: number[], games = false) => {
        const set1 = eggs.filter((egg) => book.modes.eggs[egg]);
        const set2 = games ? Object.keys(book.modes.games) : [];
        if (!set1.length && !set2.length) return null;
        const names = [...set2.map((game) => t(`game_${game}`)), ...data.eggs.filter((egg) => set1.includes(egg.id)).map((egg) => egg.name)];
        const follow = () => set({ modes: { games: games ? {} : book.modes.games, eggs: Object.fromEntries(Object.entries(book.modes.eggs).filter(([egg]) => !set1.includes(Number(egg)))) } });
        return (
            <p className='plansx-quiet plansx:text-sm'>
                {t('tabled', { names: list(names, locale) })}{' '}
                <button type='button' className='plansx-link' onClick={follow}>{t('tabled_follow')}</button>
            </p>
        );
    };
    const others = data.extensions.filter((one) => one.id !== extension.id && bookOf(data, one.id).plans.length > 0);
    const takeFrom = (id: string) => {
        let next = book;
        let added = 0;
        for (const other of bookOf(data, id).plans) {
            const eggs = other.eggs.filter((egg) => !planOf(next, egg));
            if (!eggs.length) continue;
            next = { ...next, plans: [...next.plans, { id: newId(), name: freeName(next, other.name), mode: 'auto', eggs, limits: {} }] };
            added++;
        }
        setTaking(false);
        if (added) set({ plans: next.plans });
        toast.success(t('taken_over', { count: added }));
    };
    const inOther = (mine: string) => (egg: number) => {
        const found = planOf(book, egg);
        return found && found.id !== mine ? found.name || t('unnamed') : undefined;
    };
    const free = data.eggs.filter((egg) => !planOf(book, egg.id));

    return (
        <div className='plansx-extension plansx:space-y-5'>
            <div className='plansx:flex plansx:flex-wrap plansx:items-center plansx:gap-3'>
                <Button.Text className='plansx:min-h-10' onClick={onBack}>
                    {t('back')}
                </Button.Text>
                <h2 className='plansx:text-xl plansx:font-medium'><bdi>{extension.name}</bdi></h2>
            </div>
            <Quiet>
                {extension.games === 'all' ? t('for_all_games') : t('for_games', { games: list(extension.games.map((game) => t(`game_${game}`)), locale) })}
                {extension.closing && extension.words[`closing.${extension.closing}`] ? ` ${t('on_closing')} ${extension.words[`closing.${extension.closing}`]}` : ''}
                {!extension.declares ? ` ${t('no_limits_long')}` : ''}
            </Quiet>

            {book.plans.map((one) => (
                <Card key={one.id} className='plansx-plan'>
                    <div className='plansx:space-y-5'>
                        <div className='plansx:flex plansx:items-end plansx:gap-3'>
                            <div className='plansx:min-w-0 plansx:flex-1'>
                                <label className='plansx-label' htmlFor={`plansx-name-${one.id}`}>{t('plan_name')}</label>
                                <Input id={`plansx-name-${one.id}`} className='plansx:min-h-10' maxLength={60} value={one.name} aria-invalid={!one.name.trim()} onChange={(event) => plan(one.id, { name: event.target.value })} />
                            </div>
                            <Button.Text className='plansx:min-h-10' onClick={() => set({ plans: book.plans.filter((other) => other.id !== one.id) })}>
                                {t('delete_plan')}
                            </Button.Text>
                        </div>
                        <div>
                            <p className='plansx-label'>{t('eggs')}</p>
                            <EggTags eggs={data.eggs} chosen={one.eggs} taken={inOther(one.id)} onChange={(eggs) => plan(one.id, { eggs })} />
                        </div>
                        <Modes label={t('availability')} value={one.mode} onChange={(mode) => plan(one.id, { mode })} />
                        {warning(one, one.eggs)}
                        {tabled(one.eggs)}
                        {(one.mode !== 'closed' || one.eggs.some((egg) => book.modes.eggs[egg])) && <Limits extension={extension} values={one.limits} onChange={(limits) => plan(one.id, { limits })} />}
                    </div>
                </Card>
            ))}

            <div className='plansx:flex plansx:flex-wrap plansx:gap-2'>
                <Button className='plansx:min-h-10' isSecondary disabled={book.plans.length >= 200} onClick={() => set({ plans: [...book.plans, { id: newId(), name: freeName(book, t('plan_new_name')), mode: 'auto', eggs: [], limits: {} }] })}>
                    {t('new_plan')}
                </Button>
                {others.length > 0 && (
                    <Button.Text className='plansx:min-h-10' onClick={() => setTaking(true)}>
                        {t('take_over')}
                    </Button.Text>
                )}
            </div>

            <Card className='plansx-rest' title={t('rest_title')}>
                <div className='plansx:space-y-5'>
                    <Quiet>{t('rest_about', { count: free.length })}</Quiet>
                    <Modes label={t('availability')} value={book.rest.mode} onChange={(mode) => set({ rest: { ...book.rest, mode } })} />
                    {warning(book.rest, free.map((egg) => egg.id))}
                    {tabled(free.map((egg) => egg.id), true)}
                    {(book.rest.mode !== 'closed' || Object.keys(book.modes.games).length > 0 || free.some((egg) => book.modes.eggs[egg.id])) && <Limits extension={extension} values={book.rest.limits} onChange={(limits) => set({ rest: { ...book.rest, limits } })} />}
                </div>
            </Card>

            <Card className='plansx-exceptions' title={t('exceptions')}>
                <div className='plansx:space-y-5'>
                    <Quiet>{t('exceptions_about')}</Quiet>
                    {Object.entries(book.servers).map(([id, level]) => (
                        <div key={id} className='plansx-exception plansx:space-y-4'>
                            <div className='plansx:flex plansx:flex-wrap plansx:items-center plansx:justify-between plansx:gap-3'>
                                <p className='plansx:font-medium'><bdi>{names[id]?.name ?? `#${id}`}</bdi></p>
                                <Button.Text
                                    className='plansx:min-h-10'
                                    onClick={() => set({ servers: Object.fromEntries(Object.entries(book.servers).filter(([other]) => other !== id)) })}
                                >
                                    {t('remove_exception')}
                                </Button.Text>
                            </div>
                            <Modes label={t('availability')} value={level.mode} onChange={(mode) => set({ servers: { ...book.servers, [id]: { ...level, mode } } })} />
                            {warning(level, names[id] ? [names[id].egg] : [])}
                            {level.mode !== 'closed' && <Limits extension={extension} values={level.limits} onChange={(limits) => set({ servers: { ...book.servers, [id]: { ...level, limits } } })} />}
                        </div>
                    ))}
                    <ServerSearch
                        skip={Object.keys(book.servers)}
                        onPick={(server) => {
                            setNames({ ...names, [server.id]: server });
                            const from = planOf(book, server.egg) ?? book.rest;
                            set({ servers: { ...book.servers, [server.id]: { mode: from.mode, limits: { ...from.limits } } } });
                        }}
                    />
                </div>
            </Card>

            {(dirty || trouble) && (
                <div className='plansx-unsaved'>
                    {trouble && <p role='alert' className='plansx-wrong plansx:w-full plansx:text-sm'>{trouble.text}</p>}
                    <p className='plansx:min-w-0 plansx:flex-1 plansx:text-sm'>{fine ? t('unsaved') : t('fix_first')}</p>
                    {trouble?.stale && (
                        <Button.Text className='plansx:min-h-10' onClick={() => void takeSaved()}>
                            {t('load_saved')}
                        </Button.Text>
                    )}
                    <Button.Text className='plansx:min-h-10' disabled={busy || !dirty} onClick={() => setBook(base.book)}>
                        {t('discard')}
                    </Button.Text>
                    <Button className='plansx:min-h-10' isLoading={busy} disabled={!fine || !dirty} onClick={() => void send()}>
                        {t('save')}
                    </Button>
                </div>
            )}

            {taking && (
                <Ask title={t('take_over')} onClose={() => setTaking(false)} footer={<Button.Text onClick={() => setTaking(false)}>{t('cancel')}</Button.Text>}>
                    <Quiet>{t('take_over_about')}</Quiet>
                    <div className='plansx:flex plansx:flex-col plansx:gap-2'>
                        {others.map((other) => (
                            <button key={other.id} type='button' className='plansx-row' onClick={() => takeFrom(other.id)}>
                                <span className='plansx:flex-1'><bdi>{other.name}</bdi></span>
                                <span className='plansx-quiet plansx:text-sm'>{t('plans_count', { count: bookOf(data, other.id).plans.length })}</span>
                            </button>
                        ))}
                    </div>
                </Ask>
            )}
        </div>
    );
}

export function useServers(text: string, enabled = true) {
    return useQuery({
        queryKey: ['ext', 'plans', 'servers', text],
        queryFn: async () => (await http.get<{ servers: Named[] }>(`${address}/servers`, { params: { q: text } })).data.servers,
        enabled,
    });
}

function ServerSearch({ skip, onPick }: { skip: string[]; onPick: (server: Named) => void }) {
    const { t } = useWords();
    const [text, setText] = useState('');
    const look = useDebouncedCallback((next: string) => setText(next.trim()), 250);
    const { data = [] } = useServers(text);
    const found = data.filter((server) => !skip.includes(String(server.id)));
    return (
        <div className='plansx:max-w-md'>
            <label className='plansx-label' htmlFor='plansx-add-server'>{t('add_exception')}</label>
            <Select
                id='plansx-add-server'
                value={null}
                placeholder={t('choose_server')}
                searchPlaceholder={t('server_search')}
                emptyMessage={t('server_none')}
                onSearchChange={look}
                options={found.map((server) => ({ value: server.id, label: `${server.name} (${server.owner ?? ''})`, textLabel: server.name }))}
                onChange={(id) => {
                    const server = found.find((one) => one.id === Number(id));
                    if (server) onPick(server);
                }}
            />
        </div>
    );
}
