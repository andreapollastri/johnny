/* Johnny panel — what a schedule means: at what times it runs, and what time that is where the reader is.
   Used by the rules of a mirror (js/mirror.js) and, by itself, by the form of a backup check. Needs app.js. */
(function () {
    'use strict';

    var Johnny = window.Johnny = window.Johnny || {};

    function clock(minutes) {
        minutes = ((minutes % 1440) + 1440) % 1440;

        return String(Math.floor(minutes / 60)).padStart(2, '0') + ':' + String(minutes % 60).padStart(2, '0');
    }

    function minutesOf(time) { return parseInt(time.slice(0, 2), 10) * 60 + parseInt(time.slice(3, 5), 10); }

    var schedule = Johnny.schedule = {
        /** The time of an hourly rule: only its minute counts. Empty if it is not one. */
        atMinute: function (value) {
            var minute = parseInt(value, 10);

            return minute >= 0 && minute <= 59 ? clock(minute) : '';
        },

        /** At what times, when "every 6 hours from 04:00" leaves them to be worked out; empty otherwise. */
        times: function (every, at) {
            if (!at) return '';
            if (every === 'hourly') {
                return 'At ' + [0, 60, 120].map(function (hour) { return clock(hour + minutesOf(at) % 60); }).join(', ') + ' and so on, 24 times a day.';
            }
            var step = { '6h': 360, '12h': 720 }[every];
            if (!step) return '';
            var list = [];
            for (var time = minutesOf(at) % step; time < 1440; time += step) list.push(clock(time));

            return 'At ' + list.slice(0, -1).join(', ') + ' and ' + list[list.length - 1] + '.';
        },

        /** ": 04:00 is 05:00 where you are", after the time zone of the panel; empty when it is the same.
            offset: the minutes of that zone from UTC, now. */
        local: function (at, offset) {
            var away = -new Date().getTimezoneOffset() - offset;

            return away !== 0 && at ? ': ' + at + ' is ' + clock(minutesOf(at) + away) + ' where you are' : '';
        }
    };

    // A form with one schedule: the fields every, at and minute, and where to say what comes of them.
    document.querySelectorAll('[data-schedule-form]').forEach(function (form) {
        function paint() {
            var every = form.querySelector('[name="every"]').value;
            var at = every === 'hourly' ? schedule.atMinute(form.querySelector('[name="minute"]').value) : form.querySelector('[name="at"]').value;
            var times = form.querySelector('[data-times]');
            var local = form.querySelector('[data-local]');
            times.textContent = schedule.times(every, at);
            times.hidden = times.textContent === '';
            local.textContent = every === 'hourly' ? '' : schedule.local(at, parseInt(local.getAttribute('data-local'), 10));
        }
        form.addEventListener('input', paint);
        form.addEventListener('change', paint);
        paint();
    });
})();
