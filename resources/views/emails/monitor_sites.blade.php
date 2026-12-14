<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #0f172a; line-height: 1.5; margin: 0; padding: 16px;">
    @php
        $colors = ['ok' => ['#dcfce7', '#166534'], 'warn' => ['#fef3c7', '#92400e'], 'fail' => ['#fee2e2', '#991b1b'], 'down' => ['#7f1d1d', '#ffffff']];
        $pill = fn ($s) => '<span style="display:inline-block;padding:2px 10px;border-radius:999px;font-size:12px;font-weight:bold;background:' . ($colors[$s][0] ?? '#e2e8f0') . ';color:' . ($colors[$s][1] ?? '#334155') . '">' . strtoupper(e($s)) . '</span>';
        $value = fn ($site, $key) => collect($site['health']['checks'] ?? [])->firstWhere('key', $key)['value'] ?? '-';
    @endphp

    <h2 style="margin: 0 0 4px;">Nexora {{ $alerts ? 'alert' : 'daily report' }}</h2>
    <p style="margin: 0 0 16px; color: #64748b;">{{ $report['checked_at'] }}</p>

    @if ($alerts)
        <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:12px 14px;margin-bottom:16px;max-width:760px">
            @foreach ($alerts as $line)
                <div style="margin:2px 0">{{ $line }}</div>
            @endforeach
        </div>
    @endif

    <table cellpadding="0" cellspacing="0" style="border-collapse: collapse; width: 100%; max-width: 760px; font-size: 13px;">
        <tr style="color:#64748b;text-align:left">
            <th style="padding:6px 8px 6px 0">Institute</th>
            <th style="padding:6px 8px"></th>
            <th style="padding:6px 8px">Backup</th>
            <th style="padding:6px 8px">Yesterday</th>
        </tr>
        @foreach ($report['sites'] as $site)
            <tr>
                <td style="padding: 8px 8px 8px 0; border-top: 1px solid #e2e8f0; vertical-align: top;">
                    <strong>{{ $site['name'] }}</strong>
                    @if ($site['detail'])
                        <div style="color:#991b1b;font-size:12px">{{ $site['detail'] }}</div>
                    @endif
                    @foreach ($site['problems'] as $check)
                        <div style="color:#92400e;font-size:12px">{{ $check['label'] }}: {{ $check['value'] }}</div>
                    @endforeach
                </td>
                <td style="padding: 8px; border-top: 1px solid #e2e8f0; vertical-align: top;">{!! $pill($site['status']) !!}</td>
                <td style="padding: 8px; border-top: 1px solid #e2e8f0; vertical-align: top;">{{ $value($site, 'backup') }}</td>
                <td style="padding: 8px; border-top: 1px solid #e2e8f0; vertical-align: top; white-space: nowrap;">
                    @if (!empty($site['health']['yesterday']))
                        {{ number_format($site['health']['yesterday']['payments']) }} payments<br>
                        Rs. {{ number_format($site['health']['yesterday']['collected'], 2) }}<br>
                        {{ number_format($site['health']['yesterday']['attendance']) }} attendance
                    @else
                        -
                    @endif
                </td>
            </tr>
        @endforeach
    </table>

    @php($first = collect($report['sites'])->first(fn ($s) => $s['health']))
    @if ($first)
        <p style="margin: 16px 0 0; color: #334155; font-size: 13px;">
            <strong>Server (all institutes):</strong>
            @foreach ($report['server'] ?? [] as $check)
                {{ $check['label'] }} <span style="color:{{ $check['status'] === 'ok' ? '#334155' : ($check['status'] === 'fail' ? '#991b1b' : '#92400e') }}">{{ $check['value'] }}</span>@if (!$loop->last) &middot; @endif
            @endforeach
        </p>
    @endif

    <p style="margin-top: 16px;"><a href="{{ $url }}">Open Nexora Monitor</a></p>
</body>
</html>
