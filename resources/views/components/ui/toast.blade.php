<div
    x-data="{
        messages: [],
        add(detail) {
            const id = Date.now() + Math.random();
            this.messages.push({ id, text: detail.text, tone: detail.tone || 'ok' });
            setTimeout(() => {
                this.messages = this.messages.filter(m => m.id !== id);
            }, 4000);
        }
    }"
    @notify-toast.window="add($event.detail)"
    aria-live="polite"
    class="pointer-events-none fixed right-4 bottom-4 z-50 flex w-80 max-w-[calc(100vw-2rem)] flex-col gap-2"
>
    <template x-for="item in messages" :key="item.id">
        <div
            class="pointer-events-auto rounded-[var(--radius-md)] border px-4 py-3 text-sm shadow-[var(--shadow-lg)]"
            :class="item.tone === 'danger' ? 'border-status-danger/40 bg-surface-elevated text-text-primary' : 'border-accent-border bg-surface-elevated text-text-primary'"
            x-text="item.text"
        ></div>
    </template>
</div>
