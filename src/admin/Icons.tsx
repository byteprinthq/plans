import { Button, Input, loadIconNames, NamedIcon, Spinner } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { Ask, Quiet } from '../parts';
import { useWords } from '../words';

const FEW = 96;
/** Shown before anything is typed: what fits a menu of a server. */
const good = 'gamepad-2 swords shield trophy crown gem skull pickaxe axe hammer wrench settings sliders-horizontal users users-round user crown earth map mountain trees sprout flame factory car-front bone package boxes store shopping-cart puzzle folder folder-search file-text scroll-text archive archive-restore save database table-properties server network globe waypoints terminal workflow calendar clock timer zap rocket bell bell-ring message-square life-buoy lightbulb bot chart-line gauge activity heart star flag key lock scan-search eye trash-2 split git-compare-arrows download upload refresh-cw image music mic radio'.split(' ');

export default function Icons({ now, onPick, onClose }: { now: string; onPick: (name: string) => void; onClose: () => void }) {
    const { t } = useWords();
    const [text, setText] = useState('');
    const { data, error } = useQuery({ queryKey: ['ext', 'plans', 'icons'], queryFn: async () => [...(await loadIconNames())], staleTime: Infinity });
    const words = text.trim().toLowerCase().split(/[\s-]+/).filter(Boolean);
    const all = data ? (words.length ? data.filter((name) => words.every((word) => name.includes(word))) : [...new Set(good)].filter((name) => data.includes(name))) : [];
    return (
        <Ask title={t('icon_choose')} onClose={onClose} footer={<Button.Text onClick={onClose}>{t('cancel')}</Button.Text>}>
            <Input type='search' className='plansx:min-h-10' autoFocus aria-label={t('icon_search')} placeholder={t('icon_search')} value={text} onChange={(event) => setText(event.target.value)} />
            {!data && !error && <Spinner />}
            {data && all.length === 0 && <Quiet>{t('icon_none')}</Quiet>}
            <div className='plansx-icons'>
                {all.slice(0, FEW).map((name) => (
                    <button key={name} type='button' title={name} aria-label={name} aria-pressed={name === now} className='plansx-pick' onClick={() => onPick(name)}>
                        <NamedIcon name={name} size={20} aria-hidden />
                    </button>
                ))}
            </div>
            {all.length > FEW && <Quiet>{t('icon_more', { count: all.length - FEW })}</Quiet>}
        </Ask>
    );
}
