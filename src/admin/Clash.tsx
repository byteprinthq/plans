import { Button } from '@pterodactyl/sdk';
import { useState } from 'react';
import { GAMES, type Overview } from '../api';
import { list } from '../logic';
import { Ask, Quiet } from '../parts';
import { useWords } from '../words';

/** Two people changed the same: which of the two counts is asked, with the names of what it is about. */
export default function ClashBox({ data, paths, onSettle, onClose }: { data: Overview; paths: string[][]; onSettle: (mine: boolean) => Promise<unknown>; onClose: () => void }) {
    const { t, locale } = useWords();
    const [busy, setBusy] = useState(false);
    const egg = (id: string | undefined) => data.eggs.find((one) => String(one.id) === id)?.name ?? id ?? '';
    const extension = (id: string | undefined) => data.extensions.find((one) => one.id === id)?.name ?? id ?? '';
    const words = ([book, ...path]: string[]): string => {
        if (book === GAMES) return `${egg(path[1])}: ${t('game')}`;
        if (book!.startsWith('@look')) {
            const [, kind, id] = book!.split(':');
            const place = !kind ? t('everywhere') : kind === 'g' ? t(`game_${id}`) : kind === 'e' ? egg(id) : (data.servers[id!]?.name ?? id!);
            return `${place}: ${path[0] === 'items' ? extension(path[1]) : t('clash_order')}`;
        }
        const about = path[0] === 'modes' ? (path[1] === 'eggs' ? egg(path[2]) : t(`game_${path[2]}`)) : path[0] === 'servers' ? (data.servers[path[1]!]?.name ?? '') : t('tab_extensions');
        return `${extension(book)}: ${about}`;
    };
    const names = [...new Set(paths.map(words))];
    const settle = async (mine: boolean) => {
        setBusy(true);
        await onSettle(mine);
        setBusy(false);
    };
    return (
        <Ask
            title={t('clash')}
            busy={busy}
            onClose={onClose}
            footer={
                <>
                    <Button.Text disabled={busy} onClick={() => void settle(false)}>{t('clash_theirs')}</Button.Text>
                    <Button isLoading={busy} onClick={() => void settle(true)}>{t('clash_mine')}</Button>
                </>
            }
        >
            <Quiet>{t('clash_about')}</Quiet>
            <p>{list(names.slice(0, 12), locale)}{names.length > 12 && ' …'}</p>
        </Ask>
    );
}
