import flatpickr from 'flatpickr';
import 'flatpickr/dist/flatpickr.min.css';

const DEFAULT_OPTIONS = {
    dateFormat: 'Y-m-d',
    altInput: true,
    // Explicit day + month name reduces “Jan 1 of the year” mistakes.
    altFormat: 'd M Y',
    // Allow typing; Haiti IDs commonly use DD/MM/YYYY.
    allowInput: true,
    disableMobile: true,
    // Month + year dropdowns so users must choose month, not only year.
    monthSelectorType: 'dropdowns',
    animate: true,
    clickOpens: true,
    static: false,
};

const TEXT_PARSE_FORMATS = [
    'd M Y',
    'd F Y',
    'j M Y',
    'j F Y',
    'M j, Y',
    'F j, Y',
    'M d, Y',
    'F d, Y',
    'Y-m-d',
];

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

function looksLikeYearOnly(raw) {
    return /^\d{4}$/.test(String(raw || '').trim());
}

function toLocalYmd(date) {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');

    return `${y}-${m}-${d}`;
}

/**
 * Haiti / most of the world uses DD/MM/YYYY on IDs.
 * Prefer DMY when ambiguous (e.g. 01/04/2020 = 1 April, not Jan 4).
 */
function parseNumericDate(raw) {
    const match = String(raw || '').trim().match(/^(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{4})$/);
    if (! match) {
        return null;
    }

    const first = Number(match[1]);
    const second = Number(match[2]);
    const year = Number(match[3]);

    let day;
    let month;

    if (first > 12 && second <= 12) {
        day = first;
        month = second;
    } else if (second > 12 && first <= 12) {
        month = first;
        day = second;
    } else {
        // Ambiguous — prefer day/month/year for Haiti enrollment docs.
        day = first;
        month = second;
    }

    if (month < 1 || month > 12 || day < 1 || day > 31 || year < 1900) {
        return null;
    }

    const date = new Date(year, month - 1, day);
    if (date.getFullYear() !== year || date.getMonth() !== month - 1 || date.getDate() !== day) {
        return null;
    }

    return date;
}

function parseTextDate(raw) {
    const value = String(raw || '').trim();
    for (const format of TEXT_PARSE_FORMATS) {
        const parsed = flatpickr.parseDate(value, format);
        if (! parsed) {
            continue;
        }
        // Guard against Flatpickr loosely matching numeric strings as text formats.
        if (/^\d{1,2}[/\-.]\d{1,2}[/\-.]\d{4}$/.test(value)) {
            continue;
        }
        return parsed;
    }

    return null;
}

function parseFlexibleDate(raw) {
    const value = String(raw || '').trim();
    if (! value || looksLikeYearOnly(value)) {
        return null;
    }

    return parseNumericDate(value) || parseTextDate(value);
}

/**
 * Flatpickr altInput shows a friendly date while the real named input should
 * hold Y-m-d. Sync on blur/close/submit so Laravel receives the real value.
 */
function syncFlatpickrValue(instance) {
    if (! instance?.input) {
        return;
    }

    if (instance.selectedDates?.length) {
        instance.input.value = toLocalYmd(instance.selectedDates[0]);

        return;
    }

    const raw = String(instance.altInput?.value || instance.input.value || '').trim();
    if (! raw) {
        instance.input.value = '';

        return;
    }

    const parsed = parseFlexibleDate(raw);
    if (! parsed) {
        // Leave typed text alone so HTML5/Laravel can surface a clear error.
        return;
    }

    instance.setDate(parsed, false);
    instance.input.value = toLocalYmd(parsed);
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
    const isDobField = name.includes('date_of_birth');

    options.onChange = (_selectedDates, _dateStr, instance) => {
        if (instance.selectedDates?.length) {
            instance.input.value = toLocalYmd(instance.selectedDates[0]);
        }
        instance.input.dispatchEvent(new Event('input', { bubbles: true }));
        instance.input.dispatchEvent(new Event('change', { bubbles: true }));
    };

    options.onClose = (_selectedDates, _dateStr, instance) => {
        syncFlatpickrValue(instance);
        instance.input.dispatchEvent(new Event('input', { bubbles: true }));
        instance.input.dispatchEvent(new Event('change', { bubbles: true }));
    };

    options.onOpen = (_selectedDates, _dateStr, instance) => {
        // Jump the calendar VIEW only — never auto-select Jan 1.
        if (isDobField && ! instance.selectedDates.length && ! instance.input.value) {
            instance.jumpToDate(new Date(new Date().getFullYear() - 30, 0, 1), false);
        }
    };

    options.parseDate = (datestr) => parseFlexibleDate(datestr) || undefined;
    options.formatDate = (date, format) => {
        if (format === 'Y-m-d') {
            return toLocalYmd(date);
        }

        return flatpickr.formatDate(date, format);
    };

    options.onReady = (_selectedDates, _dateStr, instance) => {
        const placeholder = instance.input.getAttribute('placeholder') || 'e.g. 30/09/1968';

        if (instance.altInput) {
            instance.altInput.classList.add('hero-date-input-display');
            instance.altInput.style.cursor = 'pointer';
            instance.altInput.setAttribute('inputmode', 'numeric');
            instance.altInput.setAttribute('placeholder', placeholder);

            // Browser skips required checks on Flatpickr's hidden original input.
            if (instance.input.hasAttribute('required')) {
                instance.altInput.setAttribute('required', 'required');
                instance.input.removeAttribute('required');
            }

            instance.altInput.addEventListener('blur', () => syncFlatpickrValue(instance));
        } else if (! input.getAttribute('placeholder') || input.getAttribute('placeholder') === 'Select date') {
            input.setAttribute('placeholder', placeholder);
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
