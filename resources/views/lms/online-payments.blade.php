@extends('layouts.app')

@section('title', 'Online Payments (LMS)')
@section('page-title', 'Online Payments (LMS)')

@section('content')
    @php
        $rs = fn ($v) => 'Rs. ' . number_format((float) $v, 2);
        $d = $result['data'] ?? [];
        $prev = \Carbon\Carbon::createFromFormat('Y-m-d', $month . '-01')->subMonth()->format('Y-m');
        $next = \Carbon\Carbon::createFromFormat('Y-m-d', $month . '-01')->addMonth()->format('Y-m');
        $isThisMonth = $month === now()->format('Y-m');
    @endphp

    <div class="dashboard-page">

        {{-- HERO --}}
        <div class="hero-section tw:mb-6!">
            <div class="hero-content">
                <div class="hero-left">
                    <span class="greeting-badge">NexoraLMS</span>
                    <h1 class="hero-title">Online Payments</h1>
                    <p class="hero-subtitle">
                        <i class="bi bi-calendar-event"></i> {{ $monthLabel }}
                        • <i class="bi bi-globe2"></i> Online classes only · not part of physical payments or salaries
                    </p>

                    @if ($result['ok'])
                        <div class="hero-stats-mini">
                            <div class="mini-stat">
                                <span class="mini-stat-value">{{ $rs($d['total_income']) }}</span>
                                <span class="mini-stat-label">Collected online</span>
                            </div>
                            <div class="mini-stat-divider"></div>
                            <div class="mini-stat">
                                <span class="mini-stat-value">{{ $rs($d['institute_income']) }}</span>
                                <span class="mini-stat-label">Institute income</span>
                            </div>
                            <div class="mini-stat-divider"></div>
                            <div class="mini-stat">
                                <span class="mini-stat-value">{{ $rs($d['profit']) }}</span>
                                <span class="mini-stat-label">Online profit</span>
                            </div>
                        </div>
                    @endif
                </div>

                <div class="hero-right">
                    <div class="hero-actions">
                        <a href="{{ route('lms.online-payments', ['month' => $month, 'refresh' => 1]) }}" class="nx-btn nx-btn-light">
                            <i class="bi bi-arrow-clockwise"></i> Refresh
                        </a>
                        @if ($lmsUrl !== '')
                            <a href="{{ $lmsUrl }}/manage/reports?month={{ $month }}" target="_blank" rel="noopener" class="nx-btn nx-btn-light">
                                <i class="bi bi-box-arrow-up-right"></i> Open in LMS
                            </a>
                        @endif
                    </div>
                    <small class="hero-updated">Updated every 5 minutes</small>
                </div>
            </div>
        </div>

        {{-- MONTH --}}
        <div class="nx-card tw:mb-6!">
            <div class="tw:p-4!">
                <form method="GET" action="{{ route('lms.online-payments') }}" class="tw:flex! tw:gap-2! tw:flex-wrap! tw:items-end!">
                    <a href="{{ route('lms.online-payments', ['month' => $prev]) }}" class="nx-btn nx-btn-light" aria-label="Previous month"><i class="bi bi-chevron-left"></i></a>
                    <div>
                        <label class="nx-label">Month</label>
                        <input type="month" name="month" value="{{ $month }}" max="{{ now()->format('Y-m') }}" class="ui-form-control nx-input">
                    </div>
                    <button type="submit" class="nx-btn nx-btn-primary"><i class="bi bi-search"></i> Show</button>
                    @unless ($isThisMonth)
                        <a href="{{ route('lms.online-payments', ['month' => $next]) }}" class="nx-btn nx-btn-light" aria-label="Next month"><i class="bi bi-chevron-right"></i></a>
                    @endunless
                </form>
            </div>
        </div>

        @if (! $result['ok'])
            <div class="nx-alert nx-alert-red tw:mb-6!">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <span>{{ $result['error'] }}</span>
            </div>
        @else
            {{-- STATS --}}
            <div class="stats-grid stats-grid-3 tw:mb-6!">
                <div class="nx-card stat-card">
                    <div class="stat-icon-wrapper icon-violet"><i class="bi bi-credit-card-fill"></i></div>
                    <div class="stat-info">
                        <span class="stat-label">Collected Online · {{ count($d['receipts']) }} receipts</span>
                        <h2 class="stat-number">{{ $rs($d['total_income']) }}</h2>
                        <span class="stat-change neutral">Class fees <span class="stat-change-note">{{ $rs($d['income']['class_fees'] ?? 0) }}</span></span>
                    </div>
                </div>

                <div class="nx-card stat-card">
                    <div class="stat-icon-wrapper icon-green"><i class="bi bi-person-badge-fill"></i></div>
                    <div class="stat-info">
                        <span class="stat-label">Teacher Shares</span>
                        <h2 class="stat-number">{{ $rs($d['teacher_shares']) }}</h2>
                        <span class="stat-change neutral">Paid from the LMS <span class="stat-change-note">not Nexora salaries</span></span>
                    </div>
                </div>

                <div class="nx-card stat-card">
                    <div class="stat-icon-wrapper icon-blue"><i class="bi bi-cash-stack"></i></div>
                    <div class="stat-info">
                        <span class="stat-label">Institute Income (Online)</span>
                        <h2 class="stat-number">{{ $rs($d['institute_income']) }}</h2>
                        <span class="stat-change up">Admission <span class="stat-change-note">{{ $rs($d['income']['admission'] ?? 0) }} · other {{ $rs(($d['income']['other'] ?? 0) + ($d['income']['extras'] ?? 0)) }}</span></span>
                    </div>
                </div>

                <div class="nx-card stat-card">
                    <div class="stat-icon-wrapper icon-red"><i class="bi bi-arrow-up-circle"></i></div>
                    <div class="stat-info">
                        <span class="stat-label">Online Expenses</span>
                        <h2 class="stat-number">{{ $rs($d['total_expenses']) }}</h2>
                        <span class="stat-change down">Spent <span class="stat-change-note">recorded in the LMS</span></span>
                    </div>
                </div>

                <div class="nx-card stat-card">
                    <div class="stat-icon-wrapper icon-blue"><i class="bi bi-wallet2"></i></div>
                    <div class="stat-info">
                        <span class="stat-label">Online Profit</span>
                        <h2 class="stat-number {{ $d['profit'] < 0 ? 'tw:text-(color:--nx-red)!' : '' }}">{{ $rs($d['profit']) }}</h2>
                        <span class="stat-change neutral">Institute income <span class="stat-change-note">minus expenses</span></span>
                    </div>
                </div>
            </div>

            {{-- TEACHERS --}}
            <div class="nx-card tw:mb-6!">
                <div class="nx-card-header">
                    <div>
                        <h5 class="nx-card-title"><i class="bi bi-person-badge tw:text-(color:--nx-green)!"></i> Teachers</h5>
                        <p class="nx-card-subtitle">Each teacher's share of their online classes · paid from the LMS</p>
                    </div>
                </div>
                <div class="tw:p-4!">
                    @if (empty($d['teachers']))
                        <p class="cell-sub tw:mb-0!">No teacher shares this month.</p>
                    @else
                        <div class="ui-table-responsive">
                            <table class="ui-table premium-table tw:mb-0!">
                                <thead>
                                    <tr><th>Teacher</th><th class="tw:text-right!">Classes</th><th class="tw:text-right!">Collected</th><th class="tw:text-right!">Share</th><th>Paid</th></tr>
                                </thead>
                                <tbody>
                                    @foreach ($d['teachers'] as $t)
                                        <tr>
                                            <td class="cell-title">{{ $t['name'] }}</td>
                                            <td class="tw:text-right!">{{ $t['classes'] }}</td>
                                            <td class="tw:text-right!">{{ $rs($t['collected']) }}</td>
                                            <td class="tw:text-right! cell-title">{{ $rs($t['share']) }}</td>
                                            <td>
                                                @if ($t['paid'])
                                                    <span class="nx-badge nx-badge-green">Paid {{ $t['paid_on'] }}</span>
                                                @else
                                                    <span class="nx-badge nx-badge-amber">Not yet</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>

            {{-- CLASSES --}}
            <div class="nx-card tw:mb-6!">
                <div class="nx-card-header">
                    <div>
                        <h5 class="nx-card-title"><i class="bi bi-collection-play tw:text-(color:--nx-blue)!"></i> Classes</h5>
                        <p class="nx-card-subtitle">Fees and extras per online class, and how they were split</p>
                    </div>
                </div>
                <div class="tw:p-4!">
                    @if (empty($d['classes']))
                        <p class="cell-sub tw:mb-0!">No class payments this month.</p>
                    @else
                        <div class="ui-table-responsive">
                            <table class="ui-table premium-table tw:mb-0!">
                                <thead>
                                    <tr><th>Class</th><th>Teacher</th><th class="tw:text-right!">Fees</th><th class="tw:text-right!">Extras</th><th class="tw:text-right!">Teacher %</th><th class="tw:text-right!">Teacher</th><th class="tw:text-right!">Institute</th></tr>
                                </thead>
                                <tbody>
                                    @foreach ($d['classes'] as $c)
                                        <tr>
                                            <td class="cell-title">{{ $c['title'] }}</td>
                                            <td>{{ $c['teacher'] ?? '—' }}</td>
                                            <td class="tw:text-right!">{{ $rs($c['fees']) }}</td>
                                            <td class="tw:text-right!">{{ $rs($c['extras']) }}</td>
                                            <td class="tw:text-right!">{{ collect($c['teacher_pct'])->map(fn ($p) => rtrim(rtrim(number_format($p, 2), '0'), '.') . '%')->implode(', ') }}</td>
                                            <td class="tw:text-right!">{{ $rs($c['teacher_share']) }}</td>
                                            <td class="tw:text-right! cell-title">{{ $rs($c['institute_share']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>

            {{-- RECEIPTS --}}
            <div class="nx-card tw:mb-6!">
                <div class="nx-card-header">
                    <div>
                        <h5 class="nx-card-title"><i class="bi bi-receipt tw:text-(color:--nx-blue)!"></i> Receipts</h5>
                        <p class="nx-card-subtitle">Every online receipt issued in {{ $monthLabel }} (voided ones left out)</p>
                    </div>
                </div>
                <div class="tw:p-4!">
                    @if (empty($d['receipts']))
                        <p class="cell-sub tw:mb-0!">No online receipts this month.</p>
                    @else
                        <div class="ui-table-responsive">
                            <table class="ui-table premium-table tw:mb-0!">
                                <thead>
                                    <tr><th>Receipt</th><th>Date</th><th>Student</th><th>For</th><th>Method</th><th class="tw:text-right!">Amount</th></tr>
                                </thead>
                                <tbody>
                                    @foreach ($d['receipts'] as $r)
                                        <tr>
                                            <td class="cell-title">{{ $r['receipt_no'] }}</td>
                                            <td>{{ $r['issued_at'] }}</td>
                                            <td>
                                                <span class="cell-title">{{ $r['student'] }}</span>
                                                @if (! empty($r['student_code']))
                                                    <br><small class="cell-sub">{{ $r['student_code'] }}</small>
                                                @endif
                                            </td>
                                            <td>{{ $r['for'] }}</td>
                                            <td>{{ ucfirst($r['method']) }}</td>
                                            <td class="tw:text-right! cell-title">{{ $rs($r['amount']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr class="tw:font-bold!" style="border-top: 2px solid var(--nx-border);">
                                        <td colspan="5">Total</td>
                                        <td class="tw:text-right! cell-title">{{ $rs(collect($d['receipts'])->sum('amount')) }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        @endif
    </div>
@endsection
