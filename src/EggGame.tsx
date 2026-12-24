import { Label, Select, type FormExtension } from '@pterodactyl/sdk';
import { useWords } from './words';

const games = [
    'minecraft-java', 'minecraft-proxy', 'minecraft-bedrock', 'rust', 'ark-se', 'ark-sa', 'palworld', 'cs2', 'garrysmod', 'source', 'fivem', 'valheim',
    'terraria', '7dtd', 'zomboid', 'satisfactory', 'factorio', 'dayz', 'arma', 'enshrouded', 'vrising', 'unturned', 'conan', 'dst', 'hytale', 'squad',
    'scpsl', 'voice', 'bot', 'web', 'database', 'other',
];

/** On the page of an egg: what kind of game it is, for Plans. */
export const EggGame: FormExtension<{ game: string | null }, 'admin.egg'> = ({ field }) => {
    const { t, silent } = useWords();
    const one = field('game');
    if (silent) return null;
    return (
        <div className='plansx-egggame'>
            <Label htmlFor={one.id}>{t('egg_field')}</Label>
            <Select
                id={one.id}
                value={one.value ?? ''}
                options={[{ value: '', label: t('egg_field_auto') }, ...games.map((value) => ({ value, label: t(`game_${value}`) }))]}
                hasError={!!one.error}
                aria-describedby={`${one.id}-help`}
                onChange={(value) => one.setValue(value === '' ? null : String(value))}
            />
            <p id={`${one.id}-help`} className={one.error ? 'input-help error' : 'input-help'}>
                {one.error ?? t('egg_field_help')}
            </p>
        </div>
    );
};
