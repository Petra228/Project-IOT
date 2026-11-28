export function baseChartOptions() {
    return {
        responsive: true,
        maintainAspectRatio: false,
        animation: false,
        interaction: {
            mode: 'index',
            intersect: false,
        },
        plugins: {
            legend: {
                display: false,
            },
            tooltip: {
                backgroundColor: 'rgba(29, 38, 53, 0.94)',
                borderColor: '#3d4a5e',
                borderWidth: 1,
                titleColor: '#f1f5f9',
                bodyColor: '#cbd5e1',
                cornerRadius: 6,
                padding: 12,
                titleFont: {
                    family: 'Inter, system-ui, sans-serif',
                    size: 12,
                    weight: '600',
                },
                bodyFont: {
                    family: 'JetBrains Mono, ui-monospace, monospace',
                    size: 12,
                },
            },
        },
    };
}

export function axisTickStyle() {
    return {
        color: '#94a3b8',
        font: {
            family: 'JetBrains Mono, ui-monospace, monospace',
            size: 11,
        },
    };
}

export const GRID_COLOR = 'rgba(255, 255, 255, 0.06)';
