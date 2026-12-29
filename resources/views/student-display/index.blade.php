<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Student Display - {{ $institute['name'] }}</title>
    {{--
        Works on old tablets too (Android 4.4, Chrome 30+): plain ES5 script, and
        CSS without inset / flex gap; clamp() and min() come after a simple value
        that old browsers use instead.
    --}}
    <style>
        /* Colours written out (CSS variables need Chrome 49+). */

        * { box-sizing: border-box; }

        html, body {
            margin: 0;
            height: 100%;
            background: #0f172a;
            color: #f8fafc;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            overflow: hidden;
        }

        .screen { position: fixed; top: 0; right: 0; bottom: 0; left: 0; display: none; }
        .screen.on { display: flex; }

        /* idle */
        #idle {
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 4vw;
        }
        #idle > * + * { margin-top: 2vh; }

        #idle img { max-height: 28vh; max-width: 60vw; object-fit: contain; }
        #idle h1 { margin: 0; font-size: 48px; font-size: clamp(28px, 5vw, 64px); letter-spacing: .02em; }
        #idle h1 + * { margin-top: 2vh; }
        #idle .tag { color: #94a3b8; font-size: 22px; font-size: clamp(16px, 2.2vw, 28px); }
        #clock { font-size: 72px; font-size: clamp(36px, 7vw, 96px); font-weight: 700; color: #3b82f6; font-variant-numeric: tabular-nums; }

        /* student */
        #card { padding: 3vh 3vw; }

        .left {
            flex: 0 0 32%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            background: #111c33;
            border: 1px solid rgba(255, 255, 255, .08);
            border-radius: 24px;
            padding: 3vh 2vw;
            text-align: center;
        }
        .left > * + * { margin-top: 2vh; }

        .photo {
            width: 26vw;
            height: 26vw;
            width: min(26vw, 44vh);
            height: min(26vw, 44vh);
            border-radius: 50%;
            object-fit: cover;
            border: 6px solid #3b82f6;
            background: #1e293b;
        }

        .name { font-size: 34px; font-size: clamp(22px, 3.2vw, 44px); font-weight: 800; line-height: 1.15; }
        .code { font-size: 26px; font-size: clamp(18px, 2.4vw, 32px); color: #3b82f6; font-weight: 700; letter-spacing: .06em; }
        .grade { font-size: 20px; font-size: clamp(14px, 1.8vw, 24px); color: #94a3b8; }

        .right { flex: 1; display: flex; flex-direction: column; min-width: 0; margin-left: 3vw; }
        .right > * + * { margin-top: 2.4vh; }

        .headline {
            border-radius: 20px;
            padding: 2.4vh 2vw;
            font-size: 36px;
            font-size: clamp(22px, 3.4vw, 46px);
            font-weight: 800;
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: rgba(59, 130, 246, .16);
            border: 1px solid rgba(59, 130, 246, .5);
        }

        .headline.attendance { background: rgba(34, 197, 94, .16); border-color: rgba(34, 197, 94, .55); }
        .headline.payment { background: rgba(34, 197, 94, .16); border-color: rgba(34, 197, 94, .55); }
        .headline.already { background: rgba(245, 158, 11, .16); border-color: rgba(245, 158, 11, .55); }
        .headline small { font-size: .5em; color: #94a3b8; font-weight: 600; white-space: nowrap; margin-left: 1vw; }

        .box {
            background: #111c33;
            border: 1px solid rgba(255, 255, 255, .08);
            border-radius: 20px;
            padding: 2vh 2vw;
            overflow: hidden;
        }

        .box h2 { margin: 0 0 1.4vh; font-size: 18px; font-size: clamp(14px, 1.7vw, 22px); color: #94a3b8; font-weight: 600; text-transform: uppercase; letter-spacing: .08em; }

        table { width: 100%; border-collapse: collapse; font-size: 24px; font-size: clamp(16px, 2vw, 28px); }
        td { padding: 1.2vh .6vw; border-top: 1px solid rgba(255, 255, 255, .08); vertical-align: middle; }
        tr:first-child td { border-top: 0; }
        .cat { color: #94a3b8; font-size: .75em; }
        td.right-cell { text-align: right; white-space: nowrap; }

        .pill { display: inline-block; padding: .3em .8em; border-radius: 999px; font-weight: 700; font-size: .8em; }
        .pill.paid { background: rgba(34, 197, 94, .2); color: #22c55e; }
        .pill.due { background: rgba(239, 68, 68, .2); color: #ef4444; }
        .pill.here { background: rgba(34, 197, 94, .2); color: #22c55e; }
        .pill.no { color: #94a3b8; }

        .total { display: flex; justify-content: space-between; font-size: 30px; font-size: clamp(20px, 2.6vw, 36px); font-weight: 800; padding-top: 1.2vh; border-top: 2px solid rgba(255, 255, 255, .08); margin-top: .6vh; }

        .due-box { border-color: rgba(239, 68, 68, .55); background: rgba(239, 68, 68, .1); }
        .due-box h2 { color: #ef4444; }
        .due-months { color: #ef4444; font-weight: 700; }

        .bar { position: fixed; left: 0; bottom: 0; height: 6px; background: #3b82f6; width: 0; }

        #setup {
            position: fixed;
            right: 16px;
            bottom: 16px;
            display: flex;
            align-items: center;
            color: #94a3b8;
            font-size: 13px;
        }
        #setup > * + * { margin-left: 8px; }

        #setup button {
            background: transparent;
            color: #94a3b8;
            border: 1px solid rgba(255, 255, 255, .08);
            border-radius: 10px;
            padding: 8px 12px;
            font-size: 13px;
            cursor: pointer;
        }

        .dot { width: 10px; height: 10px; border-radius: 50%; background: #22c55e; display: inline-block; }
        .dot.off { background: #ef4444; }

        @media (orientation: portrait) {
            #card { flex-direction: column; }
            .left { flex: 0 0 auto; flex-direction: row; justify-content: flex-start; text-align: left; }
            .left > * + * { margin-top: 0; margin-left: 2vw; }
            .photo { width: 22vw; height: 22vw; }
            .right { margin-left: 0; margin-top: 3vh; }
        }
    </style>
</head>
<body>

<div id="idle" class="screen on">
    @if ($institute['logo_url'])
        <img src="{{ $institute['logo_url'] }}" alt="">
    @endif
    <h1>{{ $institute['name'] }}</h1>
    @if ($institute['tagline'])
        <div class="tag">{{ $institute['tagline'] }}</div>
    @endif
    <div id="clock"></div>
    <div class="tag">Welcome! Please show your ID card.</div>
</div>

<div id="card" class="screen">
    <div class="left">
        <img class="photo" id="s-photo" alt="">
        <div>
            <div class="name" id="s-name"></div>
            <div class="code" id="s-code"></div>
            <div class="grade" id="s-grade"></div>
        </div>
    </div>

    <div class="right">
        <div class="headline" id="s-headline"><span id="s-headline-text"></span><small id="s-at"></small></div>

        <div class="box" id="s-paid-box" style="display:none">
            <h2>Paid now</h2>
            <table id="s-paid"></table>
            <div class="total"><span>Total</span><span id="s-paid-total"></span></div>
        </div>

        <div class="box due-box" id="s-due-box" style="display:none">
            <h2>Payment due</h2>
            <table id="s-due"></table>
        </div>

        <div class="box">
            <h2>Classes - <span id="s-month"></span></h2>
            <table id="s-classes"></table>
        </div>
    </div>
</div>

<div class="bar" id="bar"></div>

<div id="setup">
    <span class="dot" id="dot"></span>
    <span id="who">{{ auth()->user()->name ?? '' }}</span>
    <button type="button" id="fullscreen">Full screen</button>
</div>

<script>
    // ES5 only, for old Android tablets (StudentDisplayTest checks it).
    (function () {
        var FEED = @json(route('student-display.feed'));
        var SHOW_MS = @json($showSeconds) * 1000;
        var NO_PHOTO = 'data:image/svg+xml;utf8,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect width="100" height="100" fill="#1e293b"/><circle cx="50" cy="38" r="18" fill="#475569"/><path d="M16 92c4-20 18-30 34-30s30 10 34 30z" fill="#475569"/></svg>');
        var ENTITIES = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };

        var seq = null;
        var hideTimer = null;

        function $(id) { return document.getElementById(id); }
        function esc(s) {
            return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return ENTITIES[c]; });
        }
        function isHidden() { return document.hidden || document.webkitHidden || false; }
        function setClass(el, name, on) {
            var has = (' ' + el.className + ' ').indexOf(' ' + name + ' ') !== -1;
            if (on && !has) { el.className = (el.className + ' ' + name).replace(/^\s+/, ''); }
            if (!on && has) { el.className = (' ' + el.className + ' ').replace(' ' + name + ' ', ' ').replace(/^\s+|\s+$/g, ''); }
        }
        function pad(n) { return n < 10 ? '0' + n : String(n); }

        function tick() {
            var d = new Date();
            var h = d.getHours() % 12 || 12;
            $('clock').textContent = pad(h) + ':' + pad(d.getMinutes()) + ' ' + (d.getHours() < 12 ? 'AM' : 'PM');
        }

        function screen(name) {
            setClass($('idle'), 'on', name === 'idle');
            setClass($('card'), 'on', name === 'card');
        }

        function rows(list, fn) {
            var out = '';
            for (var i = 0; i < list.length; i++) { out += fn(list[i]); }
            return out;
        }

        function show(card) {
            var s = card.student || {};
            var photo = $('s-photo');
            photo.onerror = function () { this.onerror = null; this.src = NO_PHOTO; };
            photo.src = s.photo || NO_PHOTO;
            $('s-name').textContent = s.name || '';
            $('s-code').textContent = s.code || '';
            $('s-grade').textContent = s.grade || '';

            var already = /already/i.test(card.headline || '');
            $('s-headline').className = 'headline ' + card.event + (already ? ' already' : '');
            $('s-headline-text').textContent = (card.event === 'scan' ? '' : (already ? '\u26A0 ' : '\u2714 ')) + (card.headline || '');
            $('s-at').textContent = card.at || '';
            $('s-month').textContent = card.month || '';

            var paid = card.paid_now || [];
            $('s-paid-box').style.display = paid.length ? '' : 'none';
            $('s-paid').innerHTML = rows(paid, function (p) {
                return '<tr><td>' + esc(p['class']) + '</td><td class="cat">' + esc(p.month) + '</td><td class="right-cell">Rs. ' + esc(p.amount) + '</td></tr>';
            });
            $('s-paid-total').textContent = 'Rs. ' + (card.paid_now_total === null || card.paid_now_total === undefined ? '' : card.paid_now_total);

            var due = card.due || [];
            $('s-due-box').style.display = due.length ? '' : 'none';
            $('s-due').innerHTML = rows(due, function (d) {
                var months = [];
                for (var i = 0; i < (d.months || []).length; i++) { months.push(esc(d.months[i])); }
                return '<tr><td>' + esc(d['class']) + '</td><td class="right-cell due-months">' + months.join(', ') + '</td></tr>';
            });

            var fee = { paid: '<span class="pill paid">\u2714 Paid</span>', due: '<span class="pill due">\u2716 Due</span>' };
            $('s-classes').innerHTML = rows(card.classes || [], function (c) {
                return '<tr><td>' + esc(c.name) + (c.category ? '<div class="cat">' + esc(c.category) + '</div>' : '') + '</td>'
                    + '<td class="right-cell">' + (c.attended_at ? '<span class="pill here">Present ' + esc(c.attended_at) + '</span>' : '') + '</td>'
                    + '<td class="right-cell">' + (fee[c.fee] || '') + '</td></tr>';
            }) || '<tr><td class="cat">No active classes</td></tr>';

            screen('card');

            // progress bar, then back to the welcome screen
            var bar = $('bar');
            var raf = window.requestAnimationFrame || window.webkitRequestAnimationFrame || function (f) { return setTimeout(f, 16); };
            bar.style.webkitTransition = bar.style.transition = 'none';
            bar.style.width = '100%';
            raf(function () {
                raf(function () {
                    bar.style.webkitTransition = bar.style.transition = 'width ' + SHOW_MS + 'ms linear';
                    bar.style.width = '0';
                });
            });

            clearTimeout(hideTimer);
            hideTimer = setTimeout(function () { screen('idle'); }, SHOW_MS);
        }

        function next() { setTimeout(poll, isHidden() ? 5000 : 1500); }

        function poll() {
            var xhr = new XMLHttpRequest();
            xhr.open('GET', FEED + '?seq=' + (seq === null ? -1 : seq) + '&_=' + new Date().getTime(), true);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.timeout = 10000;
            xhr.onreadystatechange = function () {
                if (xhr.readyState !== 4) { return; }

                if (xhr.status === 401 || xhr.status === 419) {
                    location.reload(); // logged out: go to the login page
                    return;
                }

                var data = null;
                if (xhr.status === 200) {
                    try { data = JSON.parse(xhr.responseText); } catch (e) { data = null; }
                }

                if (data) {
                    setClass($('dot'), 'off', false);
                    // (the server sends only a student scanned in the last seconds)
                    if (data.card) {
                        try { show(data.card); } catch (e) { /* a bad card: keep going */ }
                    }
                    seq = data.seq;
                } else {
                    setClass($('dot'), 'off', true);
                }
                next();
            };
            try { xhr.send(); } catch (e) { setClass($('dot'), 'off', true); next(); }
        }

        // keep the tablet screen on (new browsers only)
        function wake() {
            try {
                if (navigator.wakeLock && navigator.wakeLock.request) {
                    navigator.wakeLock.request('screen')['catch'](function () { /* not allowed: fine */ });
                }
            } catch (e) { /* not supported: fine */ }
        }

        $('fullscreen').addEventListener('click', function () {
            var el = document.documentElement;
            var go = el.requestFullscreen || el.webkitRequestFullscreen || el.webkitRequestFullScreen;
            if (go) { go.call(el); }
            wake();
        });
        function onFullscreen() {
            $('setup').style.opacity = (document.fullscreenElement || document.webkitFullscreenElement) ? '.25' : '1';
        }
        document.addEventListener('fullscreenchange', onFullscreen);
        document.addEventListener('webkitfullscreenchange', onFullscreen);
        document.addEventListener('visibilitychange', function () { if (!isHidden()) { wake(); } });

        tick();
        setInterval(tick, 10000);
        wake();
        poll();
    })();
</script>
</body>
</html>
