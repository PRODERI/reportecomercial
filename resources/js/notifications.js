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

// El progreso de "Actualizar datos" ya no usa un modal (bloqueaba la app):
// lo muestra el aviso superior App\Livewire\Dashboard\RefreshStatus.
document.addEventListener('livewire:init', () => {
    Livewire.on('notify', ({ type = 'info', message }) => {
        toast.fire({ icon: type, title: message });
    });
});
