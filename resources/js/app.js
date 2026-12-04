import './bootstrap';
import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';

window.Alpine = Alpine;
Alpine.start();

const canvas = document.querySelector('#volume-chart');
const chartData = window.clipypayChartData;

if (canvas && chartData) {
    new Chart(canvas, {
        type: 'line',
        data: {
            labels: chartData.labels,
            datasets: [
                {
                    label: 'Deposits',
                    data: chartData.deposits,
                    borderColor: '#00c781',
                    backgroundColor: 'rgba(0, 199, 129, 0.08)',
                    borderWidth: 2,
                    pointRadius: 0,
                    pointHoverRadius: 4,
                    fill: true,
                    tension: 0.36,
                },
                {
                    label: 'Payouts',
                    data: chartData.payouts,
                    borderColor: '#6684e8',
                    backgroundColor: 'rgba(102, 132, 232, 0.04)',
                    borderWidth: 1.7,
                    pointRadius: 0,
                    pointHoverRadius: 4,
                    fill: false,
                    tension: 0.36,
                },
            ],
        },
        options: {
            maintainAspectRatio: false,
            interaction: { intersect: false, mode: 'index' },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#111820',
                    borderColor: '#26332f',
                    borderWidth: 1,
                    titleColor: '#f1f5f3',
                    bodyColor: '#c4cec9',
                    padding: 10,
                    displayColors: true,
                    callbacks: {
                        label: (context) => ` ${context.dataset.label}: ${Number(context.parsed.y).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} USDT`,
                    },
                },
            },
            scales: {
                x: {
                    grid: { display: false },
                    border: { display: false },
                    ticks: { color: '#788780', maxTicksLimit: 8, maxRotation: 0, font: { size: 10 } },
                },
                y: {
                    beginAtZero: true,
                    grid: { color: 'rgba(154, 168, 162, 0.08)' },
                    border: { display: false, dash: [3, 5] },
                    ticks: {
                        color: '#788780',
                        maxTicksLimit: 5,
                        font: { size: 10 },
                        callback: (value) => Number(value).toLocaleString(),
                    },
                },
            },
        },
    });
}
