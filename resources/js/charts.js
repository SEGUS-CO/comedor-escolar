// Dashboard charts (Chart.js from npm, loaded only on pages that have a chart).
window.renderBarChart = async function (canvas, labels, values, label) {
    const { Chart, BarController, BarElement, CategoryScale, LinearScale, Tooltip } = await import('chart.js');
    Chart.register(BarController, BarElement, CategoryScale, LinearScale, Tooltip);
    // The school's color (CSS variable written by the layout), as "r g b".
    const brand = getComputedStyle(document.documentElement).getPropertyValue('--brand-600').trim() || '5 150 105';
    return new Chart(canvas, {
        type: 'bar',
        data: { labels, datasets: [{ label, data: values, backgroundColor: `rgb(${brand})`, borderRadius: 6 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
                   scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } },
    });
};
