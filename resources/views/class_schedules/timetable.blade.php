@extends('layouts.app')

@section('title', 'Change Timetable')
@section('page-title', 'Change Timetable')

@section('content')
<div class="dashboard-page">

    <div class="hero-section tw:mb-6!">
        <div class="hero-content">
            <div class="hero-left">
                <span class="greeting-badge">Class Schedule</span>
                <h1 class="hero-title">Change Timetable</h1>
                <p class="hero-subtitle">
                    A new day, time or hall for the classes, from a date. Days before it, and days already
                    held or started, stay as they are. Enrollments, fees, payments and attendance do not change.
                </p>
            </div>
            <div class="hero-right">
                <div class="hero-actions">
                    <a href="{{ route('class-schedules.index') }}" class="nx-btn nx-btn-light">
                        <i class="bi bi-arrow-left"></i> Class Schedule
                    </a>
                </div>
                <small class="hero-updated">{{ now()->format('D, d M Y') }}</small>
            </div>
        </div>
    </div>

    @if (session('warning'))
        <div class="ui-alert ui-alert-warning">{{ session('warning') }}</div>
    @endif
    @if ($errors->any())
        <div class="ui-alert ui-alert-danger">{{ $errors->first() }}</div>
    @endif

    {{-- branch and dates: reload the list --}}
    <form method="GET" action="{{ route('class-schedules.timetable') }}" class="nx-card tw:mb-4!">
        <div class="tw:p-4! tw:flex tw:flex-wrap tw:gap-4 tw:items-end">
            <div>
                <label class="ui-form-label" for="branch_id">Branch</label>
                <select name="branch_id" id="branch_id" class="ui-form-select nx-input" onchange="this.form.submit()">
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected($branch->id == $branchId)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="ui-form-label" for="from">New timetable from</label>
                <input type="date" name="from" id="from" class="ui-form-control nx-input"
                    min="{{ now()->toDateString() }}" value="{{ $from->toDateString() }}">
            </div>
            <div>
                <label class="ui-form-label" for="until">Until</label>
                <input type="date" name="until" id="until" class="ui-form-control nx-input" value="{{ $until->toDateString() }}">
            </div>
            <button type="submit" class="nx-btn nx-btn-light"><i class="bi bi-arrow-repeat"></i> Show classes</button>
        </div>
    </form>

    <form method="POST" action="{{ route('class-schedules.timetable.store') }}" id="timetable-form">
        @csrf
        <input type="hidden" name="branch_id" value="{{ $branchId }}">
        <input type="hidden" name="from" value="{{ $from->toDateString() }}">
        <input type="hidden" name="until" value="{{ $until->toDateString() }}">

        <div class="nx-card tw:mb-4!">
            <div class="nx-card-header">
                <div>
                    <h5 class="nx-card-title"><i class="bi bi-calendar2-range tw:text-(color:--nx-blue)!"></i>
                        {{ $rows->count() }} weekly class schedule(s)</h5>
                    <p class="nx-card-subtitle">Change only the rows that change. A changed row is marked.</p>
                </div>
            </div>

            <div class="ui-table-responsive">
                <table class="ui-table premium-table tw:mb-0!">
                    <thead>
                        <tr>
                            <th>Class</th>
                            <th>Now</th>
                            <th>Day</th>
                            <th>Start</th>
                            <th>End</th>
                            <th>Hall</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            @php
                                $old = old('changes.' . $row->id);
                                $start = substr((string) $row->start_time, 0, 5);
                                $end = substr((string) $row->end_time, 0, 5);
                            @endphp
                            <tr class="tt-row" data-day="{{ strtolower($row->class_day) }}" data-start="{{ $start }}"
                                data-end="{{ $end }}" data-hall="{{ $row->class_hall_id }}">
                                <td>
                                    <div class="cell-title">{{ $row->studentClass->class_name ?? '-' }}</div>
                                    <div class="cell-sub">
                                        {{ $row->categoryFee?->category?->category_name ?? '' }}
                                        @if ($row->studentClass?->grade) · Grade {{ $row->studentClass->grade->grade_name }} @endif
                                        @if ($row->studentClass?->teacher) · {{ $row->studentClass->teacher->full_name }} @endif
                                    </div>
                                </td>
                                <td class="tw:whitespace-nowrap">
                                    <div class="cell-sub">{{ ucfirst($row->class_day) }} {{ $start }}-{{ $end }}</div>
                                    <div class="cell-sub">{{ $row->hall->hall_name ?? 'No hall' }}</div>
                                </td>
                                <td>
                                    <select name="changes[{{ $row->id }}][class_day]" class="ui-form-select nx-input tt-in" data-k="day">
                                        @foreach ($days as $day)
                                            <option value="{{ $day }}" @selected(($old['class_day'] ?? strtolower($row->class_day)) === $day)>{{ ucfirst($day) }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <input type="time" name="changes[{{ $row->id }}][start_time]" class="ui-form-control nx-input tt-in" data-k="start"
                                        value="{{ $old['start_time'] ?? $start }}" required>
                                </td>
                                <td>
                                    <input type="time" name="changes[{{ $row->id }}][end_time]" class="ui-form-control nx-input tt-in" data-k="end"
                                        value="{{ $old['end_time'] ?? $end }}" required>
                                </td>
                                <td>
                                    <select name="changes[{{ $row->id }}][class_hall_id]" class="ui-form-select nx-input tt-in" data-k="hall">
                                        <option value="">No hall</option>
                                        @foreach ($halls as $hall)
                                            <option value="{{ $hall->id }}" @selected((string) ($old['class_hall_id'] ?? $row->class_hall_id) === (string) $hall->id)>{{ $hall->hall_name }}</option>
                                        @endforeach
                                    </select>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="empty-table">No active class schedules in this branch from this date.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($rows->isNotEmpty())
            <div class="nx-card tw:mb-4!">
                <div class="tw:p-4!">
                    <label class="tw:flex tw:items-center tw:gap-2">
                        <input type="checkbox" name="continue_others" value="1" checked>
                        Continue the classes that do not change up to {{ $until->format('d M Y') }} too
                    </label>
                    <p class="cell-sub tw:mt-2! tw:mb-0!">
                        <span id="tt-count">0</span> class schedule(s) changed. Two classes in the same hall at the same time are not saved.
                    </p>
                </div>
            </div>

            <button type="submit" class="ui-btn ui-btn-primary"
                onclick="return confirm('Save the new timetable from {{ $from->format('d M Y') }}?')">
                <i class="bi bi-check2-circle"></i> Save new timetable
            </button>
        @endif
    </form>
</div>

<style>
    .tt-row.tt-changed td { background: #fff7e6; }
    .tt-row .nx-input { min-width: 7rem; }
</style>

<script>
    (function () {
        const rows = document.querySelectorAll('.tt-row');
        const count = document.getElementById('tt-count');
        const mark = () => {
            let n = 0;
            rows.forEach(function (row) {
                const v = k => row.querySelector('.tt-in[data-k="' + k + '"]').value;
                const changed = v('day') !== row.dataset.day || v('start') !== row.dataset.start
                    || v('end') !== row.dataset.end || v('hall') !== (row.dataset.hall || '');
                row.classList.toggle('tt-changed', changed);
                if (changed) n++;
            });
            if (count) count.textContent = n;
        };
        document.querySelectorAll('.tt-in').forEach(el => el.addEventListener('change', mark));
        mark();
    })();
</script>
@endsection
