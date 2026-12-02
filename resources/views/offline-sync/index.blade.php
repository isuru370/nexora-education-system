@extends('layouts.app')

@section('title', 'Offline Sync')
@section('page-title', 'Offline Sync')

@section('content')
    @include('partials.report-page-styles')

    @php
        $money = fn ($v) => number_format((float) $v, 2);
        $statusLabel = ['synced' => 'Saved', 'duplicate' => 'Already saved', 'conflict' => 'Conflict', 'failed' => 'Refused'];
        $chip = ['synced' => 'paid', 'duplicate' => 'freecard', 'conflict' => 'partial', 'failed' => 'unpaid'];
    @endphp

    <div class="rp-page tw:space-y-6">
        <div class="rp-card">
            <div class="tw:flex tw:flex-wrap tw:items-center tw:justify-between tw:gap-4">
                <div class="tw:flex tw:items-center tw:gap-4">
                    <div class="rp-avatar"><i class="bi bi-cloud-arrow-up"></i></div>
                    <div>
                        <h3 class="rp-title">Offline Sync</h3>
                        <p class="rp-sub">Attendance, payments, new students and classes the staff app recorded without internet</p>
                    </div>
                </div>
                <div class="tw:flex tw:gap-2">
                    <a href="{{ route('offline-sync.index', ['show' => 'review']) }}" class="rp-btn {{ $show === 'review' ? 'rp-btn-primary' : '' }}">
                        To check @if ($waiting) <span class="rp-chip rp-chip-unpaid">{{ $waiting }}</span> @endif
                    </a>
                    <a href="{{ route('offline-sync.index', ['show' => 'all']) }}" class="rp-btn {{ $show === 'all' ? 'rp-btn-primary' : '' }}">All</a>
                </div>
            </div>
        </div>

        @if (session('success'))
            <div class="rp-note">{{ session('success') }}</div>
        @endif

        <div class="rp-note">
            <strong>Conflict</strong>: saved meanwhile somewhere else - most often the same month was paid on two phones (or on a phone and the web).
            The phone's payment was NOT saved; if the cashier took the money, give it back or use it for another month.
            A <strong>new student</strong> in conflict: the card was already given to another student - register the student on the web with another card.
            <strong>Refused</strong>: a rule did not allow it (e.g. less than the fee, phone time wrong) - enter it on the web if it is right.
        </div>

        <div class="rp-card">
            <div class="rp-table-wrap">
                <table class="rp-table">
                    <thead>
                        <tr>
                            <th>When</th>
                            <th>Type</th>
                            <th>Student</th>
                            <th>Class</th>
                            <th>Month</th>
                            <th class="rp-num">Amount</th>
                            <th>Receipt</th>
                            <th>By / phone</th>
                            <th>Result</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($items as $item)
                            @php
                                $p = $item->payload;
                                $student = $students->get($item->student_id ?: ($p['student_id'] ?? 0));
                                $enrollment = $enrollments->get($item->student_class_enrollment_id ?: ($p['enrollment_id'] ?? 0));
                                $className = optional(optional($enrollment)->studentClass)->class_name ?? $classes->get($p['student_class_id'] ?? 0);
                                $typeLabel = ['student' => 'New student', 'enrollment' => 'Class added'][$item->type] ?? ucfirst($item->type);
                            @endphp
                            <tr>
                                <td class="tw:whitespace-nowrap">{{ $item->happened_at->format('d M Y, h:i A') }}</td>
                                <td>{{ $typeLabel }}</td>
                                <td>
                                    <div class="rp-strong tw:whitespace-nowrap">{{ $student ? ($student->initial_name ?: $student->full_name) : ($p['student']['initial_name'] ?? '-') }}</div>
                                    <div class="rp-muted tw:text-xs">{{ optional($student)->custom_id ?? ($p['student']['temporary_qr_code'] ?? $p['student']['card_qr_code'] ?? '') }}</div>
                                </td>
                                <td>{{ $className ?? '-' }}</td>
                                <td>{{ isset($p['payment_month']) ? \Carbon\Carbon::parse($p['payment_month'] . '-01')->format('M Y') : '-' }}</td>
                                <td class="rp-num">{{ isset($p['amount']) ? $money($p['amount']) : '-' }}</td>
                                <td class="tw:whitespace-nowrap">
                                    {{ optional($item->payment)->receipt_number ?? optional($item->coursePayment)->receipt_number ?? '-' }}
                                    @if (!empty($p['receipt_number'] ?? $p['admission_receipt_number'] ?? null))
                                        <div class="rp-muted tw:text-xs">{{ $p['receipt_number'] ?? $p['admission_receipt_number'] }}</div>
                                    @endif
                                </td>
                                <td>
                                    {{ optional($item->user)->name ?? '-' }}
                                    <div class="rp-muted tw:text-xs">{{ $item->device_id }}</div>
                                </td>
                                <td>
                                    <span class="rp-chip rp-chip-{{ $chip[$item->status] ?? 'unpaid' }}">{{ $statusLabel[$item->status] ?? $item->status }}</span>
                                    @if ($item->message)
                                        <div class="rp-muted tw:text-xs tw:mt-1">{{ $item->message }}</div>
                                    @endif
                                </td>
                                <td class="tw:whitespace-nowrap">
                                    @if (in_array($item->status, \App\Models\OfflineSyncItem::NEEDS_REVIEW, true))
                                        @if ($item->reviewed_at)
                                            <span class="rp-muted tw:text-xs">Checked {{ $item->reviewed_at->format('d M') }}</span>
                                        @else
                                            <form method="POST" action="{{ route('offline-sync.reviewed', $item) }}">
                                                @csrf
                                                <button type="submit" class="rp-btn rp-btn-sm">Mark checked</button>
                                            </form>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="tw:text-center tw:py-10 rp-muted">{{ $show === 'review' ? 'Nothing to check.' : 'No offline items yet.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($items->hasPages())
                <div class="tw:mt-4">{{ $items->links() }}</div>
            @endif
        </div>
    </div>
@endsection
