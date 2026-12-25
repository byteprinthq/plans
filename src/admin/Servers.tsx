import { Card, Input, useDebouncedCallback } from '@pterodactyl/sdk';
import { useState } from 'react';
import { why, type Named, type Overview } from '../api';
import { bookOf } from '../logic';
import { lookOf } from '../looks';
import { Quiet } from '../parts';
import { useWords } from '../words';
import { useServers } from './Extension';

/** One server: those that are something special first, any other one by searching. */
export default function Servers({ data, onOpen }: { data: Overview; onOpen: (server: Named) => void }) {
    const { t } = useWords();
    const [text, setText] = useState('');
    const type = useDebouncedCallback((next: string) => setText(next.trim()), 250);
    const found = useServers(text);
    const special = Object.values(data.servers).filter((one) => {
        const look = lookOf(data, `@look:s:${one.id}`);
        return Object.keys(look.items).length + look.order.length > 0 || data.extensions.some((extension) => bookOf(data, extension.id).servers[one.id]);
    });
    const list = (servers: Named[]) => (
        <div className='plansx-servers'>
            {servers.map((one) => (
                <button key={one.id} type='button' className='plansx-server' onClick={() => onOpen(one)}>
                    <span className='plansx:block plansx:break-words'><bdi>{one.name}</bdi></span>
                    <span className='plansx-quiet plansx:block plansx:text-xs'>
                        <bdi>{one.owner}</bdi>
                        <span className='plansx:block'><bdi>{data.eggs.find((egg) => egg.id === one.egg)?.name}</bdi></span>
                    </span>
                </button>
            ))}
        </div>
    );
    return (
        <div className='plansx-look plansx:space-y-5'>
            <Card>
                <label className='plansx-label' htmlFor='plansx-look'>{t('server_search')}</label>
                <Input id='plansx-look' type='search' className='plansx:min-h-10' onChange={(event) => type(event.target.value)} />
                <div className='plansx:mt-3'>
                    {found.data && list(found.data)}
                    {found.data?.length === 0 && <Quiet>{t('server_none')}</Quiet>}
                    {found.error && <p role='alert'>{why(found.error, t('offline'))}</p>}
                </div>
            </Card>
            <section aria-label={t('servers_special')} className='plansx:space-y-3'>
                <h2 className='plansx:font-medium'>{t('servers_special')}</h2>
                {special.length ? list(special) : <Quiet>{t('servers_special_none')}</Quiet>}
            </section>
        </div>
    );
}
