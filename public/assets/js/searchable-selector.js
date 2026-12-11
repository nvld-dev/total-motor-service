import { messageFor } from './master-data.js';

export function setupSearchableSelector(root, config) {
    const input = root.querySelector('[role="combobox"]');
    const value = root.querySelector('input[type="hidden"]');
    const list = root.querySelector('[role="listbox"]');
    const status = root.querySelector('[data-selector-status]');
    const link = root.querySelector('[data-selector-customer-link]');
    let pending;
    let timer;
    let options = [];
    let active = -1;

    function stop() {
        clearTimeout(timer);
        pending?.abort();
        pending = null;
        options = [];
        active = -1;
        list.hidden = true;
        list.replaceChildren();
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
    }

    function highlight(index) {
        active = index;
        [...list.children].forEach((option, position) => {
            option.setAttribute('aria-selected', String(position === index));
        });
        const option = list.children[index];
        input.setAttribute('aria-activedescendant', option.id);
        option.scrollIntoView({ block: 'nearest' });
    }

    function select(index) {
        const item = options[index];
        if (!item) return;
        const { id, name, selection } = config.describe(item);
        value.value = id;
        input.value = name;
        status.textContent = selection ?? '';
        stop();
        config.onSelection?.(item);
        input.dispatchEvent(new Event('input', { bubbles: true }));
    }

    async function load(direction = 0) {
        stop();
        if (input.disabled) return;
        const controller = new AbortController();
        pending = controller;
        const q = value.value ? '' : input.value.trim();
        status.textContent = config.loading;
        if (link) link.hidden = true;
        try {
            const data = await config.load(q, controller.signal);
            if (pending !== controller || document.activeElement !== input) return;
            options = data.items;
            if (options.length === 0) {
                status.textContent = config.empty(q);
                if (link) link.hidden = q !== '';
                return;
            }
            options.forEach((item, index) => {
                const { name, description } = config.describe(item);
                const option = document.createElement('li');
                option.id = list.id + '-' + index;
                option.dataset.index = index;
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');
                const title = document.createElement('span');
                title.textContent = name;
                const secondary = document.createElement('small');
                secondary.textContent = description;
                option.append(title, secondary);
                list.append(option);
            });
            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            status.textContent = data.more ? config.more : '';
            if (direction) highlight(direction < 0 ? options.length - 1 : 0);
        } catch (error) {
            if (pending === controller && error.name !== 'AbortError') status.textContent = messageFor(error);
        } finally {
            if (pending === controller) pending = null;
        }
    }

    function clearSelection() {
        value.value = '';
        status.textContent = '';
        if (link) link.hidden = true;
        stop();
        config.onSelection?.(null);
    }

    function scheduleSearch() {
        clearSelection();
        timer = setTimeout(() => void load(), config.delay ?? 180);
    }

    input.addEventListener('focus', () => {
        if (!value.value) void load();
    });
    input.addEventListener('click', () => {
        if (list.hidden && !pending && !value.value && (!link || link.hidden)) void load();
    });
    input.addEventListener('compositionstart', stop);
    input.addEventListener('compositionend', scheduleSearch);
    input.addEventListener('input', (event) => {
        if (event.isTrusted && !event.isComposing) scheduleSearch();
    });
    input.addEventListener('blur', () => {
        if (pending) status.textContent = '';
        stop();
    });
    input.addEventListener('keydown', (event) => {
        if (event.isComposing) return;
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const step = event.key === 'ArrowDown' ? 1 : -1;
            if (list.hidden) void load(step);
            else highlight(active < 0 && step < 0 ? options.length - 1 : (active + step + options.length) % options.length);
        } else if (event.key === 'Enter' && !list.hidden) {
            event.preventDefault();
            select(Math.max(0, active));
        } else if (event.key === 'Escape' && (!list.hidden || pending)) {
            event.preventDefault();
            status.textContent = '';
            stop();
        }
    });
    list.addEventListener('mousedown', (event) => event.preventDefault());
    list.addEventListener('click', (event) => {
        const option = event.target.closest('[role="option"]');
        if (option) select(Number(option.dataset.index));
    });

    return {
        input,
        stop,
        restore(id, label) {
            stop();
            value.value = id;
            input.value = label;
            status.textContent = '';
        },
        reset() {
            input.value = '';
            clearSelection();
        },
    };
}
