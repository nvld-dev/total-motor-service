import { messageFor, request, setupListing } from './master-data.js';
import { setupInventoryIssue } from './inventory-issue.js';
import { setupInventoryReceiving } from './inventory-receiving.js';

const refresh = setupListing('inventory-results');
setupInventoryReceiving(refresh);
setupInventoryIssue(refresh);

const detail = document.getElementById('inventory-detail-dialog');
const detailContent = detail.querySelector('[data-inventory-detail]');
const detailError = detail.querySelector('[data-inventory-detail-error]');
let pendingDetail;

document.addEventListener('click', async (event) => {
    const trigger = event.target.closest('[data-inventory-detail-type]');
    if (!trigger) return;

    pendingDetail?.abort();
    const controller = new AbortController();
    pendingDetail = controller;
    const { inventoryDetailType: type, inventoryId: id } = trigger.dataset;
    detail.querySelector('h2').textContent = type === 'batch' ? 'Detail Batch' : 'Detail Mutasi';
    detailContent.textContent = 'Memuat detail…';
    detailContent.setAttribute('aria-busy', 'true');
    detailError.hidden = true;
    try {
        const { html } = await request('/persediaan/' + type + '?id=' + encodeURIComponent(id), 'GET', undefined, controller.signal);
        if (pendingDetail !== controller) return;
        detailContent.innerHTML = html;
        if (!detail.contains(document.activeElement)) detail.querySelector('[autofocus]').focus();
    } catch (error) {
        if (error.name === 'AbortError' || pendingDetail !== controller) return;
        detailContent.textContent = '';
        detailError.textContent = messageFor(error);
        detailError.hidden = false;
    } finally {
        if (pendingDetail === controller) detailContent.removeAttribute('aria-busy');
    }
});

detail.addEventListener('close', () => {
    pendingDetail?.abort();
    pendingDetail = null;
});
