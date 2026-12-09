import { messageFor, request } from './master-data.js';

export function setupCustomerSelector(root) {
    const input = root.querySelector('[role="combobox"]');
    const value = root.querySelector('input[type="hidden"]');
    const list = root.querySelector('[role="listbox"]');
    const status = root.querySelector('[data-selector-status]');
    const link = root.querySelector('[data-selector-customer-link]');
    let pending;
    let timer;
    let exclude = '';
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
        const owner = options[index];
        if (!owner) return;
        value.value = owner.id_pelanggan;
        input.value = owner.nama_pelanggan;
        status.textContent = 'WhatsApp: ' + owner.no_whatsapp;
        stop();
        input.dispatchEvent(new Event('input', { bubbles: true }));
    }

    async function load(direction = 0) {
        stop();
        const controller = new AbortController();
        pending = controller;
        const q = value.value ? '' : input.value.trim();
        status.textContent = 'Memuat pelanggan aktif…';
        link.hidden = true;
        try {
            const data = await request('/kendaraan/pemilik', 'POST', { q, exclude }, controller.signal);
            if (pending !== controller || document.activeElement !== input) return;
            options = data.owners;
            if (options.length === 0) {
                status.textContent = q ? 'Pelanggan aktif tidak ditemukan.'
                    : exclude ? 'Belum ada pelanggan aktif lain.' : 'Belum ada pelanggan aktif.';
                link.hidden = q !== '';
                return;
            }
            options.forEach((owner, index) => {
                const option = document.createElement('li');
                option.id = list.id + '-' + index;
                option.dataset.index = index;
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');
                const name = document.createElement('span');
                name.textContent = owner.nama_pelanggan;
                const phone = document.createElement('small');
                phone.textContent = owner.no_whatsapp;
                option.append(name, phone);
                list.append(option);
            });
            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            status.textContent = data.more ? 'Persempit pencarian untuk melihat pelanggan lainnya.' : '';
            if (direction) highlight(direction < 0 ? options.length - 1 : 0);
        } catch (error) {
            if (pending === controller && error.name !== 'AbortError') status.textContent = messageFor(error);
        } finally {
            if (pending === controller) pending = null;
        }
    }

    input.addEventListener('focus', () => {
        if (!value.value) void load();
    });
    input.addEventListener('click', () => {
        if (list.hidden && !pending && !value.value && link.hidden) void load();
    });
    input.addEventListener('input', (event) => {
        if (!event.isTrusted) return;
        value.value = '';
        status.textContent = '';
        link.hidden = true;
        stop();
        timer = setTimeout(() => void load(), 180);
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
        reset(owner = '') {
            stop();
            exclude = owner;
            input.value = '';
            value.value = '';
            status.textContent = '';
            link.hidden = true;
        },
    };
}
