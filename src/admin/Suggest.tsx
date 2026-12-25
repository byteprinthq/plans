import { Button } from '@pterodactyl/sdk';
import { useState } from 'react';
import { save, why, type Changes, type Extension, type Overview } from '../api';
import { bookOf, fits, planOf, versionOf, withPlan } from '../logic';
import { Ask, Quiet, Tick } from '../parts';
import { useWords } from '../words';

/** A plan for each game found on this panel, shown before anything is saved. */
export default function Suggest({ data, onClose, onSaved }: { data: Overview; onClose: () => void; onSaved: (versions: Record<string, number>) => unknown }) {
    const { t, comma } = useWords();
    const games = [...new Set(data.eggs.map((egg) => egg.game))].filter((game) => game !== 'other').sort((a, b) => t(`game_${a}`).localeCompare(t(`game_${b}`)));
    const eggsOf = (game: string) => data.eggs.filter((egg) => egg.game === game);
    // Suggested where there is something to set: the extensions with limits.
    const [extensions, setExtensions] = useState(() => data.extensions.filter((one) => Object.keys(one.limits).length).map((one) => one.id));
    const [chosen, setChosen] = useState(games);
    const [busy, setBusy] = useState(false);
    const [trouble, setTrouble] = useState('');

    const plansFor = (one: Extension) => {
        let book = bookOf(data, one.id);
        const made: { game: string; eggs: number }[] = [];
        for (const game of chosen.filter((game) => fits(one, game))) {
            const eggs = eggsOf(game).map((egg) => egg.id).filter((egg) => !planOf(book, egg));
            const next = withPlan(book, { name: t(`game_${game}`), mode: 'auto', eggs, limits: {} }, false);
            if (next) {
                book = next;
                made.push({ game, eggs: eggs.length });
            }
        }
        return { book, made };
    };
    const results = data.extensions.filter((one) => extensions.includes(one.id)).map((one) => ({ one, ...plansFor(one) })).filter((result) => result.made.length);
    const count = results.reduce((sum, result) => sum + result.made.length, 0);
    const unknown = data.eggs.filter((egg) => egg.game === 'other').length;

    const send = async () => {
        setBusy(true);
        setTrouble('');
        const books: Changes = Object.fromEntries(results.map(({ one, book }) => [one.id, { version: versionOf(data, one.id), data: book }]));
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
            title={t('suggest')}
            busy={busy}
            onClose={onClose}
            footer={
                <>
                    <Button.Text disabled={busy} onClick={onClose}>{t('cancel')}</Button.Text>
                    <Button isLoading={busy} disabled={!count} onClick={() => void send()}>
                        {count ? t('create_plans', { count }) : t('save')}
                    </Button>
                </>
            }
        >
            <Quiet>{t('suggest_about')}</Quiet>
            <fieldset>
                <legend className='plansx-label'>{t('games_here')}</legend>
                <div className='plansx-scroll'>
                    {games.map((game) => (
                        <Tick key={game} checked={chosen.includes(game)} onChange={(on) => setChosen(on ? [...chosen, game] : chosen.filter((one) => one !== game))}>
                            {t(`game_${game}`)}
                            <span className='plansx-quiet plansx:block plansx:text-xs'>
                                <bdi>{eggsOf(game).map((egg) => egg.name).join(comma)}</bdi>
                            </span>
                        </Tick>
                    ))}
                </div>
                {unknown > 0 && <Quiet>{t('suggest_unknown', { count: unknown })}</Quiet>}
            </fieldset>
            <fieldset>
                <legend className='plansx-label'>{t('for_extensions')}</legend>
                <Tick checked={extensions.length === data.extensions.length} some={extensions.length > 0 && extensions.length < data.extensions.length} onChange={(on) => setExtensions(on ? data.extensions.map((one) => one.id) : [])}>
                    {t('all_extensions')}
                </Tick>
                <div className='plansx-scroll plansx-members'>
                    {data.extensions.map((one) => {
                        const made = results.find((result) => result.one.id === one.id)?.made;
                        return (
                            <Tick key={one.id} checked={extensions.includes(one.id)} onChange={(on) => setExtensions(on ? [...extensions, one.id] : extensions.filter((id) => id !== one.id))}>
                                <bdi>{one.name}</bdi>
                                {made && <span className='plansx-quiet plansx:block plansx:text-xs'>{made.map((plan) => t(`game_${plan.game}`)).join(comma)}</span>}
                            </Tick>
                        );
                    })}
                </div>
            </fieldset>
            {!count && <Quiet>{t('suggest_nothing')}</Quiet>}
            {trouble && <p role='alert' className='plansx-wrong plansx:text-sm'>{trouble}</p>}
        </Ask>
    );
}
