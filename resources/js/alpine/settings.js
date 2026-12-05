export default function settingsPage(config) {
    return {
        dirty: false,
        temperatureUnit: config.temperatureUnit || 'c',
        emailAlerts: Boolean(config.emailAlerts),
        beforeUnloadHandler: null,
        init() {
            this.beforeUnloadHandler = (event) => {
                if (!this.dirty) {
                    return;
                }
                event.preventDefault();
                event.returnValue = '';
            };
            window.addEventListener('beforeunload', this.beforeUnloadHandler);
        },
        destroy() {
            if (this.beforeUnloadHandler) {
                window.removeEventListener('beforeunload', this.beforeUnloadHandler);
                this.beforeUnloadHandler = null;
            }
        },
        markDirty() {
            this.dirty = true;
        },
        markClean() {
            this.dirty = false;
        },
    };
}
