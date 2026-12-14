@extends('layouts.app')

@section('title', 'System Health')
@section('page-title', 'System Health')

@push('styles')
    <style>
        .sh-head { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; margin-bottom: 16px; }
        .sh-status { display: inline-flex; align-items: center; gap: 10px; font-size: 1.15rem; font-weight: 700; padding: 10px 16px; border-radius: 12px; }
        .sh-status.ok { background: #dcfce7; color: #166534; }
        .sh-status.warn { background: #fef3c7; color: #92400e; }
        .sh-status.fail { background: #fee2e2; color: #991b1b; }
        .sh-muted { color: #64748b; font-size: .9rem; }
        .sh-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-bottom: 16px; }
        .sh-tile { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px; }
        .sh-tile .n { font-size: 1.4rem; font-weight: 800; color: #0f172a; }
        .sh-tile .l { color: #64748b; font-size: .85rem; }
        .sh-table { width: 100%; border-collapse: collapse; }
        .sh-table td, .sh-table th { padding: 10px 12px; border-top: 1px solid #e2e8f0; vertical-align: top; text-align: left; }
        .sh-table th { font-size: .8rem; color: #64748b; text-transform: uppercase; letter-spacing: .04em; border-top: 0; }
        .sh-pill { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: .8rem; font-weight: 700; white-space: nowrap; }
        .sh-pill.ok, .sh-pill.success { background: #dcfce7; color: #166534; }
        .sh-pill.warn, .sh-pill.pending { background: #fef3c7; color: #92400e; }
        .sh-pill.fail, .sh-pill.failed { background: #fee2e2; color: #991b1b; }
        .sh-detail { color: #64748b; font-size: .85rem; margin-top: 2px; word-break: break-word; }
        .sh-wrap { overflow-x: auto; }
        @media (prefers-color-scheme: dark) {
            .sh-tile { background: transparent; }
        }
    </style>
@endpush

@section('content')
    <div class="dashboard-page">
    @php
        $label = ['ok' => 'All good', 'warn' => 'Needs a look', 'fail' => 'Problem'];
        $icon = ['ok' => 'bi-check-circle-fill', 'warn' => 'bi-exclamation-triangle-fill', 'fail' => 'bi-x-octagon-fill'];
    @endphp

    @if (session('success'))
        <div class="alert-premium success">
            <i class="bi bi-check-circle-fill"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if (session('error'))
        <div class="alert-premium danger">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    <div class="sh-head">
        <div>
            <span class="sh-status {{ $health['status'] }}"><i class="bi {{ $icon[$health['status']] }}"></i> {{ $label[$health['status']] }}</span>
            <div class="sh-muted" style="margin-top:6px">Checked {{ $health['checked_at'] }} &middot; {{ $health['app']['url'] }}</div>
        </div>
        <form method="POST" action="{{ route('system-health.send') }}">
            @csrf
            <button type="submit" class="nx-btn nx-btn-primary" @disabled(!$email)>
                <i class="bi bi-envelope"></i> Send report email now
            </button>
            <div class="sh-muted" style="margin-top:4px">
                {{ $email ? 'To: ' . $email : 'No email set (NEXORA_MONITOR_EMAIL)' }}
            </div>
        </form>
    </div>

    <div class="sh-grid">
        @foreach (['today' => 'Today', 'yesterday' => 'Yesterday'] as $key => $title)
            @if (!empty($health[$key]))
                <div class="sh-tile">
                    <div class="l">{{ $title }} - payments</div>
                    <div class="n">{{ number_format($health[$key]['payments']) }}</div>
                    <div class="l">Rs. {{ number_format($health[$key]['collected'], 2) }}</div>
                </div>
                <div class="sh-tile">
                    <div class="l">{{ $title }} - attendance</div>
                    <div class="n">{{ number_format($health[$key]['attendance']) }}</div>
                    <div class="l">{{ number_format($health[$key]['new_students']) }} new students</div>
                </div>
            @endif
        @endforeach
        @if (!empty($health['sizes']))
            <div class="sh-tile">
                <div class="l">Data</div>
                <div class="n">{{ number_format($health['sizes']['students']) }}</div>
                <div class="l">students &middot; DB {{ $health['sizes']['database'] ?? '-' }} &middot; files {{ $health['sizes']['files'] }}</div>
            </div>
        @endif
    </div>

    <div class="nx-card" style="margin-bottom:16px">
        <div class="nx-card-header">
            <div>
                <h5 class="nx-card-title"><i class="bi bi-heart-pulse"></i> Checks</h5>
                <p class="nx-card-subtitle">A problem is also emailed (once a day for each problem). The full report is emailed every morning at 8:00.</p>
            </div>
        </div>
        <div class="sh-wrap">
            <table class="sh-table">
                <tbody>
                    @foreach ($health['checks'] as $check)
                        <tr>
                            <td style="width:34%"><strong>{{ $check['label'] }}</strong></td>
                            <td>
                                {{ $check['value'] }}
                                @if ($check['detail'])
                                    <div class="sh-detail">{{ $check['detail'] }}</div>
                                @endif
                            </td>
                            <td style="width:1%; text-align:right"><span class="sh-pill {{ $check['status'] }}">{{ strtoupper($check['status']) }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="nx-card" style="margin-bottom:16px">
        <div class="nx-card-header">
            <div>
                <h5 class="nx-card-title"><i class="bi bi-database"></i> Last backups</h5>
                <p class="nx-card-subtitle">Automatic backup every night at 2:15 AM to Google Drive.</p>
            </div>
        </div>
        <div class="sh-wrap">
            <table class="sh-table">
                <thead><tr><th>When</th><th>Type</th><th>File</th><th></th></tr></thead>
                <tbody>
                    @forelse ($health['backups'] as $backup)
                        <tr>
                            <td style="white-space:nowrap">{{ $backup['at'] }}</td>
                            <td>{{ ucfirst($backup['action']) }}</td>
                            <td>
                                {{ $backup['file'] ?? '-' }}
                                @if ($backup['message'])
                                    <div class="sh-detail">{{ $backup['message'] }}</div>
                                @endif
                            </td>
                            <td style="text-align:right"><span class="sh-pill {{ $backup['status'] }}">{{ strtoupper($backup['status']) }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="sh-muted">No backups yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <p class="sh-muted">PHP {{ $health['app']['php'] }} &middot; Laravel {{ $health['app']['laravel'] }} &middot; {{ $health['app']['env'] }}</p>
    </div>
@endsection
