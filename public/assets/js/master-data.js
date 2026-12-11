import { closeDropdown } from './dropdowns.js';

const csrf = document.querySelector('meta[name="csrf-token"]').content;
const SEARCH_DELAY_MS = 350;

export async function request(url, method = 'GET', data, signal, additionalHeaders = {}) {
    const headers = { ...additionalHeaders, Accept: 'application/json' };
    if (data !== undefined) {
        headers['Content-Type'] = 'application/json';
        headers['X-CSRF-Token'] = csrf;
    }
    const response = await fetch(url, { method, headers, body: JSON.stringify(data), signal });
    const isJson = response.headers.get('content-type')?.startsWith('application/json');
    const body = isJson ? await response.json() : null;
    if (!response.ok || body === null) {
        const message = response.status === 401
            ? 'Sesi berakhir. Muat ulang halaman untuk masuk kembali.'
            : body?.message ?? 'Terjadi kesalahan saat menghubungi server. Coba lagi.';
        throw Object.assign(new Error(message), { status: response.status, fields: body?.errors });
    }
    return body;
}

export function messageFor(error) {
    return error.status ? error.message : 'Koneksi ke server terputus. Coba lagi.';
}

function syncOptions(select, incoming) {
    const current = [...select.options];
    const next = [...incoming.options];
    const value = select.value;
    if (value && !next.some((option) => option.value === value)) {
        next.push(select.selectedOptions[0].cloneNode(true));
    }
    if (current.length === next.length && current.every((option, index) =>
        option.value === next[index].value && option.label === next[index].label)) return;
    select.replaceChildren(...next);
    select.value = value;
}

export function setupListing(id) {
    const listing = document.getElementById(id);
    const form = listing.querySelector('[data-live-filter]');
    const search = form.querySelector('input[type="search"]');
    const selects = [...form.querySelectorAll('select')];
    const filtersOnChange = [...selects, ...form.querySelectorAll('input[type="date"]')];
    const fields = [search, ...filtersOnChange, ...form.querySelectorAll('[data-list-extra-filter]')];
    const content = listing.querySelector('[data-list-content]');
    const status = listing.querySelector('[data-list-status]');
    const failure = listing.querySelector('[data-list-error]');
    const errorMessage = failure.querySelector('[data-list-error-message]');
    const readFilters = () => Object.fromEntries(fields.map((field) => [field.name, field.value]));
    const currentPage = () => content.querySelector('[data-page-current]').textContent;
    let page = currentPage();
    let applied = JSON.stringify(readFilters());
    let pending;
    let timer;

    function cancel() {
        clearTimeout(timer);
        pending?.abort();
        pending = null;
    }

    function setLoading(loading) {
        form.toggleAttribute('data-loading', loading);
        content.inert = loading;
        if (loading) {
            const openMenu = content.querySelector('details[data-dropdown][open]');
            if (openMenu) closeDropdown(openMenu);
            content.setAttribute('aria-busy', 'true');
            failure.hidden = true;
            status.textContent = 'Memuat hasil.';
        } else {
            content.removeAttribute('aria-busy');
        }
    }

    async function update() {
        cancel();
        const filters = readFilters();
        const controller = new AbortController();
        const previousFocus = document.activeElement;
        const focusWasInContent = content.contains(previousFocus);
        let nextFocus = previousFocus;
        pending = controller;
        setLoading(true);

        try {
            const { html } = await request(form.action, 'POST', { ...filters, page }, controller.signal);
            if (pending !== controller) return;
            const fragment = document.createElement('template');
            fragment.innerHTML = html;
            const next = fragment.content;
            const nextContent = next.querySelector('[data-list-content]');
            const nextForm = next.querySelector('[data-live-filter]');
            const nextSummary = next.querySelector('[data-list-summary]');
            if (!nextContent || !nextForm || !nextSummary) throw new Error('Respons daftar tidak lengkap.');

            const scrollLeft = content.querySelector('.table-wrap')?.scrollLeft ?? 0;
            for (const select of selects) syncOptions(select, nextForm.elements[select.name]);
            listing.querySelector('[data-list-summary]').replaceWith(nextSummary);
            content.replaceChildren(...nextContent.childNodes);
            const table = content.querySelector('.table-wrap');
            if (table) table.scrollLeft = scrollLeft;
            page = currentPage();
            applied = JSON.stringify(filters);
            const pager = content.querySelector('[data-page-summary]');
            status.textContent = pager.textContent;
            if (focusWasInContent) {
                pager.tabIndex = -1;
                nextFocus = pager;
            }
        } catch (error) {
            if (pending !== controller || error.name === 'AbortError') return;
            status.textContent = '';
            errorMessage.textContent = error.status ? messageFor(error) : 'Daftar belum dapat diperbarui. Coba lagi.';
            failure.hidden = false;
        } finally {
            if (pending === controller) {
                pending = null;
                setLoading(false);
                if (focusWasInContent && [document.body, previousFocus].includes(document.activeElement)) {
                    nextFocus.focus({ preventScroll: true });
                }
            }
        }
    }

    function scheduleSearch() {
        cancel();
        page = '1';
        setLoading(true);
        timer = setTimeout(update, SEARCH_DELAY_MS);
    }

    search.addEventListener('compositionstart', () => {
        cancel();
        page = '1';
        setLoading(false);
        status.textContent = '';
    });
    search.addEventListener('compositionend', scheduleSearch);
    search.addEventListener('input', (event) => { if (!event.isComposing) scheduleSearch(); });
    search.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' || event.isComposing) return;
        event.preventDefault();
        page = '1';
        void update();
    });
    form.addEventListener('change', (event) => {
        if (!filtersOnChange.includes(event.target)) return;
        page = '1';
        void update();
    });
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        page = event.submitter?.name === 'page' && JSON.stringify(readFilters()) === applied ? event.submitter.value : '1';
        void update();
    });
    form.querySelector('[data-list-reset]').addEventListener('click', (event) => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        for (const field of fields) field.value = '';
        page = '1';
        void update();
    });
    failure.querySelector('[data-list-retry]').addEventListener('click', () => {
        search.focus({ preventScroll: true });
        void update();
    });

    return update;
}
