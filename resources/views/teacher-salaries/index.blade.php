@extends('layouts.app')

@section('title', 'Teacher Salary Report')
@section('page-title', 'Teacher Salary Report')

@section('content')
<div class="dashboard-page">

    {{-- ===================================================== --}}
    {{-- HERO --}}
    {{-- ===================================================== --}}
    <div class="hero-section tw:mb-6!">
        <div class="hero-content">
            <div class="hero-left">
                <span class="greeting-badge">nexoraEDU</span>
                <h1 class="hero-title">Teacher Salary Report</h1>
                <p class="hero-subtitle">
                    {{ $monthName }} {{ $year }}
                    @if ($branch)
                        • <i class="bi bi-building"></i> {{ $branch->name }}
                    @endif
                </p>

                <div class="hero-stats-mini">
                    <div class="mini-stat">
                        <span class="mini-stat-value">{{ $summary['total_teachers'] ?? count($salaryRows) }}</span>
                        <span class="mini-stat-label">Teachers</span>
                    </div>
                    <div class="mini-stat-divider"></div>
                    <div class="mini-stat">
                        <span class="mini-stat-value">LKR {{ number_format($summary['net_payable'] ?? 0, 2) }}</span>
                        <span class="mini-stat-label">Net Payable</span>
                    </div>
                </div>
            </div>

            <div class="hero-right">
                <div class="hero-actions">
                    <a href="{{ route('teacher-salaries.index', [
                        'year' => $year,
                        'month' => $month,
                        'branch_id' => $branchId,
                    ]) }}" class="nx-btn nx-btn-light">
                        <i class="bi bi-arrow-clockwise"></i> Refresh
                    </a>
                </div>
                <small class="hero-updated">{{ now()->format('D, d M Y') }}</small>
            </div>
        </div>
    </div>

    {{-- ===================================================== --}}
    {{-- FILTER --}}
    {{-- ===================================================== --}}
    <div class="nx-card tw:mb-6!">
        <div class="nx-card-header">
            <div>
                <h5 class="nx-card-title"><i class="bi bi-funnel tw:text-(color:--nx-blue)!"></i> Filters</h5>
                <p class="nx-card-subtitle">Filter by branch, year and month</p>
            </div>
        </div>

        <div class="tw:p-4!">
            <form method="GET" action="{{ route('teacher-salaries.index') }}" class="tw:flex tw:flex-wrap tw:-mt-4 tw:-mx-2 tw:items-end!">

                @if ($branches->count() > 1)
                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[25%]">
                        <label class="nx-label">Branch</label>
                        <select name="branch_id" class="ui-form-select nx-input">
                            @foreach ($branches as $branchOption)
                                <option value="{{ $branchOption->id }}" {{ (int) $branchId === (int) $branchOption->id ? 'selected' : '' }}>
                                    {{ $branchOption->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @else
                    <input class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full" type="hidden" name="branch_id" value="{{ $branchId }}">
                @endif

                <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[25%]">
                    <label class="nx-label">Year</label>
                    <select name="year" class="ui-form-select nx-input">
                        @for ($y = now()->year; $y >= 2020; $y--)
                            <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }}>
                                {{ $y }}
                            </option>
                        @endfor
                    </select>
                </div>

                <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[25%]">
                    <label class="nx-label">Month</label>
                    <select name="month" class="ui-form-select nx-input">
                        @for ($m = 1; $m <= 12; $m++)
                            <option value="{{ $m }}" {{ $month == $m ? 'selected' : '' }}>
                                {{ date('F', mktime(0, 0, 0, $m, 1)) }}
                            </option>
                        @endfor
                    </select>
                </div>

                <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[16.66666667%]">
                    <button type="submit" class="nx-btn nx-btn-primary tw:w-full!">
                        <i class="bi bi-funnel"></i> Filter
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- ===================================================== --}}
    {{-- SALARY DAY (App\Support\SalaryDay) --}}
    {{-- ===================================================== --}}
    @if ($salaryCutoff)
        <div class="ui-alert ui-alert-info custom-alert tw:mb-6!">
            <i class="bi bi-calendar-check tw:mr-2!"></i>
            Fees for <strong>{{ $monthName }} {{ $year }}</strong> paid until
            <strong>{{ $salaryCutoff->format('d M Y') }}</strong> (salary day) are in this salary.
            Paid later, they go to the next salary.
        </div>
    @endif

    @if (auth()->user()->isAdmin())
        <div class="nx-card tw:mb-6!">
            <div class="nx-card-header">
                <div>
                    <h5 class="nx-card-title"><i class="bi bi-calendar-event tw:text-(color:--nx-blue)!"></i> Salary Day</h5>
                    <p class="nx-card-subtitle">
                        @if ($salaryDay['enabled'])
                            On: a month's fees paid until day {{ $salaryDay['day'] }} of the next month count to that month's salary
                            (from {{ \Carbon\Carbon::parse($salaryDay['from'] . '-01')->format('F Y') }}).
                        @else
                            Off: each salary has the fees received in its month.
                        @endif
                    </p>
                </div>
            </div>

            <div class="tw:p-4!">
                <form method="POST" action="{{ route('teacher-salaries.salary-day') }}" class="tw:flex tw:flex-wrap tw:-mt-4 tw:-mx-2 tw:items-end!"
                    onsubmit="return confirm('Save the salary day? Unpaid salaries from the chosen month are calculated again.');">
                    @csrf
                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[25%]">
                        <label class="nx-label">Salary day (0 = off)</label>
                        <input type="number" name="salary_day" min="0" max="{{ \App\Support\SalaryDay::MAX_DAY }}" class="nx-input"
                            value="{{ old('salary_day', $salaryDay['day']) }}" required>
                    </div>

                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[25%]">
                        <label class="nx-label">From salary month</label>
                        <input type="month" name="salary_day_from" class="nx-input" min="{{ $salaryDayEarliest }}"
                            value="{{ old('salary_day_from', max($salaryDay['from'] ?? '', $salaryDayEarliest)) }}">
                    </div>

                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[16.66666667%]">
                        <button type="submit" class="nx-btn nx-btn-primary tw:w-full!">
                            <i class="bi bi-check-circle-fill"></i> Save
                        </button>
                    </div>
                </form>
                <p class="nx-card-subtitle tw:mt-4!">
                    Example (day 10): a December fee paid on 08 Jan goes to the December salary; paid on 12 Jan, to the January salary.
                    Advances given up to day 10 go to the previous month while its salary is not paid.
                    Paid salaries do not change: it starts from a month with no paid salary.
                </p>
            </div>
        </div>
    @endif

    {{-- ===================================================== --}}
    {{-- SUMMARY --}}
    {{-- ===================================================== --}}
    <div class="stats-grid tw:mb-6!">

        <div class="nx-card stat-card">
            <div class="stat-icon-wrapper icon-blue"><i class="bi bi-people-fill"></i></div>
            <div class="stat-info">
                <span class="stat-label">Total Teachers</span>
                <h2 class="stat-number">{{ $summary['total_teachers'] ?? count($salaryRows) }}</h2>
                <span class="stat-change neutral">All <span class="stat-change-note">teachers</span></span>
            </div>
        </div>

        <div class="nx-card stat-card">
            <div class="stat-icon-wrapper icon-violet"><i class="bi bi-cash-stack"></i></div>
            <div class="stat-info">
                <span class="stat-label">Gross Earnings</span>
                <h2 class="stat-number">LKR {{ number_format($summary['gross_earnings'] ?? 0, 2) }}</h2>
                <span class="stat-change up">Total <span class="stat-change-note">gross earnings</span></span>
            </div>
        </div>

        <div class="nx-card stat-card">
            <div class="stat-icon-wrapper icon-red"><i class="bi bi-arrow-down-circle"></i></div>
            <div class="stat-info">
                <span class="stat-label">Total Deductions</span>
                <h2 class="stat-number">
                    LKR {{
                        number_format(
                            ($summary['total_advance'] ?? 0) +
                            ($summary['total_deduction'] ?? 0) +
                            ($summary['total_other'] ?? 0) +
                            ($summary['total_welfare'] ?? 0),
                            2
                        )
                    }}
                </h2>
                <span class="stat-change down">Advances + <span class="stat-change-note">deductions</span></span>
            </div>
        </div>

        <div class="nx-card stat-card">
            <div class="stat-icon-wrapper icon-green"><i class="bi bi-wallet2"></i></div>
            <div class="stat-info">
                <span class="stat-label">Net Payable</span>
                <h2 class="stat-number">LKR {{ number_format($summary['net_payable'] ?? 0, 2) }}</h2>
                <span class="stat-change up">After <span class="stat-change-note">deductions</span></span>
            </div>
        </div>
    </div>

    {{-- ===================================================== --}}
    {{-- TABLE --}}
    {{-- ===================================================== --}}
    <div class="nx-card tw:mb-6!">

        <div class="nx-card-header">
            <div>
                <h5 class="nx-card-title"><i class="bi bi-people-fill tw:text-(color:--nx-blue)!"></i> Monthly Teacher Salary Summary</h5>
                <p class="nx-card-subtitle">Salary earnings and deductions overview</p>
            </div>
            <span class="nx-badge nx-badge-blue">
                <i class="bi bi-list-ul"></i> {{ count($salaryRows) }} Teachers
            </span>
        </div>

        <div class="ui-table-responsive">
            <table class="ui-table premium-table tw:mb-0!">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Teacher</th>
                        <th class="tw:text-right!">Gross</th>
                        <th class="tw:text-right!">Advance</th>
                        <th class="tw:text-right!">Deduction</th>
                        <th class="tw:text-right!">Other</th>
                        @feature('welfare')
                            <th class="tw:text-right!">Welfare</th>
                        @endfeature
                        <th class="tw:text-right!">Net Payable</th>
                        <th>Status</th>
                        <th class="tw:text-center!">Action</th>
                    </tr>
                </thead>

                <tbody>
                    @forelse ($salaryRows as $i => $row)
                        <tr>
                            <td class="row-number">{{ $i + 1 }}</td>

                            {{-- TEACHER --}}
                            <td>
                                <div class="teacher-cell">
                                    <div class="teacher-avatar">
                                        {{ strtoupper(substr($row['teacher_name'], 0, 1)) }}
                                    </div>
                                    <div>
                                        <div class="cell-title">{{ $row['teacher_name'] }}</div>
                                        <small class="cell-sub">{{ $row['teacher_custom_id'] }}</small>
                                    </div>
                                </div>
                            </td>

                            {{-- GROSS --}}
                            <td class="tw:text-right! cell-title">
                                {{ number_format($row['gross_earnings'] ?? 0, 2) }}
                                @if (($row['carried'] ?? 0) > 0)
                                    <small class="tw:block! tw:text-(color:--nx-green)!" title="Earlier months' fees paid after their salary">+ {{ number_format($row['carried'], 2) }} balance</small>
                                @endif
                            </td>

                            {{-- ADVANCE --}}
                            <td class="tw:text-right! cell-title" style="color: var(--nx-amber);">
                                {{ number_format($row['advance'] ?? 0, 2) }}
                            </td>

                            {{-- DEDUCTION --}}
                            <td class="tw:text-right! cell-title" style="color: var(--nx-red);">
                                {{ number_format($row['deduction'] ?? 0, 2) }}
                            </td>

                            {{-- OTHER --}}
                            <td class="tw:text-right! cell-sub">
                                {{ number_format($row['other'] ?? 0, 2) }}
                            </td>

                            @feature('welfare')
                                <td class="tw:text-right! cell-sub">
                                    {{ number_format($row['welfare'] ?? 0, 2) }}
                                </td>
                            @endfeature

                            {{-- NET PAYABLE --}}
                            <td class="tw:text-right! cell-title" style="color: var(--nx-green);">
                                {{ number_format($row['net_payable'] ?? 0, 2) }}
                            </td>

                            {{-- STATUS --}}
                            <td>
                                @php
                                    $status = $row['status'] ?? 'pending';
                                    $statusClass = [
                                        'paid'      => 'nx-badge-green',
                                        'approved'  => 'nx-badge-blue',
                                        'cancelled' => 'nx-badge-gray',
                                    ][$status] ?? 'nx-badge-amber';
                                @endphp

                                <span class="nx-badge {{ $statusClass }}">
                                    {{ ucfirst($status) }}
                                </span>
                            </td>

                            {{-- ACTION --}}
                            <td class="tw:text-center!">
                                <div class="action-buttons tw:justify-center!">
                                    <a href="{{ route('teacher-salaries.show', [
                                        'teacher' => $row['teacher_id'],
                                        'year' => $year,
                                        'month' => $month,
                                        'branch_id' => $branchId,
                                    ]) }}" class="action-btn" title="View salary" aria-label="View salary">
                                        <i class="bi bi-eye-fill"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="empty-table">
                                <i class="bi bi-receipt tw:text-[length:calc(1.325rem_+_0.9vw)]! tw:xl:text-[length:2rem]! tw:block! tw:mb-2!"></i>
                                <strong class="tw:block!">No salary data found</strong>
                                <span class="cell-sub">Try changing the selected branch, month or year</span>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection


@push('styles')
<style>
    /* ============================================================
       Teacher Salary Report — page-specific styles only.
       Shared nx-* theme comes from layouts/partials/nexora-theme.
       ============================================================ */

    .dashboard-page .teacher-cell {
        display: flex;
        align-items: center;
        gap: .85rem;
    }

    .dashboard-page .teacher-avatar {
        width: 42px;
        height: 42px;
        border-radius: 10px;
        background: var(--nx-violet-soft);
        color: var(--nx-violet);
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        font-size: 1rem;
        flex-shrink: 0;
    }
</style>
@endpush