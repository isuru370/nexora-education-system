{{-- Count the notes and close: $session, $denominations, $expected --}}
<form method="POST" action="{{ route('cash-closing.close', $session) }}"
    onsubmit="return confirm('Close the cash drawer with LKR ' + document.getElementById('countedTotal').textContent + '?');">
    @csrf
    <div class="ui-table-responsive">
        <table class="ui-table premium-table tw:mb-0!">
            <thead>
                <tr><th>Note / coin</th><th>How many</th><th class="tw:text-right!">Amount</th></tr>
            </thead>
            <tbody>
                @foreach ($denominations as $value)
                    <tr>
                        <td>Rs. {{ number_format($value) }}</td>
                        <td>
                            <input type="number" min="0" max="100000" step="1" name="counts[{{ $value }}]" class="nx-input cash-count tw:max-w-[140px]!"
                                data-value="{{ $value }}" value="{{ old('counts.' . $value) }}" placeholder="0">
                        </td>
                        <td class="tw:text-right!" data-line="{{ $value }}">0.00</td>
                    </tr>
                @endforeach
                <tr>
                    <td><strong>Counted</strong></td><td></td>
                    <td class="tw:text-right!"><strong>LKR <span id="countedTotal">0.00</span></strong></td>
                </tr>
                <tr>
                    <td><strong>Difference</strong></td><td></td>
                    <td class="tw:text-right!"><strong id="countedDiff">-</strong></td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="tw:mt-4!">
        <label class="nx-label">Reason (needed when the count is not the same)</label>
        <input type="text" name="close_note" maxlength="500" class="nx-input" value="{{ old('close_note') }}"
            placeholder="e.g. gave Rs. 500 change from my own money">
    </div>

    <button type="submit" class="nx-btn nx-btn-primary tw:w-full! tw:mt-4!">
        <i class="bi bi-lock-fill"></i> Close the drawer
    </button>
</form>

@push('scripts')
<script>
    (function () {
        const expected = {{ json_encode((float) $expected) }};
        const fmt = (n) => n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        function update() {
            let total = 0;
            document.querySelectorAll('.cash-count').forEach((input) => {
                const value = Number(input.dataset.value);
                const line = Math.max(parseInt(input.value || '0', 10) || 0, 0) * value;
                total += line;
                document.querySelector('[data-line="' + value + '"]').textContent = fmt(line);
            });
            document.getElementById('countedTotal').textContent = fmt(total);
            const diff = Math.round((total - expected) * 100) / 100;
            const el = document.getElementById('countedDiff');
            el.textContent = diff === 0 ? 'Correct' : (diff > 0 ? '+' : '') + 'LKR ' + fmt(diff);
            el.style.color = diff === 0 ? 'var(--nx-green)' : '#dc3545';
        }
        document.querySelectorAll('.cash-count').forEach((input) => input.addEventListener('input', update));
        update();
    })();
</script>
@endpush
