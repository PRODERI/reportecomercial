/**
 * Formateadores de datalabels reutilizados por los gráficos de barra del
 * dashboard (ver mockups aprobados: cada barra muestra su valor encima).
 * Expuestos en window.chartLabels porque los charts se arman desde
 * bloques @script de Livewire, no desde módulos ES por vista.
 */
window.chartLabels = {
    moneda: (valor) => '$' + Number(valor ?? 0).toLocaleString('es-CO', { maximumFractionDigits: 0 }),
    numero: (valor) => Number(valor ?? 0).toLocaleString('es-CO', { maximumFractionDigits: 0 }),

    /** Config lista para pegar en `plugins.datalabels` de un dataset de barras verticales. */
    barraVertical(formatter) {
        return { display: true, anchor: 'end', align: 'end', formatter, font: { size: 10 } };
    },

    /** Config lista para pegar en `plugins.datalabels` de un dataset de barras horizontales (indexAxis: 'y'). */
    barraHorizontal(formatter) {
        return { display: true, anchor: 'end', align: 'end', formatter, font: { size: 10 } };
    },
};
