{{-- Classes stopped by the nightly job (N cancelled class days in a row) --}}
@php
    $stoppedClasses = in_array(strtoupper((string) auth()->user()?->userType?->code), ['SUPER_ADMIN', 'ADMIN', 'BRANCH_ADMIN'], true)
        ? app(\App\Services\Web\ClassSchedule\ClassAutoStopService::class)->stoppedCount()
        : 0;
@endphp
@if ($stoppedClasses > 0)
    <a href="{{ route('stopped-classes.index', ['status' => 'stopped']) }}" class="nx-alert nx-alert-amber tw:mb-6! tw:flex!">
        <i class="bi bi-pause-circle"></i>
        <span><strong>{{ $stoppedClasses }}</strong> class(es) stopped after {{ \App\Support\ClassAutoStopRule::days() }} cancelled class days in a row</span>
        <i class="bi bi-chevron-right tw:ml-auto!"></i>
    </a>
@endif
