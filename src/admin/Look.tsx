import { Button, Card, http, Input, Spinner, useDebouncedCallback } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { address, why, type Extension, type Named, type Overview, type Value } from '../api';
import { list } from '../logic';
import { Dot, Quiet } from '../parts';
import { useWords } from '../words';
import { useServers } from './Extension';

interface Answer {
    id: string;
    open: boolean;
    reason: 'exception' | 'plan' | 'rest' | 'unfit' | 'unknown' | 'outside';
    mode: 'auto' | 'open' | 'closed';
    plan: string | null;
    limits: Record<string, Value>;
}

/** "Why does this server not have X": type a server, read each extension with its reason. */
export default function Look({ data, onOpen }: { data: Overview; onOpen: (extension: string) => void }) {
    const { t, locale } = useWords();
    const [text, setText] = useState('');
    const [server, setServer] = useState<Named | null>(null);
    const type = useDebouncedCallback((next: string) => setText(next.trim()), 250);
    const found = useServers(text);
    const answers = useQuery({
        queryKey: ['ext', 'plans', 'overview', 'look', server?.id],
        queryFn: async () => (await http.get<{ answers: Answer[] }>(`${address}/look/${server!.id}`)).data.answers,
        enabled: !!server,
    });
    const egg = server ? data.eggs.find((one) => one.id === server.egg) : undefined;

    const reason = (answer: Answer, extension: Extension) => {
        if (answer.reason === 'unfit') return t('why_unfit', { game: t(`game_${egg?.game ?? 'other'}`) });
        if (answer.reason === 'unknown') return t('why_unknown');
        if (answer.reason === 'exception') return t(`why_exception_${answer.mode}`);
        if (answer.reason === 'plan') return t(`why_plan_${answer.mode}`, { plan: answer.plan ?? '' });
        return t(`why_rest_${answer.mode}`);
    };
    const value = (extension: Extension, key: string, set: Value) => {
        const limit = extension.limits[key]!;
        if (limit.type === 'switch') return set ? t('yes') : t('no');
        if (limit.type === 'choices') return list((set as string[]).map((one) => extension.words[`${key}.${one}`] ?? one), locale) || t('nothing');
        return limit.none === set ? t('no_limit') : `${set}${limit.unit ? ` ${limit.unit}` : ''}`;
    };

    return (
        <div className='plansx-look plansx:space-y-5'>
            <Card>
                <label className='plansx-label' htmlFor='plansx-look'>{t('server_search')}</label>
                <Input id='plansx-look' type='search' className='plansx:min-h-10' onChange={(event) => type(event.target.value)} />
                <div className='plansx:mt-3 plansx:flex plansx:flex-wrap plansx:gap-2'>
                    {found.data?.map((one) => (
                        <button key={one.id} type='button' className='plansx-server' aria-pressed={server?.id === one.id} onClick={() => setServer(one)}>
                            <span className='plansx:block'><bdi>{one.name}</bdi></span>
                            <span className='plansx-quiet plansx:block plansx:text-xs'><bdi>{one.owner}</bdi></span>
                        </button>
                    ))}
                    {found.data?.length === 0 && <Quiet>{t('server_none')}</Quiet>}
                    {found.error && <p role='alert'>{why(found.error, t('offline'))}</p>}
                </div>
            </Card>
            {server && (
                <>
                    <p>
                        <bdi className='plansx:font-medium'>{server.name}</bdi>
                        {egg && <span className='plansx-quiet plansx:block plansx:text-sm'>{t('runs', { egg: egg.name, game: t(`game_${egg.game}`) })}</span>}
                    </p>
                    {answers.error && (
                        <Card>
                            <p role='alert'>{why(answers.error, t('offline'))}</p>
                            <Button onClick={() => void answers.refetch()}>{t('again')}</Button>
                        </Card>
                    )}
                    {answers.isPending && !answers.error && <Spinner />}
                    <ul className='plansx-list'>
                        {answers.data?.map((answer) => {
                            const extension = data.extensions.find((one) => one.id === answer.id);
                            if (!extension) return null;
                            return (
                                <li key={answer.id} className='plansx-gets'>
                                    <div className='plansx:flex plansx:flex-wrap plansx:items-center plansx:justify-between plansx:gap-3'>
                                        <div className='plansx:min-w-0 plansx:flex-1'>
                                            <p className='plansx:font-medium'><bdi>{extension.name}</bdi></p>
                                            <p className='plansx:flex plansx:items-center plansx:gap-2 plansx:text-sm'>
                                                <Dot on={answer.open} />
                                                {answer.open ? t('open') : t('closed')}
                                            </p>
                                            <Quiet>{reason(answer, extension)}</Quiet>
                                        </div>
                                        <Button.Text className='plansx:min-h-10' onClick={() => onOpen(answer.id)}>
                                            {t('change')}
                                        </Button.Text>
                                    </div>
                                    {answer.open && Object.keys(answer.limits).length > 0 && (
                                        <dl className='plansx-values'>
                                            {Object.entries(answer.limits).map(([key, set]) => (
                                                <div key={key}>
                                                    <dt className='plansx-quiet'>{extension.words[key] ?? key}</dt>
                                                    <dd className='plansx:tabular-nums'><bdi>{value(extension, key, set)}</bdi></dd>
                                                </div>
                                            ))}
                                        </dl>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                </>
            )}
        </div>
    );
}
