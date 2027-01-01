@extends('layouts.app')

@section('title', 'Cash Closing')
@section('page-title', 'Cash Closing')

@section('content')
@php($money = fn ($v) => 'LKR ' . number_format((float) $v, 2))
<div class="dashboard-page">

    <div class="hero-section tw:mb-6!">
        <div class="hero-content">
            <div class="hero-left">
                <span class="greeting-badge">nexoraEDU</span>
                <h1 class="hero-title">My Cash Drawer</h1>
                <p class="hero-subtitle">
                    @if ($session)
                        Open since {{ $session->opened_at->format('d M Y, h:i A') }} • <i class="bi bi-building"></i> {{ optional($session->branch)->name }}
                    @else
                        Open the drawer when you start taking money, close it at the end of the day.
                    @endif
                </p>
                @if ($summary)
                    <div class="hero-stats-mini">
                        <div class="mini-stat">
                            <span class="mini-stat-value">{{ $money($summary['expected']) }}</span>
                            <span class="mini-stat-label">Should be in the drawer</span>
                        </div>
                    </div>
                @endif
            </div>
            <div class="hero-right">
                <div class="hero-actions">
                    @if (in_array(strtoupper(optional(auth()->user()->userType)->code ?? ''), ['SUPER_ADMIN', 'ADMIN', 'BRANCH_ADMIN'], true))
                        <a href="{{ route('cash-closing.sessions') }}" class="nx-btn nx-btn-light"><i class="bi bi-safe2"></i> All drawers</a>
                    @endif
                </div>
                <small class="hero-updated">{{ now()->format('D, d M Y h:i A') }}</small>
            </div>
        </div>
    </div>

    @if (!$session)
        <div class="nx-card tw:mb-6!">
            <div class="nx-card-header">
                <div>
                    <h5 class="nx-card-title"><i class="bi bi-unlock tw:text-(color:--nx-blue)!"></i> Open the drawer</h5>
                    <p class="nx-card-subtitle">Count the cash already in the drawer (change) and enter it.</p>
                </div>
            </div>
            <div class="tw:p-4!">
                <form method="POST" action="{{ route('cash-closing.open') }}" class="tw:flex tw:flex-wrap tw:-mt-4 tw:-mx-2 tw:items-end!">
                    @csrf
                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[25%]">
                        <label class="nx-label">Branch</label>
                        <select name="branch_id" class="ui-form-select nx-input" required>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected((int) old('branch_id', auth()->user()->branch_id ?? 0) === (int) $branch->id)>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[25%]">
                        <label class="nx-label">Opening cash (LKR)</label>
                        <input type="number" name="opening_float" min="0" step="0.01" class="nx-input" value="{{ old('opening_float', 0) }}" required>
                    </div>
                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[25%]">
                        <label class="nx-label">Note</label>
                        <input type="text" name="open_note" maxlength="255" class="nx-input" value="{{ old('open_note') }}" placeholder="Optional">
                    </div>
                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[16.66666667%]">
                        <button type="submit" class="nx-btn nx-btn-primary tw:w-full!"><i class="bi bi-unlock"></i> Open</button>
                    </div>
                </form>
            </div>
        </div>
    @else
        <div class="tw:flex tw:flex-wrap tw:-mt-6 tw:-mx-3 tw:mb-6!">
            <div class="tw:shrink-0 tw:max-w-full tw:px-3 tw:mt-6 tw:w-full tw:lg:flex-[0_0_auto] tw:lg:w-[50%]">
                <div class="nx-card">
                    <div class="nx-card-header">
                        <div>
                            <h5 class="nx-card-title"><i class="bi bi-cash-stack tw:text-(color:--nx-blue)!"></i> Money in this drawer</h5>
                            <p class="nx-card-subtitle">Updates as you take payments. Refresh to see new ones.</p>
                        </div>
                    </div>
                    @include('cash-closing._lines', [
                        'lines' => $summary, 'float' => $summary['opening_float'], 'expected' => $summary['expected'],
                        'branchName' => optional($session->branch)->name,
                    ])
                </div>
            </div>
            <div class="tw:shrink-0 tw:max-w-full tw:px-3 tw:mt-6 tw:w-full tw:lg:flex-[0_0_auto] tw:lg:w-[50%]">
                <div class="nx-card">
                    <div class="nx-card-header">
                        <div>
                            <h5 class="nx-card-title"><i class="bi bi-calculator tw:text-(color:--nx-blue)!"></i> Count and close</h5>
                            <p class="nx-card-subtitle">Count every note and coin in the drawer.</p>
                        </div>
                    </div>
                    <div class="tw:p-4!">
                        @include('cash-closing._count', ['session' => $session, 'denominations' => $denominations, 'expected' => $summary['expected']])
                    </div>
                </div>
            </div>
        </div>
    @endif

    <div class="nx-card">
        <div class="nx-card-header">
            <div>
                <h5 class="nx-card-title"><i class="bi bi-clock-history tw:text-(color:--nx-blue)!"></i> My last drawers</h5>
            </div>
        </div>
        <div class="ui-table-responsive">
            <table class="ui-table premium-table tw:mb-0!">
                <thead>
                    <tr>
                        <th>Opened</th><th>Branch</th><th class="tw:text-right!">Expected</th><th class="tw:text-right!">Counted</th>
                        <th class="tw:text-right!">Difference</th><th>Status</th><th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recent as $row)
                        <tr>
                            <td>{{ $row->opened_at->format('d M Y h:i A') }}</td>
                            <td>{{ optional($row->branch)->name }}</td>
                            <td class="tw:text-right!">{{ $money($row->expected_cash) }}</td>
                            <td class="tw:text-right!">{{ $money($row->counted_cash) }}</td>
                            <td class="tw:text-right! {{ abs((float) $row->difference) >= 0.01 ? 'tw:text-bs-danger!' : '' }}">{{ $money($row->difference) }}</td>
                            <td>@include('cash-closing._status', ['status' => $row->status])</td>
                            <td><a href="{{ route('cash-closing.show', $row) }}" class="ui-btn ui-btn-sm ui-btn-outline-primary">View</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="tw:text-center! tw:text-bs-secondary-color!">No closed drawers yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
