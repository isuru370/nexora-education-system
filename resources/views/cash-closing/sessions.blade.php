@extends('layouts.app')

@section('title', 'Cash Drawers')
@section('page-title', 'Cash Drawers')

@section('content')
@php($money = fn ($v) => $v === null ? '-' : 'LKR ' . number_format((float) $v, 2))
<div class="dashboard-page">

    <div class="hero-section tw:mb-6!">
        <div class="hero-content">
            <div class="hero-left">
                <span class="greeting-badge">nexoraEDU</span>
                <h1 class="hero-title">Cash Drawers</h1>
                <p class="hero-subtitle">Every cashier's drawer: open, closed and received.</p>
                <div class="hero-stats-mini">
                    <div class="mini-stat">
                        <span class="mini-stat-value">{{ $sessions->where('status', 'open')->count() }}</span>
                        <span class="mini-stat-label">Open</span>
                    </div>
                    <div class="mini-stat-divider"></div>
                    <div class="mini-stat">
                        <span class="mini-stat-value">{{ $sessions->where('status', 'closed')->count() }}</span>
                        <span class="mini-stat-label">To receive</span>
                    </div>
                    <div class="mini-stat-divider"></div>
                    <div class="mini-stat">
                        <span class="mini-stat-value">{{ $money($totals['difference']) }}</span>
                        <span class="mini-stat-label">Total difference</span>
                    </div>
                </div>
            </div>
            <div class="hero-right">
                <div class="hero-actions">
                    <a href="{{ route('cash-closing.index') }}" class="nx-btn nx-btn-light"><i class="bi bi-safe"></i> My drawer</a>
                </div>
            </div>
        </div>
    </div>

    <div class="nx-card tw:mb-6!">
        <div class="tw:p-4!">
            <form method="GET" class="tw:flex tw:flex-wrap tw:-mt-4 tw:-mx-2 tw:items-end!">
                <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[16.66666667%]">
                    <label class="nx-label">From</label>
                    <input type="date" name="from" class="nx-input" value="{{ $filters['from'] }}">
                </div>
                <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[16.66666667%]">
                    <label class="nx-label">To</label>
                    <input type="date" name="to" class="nx-input" value="{{ $filters['to'] }}">
                </div>
                @if ($branches->count() > 1)
                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[25%]">
                        <label class="nx-label">Branch</label>
                        <select name="branch_id" class="ui-form-select nx-input">
                            <option value="">All branches</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected((int) $filters['branch_id'] === (int) $branch->id)>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[16.66666667%]">
                    <label class="nx-label">Status</label>
                    <select name="status" class="ui-form-select nx-input">
                        <option value="">All</option>
                        @foreach (['open' => 'Open', 'closed' => 'To receive', 'received' => 'Received'] as $value => $label)
                            <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[16.66666667%]">
                    <button type="submit" class="nx-btn nx-btn-primary tw:w-full!"><i class="bi bi-funnel"></i> Filter</button>
                </div>
            </form>
        </div>
    </div>

    <div class="nx-card">
        <div class="ui-table-responsive">
            <table class="ui-table premium-table tw:mb-0!">
                <thead>
                    <tr>
                        <th>#</th><th>Cashier</th><th>Branch</th><th>Opened</th><th>Closed</th>
                        <th class="tw:text-right!">Expected</th><th class="tw:text-right!">Counted</th><th class="tw:text-right!">Difference</th>
                        <th>Status</th><th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sessions as $row)
                        @php($diff = (float) $row->difference)
                        <tr>
                            <td>{{ $row->id }}</td>
                            <td>{{ optional($row->user)->name }}</td>
                            <td>{{ optional($row->branch)->name }}</td>
                            <td>
                                {{ $row->opened_at->format('d M h:i A') }}
                                @if ($row->isOpen() && $row->opened_at->lt(now()->startOfDay()))
                                    <br><span class="nx-badge nx-badge-amber">Not closed since {{ $row->opened_at->format('d M') }}</span>
                                @endif
                            </td>
                            <td>{{ optional($row->closed_at)->format('d M h:i A') ?? '-' }}</td>
                            <td class="tw:text-right!">
                                @if ($row->isOpen())
                                    <span class="tw:text-bs-secondary-color!">now {{ $money($live[$row->id] ?? 0) }}</span>
                                @else
                                    {{ $money($row->expected_cash) }}
                                @endif
                            </td>
                            <td class="tw:text-right!">{{ $money($row->counted_cash) }}</td>
                            <td class="tw:text-right! {{ abs($diff) >= 0.01 ? 'tw:text-bs-danger!' : '' }}">
                                {{ $row->isOpen() ? '-' : $money($row->difference) }}
                                @if ($row->close_note)<br><small title="{{ $row->close_note }}">{{ \Illuminate\Support\Str::limit($row->close_note, 30) }}</small>@endif
                                @if (($changed[$row->id] ?? null) !== null)<br><span class="nx-badge nx-badge-amber">Changed after closing</span>@endif
                            </td>
                            <td>@include('cash-closing._status', ['status' => $row->status])</td>
                            <td><a href="{{ route('cash-closing.show', $row) }}" class="ui-btn ui-btn-sm ui-btn-outline-primary">View</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="tw:text-center! tw:text-bs-secondary-color!">No cash drawers in these dates.</td></tr>
                    @endforelse
                </tbody>
                @if ($sessions->isNotEmpty())
                    <tfoot>
                        <tr>
                            <th colspan="5">Total (closed)</th>
                            <th class="tw:text-right!">{{ $money($totals['expected']) }}</th>
                            <th class="tw:text-right!">{{ $money($totals['counted']) }}</th>
                            <th class="tw:text-right!">{{ $money($totals['difference']) }}</th>
                            <th colspan="2"></th>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>
@endsection
