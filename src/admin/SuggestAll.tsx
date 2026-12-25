import { Button } from '@pterodactyl/sdk';
import { useMemo, useState } from 'react';
import type { Book, Look, Overview } from '../api';
import { bookOf, decide, fits, list, setEgg } from '../logic';
import { lookOf, withField } from '../looks';
import { Ask, Quiet, Tick } from '../parts';
import { useWords } from '../words';

/** Used once or never in the life of a server: found by searching, not in everybody's way. */
const seldom = ['importer', 'splitter', 'eggs'];

/** What Plans would change for all eggs, shown before anything is taken over. Nothing is saved here. */
export default function SuggestAll({ data, put, onClose }: { data: Overview; put: (changes: Record<string, unknown>) => void; onClose: () => void }) {
    const { t, locale } = useWords();
    const [off, setOff] = useState<string[]>([]);
    const found = useMemo(() => {
        const odd = data.extensions.flatMap((extension) => {
            const book = bookOf(data, extension.id);
            const eggs = data.eggs.filter((egg) => decide(extension, book, egg).open && !fits(extension, egg.game));
            return eggs.length ? [{ id: `odd:${extension.id}`, extension, eggs }] : [];
        });
        const everywhere = lookOf(data, '@look');
        const search = data.extensions.filter((one) => seldom.includes(one.id) && one.menu && !everywhere.items[one.id]?.place);
        return { odd, search, unknown: data.eggs.filter((egg) => egg.game === 'other') };
    }, [data]);
    const on = (id: string) => !off.includes(id);
    const tick = (id: string) => (yes: boolean) => setOff(yes ? off.filter((one) => one !== id) : [...off, id]);
    const count = found.odd.filter((one) => on(one.id)).length + found.search.filter((one) => on(`search:${one.id}`)).length;

    const apply = () => {
        const changes: Record<string, unknown> = {};
        for (const { id, extension, eggs } of found.odd) if (on(id)) changes[extension.id] = eggs.reduce((book: Book, egg) => setEgg(book, egg, 'auto'), bookOf(data, extension.id));
        const look = found.search.filter((one) => on(`search:${one.id}`)).reduce((now: Look, one) => withField(now, one.id, 'place', 'search'), lookOf(data, '@look'));
        if (look !== lookOf(data, '@look')) changes['@look'] = look;
        put(changes);
        onClose();
    };
    return (
        <Ask
            title={t('all_suggest')}
            onClose={onClose}
            footer={
                <>
                    <Button.Text onClick={onClose}>{t('cancel')}</Button.Text>
                    <Button disabled={!count} onClick={apply}>{t('all_take', { count })}</Button>
                </>
            }
        >
            <Quiet>{t('all_about')}</Quiet>
            {found.odd.length > 0 && (
                <fieldset className='plansx:space-y-2'>
                    <legend className='plansx-label'>{t('all_odd')}</legend>
                    {found.odd.map(({ id, extension, eggs }) => (
                        <Tick key={id} checked={on(id)} onChange={tick(id)}>
                            <bdi>{extension.name}</bdi>
                            <span className='plansx-quiet plansx:block plansx:text-sm'>{t('all_odd_line', { eggs: list(eggs.slice(0, 6).map((egg) => egg.name), locale) + (eggs.length > 6 ? ' …' : '') })}</span>
                        </Tick>
                    ))}
                </fieldset>
            )}
            {found.search.length > 0 && (
                <fieldset className='plansx:space-y-2'>
                    <legend className='plansx-label'>{t('all_search')}</legend>
                    {found.search.map((one) => (
                        <Tick key={one.id} checked={on(`search:${one.id}`)} onChange={tick(`search:${one.id}`)}>
                            <bdi>{one.name}</bdi>
                            <span className='plansx-quiet plansx:block plansx:text-sm'>{t('all_search_line')}</span>
                        </Tick>
                    ))}
                </fieldset>
            )}
            {!found.odd.length && !found.search.length && <p>{t('all_nothing')}</p>}
            {found.unknown.length > 0 && <Quiet>{t('all_unknown', { eggs: list(found.unknown.slice(0, 8).map((egg) => egg.name), locale) + (found.unknown.length > 8 ? ' …' : '') })}</Quiet>}
        </Ask>
    );
}
