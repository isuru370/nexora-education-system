<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Dashboard banners · Nexora Monitor</title>
    <style>
        :root { --bg: #f1f5f9; --card: #fff; --line: #e2e8f0; --text: #0f172a; --muted: #64748b; }
        @media (prefers-color-scheme: dark) {
            :root { --bg: #0f172a; --card: #111c33; --line: rgba(255,255,255,.08); --text: #f8fafc; --muted: #94a3b8; }
        }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--text); font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Noto Sans Sinhala", sans-serif; }
        .wrap { max-width: 1100px; margin: 0 auto; padding: 20px 16px 40px; }
        header { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; margin-bottom: 18px; }
        h1 { margin: 0; font-size: 1.4rem; }
        h2 { font-size: 1.05rem; margin: 0 0 12px; }
        .muted { color: var(--muted); font-size: .88rem; }
        .btn { border: 1px solid var(--line); background: var(--card); color: var(--text); border-radius: 10px; padding: 8px 14px; font-size: .9rem; cursor: pointer; text-decoration: none; display: inline-block; }
        .btn.primary { background: #3b82f6; border-color: #3b82f6; color: #fff; }
        .btn.danger { color: #b91c1c; }
        .btn.small { padding: 4px 10px; font-size: .8rem; }
        .flash { padding: 10px 14px; border-radius: 10px; margin-bottom: 14px; }
        .flash.ok { background: #dcfce7; color: #166534; }
        .flash.err { background: #fee2e2; color: #991b1b; }
        .card { background: var(--card); border: 1px solid var(--line); border-radius: 14px; padding: 16px; margin-bottom: 16px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
        label { display: block; font-size: .82rem; font-weight: 600; margin-bottom: 4px; }
        input[type=text], input[type=date], input[type=url], select, textarea { width: 100%; padding: 8px 10px; border: 1px solid var(--line); border-radius: 8px; background: var(--bg); color: var(--text); font: inherit; }
        .checks label { display: inline-flex; gap: 6px; align-items: center; font-weight: 400; margin-right: 14px; }
        .templates { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; font-size: .88rem; }
        th, td { text-align: left; padding: 8px; border-bottom: 1px solid var(--line); vertical-align: top; }
        .pill { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: .75rem; font-weight: 800; }
        .pill.on { background: #dcfce7; color: #166534; }
        .pill.off { background: #e2e8f0; color: #475569; }
        .pill.now { background: #dbeafe; color: #1e40af; }
        .row-actions { display: flex; gap: 6px; flex-wrap: wrap; }
        .row-actions form { margin: 0; }
    </style>
</head>
<body>
<div class="wrap">
    <header>
        <div>
            <h1>🎉 Dashboard banners</h1>
            <div class="muted">Shown on the dashboards of the institutes (admin, cashier, teacher) on their dates. Institutes update within 10 minutes. Users cannot close them; turn one off here.</div>
        </div>
        <a class="btn" href="{{ route('nexora-monitor.index') }}">← Monitor</a>
    </header>

    @if (session('success'))
        <div class="flash ok">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="flash err">{{ implode(' ', $errors->all()) }}</div>
    @endif

    @php
        $form = $edit ?? null;
        $value = fn ($field, $default = '') => old($field, $form ? ($form->{$field} instanceof \Carbon\Carbon ? $form->{$field}->toDateString() : $form->{$field}) : $default);
        $formRoles = old('roles', $form ? $form->roles : array_keys($roles));
        $formSites = old('sites', $form ? ($form->sites ?? []) : []);
        $allSites = old('all_sites', $form ? ($form->sites === null ? '1' : '') : '1');
    @endphp

    <div class="card">
        <h2>{{ $form ? 'Edit banner #' . $form->id : 'Add a banner' }}</h2>

        @unless ($form)
            <div class="templates">
                <span class="muted" style="align-self:center">Start from:</span>
                @foreach ([
                    'new_year' => '🎆 New Year (EN)', 'new_year_si' => '🎆 නව වසර (සිං)', 'avurudu' => '🌼 අලුත් අවුරුද්ද',
                    'vesak' => '🏮 වෙසක්', 'christmas' => '🎄 Christmas', 'deepavali' => '🪔 Deepavali', 'feature' => '🆕 New feature',
                ] as $key => $label)
                    <button type="button" class="btn small" data-template="{{ $key }}">{{ $label }}</button>
                @endforeach
            </div>
        @endunless

        <form method="POST" action="{{ $form ? route('nexora-monitor.banners.update', $form) : route('nexora-monitor.banners.store') }}" id="bannerForm">
            @csrf
            @if ($form) @method('PUT') @endif

            <div class="grid">
                <div style="grid-column: span 2">
                    <label>Title</label>
                    <input type="text" name="title" maxlength="120" required value="{{ $value('title') }}">
                </div>
                <div>
                    <label>Language</label>
                    <select name="language">
                        <option value="si" @selected($value('language', 'si') === 'si')>සිංහල</option>
                        <option value="en" @selected($value('language', 'si') === 'en')>English</option>
                    </select>
                </div>
                <div>
                    <label>Design</label>
                    <select name="theme">
                        @foreach ($themes as $key => $label)
                            <option value="{{ $key }}" @selected($value('theme', 'plain') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div style="margin-top:12px">
                <label>Message</label>
                <textarea name="message" rows="2" maxlength="500">{{ $value('message') }}</textarea>
            </div>

            <div class="grid" style="margin-top:12px">
                <div>
                    <label>From</label>
                    <input type="date" name="starts_on" required value="{{ $value('starts_on', now()->toDateString()) }}">
                </div>
                <div>
                    <label>To (last day)</label>
                    <input type="date" name="ends_on" required value="{{ $value('ends_on', now()->addDays(2)->toDateString()) }}">
                </div>
                <div>
                    <label>Link (optional, https:// or /path)</label>
                    <input type="text" name="link_url" maxlength="255" value="{{ $value('link_url') }}" placeholder="/student-class-enrollments/quick">
                </div>
                <div>
                    <label>Link text</label>
                    <input type="text" name="link_text" maxlength="60" value="{{ $value('link_text') }}" placeholder="Open">
                </div>
            </div>

            <div style="margin-top:12px" class="checks">
                <label style="display:block;font-weight:600">Who sees it</label>
                @foreach ($roles as $key => $label)
                    <label><input type="checkbox" name="roles[]" value="{{ $key }}" @checked(in_array($key, (array) $formRoles, true))> {{ $label }}</label>
                @endforeach
            </div>

            <div style="margin-top:12px" class="checks">
                <label style="display:block;font-weight:600">Institutes</label>
                <label><input type="checkbox" name="all_sites" value="1" id="allSites" @checked($allSites)> <strong>Every institute</strong></label>
                <span id="siteList">
                    @foreach ($sites as $host => $name)
                        <label><input type="checkbox" name="sites[]" value="{{ $host }}" @checked(in_array($host, (array) $formSites, true))> {{ $name }}</label>
                    @endforeach
                </span>
            </div>

            <div style="margin-top:16px;display:flex;gap:8px">
                <button class="btn primary" type="submit">{{ $form ? 'Save changes' : 'Add banner' }}</button>
                @if ($form)
                    <a class="btn" href="{{ route('nexora-monitor.banners.index') }}">Cancel</a>
                @endif
            </div>
        </form>
    </div>

    <div class="card">
        <h2>Banners</h2>
        @if ($banners->isEmpty())
            <div class="muted">No banners yet.</div>
        @else
            <table>
                <thead>
                    <tr><th>Banner</th><th>Dates</th><th>Who / where</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                    @foreach ($banners as $banner)
                        @php($showingNow = $banner->is_active && $banner->starts_on->lte(today()) && $banner->ends_on->gte(today()))
                        <tr>
                            <td>
                                <strong>{{ $banner->title }}</strong>
                                <div class="muted">{{ $themes[$banner->theme] ?? $banner->theme }} · {{ $banner->language === 'si' ? 'සිංහල' : 'English' }}</div>
                                @if ($banner->message)<div class="muted">{{ \Illuminate\Support\Str::limit($banner->message, 90) }}</div>@endif
                            </td>
                            <td>{{ $banner->starts_on->format('d M Y') }}<br>– {{ $banner->ends_on->format('d M Y') }}</td>
                            <td>
                                {{ collect($banner->roles)->map(fn ($r) => $roles[$r] ?? $r)->implode(', ') }}
                                <div class="muted">{{ $banner->sites === null ? 'Every institute' : collect($banner->sites)->map(fn ($h) => $sites[$h] ?? $h)->implode(', ') }}</div>
                            </td>
                            <td>
                                @if ($showingNow)
                                    <span class="pill now">Showing now</span>
                                @elseif ($banner->is_active && $banner->ends_on->lt(today()))
                                    <span class="pill off">Ended</span>
                                @else
                                    <span class="pill {{ $banner->is_active ? 'on' : 'off' }}">{{ $banner->is_active ? 'On' : 'Off' }}</span>
                                @endif
                            </td>
                            <td>
                                <div class="row-actions">
                                    <form method="POST" action="{{ route('nexora-monitor.banners.toggle', $banner) }}">
                                        @csrf
                                        <button class="btn small" type="submit">{{ $banner->is_active ? 'Turn off' : 'Turn on' }}</button>
                                    </form>
                                    <a class="btn small" href="{{ route('nexora-monitor.banners.index', ['edit' => $banner->id]) }}">Edit</a>
                                    <form method="POST" action="{{ route('nexora-monitor.banners.destroy', $banner) }}" onsubmit="return confirm('Delete this banner?');">
                                        @csrf @method('DELETE')
                                        <button class="btn small danger" type="submit">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>

<script>
(function () {
    const templates = @json($templates);
    const form = document.getElementById('bannerForm');
    document.querySelectorAll('[data-template]').forEach((button) => {
        button.addEventListener('click', () => {
            const t = templates[button.dataset.template];
            if (!t) return;
            ['title', 'message', 'language', 'theme', 'starts_on', 'ends_on'].forEach((field) => {
                if (t[field] !== undefined && t[field] !== '') form.elements[field].value = t[field];
            });
            if (!t.starts_on) form.elements.starts_on.focus();
        });
    });
    const all = document.getElementById('allSites');
    const list = document.getElementById('siteList');
    const sync = () => { list.style.opacity = all.checked ? '.4' : '1'; list.querySelectorAll('input').forEach((i) => { i.disabled = all.checked; }); };
    all.addEventListener('change', sync);
    sync();
})();
</script>
</body>
</html>
