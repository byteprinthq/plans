import { Button, Card, http, PageContentBlock, PageHeading, Spinner, toast, useNavigationBlocker } from '@pterodactyl/sdk';
import { useState } from 'react';
import { address, useOverview, useReload, why, type Named } from '../api';
import { useDraft } from '../draft';
import type { Target } from '../looks';
import { Tabs } from '../parts';
import { useWords } from '../words';
import ClashBox from './Clash';
import Extension from './Extension';
import Extensions from './Extensions';
import NewPlan from './NewPlan';
import Place from './Place';
import Servers from './Servers';
import Suggest from './Suggest';
import SuggestAll from './SuggestAll';
import Table from './Table';
import Transfer from './Transfer';

const tabs = ['eggs', 'servers', 'extensions'] as const;
type Tab = (typeof tabs)[number];

export default function Main() {
    const { t, silent, dir, locale } = useWords();
    const { data, error, refetch } = useOverview(locale);
    const reload = useReload();
    const [tab, setTab] = useState<Tab>('eggs');
    /** The place that is open instead of the table or the list of servers. */
    const [at, setAt] = useState<{ target: Target; server?: Named } | null>(null);
    const [open, setOpen] = useState<string | null>(null);
    const [dirty, setDirty] = useState(false);
    const [dialog, setDialog] = useState<'new' | 'suggest' | 'all' | 'file' | null>(null);
    const [undo, setUndo] = useState<Record<string, number> | null>(null);
    const [busy, setBusy] = useState(false);
    const [trouble, setTrouble] = useState('');

    const saved = (versions: Record<string, number>) => {
        setUndo(Object.keys(versions).length ? versions : null);
        setTrouble('');
        toast.success(t('saved'));
        return reload();
    };
    const draft = useDraft(data, locale, saved);
    useNavigationBlocker(draft.dirty);

    if (silent) return <PageContentBlock title=''><Spinner size='large' centered /></PageContentBlock>;

    /** Leaving a form with something typed in it is asked first. The table keeps what was pressed until it is saved, so only the plans ask. */
    const leave = () => !dirty || confirm(t('leave'));
    const go = (next: Tab, extension: string | null = null) => {
        // Plans are saved by themselves: what the table changed must not lie under them.
        if (!leave() || (next === 'extensions' && draft.dirty && !confirm(t('leave')))) return;
        if (next === 'extensions') draft.clear();
        setDirty(false);
        setTab(next);
        setOpen(extension);
        setAt(null);
        setTrouble('');
    };
    const show = (target: Target, server?: Named) => {
        setAt({ target, server });
        scrollTo({ top: 0 });
    };
    const tried = async (work: () => Promise<unknown>) => {
        setBusy(true);
        setTrouble('');
        try {
            await work();
        } catch (cause) {
            setTrouble(why(cause, t('offline')));
        }
        setBusy(false);
    };
    const back = async () => {
        if (!undo || !leave() || (draft.dirty && !confirm(t('leave')))) return;
        setBusy(true);
        draft.clear();
        try {
            await http.post(`${address}/undo`, { versions: undo });
            toast.success(t('undone'));
        } catch (cause) {
            toast.error(why(cause, t('offline')));
        }
        setUndo(null);
        setDirty(false);
        await reload();
        setBusy(false);
    };
    const view = draft.view;
    const shown = data?.extensions.find((one) => one.id === open);
    // The game of an egg can be corrected while its place is open.
    const target = at && view ? (at.target.kind === 'egg' ? { ...at.target, game: view.eggs.find((egg) => egg.id === (at.target as { id: number }).id)?.game ?? 'other' } : at.target) : null;

    return (
        <PageContentBlock title={t('title')}>
            <div dir={dir} className='plansx-page plansx:space-y-6'>
                <div className='plansx:flex plansx:flex-wrap plansx:items-start plansx:justify-between plansx:gap-4'>
                    <PageHeading title={t('title')} description={t('about')} />
                    {data && (
                        <div className='plansx:flex plansx:flex-wrap plansx:gap-2'>
                            <Button.Text className='plansx:min-h-10' onClick={() => setDialog('file')}>{t('file')}</Button.Text>
                            {tab === 'extensions' ? (
                                <>
                                    <Button.Text className='plansx:min-h-10' onClick={() => setDialog('suggest')}>{t('suggest')}</Button.Text>
                                    <Button className='plansx:min-h-10' onClick={() => setDialog('new')}>{t('new_for_many')}</Button>
                                </>
                            ) : (
                                <Button isSecondary className='plansx:min-h-10' onClick={() => setDialog('all')}>{t('all_suggest')}</Button>
                            )}
                        </div>
                    )}
                </div>

                {!data || !view ? (
                    <Card>
                        {error ? (
                            <div role='alert' className='plansx:flex plansx:flex-wrap plansx:items-center plansx:justify-between plansx:gap-4'>
                                <p>{why(error, t('offline'))}</p>
                                <Button onClick={() => void refetch()}>{t('again')}</Button>
                            </div>
                        ) : (
                            <Spinner />
                        )}
                    </Card>
                ) : (
                    <>
                        {undo && (
                            <div role='status' className='plansx-undo plansx:flex plansx:flex-wrap plansx:items-center plansx:justify-between plansx:gap-3'>
                                <p>{t('saved_about')}</p>
                                <div className='plansx:flex plansx:gap-2'>
                                    <Button.Text className='plansx:min-h-10' disabled={busy} onClick={() => void back()}>{t('undo')}</Button.Text>
                                    <Button.Text className='plansx:min-h-10' onClick={() => setUndo(null)}>{t('close')}</Button.Text>
                                </div>
                            </div>
                        )}
                        <Tabs label={t('title')} now={tab} onChange={(next) => go(next)} all={tabs.map((id) => ({ id, name: t(`tab_${id}`) }))} />
                        <div role='tabpanel' id='plansx-panel' aria-labelledby={`plansx-tab-${tab}`} key={`${tab}-${open}-${JSON.stringify(at?.target)}`} className='plansx-rise'>
                            {target && (
                                <Place data={view} at={target} server={at!.server} put={draft.put} onBack={() => setAt(null)} onPlans={(id) => go('extensions', id)} />
                            )}
                            {!target && tab === 'eggs' && (data.extensions.length ? <Table data={view} put={draft.put} onOpen={show} onPlans={(id) => go('extensions', id)} /> : <Extensions data={view} onOpen={() => undefined} />)}
                            {!target && tab === 'servers' && <Servers data={view} onOpen={(server) => show({ kind: 'server', id: server.id, egg: server.egg, game: view.eggs.find((egg) => egg.id === server.egg)?.game ?? 'other' }, server)} />}
                            {tab === 'extensions' && !shown && <Extensions data={data} onOpen={(id) => go('extensions', id)} />}
                            {tab === 'extensions' && shown && <Extension data={data} extension={shown} onBack={() => go('extensions')} onDirty={setDirty} onSaved={saved} />}
                        </div>
                        {draft.dirty && (
                            <div className='plansx-unsaved'>
                                {trouble && <p role='alert' className='plansx-wrong plansx:w-full plansx:text-sm'>{trouble}</p>}
                                <p className='plansx:min-w-0 plansx:flex-1 plansx:text-sm'>{t('unsaved')}</p>
                                {draft.back && <Button.Text className='plansx:min-h-10' disabled={busy} onClick={draft.back}>{t('step_back')}</Button.Text>}
                                <Button.Text className='plansx:min-h-10' disabled={busy} onClick={() => (draft.clear(), setTrouble(''))}>{t('discard')}</Button.Text>
                                <Button className='plansx:min-h-10' isLoading={busy} onClick={() => void tried(draft.send)}>{t('save')}</Button>
                            </div>
                        )}
                        {draft.clash && <ClashBox data={view} paths={draft.clash.paths} onClose={draft.forget} onSettle={(mine) => tried(() => draft.settle(mine))} />}
                        {dialog === 'new' && <NewPlan data={data} onClose={() => setDialog(null)} onSaved={saved} />}
                        {dialog === 'suggest' && <Suggest data={data} onClose={() => setDialog(null)} onSaved={saved} />}
                        {dialog === 'all' && <SuggestAll data={view} put={draft.put} onClose={() => setDialog(null)} />}
                        {dialog === 'file' && <Transfer data={data} onClose={() => setDialog(null)} onSaved={(versions) => (draft.clear(), saved(versions))} />}
                    </>
                )}
            </div>
        </PageContentBlock>
    );
}
