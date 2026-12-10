import './charts/chart-factory';
import './charts/datalabels';
import './charts/reportes';
import './notifications';

// El mapa del mundo (países + librería de geometría) pesa bastante más que el resto de los
// gráficos: se carga bajo demanda, solo cuando una vista lo pide (Google Analytics → Ubicación).
window.cargarMapaMundial = () => import('./charts/geo-map');
