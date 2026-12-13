import Chart from 'chart.js/auto';
import { axisTickStyle, baseChartOptions, GRID_COLOR } from './theme';

function chartData(chart, tempUnit) {
    const gasLabel = chart.gasUnit === 'mv' ? 'MQ-135 (mV)' : 'Gas Index';

    return {
        labels: Array.from(chart.labels || []),
        datasets: [
            {
                label: `Temperature (°${tempUnit.toUpperCase()})`,
                data: Array.from(chart.temperatures || []),
                borderColor: '#14b8a6',
                backgroundColor: 'rgba(20, 184, 166, 0.12)',
                borderWidth: 2,
                fill: true,
                tension: 0.35,
                pointRadius: 1,
                pointHoverRadius: 4,
                yAxisID: 'y',
            },
            {
                label: 'Humidity (%)',
                data: Array.from(chart.humidities || []),
                borderColor: '#cbd5e1',
                backgroundColor: 'rgba(203, 213, 225, 0.08)',
                borderWidth: 2,
                fill: false,
                tension: 0.35,
                pointRadius: 1,
                pointHoverRadius: 4,
                yAxisID: 'y',
            },
            {
                label: gasLabel,
                data: Array.from(chart.gas || []),
                borderColor: '#94a3b8',
                backgroundColor: 'rgba(148, 163, 184, 0.08)',
                borderDash: [6, 4],
                borderWidth: 2,
                fill: false,
                tension: 0.35,
                pointRadius: 1,
                pointHoverRadius: 4,
                yAxisID: 'y1',
            },
        ],
    };
}

function chartOptions(chart) {
    const gasLabel = chart.gasUnit === 'mv' ? 'MQ-135 (mV)' : 'Gas Index';
    const timestampLabels = Array.from(chart.timestamps || []);

    return {
        ...baseChartOptions(),
        plugins: {
            ...baseChartOptions().plugins,
            tooltip: {
                ...baseChartOptions().plugins.tooltip,
                callbacks: {
                    title(items) {
                        if (!items?.length) {
                            return '';
                        }
                        return timestampLabels[items[0].dataIndex] || items[0].label;
                    },
                },
            },
        },
        scales: {
            x: {
                grid: { color: GRID_COLOR },
                ticks: { ...axisTickStyle(), maxTicksLimit: 8 },
            },
            y: {
                beginAtZero: true,
                suggestedMax: 100,
                grid: { color: GRID_COLOR },
                ticks: axisTickStyle(),
            },
            y1: {
                position: 'right',
                beginAtZero: true,
                suggestedMax: chart.gasUnit === 'mv' ? 1000 : 300,
                grid: { drawOnChartArea: false },
                ticks: axisTickStyle(),
                title: {
                    display: true,
                    text: gasLabel,
                    color: '#94a3b8',
                    font: { family: 'Inter, sans-serif', size: 11 },
                },
            },
        },
    };
}

export function createIntervalChart(canvas, chart, tempUnit = 'c') {
    return new Chart(canvas, {
        type: 'line',
        data: chartData(chart, tempUnit),
        options: chartOptions(chart),
    });
}

export function updateIntervalChart(instance, chart, tempUnit = 'c') {
    instance.data.labels = chartData(chart, tempUnit).labels;
    instance.data.datasets = chartData(chart, tempUnit).datasets;
    instance.options.plugins.tooltip.callbacks.title = (items) => {
        if (!items?.length) {
            return '';
        }
        return (Array.from(chart.timestamps || [])[items[0].dataIndex]) || items[0].label;
    };
    instance.options.scales.y1.suggestedMax = chart.gasUnit === 'mv' ? 1000 : 300;
    instance.options.scales.y1.title.text = chart.gasUnit === 'mv' ? 'MQ-135 (mV)' : 'Gas Index';
    instance.update('none');
}
