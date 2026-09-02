import Swal from 'sweetalert2';
import 'sweetalert2/dist/sweetalert2.min.css';

/**
 * Notificaciones globales del dashboard vía SweetAlert2, disparadas desde
 * PHP con `$this->dispatch('notify', type: 'success', message: '...')`.
 * Se registra una sola vez en 'livewire:init' (el runtime de Livewire
 * persiste entre saltos de wire:navigate, así que no hace falta
 * re-registrar el listener en cada componente).
 */
const toast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 4000,
    timerProgressBar: true,
});

let loadingInterval = null;

document.addEventListener('livewire:init', () => {
    // Modal persistente con contador mientras corre un refresh en
    // background (ver RefreshButton::refresh()). Se cierra solo al recibir
    // el 'notify' de resultado — nunca por timeout, porque no sabemos de
    // antemano cuánto van a tardar las 3 fuentes.
    Livewire.on('loading-start', ({ message }) => {
        let seconds = 0;

        Swal.fire({
            title: message || 'Actualizando datos…',
            html: 'Tiempo transcurrido: <b>0s</b>',
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: () => {
                Swal.showLoading();
                loadingInterval = setInterval(() => {
                    seconds++;
                    const contador = Swal.getHtmlContainer()?.querySelector('b');
                    if (contador) contador.textContent = `${seconds}s`;
                }, 1000);
            },
            willClose: () => {
                clearInterval(loadingInterval);
                loadingInterval = null;
            },
        });
    });

    Livewire.on('notify', ({ type = 'info', message }) => {
        if (Swal.isVisible()) {
            Swal.close();
        }

        toast.fire({ icon: type, title: message });
    });
});
