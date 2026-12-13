import { createTrendChart, updateTrendChart } from '../charts/trend-chart';
import { createIntervalChart, updateIntervalChart } from '../charts/dashboard-charts';

function plainSeries(series) {
    if (!series) {
        return { labels: [], timestamps: [], isoTimestamps: [], temperatures: [], humidities: [], gas: [], gasUnit: 'index' };
    }
    return {
        labels: Array.from(series.labels || []),
        timestamps: Array.from(series.timestamps || []),
        isoTimestamps: Array.from(series.isoTimestamps || []),
        temperatures: Array.from(series.temperatures || []),
        humidities: Array.from(series.humidities || []),
        gas: Array.from(series.gas || []),
        gasUnit: series.gasUnit || 'index',
    };
}

export default function dashboardPage(config) {
    let chartInstance = null;
    const intervalCharts = {};
    let activeController = null;
    let requestSeq = 0;

    return {
        deviceId: config.deviceId,
        tempUnit: config.tempUnit || 'c',
        range: config.range || 'live',
        basePollMs: (config.pollSeconds || 15) * 1000,
        maxBackoff: config.backoffMax || 5,
        consecutiveErrors: 0,
        loading: false,
        timerId: null,
        overview: config.initialOverview || null,
        init() {
            if (!this.deviceId || !this.overview) {
                return;
            }
            this.$nextTick(() => {
                this.renderChart();
            });
            this.scheduleNextPoll();
        },
        destroy() {
            if (this.timerId) {
                clearTimeout(this.timerId);
                this.timerId = null;
            }
            if (activeController) {
                activeController.abort();
                activeController = null;
            }
            if (chartInstance) {
                chartInstance.destroy();
                chartInstance = null;
            }
            Object.values(intervalCharts).forEach((chart) => chart.destroy());
            Object.keys(intervalCharts).forEach((key) => delete intervalCharts[key]);
        },
        hasSeriesData() {
            if (!this.overview || !this.overview.series) {
                return false;
            }
            return (this.overview.series.labels || []).length > 0;
        },
        renderChart() {
            const canvas = this.$refs.trendCanvas;
            if (!canvas || !this.overview || !this.overview.series) {
                return;
            }
            const series = plainSeries(this.overview.series);
            if (series.labels.length === 0) {
                return;
            }
            if (chartInstance && chartInstance.canvas === canvas) {
                updateTrendChart(chartInstance, series, this.tempUnit);
                return;
            }
            if (chartInstance) {
                chartInstance.destroy();
            }
            chartInstance = createTrendChart(canvas, series, this.tempUnit);
            this.renderIntervalCharts();
        },
        renderIntervalCharts() {
            if (!this.overview?.charts) {
                return;
            }

            Object.entries(this.overview.charts).forEach(([key, chartData]) => {
                const canvas = this.$refs[`${key}Chart`];
                if (!canvas) {
                    return;
                }

                if (intervalCharts[key] && intervalCharts[key].canvas === canvas) {
                    updateIntervalChart(intervalCharts[key], chartData, this.tempUnit);
                    return;
                }

                if (intervalCharts[key]) {
                    intervalCharts[key].destroy();
                }
                intervalCharts[key] = createIntervalChart(canvas, chartData, this.tempUnit);
            });
        },
        async setRange(nextRange) {
            if (this.range === nextRange) {
                return;
            }
            this.range = nextRange;
            await this.fetchOverview();
            this.scheduleNextPoll();
        },
        scheduleNextPoll() {
            if (this.timerId) {
                clearTimeout(this.timerId);
            }
            const factor = Math.min(this.maxBackoff, Math.pow(2, this.consecutiveErrors));
            const delay = this.consecutiveErrors > 0 ? this.basePollMs * factor : this.basePollMs;
            this.timerId = setTimeout(async () => {
                await this.fetchOverview();
                this.scheduleNextPoll();
            }, delay);
        },
        async fetchOverview() {
            if (!this.deviceId) {
                return;
            }
            if (activeController) {
                activeController.abort();
            }
            activeController = new AbortController();
            const seq = ++requestSeq;
            this.loading = true;
            try {
                const res = await fetch(`/api/devices/${this.deviceId}/overview?range=${encodeURIComponent(this.range)}`, {
                    headers: { Accept: 'application/json' },
                    signal: activeController.signal,
                });
                if (seq !== requestSeq) {
                    return;
                }
                if (!res.ok) {
                    this.consecutiveErrors++;
                    return;
                }
                const data = await res.json();
                if (seq !== requestSeq) {
                    return;
                }
                this.overview = data;
                if (data.apiError) {
                    this.consecutiveErrors++;
                } else {
                    this.consecutiveErrors = 0;
                }
                this.$nextTick(() => this.renderChart());
            } catch (err) {
                if (err?.name === 'AbortError') {
                    return;
                }
                this.consecutiveErrors++;
            } finally {
                if (seq === requestSeq) {
                    this.loading = false;
                }
            }
        },
        toneClass(tone) {
            if (tone === 'ok') {
                return 'text-status-ok';
            }
            if (tone === 'warn') {
                return 'text-status-warn';
            }
            if (tone === 'danger') {
                return 'text-status-danger';
            }
            return 'text-text-muted';
        },
        gasValueDisplay() {
            if (!this.overview) {
                return 'N/A';
            }
            if (this.overview.gasIndex !== null && this.overview.gasIndex !== undefined) {
                return String(this.overview.gasIndex);
            }
            return 'N/A';
        },
        gasSecondaryDisplay() {
            if (!this.overview) {
                return '';
            }
            if (this.overview.gasIndex === null && this.overview.gasMv !== null && this.overview.gasMv !== undefined) {
                return `Corrected ADC ${this.overview.gasMv}`;
            }
            return '';
        },
    };
}
