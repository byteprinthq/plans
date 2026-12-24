import { Card } from '@pterodactyl/sdk';
import type { Overview } from '../api';
import { bookOf, openFor } from '../logic';
import { Quiet } from '../parts';
import { useWords } from '../words';

export default function Extensions({ data, onOpen }: { data: Overview; onOpen: (id: string) => void }) {
    const { t } = useWords();
    if (!data.extensions.length) return <Card><Quiet>{t('no_extensions')}</Quiet></Card>;
    return (
        <ul className='plansx-list'>
            {data.extensions.map((extension) => {
                const book = bookOf(data, extension.id);
                const open = data.eggs.filter((egg) => openFor(extension, book, egg)).length;
                const exceptions = Object.keys(book.servers).length;
                return (
                    <li key={extension.id}>
                        <button type='button' className='plansx-row' onClick={() => onOpen(extension.id)}>
                            <img className='plansx-icon' src={`/api/admin/extensions/${extension.id}/icon`} alt='' width={32} height={32} onError={(event) => (event.currentTarget.style.visibility = 'hidden')} />
                            <span className='plansx:min-w-0 plansx:flex-1'>
                                <span className='plansx:block plansx:font-medium'><bdi>{extension.name}</bdi></span>
                                <span className='plansx-quiet plansx:block plansx:text-sm'>
                                    <span className='plansx:tabular-nums'>{t('open_for', { open, all: data.eggs.length })}</span>
                                    {!extension.declares && <span className='plansx:block'>{t('no_limits')}</span>}
                                </span>
                            </span>
                            <span className='plansx-quiet plansx:text-sm plansx:tabular-nums'>
                                {book.plans.length > 0 && <span className='plansx:block'>{t('plans_count', { count: book.plans.length })}</span>}
                                {exceptions > 0 && <span className='plansx:block'>{t('exceptions_count', { count: exceptions })}</span>}
                            </span>
                        </button>
                    </li>
                );
            })}
        </ul>
    );
}
