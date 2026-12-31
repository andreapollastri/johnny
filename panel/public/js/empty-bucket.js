(function () {
    'use strict';

    var dialog = document.getElementById('empty-bucket');
    var form = dialog.querySelector('form');
    var status = document.getElementById('empty-status');
    var buttons = document.querySelectorAll('.danger-zone .danger-row button');

    var input = form.elements.confirmation;
    var submit = form.querySelector('button[type="submit"]');
    input.addEventListener('input', function () {
        submit.disabled = input.value !== input.dataset.expected;
    });
    dialog.addEventListener('close', function () {
        form.reset();
        submit.disabled = true;
    });

    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (submit.disabled) return;
        var confirmation = input.value;
        var total = 0;
        dialog.close();
        buttons.forEach(function (button) { button.disabled = true; });
        status.textContent = 'Emptying bucket… Keep this page open.';
        try {
            while (true) {
                var batch = await window.Johnny.request(form.dataset.emptyUrl, {
                    method: 'DELETE', json: { confirmation: confirmation }
                });
                if (!Number.isInteger(batch.deleted) || batch.deleted < 0 || (!batch.empty && !batch.deleted)) {
                    throw new Error('Could not verify deletion. Check the bucket before retrying.');
                }
                total += batch.deleted;
                if (batch.empty === true) break;
                status.textContent = 'Objects deleted: ' + total.toLocaleString() + '. Keep this page open.';
            }
            status.textContent = total ? 'Bucket emptied. Objects deleted: ' + total.toLocaleString() + '.' : 'The bucket is already empty.';
        } catch (error) {
            status.textContent = 'Stopped. ' + error.message + (error.status === 422 ? '' : ' Some objects may already have been deleted.');
        } finally {
            buttons.forEach(function (button) { button.disabled = false; });
        }
    });
})();
