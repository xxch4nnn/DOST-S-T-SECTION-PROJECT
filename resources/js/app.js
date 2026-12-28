import './bootstrap';
import '@phosphor-icons/web/regular';
import Swal from 'sweetalert2';
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import { ScholarsPage } from './scholars/index.js';

// Make it globally available for ad-hoc JS usage if needed
window.Swal = Swal;

/**
 * Lazily boots the dashboard search bar (resources/js/file-search/index.js).
 *
 * The module is only downloaded when the `dashboard.file-search` component
 * actually mounts, so pages that never show the search bar pay nothing for it.
 * The `destroyed` flag covers the case where Livewire removes the component
 * before the dynamic import finishes resolving.
 *
 * @param {object} component - The Livewire JS component instance.
 * @param {(callback: () => void) => void} cleanup - Livewire's cleanup registrar.
 * @returns {void}
 */
function bootFileSearch(component, cleanup) {
    let destroyed = false;

    cleanup(() => {
        destroyed = true;
        component.el?.__fileSearch?.destroy();
    });

    import('./file-search/index.js')
        .then(({ FileSearch }) => {
            if (destroyed) {
                return;
            }

            const searchBar = new FileSearch(component.el, component);
            component.el.__fileSearch = searchBar;
            searchBar.boot();
        })
        .catch((error) => {
            console.error('[FileSearch] Failed to load resources/js/file-search/index.js:', error);
        });
}

document.addEventListener('livewire:init', () => {
    Livewire.hook('component.init', ({ component, cleanup }) => {
        // Dashboard search bar (Volt view: livewire/dashboard/file-search).
        // The data-component check keeps this working if Livewire ever reports
        // a different component name for the Volt view.
        if (component.name === 'dashboard.file-search' || component.el?.dataset?.component === 'file-search') {
            bootFileSearch(component, cleanup);
            return;
        }

        // Livewire 4 resolves `App\Livewire\Scholars\Index` (route component
        // class) to the component name `scholars` (the folder's Index file).
        if (component.name !== 'scholars') return;
        if (component.el.__scholarsPage) return;

        const page = new ScholarsPage(component.el, component);
        component.el.__scholarsPage = page;
        page.boot();
        cleanup(() => page.destroy());
    });
});

Livewire.start();

// Configure SweetAlert2 to match DOSTorage Bootstrap 5 theme perfectly
const swalBootstrapTheme = Swal.mixin({
    customClass: {
        confirmButton: 'btn btn-danger px-4 py-2',
        cancelButton: 'btn btn-outline-secondary px-4 py-2 ms-3',
        popup: 'rounded-4 shadow-sm border-0' // Modern rounded corners
    },
    buttonsStyling: false // Let Bootstrap 5 handle the button styling completely
});

window.swalBootstrap = swalBootstrapTheme;

// Global listener for Livewire dispatch events
window.addEventListener('swal:confirm', (event) => {
    // In Livewire v3, event.detail can sometimes be an array if dispatched with positional arguments
    const data = event.detail[0] || event.detail;

    swalBootstrapTheme.fire({
        title: data.title || 'Are you sure?',
        text: data.text || "You won't be able to revert this!",
        icon: data.icon || 'warning',
        showCancelButton: true,
        confirmButtonText: data.confirmText || 'Yes, proceed',
        cancelButtonText: data.cancelText || 'Cancel'
    }).then((result) => {
        if (result.isConfirmed && data.action) {
            // Dispatch an event back to the Livewire component that requested it
            Livewire.dispatch(data.action, { id: data.id });
        }
    });
});
