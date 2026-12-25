import { NamedIcon, Select } from '@pterodactyl/sdk';
import { useState } from 'react';
import type { Overview, Who } from '../api';
import { bookOf, decide } from '../logic';
import { chain, lookOf, nameOf, resolve, type Shown, type Target } from '../looks';
import { Quiet, Segments } from '../parts';
import { useWords } from '../words';

/** The menu and the tabs as somebody with such a server sees them, drawn from what stands on the page right now. */
export default function Preview({ data, at }: { data: Overview; at: Target }) {
    const { t, locale } = useWords();
    const [viewer, setViewer] = useState<Who>('owner');
    const eggs = data.eggs.filter((egg) => at.kind === 'all' || egg.game === at.game);
    const [picked, setPicked] = useState<number | null>(null);
    const own = at.kind === 'egg' ? at.id : at.kind === 'server' ? at.egg : null;
    const egg = data.eggs.find((one) => one.id === (own ?? picked)) ?? eggs[0];
    if (!egg) return null;

    const seen: Target = at.kind === 'server' ? at : { kind: 'egg', id: egg.id, game: egg.game };
    const open = data.extensions.filter((one) => decide(one, bookOf(data, one.id), egg, at.kind === 'server' ? at.id : undefined).open);
    const menu = resolve(open, chain(seen).map((one) => lookOf(data, nameOf(one))), egg.game, viewer, locale.startsWith('zh') ? 'zh-Hans' : locale.slice(0, 2));
    const extension = (id: string) => data.extensions.find((one) => one.id === id)!;
    const name = (one: Shown) => one.name ?? extension(one.id).name;
    const icon = (one: Shown) => one.icon ?? extension(one.id).menu?.icon ?? 'puzzle';
    const of = (place: string) => menu.items.filter((one) => one.place === place);
    const [tabs, entries, found] = [of('tab'), of('entry'), of('search')];

    return (
        <section aria-label={t('preview')} className='plansx-preview'>
            <h3 className='plansx:font-medium'>{t('preview')}</h3>
            <Quiet>{at.kind === 'server' ? t('preview_server') : t('preview_about', { egg: egg.name })}</Quiet>
            {own === null && eggs.length > 1 && (
                <div>
                    <label className='plansx-label' htmlFor='plansx-preview-egg'>{t('preview_egg')}</label>
                    <Select id='plansx-preview-egg' value={egg.id} options={eggs.map((one) => ({ value: one.id, label: one.name }))} onChange={(id) => setPicked(Number(id))} />
                </div>
            )}
            <Segments label={t('preview_as')} value={viewer} all={[{ id: 'all', name: t('as_helper') }, { id: 'owner', name: t('as_owner') }, { id: 'admin', name: t('as_admin') }]} onChange={setViewer} />
            <div className='plansx-mini' key={viewer}>
                <p className='plansx-mini-own'>{t('preview_own')}</p>
                {tabs.length > 0 && (
                    <div className='plansx-mini-game'>
                        <p className='plansx-mini-entry'><NamedIcon name='gamepad-2' size={16} aria-hidden /> <span>{t(`game_${egg.game}`)}</span></p>
                        <ul className='plansx-mini-tabs' aria-label={t('place_tab')}>
                            {tabs.map((one) => <li key={one.id}><bdi>{name(one)}</bdi></li>)}
                        </ul>
                    </div>
                )}
                <ul aria-label={t('place_entry')}>
                    {entries.map((one) => (
                        <li key={one.id} className='plansx-mini-entry'><NamedIcon name={icon(one)} size={16} aria-hidden /> <span><bdi>{name(one)}</bdi></span></li>
                    ))}
                </ul>
                {!tabs.length && !entries.length && <Quiet>{t('preview_nothing')}</Quiet>}
            </div>
            {found.length > 0 && (
                <p className='plansx:text-sm'>
                    <span className='plansx-quiet'>{t('preview_found')}</span>{' '}
                    {found.map((one, n) => <span key={one.id}>{n > 0 && (locale.startsWith('ar') ? '، ' : ', ')}<bdi>{name(one)}</bdi></span>)}
                </p>
            )}
            {menu.hidden.length > 0 && <Quiet>{t('preview_hidden', { count: menu.hidden.length })}</Quiet>}
        </section>
    );
}
