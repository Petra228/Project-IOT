export default function appShell() {
    return {
        mobileNavOpen: false,
        taskCount: 0,
        loading: false,
        init() {
            this.beginTask = this.beginTask.bind(this);
            this.finishTask = this.finishTask.bind(this);

            window.addEventListener('aeromonitor-task-start', this.beginTask);
            window.addEventListener('aeromonitor-task-end', this.finishTask);

            document.addEventListener('click', (event) => {
                const link = event.target.closest('a[href]');
                if (
                    link
                    && !event.defaultPrevented
                    && event.button === 0
                    && !event.metaKey
                    && !event.ctrlKey
                    && !event.shiftKey
                    && !event.altKey
                    && link.target !== '_blank'
                    && !link.hasAttribute('download')
                    && !link.getAttribute('href')?.startsWith('#')
                ) {
                    this.beginTask();
                }
            });

            document.addEventListener('submit', () => {
                this.beginTask();
            });

            const originalFetch = window.fetch.bind(window);
            window.fetch = (...args) => {
                this.beginTask();
                return originalFetch(...args).finally(() => {
                    this.finishTask();
                });
            };
        },
        beginTask() {
            this.taskCount++;
            this.loading = true;
        },
        finishTask() {
            this.taskCount = Math.max(0, this.taskCount - 1);
            if (this.taskCount === 0) {
                this.loading = false;
            }
        },
    };
}
