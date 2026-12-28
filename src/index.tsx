import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import { EggGame } from './EggGame';
import { named } from './named';

export default definePterodactylExtension({
    setup({ screens, forms }) {
        screens.register('admin', named(() => import('./admin/Main')));
        forms.extend('admin.egg', EggGame);
    },
});
