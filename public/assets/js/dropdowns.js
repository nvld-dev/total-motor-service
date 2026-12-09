const GAP = 8;
const EDGE = 8;
const PANEL_WIDTH = 264;
const viewport = window.visualViewport;
const topbar = document.querySelector('.topbar');
const bottomNavigation = document.querySelector('.bottom-navigation');
let current;
let frame;

export function closeDropdown(dropdown, restoreFocus = false) {
    if (current?.dropdown === dropdown) {
        const { trigger, panel } = current;
        current = null;
        if (restoreFocus && trigger.getClientRects().length) trigger.focus({ preventScroll: true });
        if (panel.hidePopover && panel.matches(':popover-open')) panel.hidePopover();
        panel.removeAttribute('data-floating');
    }
    dropdown.open = false;
}

function positionDropdown() {
    if (!current) return;
    const { dropdown, trigger, panel } = current;
    const anchor = trigger.getBoundingClientRect();
    const viewportLeft = viewport?.offsetLeft ?? 0;
    const viewportTop = viewport?.offsetTop ?? 0;
    const viewportRight = viewportLeft + (viewport?.width ?? document.documentElement.clientWidth);
    const viewportBottom = viewportTop + (viewport?.height ?? document.documentElement.clientHeight);
    let top = viewportTop;
    let bottom = viewportBottom;
    // Menu di konten dijaga tetap di antara topbar dan navigasi bawah yang terlihat.
    if (trigger.closest('.app-content') && !trigger.closest('dialog')) {
        top = Math.max(top, topbar?.getBoundingClientRect().bottom ?? 0);
        const bottomBar = bottomNavigation?.getBoundingClientRect();
        if (bottomBar?.height) bottom = Math.min(bottom, bottomBar.top);
    }
    if (anchor.width === 0 || anchor.bottom <= top || anchor.top >= bottom
        || anchor.right <= viewportLeft || anchor.left >= viewportRight) {
        closeDropdown(dropdown);
        return;
    }
    const width = Math.min(PANEL_WIDTH, Math.max(0, viewportRight - viewportLeft - 2 * EDGE));
    panel.style.width = width + 'px';
    const naturalHeight = panel.scrollHeight + panel.offsetHeight - panel.clientHeight;
    const below = Math.max(0, bottom - EDGE - anchor.bottom - GAP);
    const above = Math.max(0, anchor.top - GAP - top - EDGE);
    const down = naturalHeight <= below || (naturalHeight > above && below >= above);
    const space = down ? below : above;
    const preferredLeft = dropdown.dataset.dropdownAlign === 'start' ? anchor.left : anchor.right - width;
    const left = Math.max(viewportLeft + EDGE, Math.min(preferredLeft, viewportRight - EDGE - width));
    const y = down ? anchor.bottom + GAP : anchor.top - GAP - Math.min(naturalHeight, space);
    panel.style.left = left + 'px';
    panel.style.top = y + 'px';
    panel.style.maxHeight = space + 'px';
}

function openDropdown(dropdown) {
    if (current?.dropdown === dropdown) return;
    if (current) closeDropdown(current.dropdown, current.panel.contains(document.activeElement));
    const trigger = dropdown.querySelector('summary');
    const panel = dropdown.querySelector('.dropdown-panel');
    current = { dropdown, trigger, panel };
    if (panel.showPopover) panel.showPopover();
    else panel.setAttribute('data-floating', '');
    positionDropdown();
}

function schedulePosition(event) {
    if (!current || frame || current.panel.contains(event.target instanceof Node ? event.target : null)) return;
    frame = requestAnimationFrame(() => {
        frame = undefined;
        positionDropdown();
    });
}

document.addEventListener('click', (event) => {
    const dropdown = event.target.closest('details[data-dropdown]');
    if (dropdown && event.target.closest('summary') === dropdown.querySelector('summary')) {
        event.preventDefault();
        if (dropdown.open) closeDropdown(dropdown, true);
        else {
            dropdown.open = true;
            openDropdown(dropdown);
        }
    } else if (current && current.dropdown !== dropdown) {
        closeDropdown(current.dropdown, current.panel.contains(document.activeElement));
    }
});

document.addEventListener('toggle', (event) => {
    const dropdown = event.target;
    if (!dropdown.matches('details[data-dropdown]')) return;
    if (dropdown.open) openDropdown(dropdown);
    else closeDropdown(dropdown);
}, true);

document.addEventListener('focusin', (event) => {
    if (current && !current.dropdown.contains(event.target)) closeDropdown(current.dropdown);
});

document.addEventListener('keydown', (event) => {
    if (!current || event.defaultPrevented) return;
    const { dropdown, panel } = current;
    if (event.key === 'Escape') {
        event.preventDefault();
        closeDropdown(dropdown, true);
        return;
    }
    if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key) || !dropdown.contains(event.target)) return;
    const items = [...panel.querySelectorAll('button:not(:disabled), a[href]')].filter((item) => item.getClientRects().length);
    if (items.length === 0) return;
    event.preventDefault();
    const index = items.indexOf(document.activeElement);
    const next = event.key === 'Home' ? 0
        : event.key === 'End' ? items.length - 1
        : event.key === 'ArrowDown' ? (index + 1) % items.length
        : index <= 0 ? items.length - 1 : index - 1;
    const item = items[next];
    item.focus({ preventScroll: true });
    const bounds = panel.getBoundingClientRect();
    const row = item.getBoundingClientRect();
    if (row.top < bounds.top) panel.scrollTop += row.top - bounds.top;
    else if (row.bottom > bounds.bottom) panel.scrollTop += row.bottom - bounds.bottom;
});

document.addEventListener('scroll', schedulePosition, { capture: true, passive: true });
window.addEventListener('resize', schedulePosition);
viewport?.addEventListener('scroll', schedulePosition);
viewport?.addEventListener('resize', schedulePosition);
