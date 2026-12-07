import flatpickr from 'flatpickr';
import 'flatpickr/dist/flatpickr.min.css';

const DEFAULT_OPTIONS = {
    dateFormat: 'Y-m-d',
    altInput: true,
    altFormat: 'M j, Y',
    // Allow typing YYYY-MM-DD if the calendar UI fails (reported by HR on macOS/Chrome).
    allowInput: true,
    disableMobile: true,
    // Static month label + arrows — avoids native OS <select> styling.
    monthSelectorType: 'static',
    animate: true,
    clickOpens: true,
    static: false,
};

function parseDateAttr(value) {
    if (! value) {
        return null;
    }

    if (value === 'today') {
        return new Date();
    }

    const parsed = flatpickr.parseDate(value, 'Y-m-d');

    return parsed ?? value;
}

function isAlpineBound(input) {
    return input.dataset.alpineDate === '1'
        || input.hasAttribute('x-model')
        || input.hasAttribute('x-model.lazy')
        || Boolean(input._x_model);
}

/**
 * Flatpickr altInput shows a friendly date while the real named input should
 * hold Y-m-d. Without an explicit sync, the visible field can look filled and
 * the form still posts an empty date_of_birth (Laravel: "required").
 */
function syncFlatpickrValue(instance) {
    if (! instance?.input) {
        return;
    }

    if (instance.selectedDates?.length) {
        instance.input.value = instance.formatDate(instance.selectedDates[0], instance.config.dateFormat || 'Y-m-d');

        return;
    }

    const raw = String(instance.altInput?.value || instance.input.value || '').trim();
    if (! raw) {
        instance.input.value = '';

        return;
    }

    const formats = [
        instance.config.altFormat,
        instance.config.dateFormat || 'Y-m-d',
        'Y-m-d',
        'm/d/Y',
        'd/m/Y',
        'M j, Y',
        'F j, Y',
    ].filter(Boolean);

    let parsed = null;
    for (const format of formats) {
        parsed = flatpickr.parseDate(raw, format);
        if (parsed) {
            break;
        }
    }

    if (! parsed) {
        // Leave typed text alone so HTML5/Laravel can surface a clear error.
        return;
    }

    instance.setDate(parsed, false);
    instance.input.value = instance.formatDate(parsed, instance.config.dateFormat || 'Y-m-d');
}

function buildOptions(input) {
    const options = {
        ...DEFAULT_OPTIONS,
        appendTo: document.body,
    };

    // Alpine x-model + flatpickr altInput fight over the DOM; keep a single input.
    if (isAlpineBound(input)) {
        options.altInput = false;
    }

    if (input.dataset.minDate) {
        options.minDate = parseDateAttr(input.dataset.minDate);
    }

    if (input.dataset.maxDate) {
        options.maxDate = parseDateAttr(input.dataset.maxDate);
    }

    if (input.dataset.defaultDate) {
        options.defaultDate = parseDateAttr(input.dataset.defaultDate);
    }

    const name = input.getAttribute('name') || input.name || '';
    const isDobField = input.dataset.maxDate === 'today' || name.includes('date_of_birth');

    options.onChange = (_selectedDates, dateStr, instance) => {
        instance.input.value = dateStr;
        instance.input.dispatchEvent(new Event('input', { bubbles: true }));
        instance.input.dispatchEvent(new Event('change', { bubbles: true }));
    };

    options.onClose = (_selectedDates, _dateStr, instance) => {
        syncFlatpickrValue(instance);
        instance.input.dispatchEvent(new Event('input', { bubbles: true }));
        instance.input.dispatchEvent(new Event('change', { bubbles: true }));
    };

    options.onOpen = (_selectedDates, _dateStr, instance) => {
        if (isDobField && ! instance.input.value) {
            instance.jumpToDate(new Date(new Date().getFullYear() - 30, 0, 1), true);
        }
    };

    options.onReady = (_selectedDates, _dateStr, instance) => {
        if (instance.altInput) {
            instance.altInput.classList.add('hero-date-input-display');
            instance.altInput.style.cursor = 'pointer';
            instance.altInput.setAttribute('inputmode', 'numeric');
            instance.altInput.setAttribute('placeholder', instance.input.getAttribute('placeholder') || 'Select date');

            // Browser skips required checks on Flatpickr's hidden original input.
            if (instance.input.hasAttribute('required')) {
                instance.altInput.setAttribute('required', 'required');
                instance.input.removeAttribute('required');
            }

            instance.altInput.addEventListener('blur', () => syncFlatpickrValue(instance));
        }
        instance.input.setAttribute('data-hero-date-ready', '1');
        instance.input.style.cursor = 'pointer';
    };

    return options;
}

/** Bind a single input (preferred for Alpine x-for rows). */
export function bindHeroDateInput(input) {
    if (! (input instanceof HTMLInputElement)) {
        return null;
    }

    if (input._flatpickr) {
        return input._flatpickr;
    }

    if (! input.classList.contains('hero-date-input')) {
        input.classList.add('hero-date-input');
    }

    return flatpickr(input, buildOptions(input));
}

export function initHeroDatePickers(root = document) {
    const scope = root?.querySelectorAll ? root : document;

    scope.querySelectorAll('input.hero-date-input').forEach((input) => {
        bindHeroDateInput(input);
    });
}

function syncHeroDatePickersInForm(form) {
    if (! (form instanceof HTMLFormElement)) {
        return;
    }

    form.querySelectorAll('input.hero-date-input').forEach((input) => {
        if (input._flatpickr) {
            syncFlatpickrValue(input._flatpickr);
        }
    });
}

window.bindHeroDateInput = bindHeroDateInput;
window.initHeroDatePickers = initHeroDatePickers;
window.syncHeroDatePickersInForm = syncHeroDatePickersInForm;

document.addEventListener('DOMContentLoaded', () => initHeroDatePickers());
document.addEventListener('alpine:initialized', () => {
    queueMicrotask(() => initHeroDatePickers());
});

// Ensure named Y-m-d inputs are populated before Laravel validation sees the POST.
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (form instanceof HTMLFormElement) {
        syncHeroDatePickersInForm(form);
    }
}, true);
