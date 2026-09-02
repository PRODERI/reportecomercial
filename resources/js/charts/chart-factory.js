import { Chart, registerables } from 'chart.js';
import ChartDataLabels from 'chartjs-plugin-datalabels';

Chart.register(...registerables, ChartDataLabels);

// Apagado por defecto: se activa explícitamente por dataset (ver
// resources/js/charts/datalabels.js) solo en los gráficos de barra que lo
// necesitan, para no saturar líneas/doughnuts con números encima.
Chart.defaults.plugins.datalabels.display = false;

// Expuesto globalmente porque los gráficos se inicializan desde bloques
// @script de Livewire (por componente, a prueba de wire:navigate), no
// desde módulos ES importados individualmente por cada vista Blade.
window.Chart = Chart;
