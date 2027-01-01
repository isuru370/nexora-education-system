<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Nexora Monitor</title>
    <style>
        :root { --bg: #f1f5f9; --card: #fff; --line: #e2e8f0; --text: #0f172a; --muted: #64748b; }
        @media (prefers-color-scheme: dark) {
            :root { --bg: #0f172a; --card: #111c33; --line: rgba(255,255,255,.08); --text: #f8fafc; --muted: #94a3b8; }
        }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--text); font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        .wrap { max-width: 1200px; margin: 0 auto; padding: 20px 16px 40px; }
        header { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; margin-bottom: 18px; }
        h1 { margin: 0; font-size: 1.4rem; }
        .muted { color: var(--muted); font-size: .88rem; }
        .actions { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
        .btn { border: 1px solid var(--line); background: var(--card); color: var(--text); border-radius: 10px; padding: 8px 14px; font-size: .9rem; cursor: pointer; text-decoration: none; }
        .btn.primary { background: #3b82f6; border-color: #3b82f6; color: #fff; }
        .flash { padding: 10px 14px; border-radius: 10px; margin-bottom: 14px; }
        .flash.ok { background: #dcfce7; color: #166534; }
        .flash.err { background: #fee2e2; color: #991b1b; }
        .summary { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 10px; margin-bottom: 18px; }
        .tile { background: var(--card); border: 1px solid var(--line); border-radius: 12px; padding: 12px 14px; }
        .tile .n { font-size: 1.6rem; font-weight: 800; }
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(340px, 1fr)); gap: 14px; }
        .site { background: var(--card); border: 1px solid var(--line); border-left: 6px solid #22c55e; border-radius: 14px; padding: 14px 16px; }
        .site.warn { border-left-color: #f59e0b; }
        .site.fail { border-left-color: #ef4444; }
        .site.down { border-left-color: #7f1d1d; }
        .site-head { display: flex; justify-content: space-between; gap: 8px; align-items: flex-start; }
        .site h2 { margin: 0; font-size: 1.05rem; }
        .site a { color: inherit; }
        .pill { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: .75rem; font-weight: 800; white-space: nowrap; }
        .pill.ok { background: #dcfce7; color: #166534; }
        .pill.warn { background: #fef3c7; color: #92400e; }
        .pill.fail { background: #fee2e2; color: #991b1b; }
        .pill.down { background: #7f1d1d; color: #fff; }
        dl { display: grid; grid-template-columns: auto 1fr; gap: 4px 12px; margin: 12px 0 0; font-size: .88rem; }
        dt { color: var(--muted); }
        dd { margin: 0; word-break: break-word; }
        .problem { margin-top: 10px; font-size: .85rem; padding: 8px 10px; border-radius: 8px; background: rgba(245, 158, 11, .12); }
        .problem.fail, .problem.down { background: rgba(239, 68, 68, .12); }
        details { margin-top: 10px; font-size: .85rem; }
        summary { cursor: pointer; color: var(--muted); }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        td { padding: 5px 4px; border-top: 1px solid var(--line); vertical-align: top; }
    </style>
</head>
<body>
@php
    $label = ['ok' => 'All good', 'warn' => 'Needs a look', 'fail' => 'Problem', 'down' => 'Site down'];
    $value = fn ($site, $key) => collect($site['health']['checks'] ?? [])->firstWhere('key', $key)['value'] ?? '-';
    $counts = array_count_values(array_column($report['sites'], 'status'));
    $first = collect($report['sites'])->first(fn ($s) => $s['health']);
@endphp
<div class="wrap">
    <header>
        <div>
            <h1>Nexora Monitor</h1>
            <div class="muted">Checked {{ $report['checked_at'] }} &middot; refreshes every 2 minutes</div>
        </div>
        <div class="actions">
            <a class="btn" href="{{ route('nexora-monitor.index') }}">Refresh</a>
            <a class="btn" href="{{ route('nexora-monitor.banners.index') }}">🎉 Dashboard banners</a>
            <form method="POST" action="{{ route('nexora-monitor.send') }}">
                @csrf
                <button class="btn primary" type="submit" @disabled(!$email) title="{{ $email ? 'To: ' . $email : 'NEXORA_MONITOR_EMAIL is not set' }}">Email report now</button>
            </form>
            <form method="POST" action="{{ route('nexora-monitor.logout') }}">
                @csrf
                <button class="btn" type="submit">Sign out</button>
            </form>
        </div>
    </header>

    @if (session('success'))
        <div class="flash ok">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="flash err">{{ session('error') }}</div>
    @endif

    <div class="summary">
        <div class="tile"><div class="muted">Institutes</div><div class="n">{{ count($report['sites']) }}</div></div>
        <div class="tile"><div class="muted">All good</div><div class="n" style="color:#16a34a">{{ $counts['ok'] ?? 0 }}</div></div>
        <div class="tile"><div class="muted">Needs a look</div><div class="n" style="color:#d97706">{{ ($counts['warn'] ?? 0) + ($counts['fail'] ?? 0) }}</div></div>
        <div class="tile"><div class="muted">Down</div><div class="n" style="color:#dc2626">{{ $counts['down'] ?? 0 }}</div></div>
        @if ($first)
            @foreach ($report['server'] ?? [] as $check)
                <div class="tile" @if ($check['status'] !== 'ok') style="border-color:{{ $check['status'] === 'fail' ? '#ef4444' : '#f59e0b' }}" @endif>
                    <div class="muted">{{ $check['label'] }}</div>
                    <div style="font-weight:700;margin-top:4px">{{ $check['value'] }}</div>
                </div>
            @endforeach
        @endif
    </div>

    <div class="grid">
        @foreach ($report['sites'] as $site)
            <div class="site {{ $site['status'] }}">
                <div class="site-head">
                    <div>
                        <h2><a href="{{ $site['url'] }}" target="_blank" rel="noopener">{{ $site['name'] }}</a></h2>
                        <div class="muted">{{ parse_url($site['url'], PHP_URL_HOST) }}{{ $site['ms'] ? ' · ' . $site['ms'] . ' ms' : '' }}</div>
                    </div>
                    <span class="pill {{ $site['status'] }}">{{ $label[$site['status']] ?? $site['status'] }}</span>
                </div>

                @if ($site['detail'])
                    <div class="problem {{ $site['status'] }}">{{ $site['detail'] }}</div>
                @endif

                @if ($site['health'])
                    <dl>
                        <dt>Backup</dt><dd>{{ $value($site, 'backup') }}</dd>
                        <dt>Scheduler</dt><dd>{{ $value($site, 'scheduler') }}</dd>
                        @if (!empty($site['health']['today']))
                            <dt>Today</dt>
                            <dd>{{ number_format($site['health']['today']['payments']) }} payments (Rs. {{ number_format($site['health']['today']['collected'], 2) }}) &middot; {{ number_format($site['health']['today']['attendance']) }} attendance</dd>
                        @endif
                        @if (!empty($site['health']['sizes']))
                            <dt>Data</dt><dd>{{ number_format($site['health']['sizes']['students']) }} students &middot; DB {{ $site['health']['sizes']['database'] ?? '-' }} &middot; files {{ $site['health']['sizes']['files'] }}</dd>
                        @endif
                    </dl>

                    @foreach ($site['problems'] as $check)
                        <div class="problem {{ $check['status'] }}">
                            <strong>{{ $check['label'] }}:</strong> {{ $check['value'] }}
                            @if (!empty($check['detail']))
                                <div class="muted">{{ $check['detail'] }}</div>
                            @endif
                        </div>
                    @endforeach

                    <details>
                        <summary>All checks</summary>
                        <table>
                            @foreach ($site['health']['checks'] as $check)
                                <tr>
                                    <td>{{ $check['label'] }}</td>
                                    <td>{{ $check['value'] }}</td>
                                    <td style="text-align:right"><span class="pill {{ $check['status'] }}">{{ strtoupper($check['status']) }}</span></td>
                                </tr>
                            @endforeach
                        </table>
                    </details>
                @endif
            </div>
        @endforeach
    </div>
</div>
<script>
    setTimeout(() => location.reload(), 120000);
</script>
</body>
</html>
