import Swal from 'sweetalert2';
import 'sweetalert2/dist/sweetalert2.min.css';

/**
 * Portal-themed confirmations (SweetAlert2).
 *
 * Forms / links with data-swal-confirm use the themed modal instead of window.confirm().
 * Optional: data-swal-title, data-swal-confirm-text, data-swal-cancel-text, data-swal-icon
 *
 * Programmatic: await window.heroConfirm({ title, text, confirmText, cancelText })
 */

const portalSwalDefaults = {
    icon: 'warning',
    showCancelButton: true,
    focusCancel: true,
    confirmButtonColor: '#141d35',
    cancelButtonColor: '#64748b',
    confirmButtonText: 'Yes, continue',
    cancelButtonText: 'Cancel',
    reverseButtons: true,
    background: '#ffffff',
    color: '#0f172a',
    customClass: {
        popup: 'hero-swal-popup',
        title: 'hero-swal-title',
        htmlContainer: 'hero-swal-text',
        actions: 'hero-swal-actions',
        confirmButton: 'hero-swal-confirm',
        cancelButton: 'hero-swal-cancel',
    },
    buttonsStyling: true,
};

async function heroConfirm(options = {}) {
    const {
        title = 'Please confirm',
        text = '',
        html = undefined,
        confirmText = portalSwalDefaults.confirmButtonText,
        cancelText = portalSwalDefaults.cancelButtonText,
        icon = portalSwalDefaults.icon,
    } = typeof options === 'string' ? { text: options } : options;

    const result = await Swal.fire({
        ...portalSwalDefaults,
        title,
        text: html ? undefined : text,
        html,
        icon,
        confirmButtonText: confirmText,
        cancelButtonText: cancelText,
    });

    return result.isConfirmed;
}

function readConfirmAttrs(el) {
    return {
        title: el.dataset.swalTitle || 'Please confirm',
        text: el.dataset.swalConfirm || '',
        confirmText: el.dataset.swalConfirmText || portalSwalDefaults.confirmButtonText,
        cancelText: el.dataset.swalCancelText || portalSwalDefaults.cancelButtonText,
        icon: el.dataset.swalIcon || portalSwalDefaults.icon,
    };
}

document.addEventListener(
    'submit',
    async (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        if (form.dataset.swalConfirmed === '1') {
            delete form.dataset.swalConfirmed;
            return;
        }

        const message = form.dataset.swalConfirm;
        if (!message) {
            return;
        }

        e.preventDefault();
        e.stopImmediatePropagation();

        const ok = await heroConfirm(readConfirmAttrs(form));
        if (ok) {
            form.dataset.swalConfirmed = '1';
            window.heroPageLoader?.show?.();
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.submit();
            }
        }
    },
    true,
);

document.addEventListener(
    'click',
    async (e) => {
        const trigger = e.target instanceof Element
            ? e.target.closest('a[data-swal-confirm]')
            : null;
        if (!trigger) {
            return;
        }

        e.preventDefault();
        e.stopImmediatePropagation();

        const ok = await heroConfirm(readConfirmAttrs(trigger));
        if (ok) {
            const href = trigger.getAttribute('href');
            if (href) {
                window.location.assign(href);
            }
        }
    },
    true,
);

window.Swal = Swal;
window.heroConfirm = heroConfirm;
