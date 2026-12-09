const dialogs = document.querySelectorAll('dialog[data-overlay]');
const dialogTriggers = new WeakMap();

function openDialog(dialog, trigger) {
    if (!dialog || dialog.open) return;

    const dropdown = trigger.closest('details[data-dropdown]');
    const returnFocus = dropdown?.querySelector('summary') ?? trigger;
    if (dropdown) dropdown.open = false;

    dialogTriggers.set(dialog, returnFocus);
    dialog.showModal();
}

function closeDropdowns(except, restoreFocus = false) {
    document.querySelectorAll('details[data-dropdown][open]').forEach((dropdown) => {
        if (dropdown === except) return;
        const shouldFocus = restoreFocus || dropdown.contains(document.activeElement);
        dropdown.open = false;
        if (shouldFocus) dropdown.querySelector('summary').focus();
    });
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
        if (trigger?.getClientRects().length) trigger.focus();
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
            (event.shiftKey ? last : first)?.focus();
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

    const dropdown = event.target.closest('[data-dropdown]');
    if (!event.target.closest('[data-toast]')) closeDropdowns(dropdown);
});

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape' || document.querySelector('dialog[open]')) return;
    closeDropdowns(null, true);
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
        document.getElementById('sidebar-toggle')?.focus();
    }
});
