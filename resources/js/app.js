import Alpine from 'alpinejs';
import persist from '@alpinejs/persist';

import appShell from './alpine/shell';
import authModal from './alpine/auth-modal';
import notificationsPanel from './alpine/notifications';
import dashboardPage from './alpine/dashboard';
import historyPage from './alpine/history';
import alertsPage from './alpine/alerts';
import devicesPage from './alpine/devices';
import settingsPage from './alpine/settings';

Alpine.plugin(persist);

Alpine.data('appShell', appShell);
Alpine.data('authModal', authModal);
Alpine.data('notificationsPanel', notificationsPanel);
Alpine.data('dashboardPage', dashboardPage);
Alpine.data('historyPage', historyPage);
Alpine.data('alertsPage', alertsPage);
Alpine.data('devicesPage', devicesPage);
Alpine.data('settingsPage', settingsPage);

window.Alpine = Alpine;
Alpine.start();
