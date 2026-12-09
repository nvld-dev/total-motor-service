const csrf = document.querySelector('meta[name="csrf-token"]').content;

export async function request(url, method = 'GET', data, signal) {
    const headers = { Accept: 'application/json' };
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

export function setupListing(prefix, path, loadingMessage) {
    const results = document.getElementById(prefix + '-results');
    const listError = document.getElementById(prefix + '-refresh-error');
    const listStatus = document.getElementById(prefix + '-results-status');
    let listRequest;

    function readFilters() {
        const filters = results.querySelector('form');
        return {
            q: filters.elements.q.value,
            status: filters.elements.status.value,
            page: results.querySelector('[data-page-current]').textContent,
        };
    }

    let applied = readFilters();

    async function update(filters, focus) {
        listRequest?.abort();
        const controller = new AbortController();
        listRequest = controller;
        results.inert = true;
        results.setAttribute('aria-busy', 'true');
        listStatus.textContent = loadingMessage;
        listError.hidden = true;
        try {
            const data = await request(path + '/cari', 'POST', filters, controller.signal);
            if (listRequest !== controller) return;
            results.innerHTML = data.html;
            applied = readFilters();
            listStatus.textContent = results.querySelector('[data-page-summary]').textContent;
        } catch (error) {
            if (listRequest !== controller || error.name === 'AbortError') return;
            listStatus.textContent = '';
            listError.hidden = false;
        } finally {
            if (listRequest === controller) {
                listRequest = null;
                results.inert = false;
                results.removeAttribute('aria-busy');
                if (focus === 'filters') {
                    results.querySelector('input[type="search"]').focus();
                } else if (focus === 'page') {
                    const pager = results.querySelector('[data-page-summary]');
                    pager.tabIndex = -1;
                    pager.focus();
                }
            }
        }
    }

    results.addEventListener('submit', (event) => {
        if (event.target.id !== prefix + '-filters') return;
        event.preventDefault();
        const page = event.submitter?.name === 'page' ? event.submitter.value : null;
        const data = page ? { ...applied, page } : {
            q: event.target.elements.q.value, status: event.target.elements.status.value, page: '1',
        };
        void update(data, page ? 'page' : 'filters');
    });

    return () => update(applied);
}
