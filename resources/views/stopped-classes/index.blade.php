@extends('layouts.app')

@section('title', 'Stopped Classes')
@section('page-title', 'Stopped Classes')

@section('content')
<div class="dashboard-page">

    <div class="hero-section tw:mb-6!">
        <div class="hero-content">
            <div class="hero-left">
                <span class="greeting-badge">Classes</span>
                <h1 class="hero-title">Stopped Classes</h1>
                <p class="hero-subtitle">
                    @if ($days > 0)
                        A class whose last <strong>{{ $days }}</strong> class days in a row were cancelled is stopped
                        each night: not active, not ongoing, its weekly schedules off and its coming class days cancelled.
                        Enrollments, payments and attendance stay. Make it active again here.
                    @else
                        Stopping classes is <strong>off</strong>.
                    @endif
                </p>
            </div>
            <div class="hero-right">
                <small class="hero-updated">{{ now()->format('D, d M Y') }}</small>
            </div>
        </div>
    </div>

    @if ($errors->any())
        <div class="ui-alert ui-alert-danger">{{ $errors->first() }}</div>
    @endif

    @if ($canSet)
        <form method="POST" action="{{ route('stopped-classes.settings') }}" class="nx-card tw:mb-4!">
            @csrf
            @method('PUT')
            <div class="tw:p-4! tw:flex tw:flex-wrap tw:gap-4 tw:items-end">
                <div>
                    <label class="ui-form-label" for="days">Stop a class after this many cancelled class days in a row</label>
                    <input type="number" name="days" id="days" class="ui-form-control nx-input" min="0"
                        max="{{ \App\Support\ClassAutoStopRule::MAX }}" value="{{ old('days', $days) }}" required>
                    <p class="cell-sub tw:mt-1! tw:mb-0!">0 = off. Default {{ \App\Support\ClassAutoStopRule::DEFAULT }}.
                        Days cancelled by Promote Class or Close Batch are not counted.</p>
                </div>
                <button type="submit" class="ui-btn ui-btn-primary"><i class="bi bi-check2-circle"></i> Save</button>
            </div>
        </form>
    @endif

    <div class="nx-card">
        <div class="nx-card-header">
            <div>
                <h5 class="nx-card-title"><i class="bi bi-pause-circle tw:text-(color:--nx-blue)!"></i> {{ $stops->count() }} class(es)</h5>
            </div>
            <div class="tw:flex tw:gap-2">
                <a href="{{ route('stopped-classes.index') }}" class="nx-btn {{ $status === null ? 'nx-btn-primary' : 'nx-btn-light' }}">All</a>
                <a href="{{ route('stopped-classes.index', ['status' => 'stopped']) }}" class="nx-btn {{ $status === 'stopped' ? 'nx-btn-primary' : 'nx-btn-light' }}">Stopped</a>
                <a href="{{ route('stopped-classes.index', ['status' => 'reactivated']) }}" class="nx-btn {{ $status === 'reactivated' ? 'nx-btn-primary' : 'nx-btn-light' }}">Active again</a>
            </div>
        </div>

        <div class="ui-table-responsive">
            <table class="ui-table premium-table tw:mb-0!">
                <thead>
                    <tr>
                        <th>Class</th>
                        <th>Branch</th>
                        <th>Cancelled in a row</th>
                        <th>Last held</th>
                        <th>Stopped</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($stops as $stop)
                        <tr>
                            <td>
                                <div class="cell-title">{{ $stop->studentClass->class_name ?? '-' }}</div>
                                <div class="cell-sub">
                                    @if ($stop->studentClass?->grade) Grade {{ $stop->studentClass->grade->grade_name }} @endif
                                    @if ($stop->studentClass?->teacher) · {{ $stop->studentClass->teacher->full_name }} @endif
                                </div>
                            </td>
                            <td>{{ $stop->branch->name ?? '-' }}</td>
                            <td class="tw:whitespace-nowrap">
                                <strong>{{ $stop->cancelled_days }}</strong> class days
                                <div class="cell-sub">{{ optional($stop->first_cancelled_date)->format('d M Y') }} - {{ optional($stop->last_cancelled_date)->format('d M Y') }}</div>
                            </td>
                            <td class="tw:whitespace-nowrap">{{ optional($stop->last_held_date)->format('d M Y') ?? 'Never' }}</td>
                            <td class="tw:whitespace-nowrap">{{ $stop->stopped_at->format('d M Y') }}</td>
                            <td>
                                @if ($stop->status === 'stopped')
                                    <span class="nx-badge nx-badge-amber">Stopped</span>
                                @else
                                    <span class="nx-badge nx-badge-green">Active again</span>
                                    <div class="cell-sub">{{ optional($stop->reactivated_at)->format('d M Y') }}{{ $stop->reactivatedBy ? ' · ' . $stop->reactivatedBy->name : '' }}</div>
                                @endif
                            </td>
                            <td class="tw:text-right">
                                @if ($stop->status === 'stopped')
                                    <form method="POST" action="{{ route('stopped-classes.reactivate', $stop) }}"
                                        onsubmit="return confirm('Make {{ addslashes($stop->studentClass->class_name ?? 'this class') }} active again? Its class days from today come back.')">
                                        @csrf
                                        <button type="submit" class="ui-btn ui-btn-primary"><i class="bi bi-play-circle"></i> Activate</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty-table">No stopped classes.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
