import './overlays.js';
import { closeDropdown } from './dropdowns.js';
import { initShowcase } from './showcase.js';

if (document.querySelector('meta[name="csrf-token"]')) {
    window.addEventListener('pagehide', (event) => {
        if (event.persisted) document.documentElement.hidden = true;
    });
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) window.location.reload();
    });
}

let currentToast;
let dismissTimer;
let announceTimer;

export function showToast(kind, message) {
    const error = kind === 'error';
    clearTimeout(dismissTimer);
    clearTimeout(announceTimer);
    currentToast?.remove();

    const template = document.getElementById('toast-template');
    const toast = template.content.firstElementChild.cloneNode(true);
    const title = error ? 'Terjadi kesalahan' : 'Berhasil';
    toast.classList.add(error ? 'tone-danger' : 'tone-success');
    toast.querySelector('[data-toast-title]').textContent = title;
    toast.querySelector('[data-toast-message]').textContent = message;
    toast.setAttribute('aria-hidden', 'true');
    template.before(toast);
    currentToast = toast;

    const status = document.getElementById('toast-status');
    const alert = document.getElementById('toast-alert');
    status.textContent = '';
    alert.textContent = '';
    announceTimer = setTimeout(() => {
        (error ? alert : status).textContent = title + '. ' + message;
    }, 50);
    dismissTimer = setTimeout(() => {
        toast.remove();
        status.textContent = '';
        alert.textContent = '';
    }, 7000);
}

document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-toast]');
    if (!trigger) return;

    const dropdown = trigger.closest('details[data-dropdown]');
    if (dropdown) closeDropdown(dropdown, true);
    showToast(trigger.dataset.toast, trigger.dataset.message);
});

const sidebar = document.querySelector('#desktop-sidebar .module-navigation');
if (sidebar) {
    const positionTooltip = (event) => {
        const item = event.target.closest('.module-link');
        if (!item) return;
        const rect = item.getBoundingClientRect();
        item.nextElementSibling.style.top = (rect.top + rect.height / 2) + 'px';
    };

    sidebar.addEventListener('pointerover', positionTooltip);
    sidebar.addEventListener('focusin', positionTooltip);
    sidebar.addEventListener('scroll', () => {
        const current = sidebar.querySelector('.module-link:focus-visible, .module-link:hover');
        if (current) positionTooltip({ target: current });
    });
}

initShowcase(showToast);

function setKpiTooltip(info, open) {
    info.querySelector('button').setAttribute('aria-expanded', String(open));
    info.querySelector('.kpi-tooltip').hidden = !open;
    if (!open) delete info.dataset.pinned;
}

document.addEventListener('pointerover', (event) => {
    const info = event.target.closest('[data-kpi-info]');
    if (event.pointerType === 'mouse' && info && !info.contains(event.relatedTarget)) setKpiTooltip(info, true);
});

document.addEventListener('pointerout', (event) => {
    const info = event.target.closest('[data-kpi-info]');
    if (info && !info.contains(event.relatedTarget) && !info.dataset.pinned
        && !info.querySelector(':focus-visible')) setKpiTooltip(info, false);
});

document.addEventListener('focusin', (event) => {
    const info = event.target.closest('[data-kpi-info]');
    if (info && event.target.matches(':focus-visible')) setKpiTooltip(info, true);
});

document.addEventListener('focusout', (event) => {
    const info = event.target.closest('[data-kpi-info]');
    if (info) setKpiTooltip(info, false);
});

document.addEventListener('click', (event) => {
    const button = event.target.closest('button.kpi-icon');
    const info = event.target.closest('[data-kpi-info]');
    for (const other of document.querySelectorAll('[data-kpi-info]:has(button[aria-expanded="true"])')) {
        if (other !== info) setKpiTooltip(other, false);
    }
    if (button && info) {
        const open = !info.dataset.pinned;
        setKpiTooltip(info, open);
        if (open) info.dataset.pinned = 'true';
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape' || event.defaultPrevented) return;
    for (const info of document.querySelectorAll('[data-kpi-info]:has(button[aria-expanded="true"])')) {
        setKpiTooltip(info, false);
    }
});
