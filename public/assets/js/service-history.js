import './app.js';
import { setupListing } from './master-data.js';

setupListing('service-history-results');

const reset = document.querySelector('#service-history-filters [data-list-reset]');
reset.addEventListener('click', (event) => {
    if (event.defaultPrevented) history.replaceState(history.state, '', reset.href);
});
