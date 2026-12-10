/**
 * Gráficos de los reportes de Afiliación (Afiliados y Asociados). Expuestos en
 * window.reportes porque se arman desde bloques @script de Livewire.
 *
 * Cada vista guarda sus instancias en un objeto propio (`graficos`) y vuelve a
 * llamar a estas funciones cuando llegan datos nuevos: cada una destruye la
 * instancia anterior del mismo canvas antes de crear la nueva.
 */
const AZUL = '#1e3a5f';
const DORADO = '#d4a017';
const GRIS = '#94a3b8';

const crear = (graficos, id, config) => {
    if (graficos[id]) {
        graficos[id].destroy();
        delete graficos[id];
    }

    const canvas = document.getElementById(id);
    if (canvas) graficos[id] = new window.Chart(canvas, config);
};

window.reportes = {
    colores: { AZUL, DORADO, GRIS },

    /** filas: [{ etiqueta, valor }]. `horizontal` para rankings con etiquetas largas. */
    barras(graficos, id, filas, { etiqueta = 'Total', color = AZUL, horizontal = false, formato = window.chartLabels.numero } = {}) {
        const max = Math.max(1, ...filas.map((f) => f.valor));
        const etiquetas = horizontal ? window.chartLabels.barraHorizontal(formato) : window.chartLabels.barraVertical(formato);

        crear(graficos, id, {
            type: 'bar',
            data: {
                labels: filas.map((f) => f.etiqueta),
                datasets: [{ label: etiqueta, data: filas.map((f) => f.valor), backgroundColor: color, datalabels: etiquetas }],
            },
            options: {
                indexAxis: horizontal ? 'y' : 'x',
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                layout: { padding: horizontal ? { right: 50 } : { top: 18 } },
                scales: horizontal ? { x: { suggestedMax: max * 1.15 } } : { y: { suggestedMax: max * 1.15 } },
            },
        });
    },

    /**
     * Barras por mes con el mes pico en dorado y el promedio punteado.
     * `linea` agrega una serie en el eje derecho, p. ej. { clave: 'ingresos', etiqueta: 'Ingresos', formato: moneda }.
     */
    tendencia(graficos, id, filas, { etiqueta = 'Total', linea = null } = {}) {
        const max = Math.max(0, ...filas.map((f) => f.valor));
        const promedio = filas.length ? filas.reduce((s, f) => s + f.valor, 0) / filas.length : 0;

        const datasets = [
            {
                type: 'bar',
                label: etiqueta,
                data: filas.map((f) => f.valor),
                backgroundColor: filas.map((f) => (f.valor === max && max > 0 ? DORADO : AZUL)),
                datalabels: window.chartLabels.barraVertical(window.chartLabels.numero),
                yAxisID: 'y',
                order: 2,
            },
            {
                type: 'line',
                label: 'Promedio mensual',
                data: filas.map(() => Math.round(promedio * 10) / 10),
                borderColor: GRIS,
                borderDash: [6, 4],
                pointRadius: 0,
                yAxisID: 'y',
                order: 1,
            },
        ];

        const scales = { y: { beginAtZero: true, suggestedMax: max * 1.15 } };

        if (linea) {
            datasets.push({
                type: 'line',
                label: linea.etiqueta,
                data: filas.map((f) => f[linea.clave]),
                borderColor: '#0f766e',
                backgroundColor: '#0f766e',
                tension: 0.3,
                yAxisID: 'y1',
                order: 0,
            });
            scales.y1 = {
                position: 'right',
                beginAtZero: true,
                grid: { drawOnChartArea: false },
                ticks: { callback: (v) => linea.formato(v) },
            };
        }

        crear(graficos, id, {
            type: 'bar',
            data: { labels: filas.map((f) => f.etiqueta), datasets },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                layout: { padding: { top: 18 } },
                scales,
                plugins: linea ? {
                    tooltip: {
                        callbacks: {
                            label: (ctx) => ctx.dataset.yAxisID === 'y1'
                                ? `${ctx.dataset.label}: ${linea.formato(ctx.raw)}`
                                : `${ctx.dataset.label}: ${window.chartLabels.numero(ctx.raw)}`,
                        },
                    },
                } : {},
            },
        });
    },
};
