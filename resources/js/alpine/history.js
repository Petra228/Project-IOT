import { createDailyTrendChart } from '../charts/daily-trend-chart';

export default function historyPage(config) {
    let chartInstance = null;

    return {
        daily: config.daily || null,
        selectedMetrics: config.selectedMetrics || ['temperature', 'humidity', 'gas_index'],
        tempUnit: config.tempUnit || 'c',
        init() {
            if (!this.daily || !this.$refs.dailyCanvas) {
                return;
            }
            this.$nextTick(() => {
                const plainDaily = {
                    labels: Array.from(this.daily.labels || []),
                    temperatures: Array.from(this.daily.temperatures || []),
                    humidities: Array.from(this.daily.humidities || []),
                    gas: Array.from(this.daily.gas || []),
                    gasUnit: this.daily.gasUnit || 'index',
                };
                chartInstance = createDailyTrendChart(
                    this.$refs.dailyCanvas,
                    plainDaily,
                    Array.from(this.selectedMetrics),
                    this.tempUnit
                );
            });
        },
        destroy() {
            if (chartInstance) {
                chartInstance.destroy();
                chartInstance = null;
            }
        },
        toggleMetric(metric, event) {
            if (this.selectedMetrics.includes(metric) && this.selectedMetrics.length === 1) {
                event.preventDefault();
                return;
            }
            if (this.selectedMetrics.includes(metric)) {
                this.selectedMetrics = this.selectedMetrics.filter((m) => m !== metric);
            } else {
                this.selectedMetrics = [...this.selectedMetrics, metric];
            }
        },
    };
}
