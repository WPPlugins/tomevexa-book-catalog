document.addEventListener('click', function (event) {
    const button = event.target.closest('[data-tomevexa-copy]');
    if (!button) return;
    const value = button.getAttribute('data-tomevexa-copy') || '';
    navigator.clipboard.writeText(value).then(function () {
        const previous = button.textContent;
        button.textContent = 'Copiato!';
        window.setTimeout(function () { button.textContent = previous; }, 1200);
    });
});

document.addEventListener('DOMContentLoaded', function () {
    const panel = document.getElementById('tomevexa-job-panel');
    if (!panel) return;
    const job = panel.dataset.job || '';
    const nonce = panel.dataset.nonce || '';
    const ajax = panel.dataset.ajax || '';
    if (!job || !nonce || !ajax) return;
    async function poll() {
        const url = ajax + '?action=tomevexa_import_job_status&job=' + encodeURIComponent(job) + '&nonce=' + encodeURIComponent(nonce);
        const response = await fetch(url, { credentials: 'same-origin' });
        const json = await response.json();
        if (!json.success) return;
        const data = json.data;
        const total = Math.max(1, data.read);
        const progress = document.getElementById('tomevexa-job-progress');
        if (progress) progress.value = Math.round((data.processed / total) * 100);
        const stats = document.getElementById('tomevexa-job-stats');
        if (stats) stats.textContent = data.processed + '/' + data.read + ' — importati ' + data.imported + ', aggiornati ' + data.updated + ', già presenti ' + data.skipped + ', errori ' + data.errors;
        const list = document.getElementById('tomevexa-job-details');
        if (list) {
            list.replaceChildren();
            data.details.forEach(function (item) { const li = document.createElement('li'); li.textContent = String(item); list.appendChild(li); });
        }
        if (data.status !== 'done' && data.status !== 'failed') window.setTimeout(poll, 2000);
        else {
            const strong = panel.querySelector('strong');
            if (strong) strong.textContent = data.status === 'done' ? 'Importazione completata' : 'Importazione interrotta';
        }
    }
    poll();
});
