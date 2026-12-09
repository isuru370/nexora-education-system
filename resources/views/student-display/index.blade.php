<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Student Display - {{ $institute['name'] }}</title>
    <style>
        :root {
            --bg: #0f172a;
            --panel: #111c33;
            --line: rgba(255, 255, 255, .08);
            --text: #f8fafc;
            --muted: #94a3b8;
            --blue: #3b82f6;
            --green: #22c55e;
            --red: #ef4444;
            --amber: #f59e0b;
        }

        * { box-sizing: border-box; }

        html, body {
            margin: 0;
            height: 100%;
            background: var(--bg);
            color: var(--text);
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            overflow: hidden;
        }

        .screen { position: fixed; inset: 0; display: none; }
        .screen.on { display: flex; }

        /* idle */
        #idle {
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 2vh;
            text-align: center;
            padding: 4vw;
        }

        #idle img { max-height: 28vh; max-width: 60vw; object-fit: contain; }
        #idle h1 { margin: 0; font-size: clamp(28px, 5vw, 64px); letter-spacing: .02em; }
        #idle .tag { color: var(--muted); font-size: clamp(16px, 2.2vw, 28px); }
        #clock { font-size: clamp(36px, 7vw, 96px); font-weight: 700; color: var(--blue); font-variant-numeric: tabular-nums; }

        /* student */
        #card { padding: 3vh 3vw; gap: 3vw; }

        .left {
            flex: 0 0 32%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 2vh;
            background: var(--panel);
            border: 1px solid var(--line);
            border-radius: 24px;
            padding: 3vh 2vw;
            text-align: center;
        }

        .photo {
            width: min(26vw, 44vh);
            height: min(26vw, 44vh);
            border-radius: 50%;
            object-fit: cover;
            border: 6px solid var(--blue);
            background: #1e293b;
        }

        .name { font-size: clamp(22px, 3.2vw, 44px); font-weight: 800; line-height: 1.15; }
        .code { font-size: clamp(18px, 2.4vw, 32px); color: var(--blue); font-weight: 700; letter-spacing: .06em; }
        .grade { font-size: clamp(14px, 1.8vw, 24px); color: var(--muted); }

        .right { flex: 1; display: flex; flex-direction: column; gap: 2.4vh; min-width: 0; }

        .headline {
            border-radius: 20px;
            padding: 2.4vh 2vw;
            font-size: clamp(22px, 3.4vw, 46px);
            font-weight: 800;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1vw;
            background: rgba(59, 130, 246, .16);
            border: 1px solid rgba(59, 130, 246, .5);
        }

        .headline.attendance { background: rgba(34, 197, 94, .16); border-color: rgba(34, 197, 94, .55); }
        .headline.payment { background: rgba(34, 197, 94, .16); border-color: rgba(34, 197, 94, .55); }
        .headline.already { background: rgba(245, 158, 11, .16); border-color: rgba(245, 158, 11, .55); }
        .headline small { font-size: .5em; color: var(--muted); font-weight: 600; white-space: nowrap; }

        .box {
            background: var(--panel);
            border: 1px solid var(--line);
            border-radius: 20px;
            padding: 2vh 2vw;
            overflow: hidden;
        }

        .box h2 { margin: 0 0 1.4vh; font-size: clamp(14px, 1.7vw, 22px); color: var(--muted); font-weight: 600; text-transform: uppercase; letter-spacing: .08em; }

        table { width: 100%; border-collapse: collapse; font-size: clamp(16px, 2vw, 28px); }
        td { padding: 1.2vh .6vw; border-top: 1px solid var(--line); vertical-align: middle; }
        tr:first-child td { border-top: 0; }
        .cat { color: var(--muted); font-size: .75em; }
        td.right-cell { text-align: right; white-space: nowrap; }

        .pill { display: inline-block; padding: .3em .8em; border-radius: 999px; font-weight: 700; font-size: .8em; }
        .pill.paid { background: rgba(34, 197, 94, .2); color: var(--green); }
        .pill.due { background: rgba(239, 68, 68, .2); color: var(--red); }
        .pill.here { background: rgba(34, 197, 94, .2); color: var(--green); }
        .pill.no { color: var(--muted); }

        .total { display: flex; justify-content: space-between; font-size: clamp(20px, 2.6vw, 36px); font-weight: 800; padding-top: 1.2vh; border-top: 2px solid var(--line); margin-top: .6vh; }

        .due-box { border-color: rgba(239, 68, 68, .55); background: rgba(239, 68, 68, .1); }
        .due-box h2 { color: var(--red); }
        .due-months { color: var(--red); font-weight: 700; }

        .bar { position: fixed; left: 0; bottom: 0; height: 6px; background: var(--blue); width: 0; }

        #setup {
            position: fixed;
            right: 16px;
            bottom: 16px;
            display: flex;
            gap: 8px;
            align-items: center;
            color: var(--muted);
            font-size: 13px;
        }

        #setup button {
            background: transparent;
            color: var(--muted);
            border: 1px solid var(--line);
            border-radius: 10px;
            padding: 8px 12px;
            font-size: 13px;
            cursor: pointer;
        }

        .dot { width: 10px; height: 10px; border-radius: 50%; background: var(--green); display: inline-block; }
        .dot.off { background: var(--red); }

        @media (orientation: portrait) {
            #card { flex-direction: column; }
            .left { flex: 0 0 auto; flex-direction: row; justify-content: flex-start; text-align: left; }
            .photo { width: 22vw; height: 22vw; }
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
    (function () {
        const FEED = @json(route('student-display.feed'));
        const SHOW_MS = @json($showSeconds) * 1000;
        const NO_PHOTO = 'data:image/svg+xml;utf8,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect width="100" height="100" fill="#1e293b"/><circle cx="50" cy="38" r="18" fill="#475569"/><path d="M16 92c4-20 18-30 34-30s30 10 34 30z" fill="#475569"/></svg>');

        let seq = null;
        let hideTimer = null;

        const $ = (id) => document.getElementById(id);
        const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

        function tick() {
            $('clock').textContent = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        }

        function screen(name) {
            $('idle').classList.toggle('on', name === 'idle');
            $('card').classList.toggle('on', name === 'card');
        }

        function show(card) {
            const s = card.student;
            $('s-photo').src = s.photo || NO_PHOTO;
            $('s-photo').onerror = function () { this.onerror = null; this.src = NO_PHOTO; };
            $('s-name').textContent = s.name || '';
            $('s-code').textContent = s.code || '';
            $('s-grade').textContent = s.grade || '';

            const head = $('s-headline');
            head.className = 'headline ' + card.event + (/already/i.test(card.headline) ? ' already' : '');
            $('s-headline-text').textContent = (card.event === 'scan' ? '' : (/already/i.test(card.headline) ? '⚠ ' : '✔ ')) + card.headline;
            $('s-at').textContent = card.at;
            $('s-month').textContent = card.month;

            const paid = card.paid_now || [];
            $('s-paid-box').style.display = paid.length ? '' : 'none';
            $('s-paid').innerHTML = paid.map((p) => `<tr><td>${esc(p.class)}</td><td class="cat">${esc(p.month)}</td><td class="right-cell">Rs. ${esc(p.amount)}</td></tr>`).join('');
            $('s-paid-total').textContent = 'Rs. ' + card.paid_now_total;

            const due = card.due || [];
            $('s-due-box').style.display = due.length ? '' : 'none';
            $('s-due').innerHTML = due.map((d) => `<tr><td>${esc(d.class)}</td><td class="right-cell due-months">${d.months.map(esc).join(', ')}</td></tr>`).join('');

            const fee = { paid: '<span class="pill paid">✔ Paid</span>', due: '<span class="pill due">✖ Due</span>' };
            $('s-classes').innerHTML = (card.classes || []).map((c) => `<tr>
                <td>${esc(c.name)}${c.category ? `<div class="cat">${esc(c.category)}</div>` : ''}</td>
                <td class="right-cell">${c.attended_at ? `<span class="pill here">Present ${esc(c.attended_at)}</span>` : ''}</td>
                <td class="right-cell">${fee[c.fee] || ''}</td>
            </tr>`).join('') || '<tr><td class="cat">No active classes</td></tr>';

            screen('card');

            // progress bar, then back to the welcome screen
            const bar = $('bar');
            bar.style.transition = 'none';
            bar.style.width = '100%';
            requestAnimationFrame(() => requestAnimationFrame(() => {
                bar.style.transition = `width ${SHOW_MS}ms linear`;
                bar.style.width = '0';
            }));

            clearTimeout(hideTimer);
            hideTimer = setTimeout(() => screen('idle'), SHOW_MS);
        }

        async function poll() {
            try {
                const res = await fetch(FEED + '?seq=' + (seq === null ? -1 : seq), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    cache: 'no-store',
                });

                if (res.status === 401 || res.status === 419) {
                    location.reload(); // logged out: go to the login page
                    return;
                }

                const data = await res.json();
                $('dot').classList.remove('off');

                // (the server sends only a student scanned in the last seconds)
                if (data.card) {
                    show(data.card);
                }
                seq = data.seq;
            } catch (e) {
                $('dot').classList.add('off');
            } finally {
                setTimeout(poll, document.hidden ? 5000 : 1500);
            }
        }

        // keep the tablet screen on
        async function wake() {
            try {
                if ('wakeLock' in navigator) await navigator.wakeLock.request('screen');
            } catch (e) { /* not allowed: fine */ }
        }

        $('fullscreen').addEventListener('click', () => {
            const el = document.documentElement;
            (el.requestFullscreen || el.webkitRequestFullscreen || function () {}).call(el);
            wake();
        });
        document.addEventListener('fullscreenchange', () => {
            $('setup').style.opacity = document.fullscreenElement ? '.25' : '1';
        });
        document.addEventListener('visibilitychange', () => { if (!document.hidden) wake(); });

        tick();
        setInterval(tick, 10000);
        wake();
        poll();
    })();
</script>
</body>
</html>
