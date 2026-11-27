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

window.bindHeroDateInput = bindHeroDateInput;
window.initHeroDatePickers = initHeroDatePickers;

document.addEventListener('DOMContentLoaded', () => initHeroDatePickers());
document.addEventListener('alpine:initialized', () => {
    queueMicrotask(() => initHeroDatePickers());
});
