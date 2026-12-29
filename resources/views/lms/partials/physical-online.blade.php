{{--
    Institute Income (summary tab): Physical + Online side by side.
    $summary = the physical summary, $online = ['months', 'totals', 'partial'].
    The online numbers are never added to physical salaries.
--}}
@php
    $rs = fn ($v) => 'Rs. ' . number_format((float) $v, 2);
    $o = $online['totals'];
    $monthNames = collect($online['months'])->map(fn ($m) => \Carbon\Carbon::createFromFormat('Y-m-d', $m . '-01')->format('M Y'))->implode(', ');
    $rows = $o === null ? [] : [
        ['Teacher shares', $summary['teacher_salary'], $o['teacher_shares'], false],
        ['Institute income', $summary['total_income'], $o['institute_income'], true],
        ['Expenses', $summary['expenses'], $o['total_expenses'], false],
        ['Net profit', $summary['net'], $o['profit'], true],
    ];
@endphp

<div class="nx-card tw:mb-6!">
    <div class="nx-card-header">
        <div>
            <h5 class="nx-card-title"><i class="bi bi-globe2 tw:text-(color:--nx-blue)!"></i> Physical + Online</h5>
            <p class="nx-card-subtitle">Online (LMS) for {{ $monthNames }} · each kept separately, added here only to show the whole institute</p>
        </div>
        <a href="{{ route('lms.online-payments', ['month' => end($online['months'])]) }}" class="nx-btn nx-btn-light">
            <i class="bi bi-arrow-right"></i> Online details
        </a>
    </div>
    <div class="tw:p-4!">
        @if ($o === null)
            <div class="nx-alert nx-alert-amber tw:mb-0!">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <span>Could not read the online numbers from the LMS right now. The physical numbers above are not affected.</span>
            </div>
        @else
            <div class="ui-table-responsive">
                <table class="ui-table premium-table tw:mb-0!">
                    <thead>
                        <tr><th></th><th class="tw:text-right!">Physical</th><th class="tw:text-right!">Online (LMS)</th><th class="tw:text-right!">Total</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as [$label, $physical, $onlineAmount, $bold])
                            <tr class="{{ $bold ? 'tw:font-bold!' : '' }}">
                                <td>{{ $label }}</td>
                                <td class="tw:text-right!">{{ $rs($physical) }}</td>
                                <td class="tw:text-right!">{{ $rs($onlineAmount) }}</td>
                                <td class="tw:text-right! cell-title">{{ $rs($physical + $onlineAmount) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($online['partial'])
                <p class="cell-sub tw:mt-2! tw:mb-0!"><i class="bi bi-info-circle"></i> The LMS counts whole months, so the online column is for the full month(s).</p>
            @endif
        @endif
    </div>
</div>
