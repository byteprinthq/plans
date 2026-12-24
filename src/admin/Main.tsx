import { Button, Card, http, PageContentBlock, PageHeading, Spinner, toast } from '@pterodactyl/sdk';
import { useState } from 'react';
import { address, useOverview, useReload, why } from '../api';
import { Tabs } from '../parts';
import { useWords } from '../words';
import Eggs from './Eggs';
import Extension from './Extension';
import Extensions from './Extensions';
import Look from './Look';
import NewPlan from './NewPlan';
import Suggest from './Suggest';
import Transfer from './Transfer';

const tabs = ['extensions', 'eggs', 'look'] as const;
type Tab = (typeof tabs)[number];

export default function Main() {
    const { t, silent, dir, locale } = useWords();
    const { data, error, refetch } = useOverview(locale);
    const reload = useReload();
    const [tab, setTab] = useState<Tab>('extensions');
    const [open, setOpen] = useState<string | null>(null);
    const [dirty, setDirty] = useState(false);
    const [dialog, setDialog] = useState<'new' | 'suggest' | 'file' | null>(null);
    const [undo, setUndo] = useState<Record<string, number> | null>(null);
    const [busy, setBusy] = useState(false);

    if (silent) return <PageContentBlock title=''><Spinner size='large' centered /></PageContentBlock>;

    /** Leaving a form with something typed in it is asked first. */
    const leave = () => !dirty || confirm(t('leave'));
    const go = (next: Tab, extension: string | null = null) => {
        if (!leave()) return;
        setDirty(false);
        setTab(next);
        setOpen(extension);
    };
    const saved = (versions: Record<string, number>) => {
        setUndo(versions);
        toast.success(t('saved'));
        return reload();
    };
    const back = async () => {
        if (!undo || !leave()) return;
        setBusy(true);
        try {
            await http.post(`${address}/undo`, { versions: undo });
            toast.success(t('undone'));
            setUndo(null);
        } catch (trouble) {
            toast.error(why(trouble, t('offline')));
        }
        setDirty(false);
        await reload();
        setBusy(false);
    };
    const empty = data && !Object.keys(data.books).some((name) => (data.books[name]!.data.plans?.length ?? 0) > 0);
    const shown = data?.extensions.find((one) => one.id === open);

    return (
        <PageContentBlock title={t('title')}>
            <div dir={dir} className='plansx-page plansx:space-y-6'>
                <div className='plansx:flex plansx:flex-wrap plansx:items-start plansx:justify-between plansx:gap-4'>
                    <PageHeading title={t('title')} description={t('about')} />
                    {data && (
                        <div className='plansx:flex plansx:flex-wrap plansx:gap-2'>
                            <Button.Text className='plansx:min-h-10' onClick={() => setDialog('file')}>
                                {t('file')}
                            </Button.Text>
                            <Button.Text className='plansx:min-h-10' onClick={() => setDialog('suggest')}>
                                {t('suggest')}
                            </Button.Text>
                            <Button className='plansx:min-h-10' onClick={() => setDialog('new')}>
                                {t('new_for_many')}
                            </Button>
                        </div>
                    )}
                </div>

                {!data ? (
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
                        {empty && !shown && tab === 'extensions' && (
                            <Card className='plansx-first'>
                                <p className='plansx:font-medium'>{t('first_title')}</p>
                                <p className='plansx-quiet plansx:mt-1 plansx:text-sm'>{t('first_about')}</p>
                                <Button className='plansx:mt-4 plansx:min-h-10' onClick={() => setDialog('suggest')}>
                                    {t('suggest')}
                                </Button>
                            </Card>
                        )}
                        {undo && (
                            <div role='status' className='plansx-undo plansx:flex plansx:flex-wrap plansx:items-center plansx:justify-between plansx:gap-3'>
                                <p>{t('saved_about')}</p>
                                <div className='plansx:flex plansx:gap-2'>
                                    <Button.Text className='plansx:min-h-10' disabled={busy} onClick={() => void back()}>
                                        {t('undo')}
                                    </Button.Text>
                                    <Button.Text className='plansx:min-h-10' onClick={() => setUndo(null)}>
                                        {t('close')}
                                    </Button.Text>
                                </div>
                            </div>
                        )}
                        <Tabs label={t('title')} now={tab} onChange={(next) => go(next)} all={tabs.map((id) => ({ id, name: t(`tab_${id}`) }))} />
                        <div role='tabpanel' id='plansx-panel' aria-labelledby={`plansx-tab-${tab}`} key={`${tab}-${open}`} className='plansx-rise'>
                            {tab === 'extensions' && !shown && <Extensions data={data} onOpen={(id) => go('extensions', id)} />}
                            {tab === 'extensions' && shown && <Extension data={data} extension={shown} onBack={() => go('extensions')} onDirty={setDirty} onSaved={saved} />}
                            {tab === 'eggs' && <Eggs data={data} onSaved={saved} />}
                            {tab === 'look' && <Look data={data} onOpen={(id) => go('extensions', id)} />}
                        </div>
                        {dialog === 'new' && <NewPlan data={data} onClose={() => setDialog(null)} onSaved={saved} />}
                        {dialog === 'suggest' && <Suggest data={data} onClose={() => setDialog(null)} onSaved={saved} />}
                        {dialog === 'file' && <Transfer data={data} onClose={() => setDialog(null)} onSaved={saved} />}
                    </>
                )}
            </div>
        </PageContentBlock>
    );
}
