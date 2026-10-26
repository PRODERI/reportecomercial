import { Chart } from 'chart.js';
import { ChoroplethController, GeoFeature, ColorScale, ProjectionScale } from 'chartjs-chart-geo';
import * as topojson from 'topojson-client';
import countriesIso from 'i18n-iso-countries';
import world from 'world-atlas/countries-110m.json';

Chart.register(ChoroplethController, GeoFeature, ColorScale, ProjectionScale);

// Sin la Antártida (id ISO 010): ocupa casi un quinto de la altura del mapa y no aporta visitantes.
const paises = topojson.feature(world, world.objects.countries).features
    .filter((f) => String(f.id).padStart(3, '0') !== '010');

// Blanco-rosado → rojo institucional de GA4 (mismo color de las barras de Top Páginas).
const interpolar = (t) => {
    const inicio = [254, 226, 226];
    const fin = [198, 40, 40];
    const c = inicio.map((v, i) => Math.round(v + (fin[i] - v) * t));
    return `rgb(${c[0]}, ${c[1]}, ${c[2]})`;
};

/**
 * Mapa del mundo coloreado por país.
 *
 * `datos`: [{ id: 'CO', pais: 'Colombia', valor: 1100 }] con `id` ISO alfa-2 (lo que entrega
 * GA4 en `countryId`). El mapa de world-atlas identifica los países por su código numérico
 * ISO 3166, de ahí la conversión. El color usa la raíz cuadrada del valor: con un país
 * dominante (Colombia) una escala lineal dejaría al resto casi en blanco.
 */
export function crearMapaMundial(canvas, datos, etiqueta) {
    const porNumerico = new Map();

    for (const d of datos) {
        const numerico = countriesIso.alpha2ToNumeric(d.id);
        if (numerico) porNumerico.set(String(numerico).padStart(3, '0'), d);
    }

    return new Chart(canvas, {
        type: 'choropleth',
        data: {
            labels: paises.map((f) => f.properties.name),
            datasets: [{
                label: etiqueta,
                outline: paises,
                data: paises.map((f) => {
                    const d = porNumerico.get(String(f.id).padStart(3, '0'));
                    return { feature: f, value: d ? Math.sqrt(d.valor) : 0, real: d ? d.valor : 0, pais: d ? d.pais : f.properties.name };
                }),
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            showOutline: true,
            showGraticule: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (ctx) => `${ctx.raw.pais}: ${new Intl.NumberFormat('es-CO').format(ctx.raw.real)} ${etiqueta.toLowerCase()}`,
                    },
                },
            },
            scales: {
                projection: { axis: 'x', projection: 'naturalEarth1' },
                color: {
                    axis: 'x',
                    interpolate: interpolar,
                    missing: '#f1f5f9',
                    // El color usa la raíz cuadrada del valor: la leyenda la deshace para mostrar cifras reales.
                    ticks: { callback: (v) => new Intl.NumberFormat('es-CO').format(Math.round(v * v)) },
                },
            },
        },
    });
}
