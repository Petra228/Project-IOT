import Chart from 'chart.js/auto';
import { axisTickStyle, baseChartOptions, GRID_COLOR } from './theme';

export function createTrendChart(canvas, series, tempUnit = 'c') {
    const gasLabel = series.gasUnit === 'mv' ? 'MQ-135 (mV)' : 'Gas Index';
    const tempLabel = `Temperature (°${tempUnit.toUpperCase()})`;
    const timestampLabels = Array.from(series.timestamps || []);

    return new Chart(canvas, {
        type: 'line',
        data: {
            labels: Array.from(series.labels || []),
            datasets: [
                {
                    label: tempLabel,
                    data: Array.from(series.temperatures || []),
                    borderColor: '#14b8a6',
                    backgroundColor: '#14b8a6',
                    borderWidth: 2,
                    tension: 0.4,
                    pointRadius: 0,
                    pointHoverRadius: 4,
                    yAxisID: 'y',
                },
                {
                    label: 'Humidity (%)',
                    data: Array.from(series.humidities || []),
                    borderColor: '#e2e8f0',
                    backgroundColor: '#e2e8f0',
                    borderWidth: 2,
                    tension: 0.4,
                    pointRadius: 0,
                    pointHoverRadius: 4,
                    yAxisID: 'y',
                },
                {
                    label: gasLabel,
                    data: Array.from(series.gas || []),
                    borderColor: '#94a3b8',
                    backgroundColor: '#94a3b8',
                    borderDash: [6, 4],
                    borderWidth: 2,
                    tension: 0.4,
                    pointRadius: 0,
                    pointHoverRadius: 4,
                    yAxisID: 'y1',
                },
            ],
        },
        options: {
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
                    grid: {
                        color: GRID_COLOR,
                    },
                    ticks: {
                        ...axisTickStyle(),
                        maxTicksLimit: 8,
                    },
                },
                y: {
                    type: 'linear',
                    position: 'left',
                    beginAtZero: true,
                    suggestedMax: 100,
                    grid: {
                        color: GRID_COLOR,
                    },
                    ticks: axisTickStyle(),
                    title: {
                        display: true,
                        text: `Temp (°${tempUnit.toUpperCase()}) / Humidity (%)`,
                        color: '#94a3b8',
                        font: { family: 'Inter, sans-serif', size: 11 },
                    },
                },
                y1: {
                    type: 'linear',
                    position: 'right',
                    beginAtZero: true,
                    suggestedMax: series.gasUnit === 'mv' ? 1000 : 300,
                    grid: {
                        drawOnChartArea: false,
                    },
                    ticks: axisTickStyle(),
                    title: {
                        display: true,
                        text: gasLabel,
                        color: '#94a3b8',
                        font: { family: 'Inter, sans-serif', size: 11 },
                    },
                },
            },
        },
    });
}

export function updateTrendChart(chart, series, tempUnit = 'c') {
    const gasLabel = series.gasUnit === 'mv' ? 'MQ-135 (mV)' : 'Gas Index';
    chart.data.labels = Array.from(series.labels || []);
    chart.options.plugins.tooltip.callbacks.title = (items) => {
        if (!items?.length) {
            return '';
        }
        return (Array.from(series.timestamps || [])[items[0].dataIndex]) || items[0].label;
    };
    chart.data.datasets[0].label = `Temperature (°${tempUnit.toUpperCase()})`;
    chart.data.datasets[0].data = Array.from(series.temperatures || []);
    chart.data.datasets[1].data = Array.from(series.humidities || []);
    chart.data.datasets[2].label = gasLabel;
    chart.data.datasets[2].data = Array.from(series.gas || []);
    chart.options.scales.y1.title.text = gasLabel;
    chart.options.scales.y1.suggestedMax = series.gasUnit === 'mv' ? 1000 : 300;
    chart.update('none');
}
