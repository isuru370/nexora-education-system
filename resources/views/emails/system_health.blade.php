<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #0f172a; line-height: 1.5; margin: 0; padding: 16px;">
    @php
        $colors = ['ok' => ['#dcfce7', '#166534'], 'warn' => ['#fef3c7', '#92400e'], 'fail' => ['#fee2e2', '#991b1b'], 'success' => ['#dcfce7', '#166534'], 'failed' => ['#fee2e2', '#991b1b'], 'pending' => ['#fef3c7', '#92400e']];
        $label = ['ok' => 'All good', 'warn' => 'Needs a look', 'fail' => 'Problem'];
        $pill = fn ($s) => '<span style="display:inline-block;padding:2px 10px;border-radius:999px;font-size:12px;font-weight:bold;background:' . ($colors[$s][0] ?? '#e2e8f0') . ';color:' . ($colors[$s][1] ?? '#334155') . '">' . strtoupper(e($s)) . '</span>';
    @endphp

    <h2 style="margin: 0 0 4px;">{{ $institute }}</h2>
    <p style="margin: 0 0 12px; color: #64748b;">{{ $title }} &middot; {{ $health['checked_at'] }}</p>

    <div style="display:inline-block;padding:8px 14px;border-radius:10px;font-weight:bold;background:{{ $colors[$health['status']][0] }};color:{{ $colors[$health['status']][1] }};margin-bottom:16px">
        {{ $label[$health['status']] }}
    </div>

    @if (!empty($health['yesterday']))
        <p style="margin: 0 0 16px;">
            <strong>Yesterday ({{ $health['yesterday']['date'] }}):</strong>
            {{ number_format($health['yesterday']['payments']) }} payments (Rs. {{ number_format($health['yesterday']['collected'], 2) }}),
            {{ number_format($health['yesterday']['attendance']) }} attendance,
            {{ number_format($health['yesterday']['new_students']) }} new students
        </p>
    @endif

    <table cellpadding="0" cellspacing="0" style="border-collapse: collapse; width: 100%; max-width: 680px; font-size: 14px;">
        @foreach ($onlyProblems ? $problems : $health['checks'] as $check)
            <tr>
                <td style="padding: 8px 10px 8px 0; border-top: 1px solid #e2e8f0; vertical-align: top;"><strong>{{ $check['label'] }}</strong></td>
                <td style="padding: 8px 10px; border-top: 1px solid #e2e8f0; vertical-align: top;">
                    {{ $check['value'] }}
                    @if ($check['detail'])
                        <div style="color:#64748b;font-size:12px">{{ $check['detail'] }}</div>
                    @endif
                </td>
                <td style="padding: 8px 0; border-top: 1px solid #e2e8f0; text-align: right; vertical-align: top;">{!! $pill($check['status']) !!}</td>
            </tr>
        @endforeach
    </table>

    @if (!$onlyProblems && !empty($health['sizes']))
        <p style="margin: 16px 0 0; color: #334155; font-size: 14px;">
            {{ number_format($health['sizes']['students']) }} students &middot; DB {{ $health['sizes']['database'] ?? '-' }} &middot; files {{ $health['sizes']['files'] }}
        </p>
    @endif

    <p style="margin-top: 16px;"><a href="{{ $url }}">Open System Health</a> (Super Admin)</p>
</body>
</html>
