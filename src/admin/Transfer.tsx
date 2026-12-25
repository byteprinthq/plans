import { Button, http, toast } from '@pterodactyl/sdk';
import { useState } from 'react';
import { address, save, status, useReload, why, type Changes, type Overview } from '../api';
import { list, versionOf } from '../logic';
import { Ask, Quiet } from '../parts';
import { useWords } from '../words';

interface Read {
    books: Record<string, unknown>;
    missing: { eggs: string[]; extensions: string[]; servers: number };
}

/** All plans as a file, and back. What a file holds is shown before it replaces anything. */
export default function Transfer({ data, onClose, onSaved }: { data: Overview; onClose: () => void; onSaved: (versions: Record<string, number>) => unknown }) {
    const { t, locale } = useWords();
    const [read, setRead] = useState<Read | null>(null);
    const [chosen, setChosen] = useState('');
    const [busy, setBusy] = useState(false);
    const [trouble, setTrouble] = useState('');

    const reload = useReload();
    const give = async () => {
        try {
            const { data: all } = await http.get(`${address}/export`);
            const link = document.createElement('a');
            link.href = URL.createObjectURL(new Blob([JSON.stringify(all, null, 2)], { type: 'application/json' }));
            link.download = 'plans.json';
            link.click();
            URL.revokeObjectURL(link.href);
        } catch (error) {
            toast.error(why(error, t('offline')));
        }
    };
    const take = async (file: File | undefined) => {
        setRead(null);
        setTrouble('');
        if (!file) return;
        let parsed: unknown;
        try {
            if (file.size > 2_000_000) throw new Error();
            parsed = JSON.parse(await file.text());
        } catch {
            setTrouble(t('error_not_a_file'));
            return;
        }
        try {
            setRead((await http.post<Read>(`${address}/import`, { file: parsed })).data);
        } catch (error) {
            setTrouble(why(error, t('offline')));
        }
    };
    const apply = async () => {
        if (!read) return;
        setBusy(true);
        const books: Changes = Object.fromEntries(Object.entries(read.books).map(([name, content]) => [name, { version: versionOf(data, name), data: content }]));
        try {
            const versions = await save(books, 'import');
            onClose();
            await onSaved(versions);
            return;
        } catch (error) {
            setTrouble(why(error, t('offline')));
            // Somebody saved meanwhile: said once, and the next press replaces it.
            if (status(error) === 409) await reload();
        }
        setBusy(false);
    };
    const looks = read ? Object.keys(read.books).filter((name) => name.startsWith('@look')).length : 0;
    const names = read ? Object.keys(read.books).filter((name) => !name.startsWith('@')).map((name) => data.extensions.find((one) => one.id === name)?.name ?? name) : [];

    return (
        <Ask
            title={t('file')}
            busy={busy}
            onClose={onClose}
            footer={
                <>
                    <Button.Text disabled={busy} onClick={onClose}>{t('close')}</Button.Text>
                    {read && (
                        <Button isLoading={busy} disabled={!Object.keys(read.books).length} onClick={() => void apply()}>
                            {t('import_apply')}
                        </Button>
                    )}
                </>
            }
        >
            <Quiet>{t('export_about')}</Quiet>
            <Button isSecondary className='plansx:min-h-10' onClick={() => void give()}>
                {t('export')}
            </Button>
            <div>
                <label className='plansx-label' htmlFor='plansx-file'>{t('import')}</label>
                <label className={`plansx-file${chosen ? ' plansx-file-set' : ''}`}>
                    <input id='plansx-file' type='file' accept='.json,application/json' onChange={(event) => (setChosen(event.target.files?.[0]?.name ?? ''), void take(event.target.files?.[0]))} />
                    <bdi>{chosen || t('file_choose')}</bdi>
                </label>
            </div>
            {read && (
                <div role='status' className='plansx:space-y-2 plansx:text-sm'>
                    <p>{names.length ? t('import_holds', { names: list(names, locale) }) : looks === 0 && t('import_nothing')}</p>
                    {looks > 0 && <p>{t('import_looks', { count: looks })}</p>}
                    {read.missing.eggs.length > 0 && <Quiet>{t('import_no_eggs', { names: list(read.missing.eggs, locale) })}</Quiet>}
                    {read.missing.extensions.length > 0 && <Quiet>{t('import_no_extensions', { names: list(read.missing.extensions, locale) })}</Quiet>}
                    {read.missing.servers > 0 && <Quiet>{t('import_no_servers', { count: read.missing.servers })}</Quiet>}
                </div>
            )}
            {trouble && <p role='alert' className='plansx-wrong plansx:text-sm'>{trouble}</p>}
        </Ask>
    );
}
