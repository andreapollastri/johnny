/* Johnny panel — long work on buckets (emptying, deleting folders, ZIPs), followed from any page: the
   panel at the bottom right, the rows of the Operations page, and a ZIP downloaded once it is ready.
   Needs app.js. */
(function () {
    'use strict';

    var doc = document;
    var Johnny = window.Johnny;
    var box = doc.getElementById('ops');
    if (!box || !Johnny) return;

    var statusUrl = box.getAttribute('data-status-url');
    var baseUrl = box.getAttribute('data-base-url');
    var counter = doc.querySelector('[data-ops-count]');
    var operations = [];
    var running = {};
    var timer = null;
    var EVERY = 1500;
    var SHOWN = 3;
    var leaving = {};

    try {
        operations = JSON.parse(doc.getElementById('ops-data').textContent) || [];
    } catch (e) {
        operations = [];
    }

    function el(tag, className, text) {
        var node = doc.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = text;

        return node;
    }

    // ===== A ZIP asked for in this browser downloads by itself when it is ready =====
    function remember(id, on) {
        try {
            if (on) localStorage.setItem('johnny.zip.' + id, '1');
            else localStorage.removeItem('johnny.zip.' + id);
        } catch (e) { /* private mode: the button is there */ }
    }

    function wanted(id) {
        try { return localStorage.getItem('johnny.zip.' + id) === '1'; } catch (e) { return false; }
    }

    function download(operation) {
        operation.taken = true;
        var link = el('a');
        link.href = operation.download;
        link.download = '';
        doc.body.appendChild(link);
        link.click();
        link.remove();
    }

    // ===== The panel ================================================================
    function act(operation, verb) {
        return Johnny.request(baseUrl + '/' + operation.id + '/' + verb, { method: 'POST' }).then(function (data) {
            if (verb === 'dismiss') operations = operations.filter(function (other) { return other.id !== operation.id; });
            else receive([data.operation]);
            render();
            schedule();
        }).catch(function (error) { Johnny.toast(error.message, true); });
    }

    function button(label, className, onClick) {
        var node = el('button', 'btn btn-sm ' + className, label);
        node.type = 'button';
        node.addEventListener('click', onClick);

        return node;
    }

    function link(label, href, className) {
        var node = el('a', 'btn btn-sm ' + className, label);
        node.href = href;

        return node;
    }

    function progressBar(operation) {
        var bar = el('span', 'progress' + (operation.percent === null ? ' is-indeterminate' : '') + (operation.status === 'failed' ? ' is-failed' : ''));
        var fill = el('span', 'progress-fill');
        if (operation.percent !== null) fill.style.width = operation.percent + '%';
        bar.appendChild(fill);

        return bar;
    }

    function card(operation) {
        var item = el('article', 'op-card is-' + operation.status);
        item.setAttribute('data-op-card', operation.id);
        var head = el('div', 'op-card-head');
        head.appendChild(el('strong', '', operation.title));
        head.lastChild.title = operation.title;
        head.appendChild(el('span', 'op-card-state', operation.active && operation.percent !== null ? operation.percent + '%' : operation.label));
        if (!operation.active) {
            var close = el('button', 'icon-btn', '×');
            close.type = 'button';
            close.setAttribute('aria-label', 'Close ' + operation.title);
            close.addEventListener('click', function () { act(operation, 'dismiss'); });
            head.appendChild(close);
        }
        item.appendChild(head);
        if (operation.active) item.appendChild(progressBar(operation));

        var foot = el('div', 'op-card-foot');
        foot.appendChild(el('span', operation.status === 'failed' ? 'is-error' : '', operation.message || operation.progress));
        if (operation.active && !operation.cancelling) foot.appendChild(button('Stop', 'btn-ghost', function () { act(operation, 'cancel'); }));
        if (operation.download) {
            foot.appendChild(link('Download', operation.download, 'btn-primary'));
            foot.lastChild.addEventListener('click', function () {
                operation.taken = true;
                leave(operation);
            });
        }
        if (operation.stream) foot.appendChild(link('Download directly', operation.stream, 'btn-primary'));
        else if (operation.retry) foot.appendChild(button('Try again', '', function () { act(operation, 'retry'); }));
        item.appendChild(foot);

        return item;
    }

    var drawn = '';
    function render() {
        // Drawn again only when something changed: a button is not replaced under the pointer.
        var key = JSON.stringify(operations);
        if (key === drawn) return;
        drawn = key;
        // The Operations page has them already.
        box.hidden = operations.length === 0 || box.hasAttribute('data-quiet');
        box.textContent = '';
        operations.slice(0, SHOWN).forEach(function (operation) { box.appendChild(card(operation)); });
        operations.forEach(leave);
    }

    // What went well closes by itself once seen: it stays in the list of operations. A failure, and a
    // ZIP nobody has downloaded, wait to be closed.
    function leave(operation) {
        if (operation.status !== 'completed' && operation.status !== 'cancelled') return;
        if (operation.download && !operation.taken) return;
        if (leaving[operation.id]) return;
        leaving[operation.id] = true;
        setTimeout(function () {
            if (doc.hidden || (box.matches(':hover') && !box.hidden)) {
                leaving[operation.id] = false;
                leave(operation);
            } else {
                act(operation, 'dismiss');
            }
        }, 7000);
    }

    // ===== Rows of the Operations page, and the notice on a bucket =====================
    function paint(operation) {
        doc.querySelectorAll('[data-operation="' + operation.id + '"]').forEach(function (row) {
            var set = function (name, text) {
                var node = row.querySelector('[data-op="' + name + '"]');
                if (node) node.textContent = text || '';
            };
            set('label', operation.label);
            set('progress', operation.progress);
            set('message', operation.message);
            var bar = row.querySelector('[data-op="bar"]');
            if (bar) {
                bar.classList.toggle('is-indeterminate', operation.percent === null);
                bar.firstElementChild.style.width = operation.percent === null ? '' : operation.percent + '%';
            }
        });
    }

    // ===== News ======================================================================
    function ended(operation) {
        if (operation.download && wanted(operation.id)) {
            remember(operation.id, false);
            download(operation);
        }
        doc.dispatchEvent(new CustomEvent('johnny:operation-ended', { detail: operation }));

        // A page that shows it as running: load it again, unless something is being typed there.
        var shown = doc.querySelector('[data-operation="' + operation.id + '"][data-reload]');
        if (shown && !doc.querySelector('dialog[open]')) setTimeout(function () { window.location.reload(); }, 400);
    }

    function receive(news) {
        news.forEach(function (operation) {
            var wasRunning = running[operation.id];
            running[operation.id] = operation.active;
            paint(operation);
            var index = operations.findIndex(function (other) { return other.id === operation.id; });
            if (index !== -1 && operations[index].taken) operation.taken = true;
            if (index !== -1) operations[index] = operation;
            if (wasRunning && !operation.active) ended(operation);
        });
    }

    function anyRunning() {
        return Object.keys(running).some(function (id) { return running[id]; });
    }

    function poll() {
        timer = null;
        var ids = Array.prototype.map.call(doc.querySelectorAll('[data-operation]'), function (row) { return row.getAttribute('data-operation'); });
        Johnny.request(statusUrl + (ids.length ? '?ids=' + ids.join(',') : '')).then(function (data) {
            // Started in another tab: it shows here too.
            data.operations.forEach(function (operation) {
                operation.taken = operations.some(function (other) { return other.id === operation.id && other.taken; });
            });
            operations = data.operations;
            receive(data.listed.concat(data.operations));
            if (counter) {
                counter.textContent = data.active;
                counter.hidden = data.active === 0;
            }
            render();
        }).catch(function () { /* the server is busy or restarting: ask again */ }).then(schedule);
    }

    function schedule() {
        if (timer === null && anyRunning()) timer = setTimeout(poll, doc.hidden ? EVERY * 4 : EVERY);
    }

    Johnny.operations = {
        /** Follow an operation the server has just started. */
        track: function (operation) {
            if (operation.type === 'zip') remember(operation.id, true);
            operations = [operation].concat(operations.filter(function (other) { return other.id !== operation.id; }));
            running[operation.id] = true;
            render();
            if (operation.active) schedule();
            else receive([operation]);
        },

        /** Ask the server to start one. */
        start: function (url, data, trigger) {
            if (trigger) trigger.disabled = true;

            return Johnny.request(url, { json: data }).then(function (answer) {
                Johnny.operations.track(answer.operation);
            }).catch(function (error) {
                Johnny.toast(error.message, true);
                throw error;
            }).finally(function () { if (trigger) trigger.disabled = false; });
        }
    };

    // <form data-start-operation>: without leaving the page. Without JavaScript it is a normal form.
    doc.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form.hasAttribute || !form.hasAttribute('data-start-operation') || event.defaultPrevented) return;
        event.preventDefault();
        var data = {};
        new FormData(form).forEach(function (value, name) { if (name !== '_token') data[name] = value; });
        Johnny.operations.start(form.action, data, form.querySelector('[type="submit"]')).catch(function () { /* said already */ });
    });

    operations.forEach(function (operation) {
        running[operation.id] = operation.active;
        // It ended while no page was open: the download it was made for.
        if (!operation.active && operation.download && wanted(operation.id)) {
            remember(operation.id, false);
            download(operation);
        }
    });
    doc.querySelectorAll('[data-operation][data-reload]').forEach(function (row) { running[row.getAttribute('data-operation')] = true; });
    render();
    schedule();
})();
