import Chart from 'chart.js/auto';
import { axisTickStyle, baseChartOptions, GRID_COLOR } from './theme';

export function createDailyTrendChart(canvas, daily, selectedMetrics = ['temperature', 'humidity', 'gas_index'], tempUnit = 'c') {
    const gasLabel = daily.gasUnit === 'mv' ? 'MQ-135 (mV)' : 'Gas Index';
    const datasets = [];

    if (selectedMetrics.includes('temperature')) {
        datasets.push({
            type: 'line',
            label: `Temperature (°${tempUnit.toUpperCase()})`,
            data: daily.temperatures || [],
            borderColor: '#14b8a6',
            backgroundColor: '#14b8a6',
            borderWidth: 2,
            tension: 0.35,
            pointRadius: 2,
            pointHoverRadius: 4,
            yAxisID: 'y',
        });
    }

    if (selectedMetrics.includes('humidity')) {
        datasets.push({
            type: 'line',
            label: 'Humidity (%)',
            data: daily.humidities || [],
            borderColor: '#cbd5e1',
            backgroundColor: '#cbd5e1',
            borderWidth: 2,
            tension: 0.35,
            pointRadius: 2,
            pointHoverRadius: 4,
            yAxisID: 'y',
        });
    }

    if (selectedMetrics.includes('gas_index')) {
        datasets.push({
            type: 'bar',
            label: gasLabel,
            data: daily.gas || [],
            borderColor: '#64748b',
            backgroundColor: 'rgba(148, 163, 184, 0.16)',
            borderWidth: 1,
            borderRadius: 4,
            yAxisID: 'y1',
        });
    }

    const showLeft = selectedMetrics.includes('temperature') || selectedMetrics.includes('humidity');
    const showRight = selectedMetrics.includes('gas_index');

    return new Chart(canvas, {
        type: 'bar',
        data: {
            labels: daily.labels || [],
            datasets,
        },
        options: {
            ...baseChartOptions(),
            scales: {
                x: {
                    grid: {
                        color: GRID_COLOR,
                    },
                    ticks: {
                        ...axisTickStyle(),
                        maxTicksLimit: 7,
                    },
                },
                y: {
                    display: showLeft,
                    type: 'linear',
                    position: 'left',
                    beginAtZero: true,
                    suggestedMax: 100,
                    grid: {
                        color: GRID_COLOR,
                    },
                    ticks: axisTickStyle(),
                },
                y1: {
                    display: showRight,
                    type: 'linear',
                    position: 'right',
                    beginAtZero: true,
                    suggestedMax: daily.gasUnit === 'mv' ? 1000 : 300,
                    grid: {
                        drawOnChartArea: !showLeft,
                        color: GRID_COLOR,
                    },
                    ticks: axisTickStyle(),
                    title: {
                        display: showRight,
                        text: gasLabel,
                        color: '#94a3b8',
                        font: { family: 'Inter, sans-serif', size: 11 },
                    },
                },
            },
        },
    });
}
