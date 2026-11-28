export default function alertsPage(config) {
    return {
        search: config.search || '',
        type: config.type || '',
        status: config.status || 'active',
        highlightId: config.highlightId || null,
        debounceTimer: null,
        ruleForm: {
            id: null,
            metric: 'temperature',
            operator: 'gt',
            threshold: '32',
            device_id: '',
            enabled: true,
        },
        init() {
            if (this.highlightId) {
                this.$nextTick(() => {
                    const target = document.getElementById(`alert-${this.highlightId}`);
                    if (target) {
                        target.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                });
            }
        },
        onSearchInput() {
            if (this.debounceTimer) {
                clearTimeout(this.debounceTimer);
            }
            this.debounceTimer = setTimeout(() => {
                this.$refs.filterForm?.submit();
            }, 300);
        },
        setStatus(nextStatus) {
            this.status = nextStatus;
            this.$nextTick(() => {
                this.$refs.filterForm?.submit();
            });
        },
        openCreateRule() {
            this.ruleForm = {
                id: null,
                metric: 'temperature',
                operator: 'gt',
                threshold: '32',
                device_id: '',
                enabled: true,
            };
            this.$refs.ruleDialog?.showModal();
        },
        openEditRule(rule) {
            this.ruleForm = {
                id: rule.id,
                metric: rule.metric,
                operator: rule.operator || 'gt',
                threshold: rule.displayThreshold !== null ? String(rule.displayThreshold) : '',
                device_id: rule.device_id ? String(rule.device_id) : '',
                enabled: Boolean(rule.enabled),
            };
            this.$refs.ruleDialog?.showModal();
        },
        openDeleteRule() {
            this.$refs.deleteRuleDialog?.showModal();
        },
    };
}
