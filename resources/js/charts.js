import Chart from "chart.js/auto";
Chart.defaults.color = "#aab4ce";
Chart.defaults.borderColor = "#ffffff12";
document.querySelectorAll("[data-chart]").forEach((canvas) => {
    const data = JSON.parse(canvas.dataset.chart);
    new Chart(canvas, {
        type: canvas.dataset.type,
        data: {
            labels: Object.keys(data),
            datasets: [
                {
                    label: canvas.title,
                    data: Object.values(data),
                    backgroundColor: "#8b5cf685",
                    borderColor: "#a784ff",
                    tension: 0.35,
                    fill: true,
                    borderRadius: 7,
                },
            ],
        },
        options: {
            maintainAspectRatio: false,
            animation: matchMedia("(prefers-reduced-motion: reduce)").matches
                ? false
                : { duration: 900 },
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true } },
        },
    });
});
