function initRecords(section) {
    const pageSize = 4;
    const tableRows = [...section.querySelectorAll('tbody [data-record]')];
    const cards = [...section.querySelectorAll('.record-cards [data-record]')];
    const search = section.querySelector('#record-search');
    const filter = section.querySelector('#record-filter');
    const previous = section.querySelector('[data-page-step="-1"]');
    const next = section.querySelector('[data-page-step="1"]');
    const summary = section.querySelector('[data-page-summary]');
    let page = 1;

    function render() {
        const term = search.value.trim().toLocaleLowerCase('id');
        const status = filter.selectedOptions[0].textContent.trim();
        const matches = tableRows.flatMap((row, index) => {
            const queryMatch = [row.cells[0], row.cells[1]].some((cell) => cell.textContent.toLocaleLowerCase('id').includes(term));
            const statusMatch = !filter.value || row.cells[3].textContent.trim() === status;
            return queryMatch && statusMatch ? [index] : [];
        });
        const start = (page - 1) * pageSize;
        const end = Math.min(start + pageSize, matches.length);
        const visible = new Set(matches.slice(start, end));

        tableRows.forEach((row, index) => {
            row.hidden = cards[index].hidden = !visible.has(index);
        });
        section.querySelector('[data-record-list]').hidden = matches.length === 0;
        section.querySelector('[data-no-results]').hidden = matches.length !== 0;
        section.querySelector('[data-page-current]').textContent = page;
        summary.textContent = matches.length
            ? `Menampilkan ${start + 1}–${end} dari ${matches.length}`
            : 'Menampilkan 0 catatan';
        previous.disabled = page === 1;
        next.disabled = end === matches.length;
    }

    function refresh() {
        page = 1;
        render();
    }

    search.addEventListener('input', refresh);
    filter.addEventListener('change', refresh);
    for (const button of [previous, next]) {
        button.addEventListener('click', () => {
            page += Number(button.dataset.pageStep);
            render();
            if (button.disabled) (button === next ? previous : next).focus();
        });
    }
    render();
}

export function initShowcase(showToast) {
    const records = document.querySelector('[data-data-demo]');
    if (!records) return;
    initRecords(records);

    const dialog = document.getElementById('demo-dialog');
    const form = document.getElementById('demo-form');
    const input = document.getElementById('dialog-name');
    const error = document.getElementById('dialog-name-error');
    const confirmDialog = document.getElementById('demo-confirmation');
    form.noValidate = true;
    input.autofocus = true;

    function setError(show) {
        error.hidden = !show;
        if (show) {
            input.setAttribute('aria-invalid', 'true');
            input.setAttribute('aria-describedby', error.id);
        } else {
            input.removeAttribute('aria-invalid');
            input.removeAttribute('aria-describedby');
        }
    }

    input.addEventListener('input', () => {
        if (input.value.trim()) setError(false);
    });
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        if (!input.value.trim()) {
            setError(true);
            input.focus();
            return;
        }
        dialog.close();
        showToast('success', 'Formulir contoh berhasil divalidasi.');
    });
    dialog.querySelector('[data-submit-demo]').addEventListener('click', () => form.requestSubmit());
    dialog.addEventListener('close', () => {
        form.reset();
        setError(false);
    });
    confirmDialog.querySelector('[data-confirm-demo]').addEventListener('click', () => {
        confirmDialog.close();
        showToast('success', 'Konfirmasi contoh diterima.');
    });
}
