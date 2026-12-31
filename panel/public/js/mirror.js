/* Johnny panel — the Mirror tab of a bucket: the rules as they are typed, said in words where the page
   explains what they do, and the run under way. Needs app.js and schedule.js. */
(function () {
    'use strict';

    var doc = document;
    var Johnny = window.Johnny;

    // ===== The rules ================================================================
    function words(list) {
        list = list.filter(function (item, i) { return list.indexOf(item) === i; });

        return list.length < 2 ? list.join('') : list.slice(0, -1).join(', ') + ' and ' + list[list.length - 1];
    }

    /** The same words as App\Support\RuleSchedule::describe(). */
    function describe(rule) {
        switch (rule.every) {
            case 'hourly': return 'every hour at :' + rule.at.slice(3, 5);
            case '6h': return 'every 6 hours from ' + rule.at;
            case '12h': return 'every 12 hours from ' + rule.at;
            case 'weekly': return 'every ' + rule.day + ' at ' + rule.at;
            default: return 'every day at ' + rule.at;
        }
    }

    /** [number, unit] in words: "1 day", "2 months". */
    function time(keep) { return keep[0] + ' ' + (keep[0] === 1 ? keep[1].slice(0, -1) : keep[1]); }

    /** From the shortest to the longest, like App\Models\BucketMirror::describeKeep(). */
    function range(rules) {
        rules = rules.slice().sort(function (a, b) { return a.days - b.days; });
        var least = rules[0];
        var most = rules[rules.length - 1];
        if (least.days === most.days) return time(most.keep);

        return (least.keep[1] === most.keep[1] ? least.keep[0] : time(least.keep)) + ' to ' + time(most.keep);
    }

    var DAYS = { days: 1, weeks: 7, months: 30 };

    var form = doc.querySelector('[data-mirror-form]');
    var edited = false;

    if (form) {
        var box = form.querySelector('[data-mirror-rules]');
        var rows = box.querySelector('[data-mirror-rows]');
        var add = box.querySelector('[data-mirror-add]');
        var template = box.querySelector('template');
        var next = rows.querySelectorAll('[data-mirror-rule]').length;

        var paint = function () {
            var list = Array.prototype.slice.call(rows.querySelectorAll('[data-mirror-rule]'));
            var rules = list.map(function (row) {
                var every = row.querySelector('[data-every]').value;
                var day = row.querySelector('[data-day] select');
                var at = row.querySelector('[data-time] input');
                var minute = row.querySelector('[data-minute] input');
                var hourly = every === 'hourly';
                // What the frequency does not need is not sent, nor checked: css/app.css hides it.
                at.disabled = hourly;
                minute.disabled = !hourly;
                row.querySelector('[data-mirror-remove]').hidden = list.length < 2;
                var when = hourly ? Johnny.schedule.atMinute(minute.value) : at.value;
                var times = row.querySelector('[data-times]');
                times.textContent = Johnny.schedule.times(every, when);
                times.hidden = times.textContent === '';
                var keep = [parseInt(row.querySelector('[data-keep]').value, 10), row.querySelector('[data-unit]').value];

                return { every: every, at: when, day: day.options[day.selectedIndex].text, keep: keep, days: keep[0] * DAYS[keep[1]] };
            }).filter(function (rule) { return rule.every && rule.at && rule.days > 0; });
            add.hidden = list.length >= parseInt(box.getAttribute('data-max'), 10);
            if (rules.length === 0) return;

            var first = rules.filter(function (rule) { return rule.every !== 'hourly'; })[0];
            form.querySelector('[data-local]').textContent = first ? Johnny.schedule.local(first.at, parseInt(box.getAttribute('data-offset'), 10)) : '';
            // Only where the page says what will be: once the mirror is on, the drawing shows the saved rules.
            form.querySelectorAll('[data-mirror-when]').forEach(function (node) { node.textContent = words(rules.map(describe)); });
            form.querySelectorAll('[data-mirror-keep]').forEach(function (node) { node.textContent = range(rules); });
        };

        add.addEventListener('click', function () {
            rows.insertAdjacentHTML('beforeend', template.innerHTML.replace(/rule __i__/g, 'rule ' + (next + 1)).replace(/__i__/g, next));
            next++;
            edited = true;
            paint();
            rows.lastElementChild.querySelector('select').focus();
        });
        rows.addEventListener('click', function (event) {
            var button = event.target.closest('[data-mirror-remove]');
            if (!button) return;
            button.closest('[data-mirror-rule]').remove();
            edited = true;
            paint();
            add.focus();
        });
        rows.addEventListener('input', function () { edited = true; paint(); });
        paint();
    }

    // ===== The run under way ========================================================
    var live = doc.querySelector('[data-mirror-live]');
    if (!live || !Johnny) return;

    var steps = Array.prototype.slice.call(live.querySelectorAll('[data-step]'));
    var bar = live.querySelector('[data-mirror-bar]');

    function over() {
        // Rules somebody is typing are not thrown away.
        if (!edited && !doc.querySelector('dialog[open]')) {
            window.location.reload();
        } else {
            live.querySelector('p').textContent = 'The run is over: reload the page to see how it went.';
            bar.hidden = true;
        }
    }

    (function poll() {
        Johnny.request(live.getAttribute('data-mirror-live')).then(function (run) {
            if (!run.active) {
                over();

                return false;
            }
            var at = steps.findIndex(function (step) { return step.getAttribute('data-step') === run.step; });
            steps.forEach(function (step, i) {
                step.classList.toggle('is-done', at !== -1 && i < at);
                step.classList.toggle('is-now', i === at);
            });
            live.querySelector('[data-mirror-line]').textContent = run.line;
            bar.classList.toggle('is-indeterminate', run.percent === null);
            bar.firstElementChild.style.width = run.percent === null ? '' : run.percent + '%';

            return true;
        }).catch(function () { return true; /* busy or restarting: ask again */ }).then(function (again) {
            if (again) setTimeout(poll, doc.hidden ? 6000 : 1500);
        });
    })();
})();
