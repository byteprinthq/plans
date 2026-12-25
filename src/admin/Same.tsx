import { Button, Select } from '@pterodactyl/sdk';
import { useState } from 'react';
import type { Egg, Overview } from '../api';
import { bookOf, decide, sameAs } from '../logic';
import { lookOf } from '../looks';
import { Ask, EggList, Quiet, Segments } from '../parts';
import { useWords } from '../words';

/** One egg like another: open and closed, plans with their limits, and how everything appears. */
export default function Same({ data, egg, put, onClose }: { data: Overview; egg: Egg; put: (changes: Record<string, unknown>) => void; onClose: () => void }) {
    const { t } = useWords();
    const [way, setWay] = useState<'from' | 'to'>('from');
    const [from, setFrom] = useState<number | null>(null);
    const [to, setTo] = useState<number[]>([]);
    const others = data.eggs.filter((one) => one.id !== egg.id);
    const source = way === 'from' ? data.eggs.find((one) => one.id === from) : egg;
    const goals = way === 'from' ? [egg] : data.eggs.filter((one) => to.includes(one.id));
    const crosses = source && goals.some((one) => one.game !== source.game);

    const apply = () => {
        if (!source) return;
        const changes: Record<string, unknown> = {};
        for (const extension of data.extensions) {
            const book = bookOf(data, extension.id);
            const { mode } = decide(extension, book, source);
            changes[extension.id] = goals.reduce((now, goal) => sameAs(now, source, goal, mode), book);
        }
        for (const goal of goals) changes[`@look:e:${goal.id}`] = lookOf(data, `@look:e:${source.id}`);
        put(changes);
        onClose();
    };
    return (
        <Ask
            title={t('same_as')}
            onClose={onClose}
            footer={
                <>
                    <Button.Text onClick={onClose}>{t('cancel')}</Button.Text>
                    <Button disabled={!source || !goals.length} onClick={apply}>{t('whole_apply')}</Button>
                </>
            }
        >
            <Quiet>{t('same_about')}</Quiet>
            <Segments label={t('same_as')} value={way} all={[{ id: 'from', name: t('same_from', { name: egg.name }) }, { id: 'to', name: t('same_to', { name: egg.name }) }]} onChange={setWay} />
            {way === 'from' ? (
                <div>
                    <label className='plansx-label' htmlFor='plansx-same'>{t('same_which')}</label>
                    <Select id='plansx-same' value={from ?? ''} placeholder={t('same_which')} options={others.map((one) => ({ value: one.id, label: `${one.name} (${t(`game_${one.game}`)})` }))} onChange={(id) => setFrom(Number(id))} />
                </div>
            ) : (
                <EggList eggs={others} chosen={to} onChange={setTo} />
            )}
            {crosses && <Quiet>{t('same_crosses')}</Quiet>}
        </Ask>
    );
}
