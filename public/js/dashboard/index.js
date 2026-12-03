document.addEventListener("DOMContentLoaded", function () {
  const canvas = document.getElementById("dfVentasChart");

  if (!canvas || typeof Chart === "undefined") {
    return;
  }

  let dias = [];
  let montos = [];

  try {
    dias = JSON.parse(canvas.dataset.dias || "[]");
    montos = JSON.parse(canvas.dataset.montos || "[]");
  } catch (error) {
    console.error("Error al analizar los datos del gráfico:", error);
    return;
  }

  new Chart(canvas, {
    type: "line",
    data: {
      labels: dias,
      datasets: [
        {
          label: "Ventas (S/)",
          data: montos,
          borderColor: "#ff254b",
          backgroundColor: "rgba(255, 37, 75, 0.09)",
          fill: true,
          tension: 0.35,
          pointRadius: 4,
          pointHoverRadius: 7,
          pointHitRadius: 25,
          pointBackgroundColor: "#ff254b",
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: {
        mode: "index",
        intersect: false,
      },
      plugins: {
        legend: {
          display: false,
        },
        tooltip: {
          enabled: true,
          backgroundColor: "#232036",
          padding: 10,
          displayColors: false,
          callbacks: {
            label: function (contexto) {
              return (
                "Total: S/ " +
                Number(contexto.parsed.y).toLocaleString("es-PE", {
                  minimumFractionDigits: 2,
                  maximumFractionDigits: 2,
                })
              );
            },
          },
        },
      },
      scales: {
        y: {
          beginAtZero: true,
          grid: {
            color: "#f0edf2",
          },
        },
        x: {
          grid: {
            display: false,
          },
        },
      },
    },
  });
});
