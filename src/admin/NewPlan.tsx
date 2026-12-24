import { Button, Input } from '@pterodactyl/sdk';
import { useState } from 'react';
import { save, why, type Changes, type Mode, type Overview } from '../api';
import { bookOf, fits, planOf, versionOf, withPlan } from '../logic';
import { Ask, EggList, Modes, Quiet, Tick } from '../parts';
import { useWords } from '../words';

/** One group of eggs, the same plan for several extensions at once. */
export default function NewPlan({ data, eggs: given, onClose, onSaved }: { data: Overview; eggs?: number[]; onClose: () => void; onSaved: (versions: Record<string, number>) => unknown }) {
    const { t } = useWords();
    const [name, setName] = useState('');
    const [eggs, setEggs] = useState<number[]>(given ?? []);
    const [chosen, setChosen] = useState<string[]>([]);
    const [mode, setMode] = useState<Mode>('auto');
    const [move, setMove] = useState(false);
    const [busy, setBusy] = useState(false);
    const [trouble, setTrouble] = useState('');
    const names = data.eggs.filter((egg) => eggs.includes(egg.id));
    const taken = data.extensions.filter((one) => chosen.includes(one.id) && eggs.some((egg) => planOf(bookOf(data, one.id), egg))).length;

    const changes = (): Changes => {
        const books: Changes = {};
        for (const id of chosen) {
            const next = withPlan(bookOf(data, id), { name: name.trim(), mode, eggs, limits: {} }, move);
            if (next) books[id] = { version: versionOf(data, id), data: next };
        }
        return books;
    };
    const books = changes();
    const fine = name.trim() && eggs.length && chosen.length && Object.keys(books).length;

    const send = async () => {
        setBusy(true);
        setTrouble('');
        try {
            const versions = await save(books);
            onClose();
            await onSaved(versions);
            return;
        } catch (error) {
            setTrouble(why(error, t('offline')));
        }
        setBusy(false);
    };

    return (
        <Ask
            title={t('new_for_many')}
            busy={busy}
            onClose={onClose}
            footer={
                <>
                    <Button.Text disabled={busy} onClick={onClose}>{t('cancel')}</Button.Text>
                    <Button isLoading={busy} disabled={!fine} onClick={() => void send()}>
                        {Object.keys(books).length ? t('create_plans', { count: Object.keys(books).length }) : t('save')}
                    </Button>
                </>
            }
        >
            <Quiet>{t('many_about')}</Quiet>
            <div>
                <label className='plansx-label' htmlFor='plansx-many-name'>{t('plan_name')}</label>
                <Input id='plansx-many-name' className='plansx:min-h-10' maxLength={60} value={name} onChange={(event) => setName(event.target.value)} />
            </div>
            <div>
                <p className='plansx-label'>{t('eggs')}</p>
                <EggList eggs={data.eggs} chosen={eggs} onChange={setEggs} />
                {eggs.length > 0 && <Quiet>{t('eggs_chosen', { count: names.length })}</Quiet>}
            </div>
            <fieldset>
                <legend className='plansx-label'>{t('for_extensions')}</legend>
                <Tick checked={chosen.length === data.extensions.length} some={chosen.length > 0 && chosen.length < data.extensions.length} onChange={(on) => setChosen(on ? data.extensions.map((one) => one.id) : [])}>
                    {t('all_extensions')}
                </Tick>
                <div className='plansx-scroll plansx-members'>
                    {data.extensions.map((one) => {
                        const unfit = mode === 'auto' && names.length > 0 && names.every((egg) => !fits(one, egg.game));
                        return (
                            <Tick key={one.id} checked={chosen.includes(one.id)} onChange={(on) => setChosen(on ? [...chosen, one.id] : chosen.filter((id) => id !== one.id))}>
                                <bdi>{one.name}</bdi>
                                {unfit && <span className='plansx-quiet plansx:block plansx:text-xs'>{t('not_for_these')}</span>}
                            </Tick>
                        );
                    })}
                </div>
            </fieldset>
            <Modes label={t('availability')} value={mode} onChange={setMode} />
            {taken > 0 && (
                <Tick checked={move} onChange={setMove}>
                    {t('move_eggs', { count: taken })}
                </Tick>
            )}
            {trouble && <p role='alert' className='plansx-wrong plansx:text-sm'>{trouble}</p>}
        </Ask>
    );
}
