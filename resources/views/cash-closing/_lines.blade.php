{{-- Money of one drawer: $lines = ['in' => [...], 'out' => [...], 'non_cash' => [...]], $float, $cashIn, $cashOut, $expected --}}
@php($money = fn ($v) => 'LKR ' . number_format((float) $v, 2))
<div class="ui-table-responsive">
    <table class="ui-table premium-table tw:mb-0!">
        <tbody>
            <tr>
                <td><strong>Opening cash (float)</strong></td>
                <td></td>
                <td class="tw:text-right!">{{ $money($float) }}</td>
            </tr>
            @foreach ($lines['in'] ?? [] as $key => $line)
                @continue($key === 'course_fees' && !feature('courses'))
                <tr>
                    <td><i class="bi bi-plus-circle tw:text-(color:--nx-green)! tw:mr-1!"></i> {{ $line['label'] }}</td>
                    <td class="tw:text-bs-secondary-color!">{{ $line['count'] }}</td>
                    <td class="tw:text-right!">{{ $money($line['amount']) }}</td>
                </tr>
            @endforeach
            @foreach ($lines['out'] ?? [] as $line)
                <tr>
                    <td><i class="bi bi-dash-circle tw:text-bs-danger! tw:mr-1!"></i> {{ $line['label'] }}</td>
                    <td class="tw:text-bs-secondary-color!">{{ $line['count'] }}</td>
                    <td class="tw:text-right! tw:text-bs-danger!">- {{ $money($line['amount']) }}</td>
                </tr>
            @endforeach
            <tr>
                <td><strong>Cash that should be in the drawer</strong></td>
                <td></td>
                <td class="tw:text-right!"><strong>{{ $money($expected) }}</strong></td>
            </tr>
            @foreach ($lines['non_cash'] ?? [] as $method => $amount)
                <tr>
                    <td class="tw:text-bs-secondary-color!">Not in the drawer: class fees by {{ str_replace('_', ' ', $method) }}</td>
                    <td></td>
                    <td class="tw:text-right! tw:text-bs-secondary-color!">{{ $money($amount) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<p class="nx-card-subtitle tw:mt-2!">Only what you recorded in {{ $branchName }} while the drawer was open. Teacher salaries are not from the drawer.</p>
