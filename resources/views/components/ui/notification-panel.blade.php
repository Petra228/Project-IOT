<div
    x-data="notificationsPanel()"
    @keydown.escape.window="open = false"
    class="relative"
>
    <button
        type="button"
        @click="toggle()"
        :aria-expanded="open.toString()"
        aria-label="Notifications"
        class="relative flex h-11 w-11 items-center justify-center rounded-[var(--radius-md)] border border-border-strong bg-surface-muted text-text-secondary hover:bg-surface-elevated hover:text-text-primary"
    >
        <x-ui.icon name="bell" class="h-5 w-5" />
        <span
            x-show="unreadCount > 0"
            x-cloak
            x-text="unreadCount > 99 ? '99+' : unreadCount"
            aria-live="polite"
            class="absolute -top-1 -right-1 inline-flex min-w-5 items-center justify-center rounded-full bg-accent-fill px-1.5 py-0.5 text-[11px] font-semibold text-on-accent-fill tabular-nums"
        ></span>
    </button>

    <div
        x-show="open"
        x-cloak
        @click.outside="open = false"
        class="fixed inset-x-4 top-16 z-40 rounded-[var(--radius-lg)] border border-border-strong bg-surface-elevated shadow-[var(--shadow-lg)] sm:absolute sm:inset-x-auto sm:top-auto sm:right-0 sm:mt-2 sm:w-96"
    >
        <div class="flex items-center justify-between border-b border-border px-4 py-3">
            <h2 class="text-sm font-semibold text-text-primary">Notifications</h2>
            <button
                type="button"
                x-show="unreadCount > 0"
                @click="markAllRead()"
                class="text-xs font-medium text-accent hover:underline"
            >
                Mark all as read
            </button>
        </div>

        <div class="max-h-96 divide-y divide-border overflow-y-auto">
            <template x-if="items.length === 0">
                <p class="px-4 py-8 text-center text-sm text-text-muted">No unread notifications.</p>
            </template>

            <template x-for="item in items" :key="item.id">
                <button
                    type="button"
                    @click="openItem(item)"
                    class="flex w-full items-start gap-3 px-4 py-3 text-left transition-colors duration-150 hover:bg-surface-muted"
                >
                    <span
                        class="mt-1.5 h-2 w-2 shrink-0 rounded-full"
                        :class="item.read ? 'bg-transparent' : 'bg-accent'"
                        aria-hidden="true"
                    ></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-semibold text-text-primary" x-text="item.title"></span>
                        <span class="mt-0.5 block text-xs text-text-secondary" x-text="item.message"></span>
                        <span class="mt-1 block text-xs text-text-muted" x-text="item.createdAtHuman"></span>
                    </span>
                </button>
            </template>
        </div>
    </div>
</div>
