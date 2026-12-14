import { closeDropdown } from './dropdowns.js';

const dialogs = document.querySelectorAll('dialog[data-overlay]');
const dialogTriggers = new WeakMap();

export function openDialog(dialog, trigger) {
    if (!dialog || dialog.open) return;

    const dropdown = trigger.closest('details[data-dropdown]');
    const returnFocus = dropdown?.querySelector('summary') ?? trigger;
    if (dropdown) closeDropdown(dropdown, true);

    dialogTriggers.set(dialog, returnFocus);
    dialog.showModal();
}

export function openLinkedDialog(targets) {
    const id = targets.get(location.hash);
    if (id) document.querySelector(`[data-open-dialog="${id}"]`)?.click();
}

dialogs.forEach((dialog) => {
    dialog.addEventListener('pointerdown', (event) => {
        if (event.target !== dialog || dialog.hasAttribute('data-overlay-static')) return;
        const bounds = dialog.getBoundingClientRect();
        if (event.clientX < bounds.left || event.clientX > bounds.right
            || event.clientY < bounds.top || event.clientY > bounds.bottom) {
            dialog.close();
        }
    });

    dialog.addEventListener('close', () => {
        const trigger = dialogTriggers.get(dialog);
        if (trigger?.getClientRects().length) trigger.focus({ preventScroll: true });
        dialogTriggers.delete(dialog);
    });

    dialog.addEventListener('keydown', (event) => {
        if (event.key !== 'Tab') return;
        const controls = [...dialog.querySelectorAll('a[href], button, input, select, textarea, summary, [tabindex]')]
            .filter((control) => control.tabIndex >= 0 && !control.matches(':disabled') && control.getClientRects().length);
        const first = controls[0];
        const last = controls.at(-1);
        if (!first || (event.shiftKey ? document.activeElement === first : document.activeElement === last)) {
            event.preventDefault();
            (event.shiftKey ? last : first)?.focus({ preventScroll: true });
        }
    });
});

document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-module], [data-open-dialog], [data-close-dialog]');
    if (trigger?.hasAttribute('data-module')) {
        const dialog = document.getElementById('module-placeholder');
        dialog.querySelector('[data-module-title]').textContent = trigger.dataset.module;
        openDialog(dialog, trigger);
    } else if (trigger?.hasAttribute('data-open-dialog')) {
        const dialog = document.getElementById(trigger.dataset.openDialog);
        if (dialog) {
            event.preventDefault();
            openDialog(dialog, trigger);
        }
    } else if (trigger?.hasAttribute('data-close-dialog')) {
        const dialog = trigger.closest('dialog');
        if (dialog && !dialog.hasAttribute('data-overlay-static')) dialog.close();
    }

});

const desktop = matchMedia('(min-width: 1024px)');
desktop.addEventListener('change', (event) => {
    if (!event.matches) return;
    const drawer = document.getElementById('mobile-drawer');
    const placeholder = document.getElementById('module-placeholder');
    if (drawer?.open) {
        document.getElementById('logout-confirmation')?.close();
        placeholder?.close();
        drawer.close();
        document.getElementById('sidebar-toggle')?.focus({ preventScroll: true });
    }
});
