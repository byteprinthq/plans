import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import { EggGame } from './EggGame';

export default definePterodactylExtension({
    setup({ screens, forms }) {
        screens.register('admin', () => import('./admin/Main'));
        forms.extend('admin.egg', EggGame);
    },
});
