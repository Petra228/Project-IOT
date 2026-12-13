export default function notificationsPanel() {
    return {
        open: false,
        unreadCount: 0,
        items: [],
        timerId: null,
        init() {
            this.fetchNotifications();
            this.timerId = setInterval(() => this.fetchNotifications(), 30000);
        },
        destroy() {
            if (this.timerId) {
                clearInterval(this.timerId);
                this.timerId = null;
            }
        },
        toggle() {
            this.open = !this.open;
            if (this.open) {
                this.fetchNotifications();
            }
        },
        async fetchNotifications() {
            try {
                const res = await fetch('/api/notifications', {
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok) {
                    return;
                }
                const data = await res.json();
                this.unreadCount = data.unreadCount || 0;
                this.items = data.items || [];
            } catch {
                // Keep existing state on network blip
            }
        },
        async markAllRead() {
            const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
            try {
                const res = await fetch('/api/notifications/read-all', {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': token,
                    },
                });
                if (!res.ok) {
                    return;
                }
                const data = await res.json();
                this.unreadCount = data.unreadCount || 0;
                this.items = [];
            } catch {
                // Ignore
            }
        },
        async openItem(item) {
            const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
            try {
                const res = await fetch(`/api/notifications/${item.id}/read`, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': token,
                    },
                });
                if (res.ok) {
                    const data = await res.json();
                    window.location.assign(data.targetUrl || item.targetUrl || '/alerts');
                    return;
                }
            } catch {
                // Fall back to direct navigation
            }
            window.location.assign(item.targetUrl || '/alerts');
        },
    };
}
