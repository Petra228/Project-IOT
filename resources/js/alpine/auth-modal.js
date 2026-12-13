export default function authModal(openInitially = false) {
    let dialog = null;

    return {
        redirectTo: window.location.pathname + window.location.search,
        init() {
            dialog = this.$root;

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
            const el = dialog ?? this.$root;
            this.redirectTo = window.location.pathname + window.location.search;
            if (el && !el.open) {
                el.showModal();
            }
        },
        close() {
            const el = dialog ?? this.$root;
            if (el?.open) {
                el.close();
            }
        },
    };
}
