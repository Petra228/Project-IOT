export default function authModal(openInitially = false) {
    return {
        redirectTo: window.location.pathname + window.location.search,
        init() {
            const dialog = this.$el;

            if (!('closedBy' in HTMLDialogElement.prototype)) {
                let pressedOutside = false;
                const isOutside = (e) => {
                    const rect = dialog.getBoundingClientRect();
                    return e.clientX < rect.left || e.clientX > rect.right || e.clientY < rect.top || e.clientY > rect.bottom;
                };
                dialog.addEventListener('pointerdown', (e) => {
                    pressedOutside = isOutside(e);
                });
                dialog.addEventListener('pointerup', (e) => {
                    if (pressedOutside && isOutside(e)) {
                        dialog.close();
                    }
                });
            }

            window.addEventListener('open-auth-modal', () => this.open());

            if (openInitially) {
                this.$nextTick(() => this.open());
            }
        },
        open() {
            this.redirectTo = window.location.pathname + window.location.search;
            if (!this.$el.open) {
                this.$el.showModal();
            }
        },
        close() {
            if (this.$el.open) {
                this.$el.close();
            }
        },
    };
}
