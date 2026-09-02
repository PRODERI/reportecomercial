import { Chart, registerables } from 'chart.js';

Chart.register(...registerables);

// Expuesto globalmente porque los gráficos se inicializan desde bloques
// @script de Livewire (por componente, a prueba de wire:navigate), no
// desde módulos ES importados individualmente por cada vista Blade.
window.Chart = Chart;
