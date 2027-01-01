@extends('layouts.app')

@section('title', 'Cash Drawer')
@section('page-title', 'Cash Drawer')

@section('content')
@php
    $money = fn ($v) => 'LKR ' . number_format((float) $v, 2);
    $role = strtoupper(optional(auth()->user()->userType)->code ?? '');
    $canReceive = in_array($role, ['SUPER_ADMIN', 'ADMIN', 'BRANCH_ADMIN'], true);
    $canReopen = in_array($role, ['SUPER_ADMIN', 'ADMIN'], true);
    $lines = $session->lines ?? $summary;
@endphp
<div class="dashboard-page">

    <div class="hero-section tw:mb-6!">
        <div class="hero-content">
            <div class="hero-left">
                <span class="greeting-badge">nexoraEDU</span>
                <h1 class="hero-title">Cash Drawer #{{ $session->id }}</h1>
                <p class="hero-subtitle">
                    {{ optional($session->user)->name }} • <i class="bi bi-building"></i> {{ optional($session->branch)->name }}
                    • {{ $session->opened_at->format('d M Y h:i A') }}
                    @if ($session->closed_at) – {{ $session->closed_at->format('d M Y h:i A') }} @endif
                </p>
            </div>
            <div class="hero-right">
                <div class="hero-actions">
                    <button type="button" onclick="window.print()" class="nx-btn nx-btn-light"><i class="bi bi-printer"></i> Print</button>
                </div>
                @include('cash-closing._status', ['status' => $session->status])
            </div>
        </div>
    </div>

    @if ($changed !== null)
        <div class="ui-alert ui-alert-info custom-alert tw:mb-6!">
            <i class="bi bi-exclamation-triangle-fill tw:mr-2!"></i>
            Records of this drawer changed after it was closed (a payment or expense was added, edited or deleted).
            At closing it should have had <strong>{{ $money($session->expected_cash) }}</strong>; now it is <strong>{{ $money($changed) }}</strong>.
        </div>
    @endif

    <div class="tw:flex tw:flex-wrap tw:-mt-6 tw:-mx-3 tw:mb-6!">
        <div class="tw:shrink-0 tw:max-w-full tw:px-3 tw:mt-6 tw:w-full tw:lg:flex-[0_0_auto] tw:lg:w-[50%]">
            <div class="nx-card">
                <div class="nx-card-header">
                    <div><h5 class="nx-card-title"><i class="bi bi-cash-stack tw:text-(color:--nx-blue)!"></i> Money</h5></div>
                </div>
                @include('cash-closing._lines', [
                    'lines' => $lines, 'float' => $session->opening_float,
                    'expected' => $session->expected_cash ?? ($summary['expected'] ?? 0),
                    'branchName' => optional($session->branch)->name,
                ])
            </div>
        </div>
        <div class="tw:shrink-0 tw:max-w-full tw:px-3 tw:mt-6 tw:w-full tw:lg:flex-[0_0_auto] tw:lg:w-[50%]">
            <div class="nx-card">
                <div class="nx-card-header">
                    <div><h5 class="nx-card-title"><i class="bi bi-calculator tw:text-(color:--nx-blue)!"></i> Count</h5></div>
                </div>
                @if ($session->isOpen())
                    <div class="tw:p-4!">
                        <p class="nx-card-subtitle">This drawer is still open.
                            @if ((int) $session->user_id === (int) auth()->id())
                                <a href="{{ route('cash-closing.index') }}">Count and close it</a>.
                            @endif
                        </p>
                    </div>
                @else
                    <div class="ui-table-responsive">
                        <table class="ui-table premium-table tw:mb-0!">
                            <tbody>
                                @foreach ($session->denominations ?? [] as $value => $pieces)
                                    <tr>
                                        <td>Rs. {{ number_format((int) $value) }} × {{ $pieces }}</td>
                                        <td class="tw:text-right!">{{ $money((int) $value * (int) $pieces) }}</td>
                                    </tr>
                                @endforeach
                                <tr><td><strong>Counted</strong></td><td class="tw:text-right!"><strong>{{ $money($session->counted_cash) }}</strong></td></tr>
                                <tr><td><strong>Expected</strong></td><td class="tw:text-right!">{{ $money($session->expected_cash) }}</td></tr>
                                <tr>
                                    <td><strong>Difference</strong></td>
                                    <td class="tw:text-right! {{ abs((float) $session->difference) >= 0.01 ? 'tw:text-bs-danger!' : 'tw:text-bs-success!' }}">
                                        <strong>{{ abs((float) $session->difference) < 0.01 ? 'Correct' : $money($session->difference) }}</strong>
                                    </td>
                                </tr>
                                @if ($session->close_note)
                                    <tr><td colspan="2">Reason: {{ $session->close_note }}</td></tr>
                                @endif
                                @if ($session->received_at)
                                    <tr>
                                        <td colspan="2">Received by {{ optional($session->receivedBy)->name }} on {{ $session->received_at->format('d M Y h:i A') }}
                                            @if ($session->receive_note) – {{ $session->receive_note }} @endif
                                        </td>
                                    </tr>
                                @endif
                                @if ($session->reopen_count)
                                    <tr><td colspan="2" class="tw:text-bs-secondary-color!">Opened again {{ $session->reopen_count }} time(s) by an admin.</td></tr>
                                @endif
                            </tbody>
                        </table>
                    </div>

                    @if ($session->status === 'closed' && ($canReceive || $canReopen))
                        <div class="tw:p-4!">
                            @if ($canReceive)
                                <form method="POST" action="{{ route('cash-closing.receive', $session) }}" class="tw:mb-4!"
                                    onsubmit="return confirm('Did you take {{ $money($session->counted_cash) }} from {{ addslashes(optional($session->user)->name) }}?');">
                                    @csrf
                                    <label class="nx-label">Note</label>
                                    <input type="text" name="receive_note" maxlength="255" class="nx-input" placeholder="Optional">
                                    <button type="submit" class="nx-btn nx-btn-primary tw:w-full! tw:mt-2!"><i class="bi bi-check-circle-fill"></i> Cash received</button>
                                </form>
                            @endif
                            @if ($canReopen)
                                <form method="POST" action="{{ route('cash-closing.reopen', $session) }}"
                                    onsubmit="return confirm('Open this drawer again so the cashier can count it again?');">
                                    @csrf
                                    <button type="submit" class="ui-btn ui-btn-outline-secondary tw:w-full!"><i class="bi bi-arrow-counterclockwise"></i> Open again (wrong count)</button>
                                </form>
                            @endif
                        </div>
                    @endif
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
