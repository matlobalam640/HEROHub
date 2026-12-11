import flatpickr from 'flatpickr';
import 'flatpickr/dist/flatpickr.min.css';

const DEFAULT_OPTIONS = {
    dateFormat: 'Y-m-d',
    altInput: true,
    altFormat: 'd M Y',
    allowInput: true,
    disableMobile: true,
    // Flatpickr expects singular "dropdown" (not "dropdowns") — otherwise the
    // month <select> is created empty and months are unselectable portal-wide.
    monthSelectorType: 'dropdown',
    animate: true,
    clickOpens: true,
    static: false,
    // Prefer under the field so the date input stays visible while picking.
    position: 'below',
};

/**
 * Flatpickr's built-in height math sums child offsetHeights and misses our
 * padded branded calendar, so "above" placement can cover the input. Always
 * park the popup under the field (and scroll it into view first).
 */
function positionCalendarBelowInput(instance, customPositionElement) {
    const calendar = instance?.calendarContainer;
    const positionElement = customPositionElement
        || instance?._positionElement
        || instance?.altInput
        || instance?.input;

    if (! calendar || ! positionElement) {
        return;
    }

    positionElement.scrollIntoView?.({ block: 'nearest', inline: 'nearest' });

    const inputBounds = positionElement.getBoundingClientRect();
    const gap = 8;
    const calendarHeight = Math.max(calendar.offsetHeight, 1);
    const calendarWidth = Math.max(calendar.offsetWidth, 1);
    const spaceBelow = window.innerHeight - inputBounds.bottom;

    if (spaceBelow < calendarHeight + gap + 12) {
        const scrollBy = calendarHeight + gap + 12 - spaceBelow;
        window.scrollBy(0, scrollBy);
    }

    const refreshed = positionElement.getBoundingClientRect();
    let top = window.pageYOffset + refreshed.bottom + gap;
    let left = window.pageXOffset + refreshed.left;
    const viewportRight = window.pageXOffset + document.documentElement.clientWidth;
    if (left + calendarWidth > viewportRight - 8) {
        left = Math.max(window.pageXOffset + 8, viewportRight - calendarWidth - 8);
    }

    calendar.classList.add('arrowTop');
    calendar.classList.remove('arrowBottom', 'arrowCenter', 'rightMost', 'centerMost');
    calendar.classList.add('arrowLeft');
    calendar.style.top = `${top}px`;
    calendar.style.left = `${left}px`;
    calendar.style.right = 'auto';
}

const MONTH_INDEX = {
    jan: 0, january: 0,
    feb: 1, february: 1,
    mar: 2, march: 2,
    apr: 3, april: 3,
    may: 4,
    jun: 5, june: 5,
    jul: 6, july: 6,
    aug: 7, august: 7,
    sep: 8, sept: 8, september: 8,
    oct: 9, october: 9,
    nov: 10, november: 10,
    dec: 11, december: 11,
};

function parseDateAttr(value) {
    if (! value) {
        return null;
    }

    if (value === 'today') {
        return new Date();
    }

    return parseIsoYmd(value) || value;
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

function isValidLocalDate(year, month, day) {
    if (month < 1 || month > 12 || day < 1 || day > 31 || year < 1900 || year > 2200) {
        return false;
    }

    const date = new Date(year, month - 1, day);

    return date.getFullYear() === year
        && date.getMonth() === month - 1
        && date.getDate() === day;
}

function makeLocalDate(year, month, day) {
    if (! isValidLocalDate(year, month, day)) {
        return null;
    }

    return new Date(year, month - 1, day);
}

/** Strict YYYY-MM-DD — never hand this to Flatpickr.parseDate (it misreads as d M Y). */
function parseIsoYmd(raw) {
    const match = String(raw || '').trim().match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (! match) {
        return null;
    }

    return makeLocalDate(Number(match[1]), Number(match[2]), Number(match[3]));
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
        day = first;
        month = second;
    }

    return makeLocalDate(year, month, day);
}

/** Custom month-name parser — Flatpickr.parseDate corrupts these too. */
function parseMonthNameDate(raw) {
    const value = String(raw || '').trim();
    if (! /[A-Za-z]/.test(value)) {
        return null;
    }

    // 30 Sep 1968 / 30 September 1968
    let match = value.match(/^(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})$/);
    if (match) {
        const month = MONTH_INDEX[match[2].toLowerCase()];
        if (month === undefined) {
            return null;
        }

        return makeLocalDate(Number(match[3]), month + 1, Number(match[1]));
    }

    // Sep 30, 1968 / September 30 1968
    match = value.match(/^([A-Za-z]+)\s+(\d{1,2}),?\s+(\d{4})$/);
    if (match) {
        const month = MONTH_INDEX[match[1].toLowerCase()];
        if (month === undefined) {
            return null;
        }

        return makeLocalDate(Number(match[3]), month + 1, Number(match[2]));
    }

    return null;
}

function parseFlexibleDate(raw) {
    const value = String(raw || '').trim();
    if (! value || looksLikeYearOnly(value)) {
        return null;
    }

    return parseIsoYmd(value) || parseNumericDate(value) || parseMonthNameDate(value);
}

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
        return;
    }

    instance.setDate(parsed, false);
    instance.input.value = toLocalYmd(parsed);
}

function buildOptions(input) {
    const options = {
        ...DEFAULT_OPTIONS,
        appendTo: document.body,
        position: positionCalendarBelowInput,
    };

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

    if (isDobField && ! options.minDate) {
        options.minDate = new Date(1900, 0, 1);
    }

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
        if (isDobField && ! instance.selectedDates.length && ! instance.input.value) {
            instance.jumpToDate(new Date(new Date().getFullYear() - 30, 0, 1), false);
        }

        // Keep the date field itself visible above the popup (never cover it).
        const reposition = () => positionCalendarBelowInput(instance);

        requestAnimationFrame(() => {
            reposition();
            requestAnimationFrame(reposition);
        });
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

        const initial = String(instance.input.value || '').trim();
        const initialDate = parseFlexibleDate(initial);
        if (initialDate) {
            instance.setDate(initialDate, false);
            instance.input.value = toLocalYmd(initialDate);
        }

        if (instance.altInput) {
            instance.altInput.classList.add('hero-date-input-display');
            instance.altInput.style.cursor = 'pointer';
            instance.altInput.setAttribute('inputmode', 'numeric');
            instance.altInput.setAttribute('placeholder', placeholder);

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

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (form instanceof HTMLFormElement) {
        syncHeroDatePickersInForm(form);
    }
}, true);
