@extends('layouts.app')

@section('title', 'Institute Income')
@section('page-title', 'Institute Income')

@section('content')
    @php
        $query = array_filter([
            'from'      => $filter->from->toDateString(),
            'to'        => $filter->to->toDateString(),
            'branch_id' => $filter->branchId,
        ]);

        $thisMonth = now()->startOfMonth();
        $lastMonth = now()->startOfMonth()->subMonth();

        $quickRanges = [
            'This month' => ['from' => $thisMonth->toDateString(), 'to' => now()->toDateString()],
            'Last month' => ['from' => $lastMonth->toDateString(), 'to' => $lastMonth->copy()->endOfMonth()->toDateString()],
            'This year'  => ['from' => now()->startOfYear()->toDateString(), 'to' => now()->toDateString()],
        ];
    @endphp

    <div class="dashboard-page">

        {{-- ===================================================== --}}
        {{-- HERO --}}
        {{-- ===================================================== --}}
        <div class="hero-section tw:mb-6!">
            <div class="hero-content">
                <div class="hero-left">
                    <span class="greeting-badge">nexoraEDU</span>
                    <h1 class="hero-title">Institute Income</h1>
                    <p class="hero-subtitle">
                        <i class="bi bi-calendar-event"></i> {{ $filter->dateLabel() }}
                        • <i class="bi bi-building"></i> {{ $branchName }}
                    </p>

                    <div class="hero-stats-mini">
                        <div class="mini-stat">
                            <span class="mini-stat-value">Rs. {{ number_format($summary['total_income'], 2) }}</span>
                            <span class="mini-stat-label">Institute Income</span>
                        </div>
                        <div class="mini-stat-divider"></div>
                        <div class="mini-stat">
                            <span class="mini-stat-value">Rs. {{ number_format($summary['expenses'], 2) }}</span>
                            <span class="mini-stat-label">Expenses</span>
                        </div>
                        <div class="mini-stat-divider"></div>
                        <div class="mini-stat">
                            <span class="mini-stat-value">Rs. {{ number_format($summary['net'], 2) }}</span>
                            <span class="mini-stat-label">Net Income</span>
                        </div>
                    </div>
                </div>

                <div class="hero-right">
                    <div class="hero-actions">
                        <a href="{{ route('reports.institute-income.export', ['tab' => $tab, 'format' => 'excel'] + $query) }}"
                            class="nx-btn nx-btn-light">
                            <i class="bi bi-file-earmark-spreadsheet"></i> Excel
                        </a>
                        <a href="{{ route('reports.institute-income.export', ['tab' => $tab, 'format' => 'pdf'] + $query) }}"
                            class="nx-btn nx-btn-light">
                            <i class="bi bi-filetype-pdf"></i> PDF
                        </a>
                    </div>
                    <small class="hero-updated">{{ now()->format('D, d M Y') }}</small>
                </div>
            </div>
        </div>

        {{-- ===================================================== --}}
        {{-- ALERTS --}}
        {{-- ===================================================== --}}
        @if (session('error'))
            <div class="nx-alert nx-alert-red tw:mb-6!">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <span>{{ session('error') }}</span>
            </div>
        @endif

        @if ($errors->any())
            <div class="nx-alert nx-alert-red tw:mb-6!">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <div>
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- ===================================================== --}}
        {{-- FILTER --}}
        {{-- ===================================================== --}}
        <div class="nx-card tw:mb-6!">
            <div class="nx-card-header">
                <div>
                    <h5 class="nx-card-title"><i class="bi bi-funnel tw:text-(color:--nx-blue)!"></i> Filters</h5>
                    <p class="nx-card-subtitle">Filter by date range or branch</p>
                </div>
            </div>

            <div class="tw:p-4!">
                <form method="GET" action="{{ route('reports.institute-income.index', ['tab' => $tab]) }}"
                    class="tw:flex tw:flex-wrap tw:-mt-4 tw:-mx-2 tw:items-end!">

                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[33.33333333%] tw:lg:flex-[0_0_auto] tw:lg:w-[25%]">
                        <label class="nx-label">From</label>
                        <input type="date" name="from" class="ui-form-control nx-input"
                            value="{{ $filter->from->toDateString() }}" max="{{ now()->toDateString() }}">
                    </div>

                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[33.33333333%] tw:lg:flex-[0_0_auto] tw:lg:w-[25%]">
                        <label class="nx-label">To</label>
                        <input type="date" name="to" class="ui-form-control nx-input"
                            value="{{ $filter->to->toDateString() }}" max="{{ now()->toDateString() }}">
                    </div>

                    @if ($branches->count() > 1)
                        <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[33.33333333%] tw:lg:flex-[0_0_auto] tw:lg:w-[25%]">
                            <label class="nx-label">Branch</label>
                            <select name="branch_id" class="ui-form-select nx-input">
                                <option value="">All branches</option>
                                @foreach ($branches as $branch)
                                    <option value="{{ $branch->id }}" {{ (int) $filter->branchId === (int) $branch->id ? 'selected' : '' }}>
                                        {{ $branch->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[33.33333333%] tw:lg:flex-[0_0_auto] tw:lg:w-[25%]">
                        <button type="submit" class="nx-btn nx-btn-primary tw:w-full!">
                            <i class="bi bi-funnel"></i> Filter
                        </button>
                    </div>
                </form>

                <div class="tw:flex! tw:gap-2! tw:flex-wrap! tw:mt-4!">
                    @foreach ($quickRanges as $label => $range)
                        <a href="{{ route('reports.institute-income.index', ['tab' => $tab] + $range + array_filter(['branch_id' => $filter->branchId])) }}"
                            class="nx-btn {{ $range['from'] === $filter->from->toDateString() && $range['to'] === $filter->to->toDateString() ? 'nx-btn-primary' : 'nx-btn-light' }}"
                            style="min-height: 32px; padding: .3rem .75rem; font-size: .75rem;">
                            {{ $label }}
                        </a>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- ===================================================== --}}
        {{-- STATS --}}
        {{-- ===================================================== --}}
        <div class="stats-grid stats-grid-3 tw:mb-6!">

            <div class="nx-card stat-card">
                <div class="stat-icon-wrapper icon-violet"><i class="bi bi-credit-card-fill"></i></div>
                <div class="stat-info">
                    <span class="stat-label">Class Fees Collected · {{ $summary['class_fee_count'] }}</span>
                    <h2 class="stat-number">Rs. {{ number_format($summary['class_fees'], 2) }}</h2>
                    <span class="stat-change up">Institute share <span class="stat-change-note">Rs. {{ number_format($summary['split']['Institute share'], 2) }}</span></span>
                </div>
            </div>

            <div class="nx-card stat-card">
                <div class="stat-icon-wrapper icon-blue"><i class="bi bi-mortarboard-fill"></i></div>
                <div class="stat-info">
                    <span class="stat-label">Admission Payments</span>
                    <h2 class="stat-number">Rs. {{ number_format($summary['income']['Admission fees'] ?? 0, 2) }}</h2>
                    <span class="stat-change up">Total <span class="stat-change-note">admission fees</span></span>
                </div>
            </div>

            <div class="nx-card stat-card">
                <div class="stat-icon-wrapper icon-amber"><i class="bi bi-plus-circle-fill"></i></div>
                <div class="stat-info">
                    <span class="stat-label">Extra Income</span>
                    <h2 class="stat-number">Rs. {{ number_format($summary['income']['Extra income'] ?? 0, 2) }}</h2>
                    <span class="stat-change up">Total <span class="stat-change-note">received</span></span>
                </div>
            </div>

            <div class="nx-card stat-card">
                <div class="stat-icon-wrapper icon-green"><i class="bi bi-person-badge-fill"></i></div>
                <div class="stat-info">
                    <span class="stat-label">Teachers Salary</span>
                    <h2 class="stat-number">Rs. {{ number_format($summary['teacher_salary'], 2) }}</h2>
                    <span class="stat-change neutral">Teacher share <span class="stat-change-note">of the fees</span></span>
                </div>
            </div>

            <div class="nx-card stat-card">
                <div class="stat-icon-wrapper icon-violet"><i class="bi bi-hand-index-thumb-fill"></i></div>
                <div class="stat-info">
                    <span class="stat-label">Teacher Advances</span>
                    <h2 class="stat-number">Rs. {{ number_format($summary['teacher_advances'], 2) }}</h2>
                    <span class="stat-change down">Advances <span class="stat-change-note">given</span></span>
                </div>
            </div>

            <div class="nx-card stat-card">
                <div class="stat-icon-wrapper icon-blue"><i class="bi bi-calculator-fill"></i></div>
                <div class="stat-info">
                    <span class="stat-label">Teacher Net Salary</span>
                    <h2 class="stat-number">Rs. {{ number_format($summary['teacher_net_salary'], 2) }}</h2>
                    <span class="stat-change neutral">Salary <span class="stat-change-note">minus advances</span></span>
                </div>
            </div>

            <div class="nx-card stat-card">
                <div class="stat-icon-wrapper icon-green"><i class="bi bi-cash-stack"></i></div>
                <div class="stat-info">
                    <span class="stat-label">Institute Income</span>
                    <h2 class="stat-number">Rs. {{ number_format($summary['total_income'], 2) }}</h2>
                    <span class="stat-change up">Total <span class="stat-change-note">earned</span></span>
                </div>
            </div>

            <div class="nx-card stat-card">
                <div class="stat-icon-wrapper icon-red"><i class="bi bi-arrow-up-circle"></i></div>
                <div class="stat-info">
                    <span class="stat-label">Institute Expenses</span>
                    <h2 class="stat-number">Rs. {{ number_format($summary['expenses'], 2) }}</h2>
                    <span class="stat-change down">Total <span class="stat-change-note">spent</span></span>
                </div>
            </div>

            <div class="nx-card stat-card">
                <div class="stat-icon-wrapper icon-blue"><i class="bi bi-wallet2"></i></div>
                <div class="stat-info">
                    <span class="stat-label">Institute Net Income (Net Profit)</span>
                    <h2 class="stat-number {{ $summary['net'] < 0 ? 'tw:text-(color:--nx-red)!' : '' }}">Rs. {{ number_format($summary['net'], 2) }}</h2>
                    <span class="stat-change neutral">Income <span class="stat-change-note">minus expenses</span></span>
                </div>
            </div>
        </div>

        @if (! empty($online))
            @include('lms.partials.physical-online')
        @endif

        {{-- ===================================================== --}}
        {{-- HALL FEES --}}
        {{-- ===================================================== --}}
        <a href="{{ route('reports.institute-income.index', ['tab' => 'hall-fees'] + $query) }}" class="nx-card hall-fee-band tw:mb-6!">
            <div class="stat-icon-wrapper icon-green"><i class="bi bi-building"></i></div>
            <div class="tw:grow!">
                <span class="stat-label">Hall Fees</span>
                <div class="hall-fee-amount">Rs. {{ number_format($summary['hall_fee'], 2) }}</div>
                <small class="cell-sub">
                    From {{ $summary['hall_fee_payments'] }} class fee payment(s) in this period
                    &middot; part of the institute share
                </small>
            </div>
            <span class="hall-fee-link">How it came <i class="bi bi-arrow-right"></i></span>
        </a>

        {{-- ===================================================== --}}
        {{-- UNSPLIT WARNING --}}
        {{-- ===================================================== --}}
        @if ($summary['unsplit_count'] > 0)
            <div class="nx-alert nx-alert-amber tw:mb-6!">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <span>
                    <strong>{{ $summary['unsplit_count'] }}</strong> class fee payment(s)
                    (Rs. {{ number_format($summary['unsplit_amount'], 2) }})
                    have no fee split, so their institute share is not counted.
                </span>
            </div>
        @endif

        {{-- ===================================================== --}}
        {{-- TABS --}}
        {{-- ===================================================== --}}
        <div class="nx-card tw:mb-6! tw:p-4!">
            <ul class="ui-nav nx-tabs tw:gap-2!">
                @foreach ($tabs as $key => $label)
                    <li class="ui-nav-item">
                        <a class="ui-nav-link {{ $tab === $key ? 'active' : '' }}"
                            href="{{ route('reports.institute-income.index', ['tab' => $key] + $query) }}">
                            {{ $label }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>

        {{-- ===================================================== --}}
        {{-- TAB CONTENT --}}
        {{-- ===================================================== --}}
        @if ($tab === 'summary')

            <div class="tw:flex tw:flex-wrap tw:-mt-4 tw:-mx-2">

                {{-- INSTITUTE INCOME --}}
                <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:lg:flex-[0_0_auto] tw:lg:w-[50%]">
                    <div class="nx-card tw:h-full!">
                        <div class="nx-card-header">
                            <div>
                                <h5 class="nx-card-title">
                                    <i class="bi bi-arrow-down-circle tw:text-(color:--nx-green)!"></i> Institute Income
                                </h5>
                                <p class="nx-card-subtitle">Income breakdown</p>
                            </div>
                        </div>
                        <div class="tw:p-4!">
                            <table class="ui-table premium-table tw:mb-0!">
                                @foreach ($summary['income'] as $label => $amount)
                                    <tr>
                                        <td>{{ $label }}</td>
                                        <td class="tw:text-right! cell-title">Rs. {{ number_format($amount, 2) }}</td>
                                    </tr>
                                @endforeach
                                <tr class="tw:font-bold!" style="border-top: 2px solid var(--nx-border);">
                                    <td>Total income</td>
                                    <td class="tw:text-right! cell-title">Rs. {{ number_format($summary['total_income'], 2) }}</td>
                                </tr>
                                <tr>
                                    <td>Institute expenses</td>
                                    <td class="tw:text-right! cell-title" style="color: var(--nx-red);">
                                        - Rs. {{ number_format($summary['expenses'], 2) }}
                                    </td>
                                </tr>
                                <tr class="tw:font-bold!" style="border-top: 2px solid var(--nx-border);">
                                    <td class="tw:text-(color:--nx-blue)!">Net income</td>
                                    <td class="tw:text-right! cell-title tw:text-(color:--nx-blue)!">Rs. {{ number_format($summary['net'], 2) }}</td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>

                {{-- CLASS FEE SPLIT --}}
                <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:lg:flex-[0_0_auto] tw:lg:w-[50%]">
                    <div class="nx-card tw:h-full!">
                        <div class="nx-card-header">
                            <div>
                                <h5 class="nx-card-title">
                                    <i class="bi bi-pie-chart tw:text-(color:--nx-blue)!"></i> {{ empty($summary['courses']) ? 'Class Fee Split' : 'Fee Split' }}
                                </h5>
                                <p class="nx-card-subtitle">{{ empty($summary['courses']) ? 'Where the class fees go' : 'Where the class and course fees go' }}</p>
                            </div>
                        </div>
                        <div class="tw:p-4!">
                            <table class="ui-table premium-table tw:mb-0!">
                                <tr class="tw:font-bold!">
                                    <td>Class fees collected</td>
                                    <td class="tw:text-right! cell-title">Rs. {{ number_format($summary['class_fees'], 2) }}</td>
                                </tr>
                                @foreach ($summary['split'] as $label => $amount)
                                    <tr>
                                        <td>{{ $label }}</td>
                                        <td class="tw:text-right! cell-title">Rs. {{ number_format($amount, 2) }}</td>
                                    </tr>
                                @endforeach
                                <tr>
                                    <td class="cell-sub">Hall fee (part of institute share)</td>
                                    <td class="tw:text-right! cell-sub">Rs. {{ number_format($summary['hall_fee'], 2) }}</td>
                                </tr>
                            </table>

                            @if (!empty($summary['courses']))
                                <table class="ui-table premium-table tw:mb-0! tw:mt-4!">
                                    <tr class="tw:font-bold!">
                                        <td>Course fees collected</td>
                                        <td class="tw:text-right! cell-title">Rs. {{ number_format($summary['courses']['collected'], 2) }}</td>
                                    </tr>
                                    <tr>
                                        <td>Course teacher share</td>
                                        <td class="tw:text-right! cell-title">Rs. {{ number_format($summary['courses']['teachers'], 2) }}</td>
                                    </tr>
                                    <tr>
                                        <td>Course institute share</td>
                                        <td class="tw:text-right! cell-title">Rs. {{ number_format($summary['courses']['institute'], 2) }}</td>
                                    </tr>
                                </table>
                            @endif

                            <p class="cell-sub tw:mt-4! tw:mb-0!">
                                Teacher and organizer shares are not institute money. Their salaries and advances are in the
                                <a href="{{ route('reports.daily-collection.index', ['tab' => 'expenses'] + $query) }}">Collection report</a>.
                            </p>
                        </div>
                    </div>
                </div>
            </div>

        @else

            {{-- OTHER TABS --}}
            @if ($tab === 'hall-fees')
                <div class="nx-alert nx-alert-blue tw:mb-6!">
                    <i class="bi bi-info-circle-fill"></i>
                    <span>
                        Hall fee per payment = the <strong>highest hall price</strong> of the class's active schedules
                        (a class in Hall A Rs. 50 and Hall B Rs. 0 is charged Rs. 50). "Hall now" shows the hall the fee
                        comes from today. To stop a hall fee, make that schedule inactive or change its hall in
                        <a href="{{ route('class-schedules.index') }}">Class Schedules</a> &rsaquo; class &rsaquo; Bulk Update Schedule.
                    </span>
                </div>
            @endif

            <div class="nx-card">
                @include('reports.partials.table', ['table' => $table, 'rows' => $rows])
            </div>

        @endif

    </div>
@endsection


@push('styles')
<style>
    /* ============================================================
       Institute Income — page-specific styles only.
       Shared nx-* theme from layouts/partials/nexora-theme.
       ============================================================ */

    /* Tabs (nx style) */
    .dashboard-page .nx-tabs {
        border-bottom: 0;
        flex-wrap: wrap;
    }

    .dashboard-page .nx-tabs .ui-nav-link {
        border-radius: 8px;
        padding: .45rem .95rem;
        font-size: .82rem;
        font-weight: 600;
        color: var(--nx-muted);
        background: #f4f6fa;
        border: 1px solid var(--nx-border);
        transition: all .15s ease;
    }

    .dashboard-page .nx-tabs .ui-nav-link:hover {
        background: var(--nx-blue-soft);
        color: var(--nx-blue);
        border-color: var(--nx-blue);
    }

    .dashboard-page .nx-tabs .ui-nav-link.active {
        background: var(--nx-blue);
        color: #fff;
        border-color: var(--nx-blue);
        box-shadow: 0 2px 8px rgba(29, 78, 216, .25);
    }

    /* Hall fees band */
    .dashboard-page .hall-fee-band {
        display: flex;
        align-items: center;
        gap: 1rem;
        padding: 1rem 1.25rem;
        text-decoration: none;
        color: inherit;
        border-left: 4px solid #16a34a;
    }
    .dashboard-page .hall-fee-band:hover { box-shadow: var(--nx-shadow); }
    .dashboard-page .hall-fee-amount { font-size: 1.35rem; font-weight: 800; line-height: 1.2; }
    .dashboard-page .hall-fee-link { font-size: .82rem; font-weight: 700; color: var(--nx-blue); white-space: nowrap; }

    /* Table row borders for summary lists */
    .dashboard-page .premium-table tbody tr {
        border-bottom: 1px solid var(--nx-border);
    }
    .dashboard-page .premium-table tbody tr:last-child {
        border-bottom: 0;
    }
</style>
@endpush