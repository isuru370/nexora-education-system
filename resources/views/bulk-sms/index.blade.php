@extends('layouts.app')

@section('title', 'Bulk SMS')
@section('page-title', 'Bulk SMS')

@push('styles')
    <style>
        .bs-grid { display: grid; grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); gap: 16px; align-items: start; }
        @media (max-width: 991px) { .bs-grid { grid-template-columns: 1fr; } }
        .bs-body { padding: 0 20px 20px; }
        .bs-label { font-weight: 700; margin: 4px 0 8px; display: block; }
        .bs-source { display: flex; align-items: center; gap: 10px; margin: 0 0 12px; cursor: pointer; font-size: 1rem; }
        .bs-source input[type=checkbox] { width: 18px; height: 18px; margin: 0; }
        #bs-students-box.off { opacity: .45; pointer-events: none; }
        .bs-file-row { display: none; }
        .bs-sum.has-file .bs-file-row { display: block; }
        .bs-radios { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 10px; }
        .bs-radio { display: inline-flex; align-items: center; gap: 8px; border: 1px solid #e2e8f0; border-radius: 10px; padding: 8px 14px; cursor: pointer; user-select: none; }
        .bs-radio input { margin: 0; }
        .bs-radio:has(input:checked) { border-color: #3b82f6; background: rgba(59, 130, 246, .08); }
        .bs-picks { display: none; flex-wrap: wrap; gap: 6px; max-height: 220px; overflow: auto; border: 1px dashed #cbd5e1; border-radius: 10px; padding: 10px; margin-bottom: 12px; }
        .bs-picks.on { display: flex; }
        .bs-pick { display: inline-flex; align-items: center; gap: 6px; border: 1px solid #e2e8f0; border-radius: 999px; padding: 4px 12px; font-size: .9rem; cursor: pointer; }
        .bs-pick:has(input:checked) { border-color: #3b82f6; background: rgba(59, 130, 246, .08); }
        .bs-pick-tools { width: 100%; display: flex; gap: 10px; font-size: .85rem; }
        .bs-pick-tools button { background: none; border: 0; color: #3b82f6; padding: 0; cursor: pointer; }
        .bs-text { width: 100%; min-height: 150px; resize: vertical; font-size: 1rem; line-height: 1.5; }
        .bs-meter { display: flex; flex-wrap: wrap; gap: 8px 16px; margin-top: 8px; font-size: .9rem; color: #64748b; }
        .bs-meter b { color: inherit; }
        .bs-tag { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: .8rem; font-weight: 700; }
        .bs-tag.en { background: #dcfce7; color: #166534; }
        .bs-tag.si { background: #fef3c7; color: #92400e; }
        .bs-sum { display: grid; grid-template-columns: 1fr auto; gap: 8px 12px; font-size: .95rem; }
        .bs-sum .muted { color: #64748b; font-size: .85rem; }
        .bs-total { border-top: 2px solid #e2e8f0; margin-top: 8px; padding-top: 10px; display: flex; justify-content: space-between; align-items: baseline; gap: 12px; }
        .bs-total .big { font-size: 1.6rem; font-weight: 800; }
        .bs-actions { display: flex; flex-direction: column; gap: 10px; margin-top: 16px; }
        .bs-test { display: flex; gap: 8px; }
        .bs-test input { flex: 1; min-width: 0; }
        .bs-note { font-size: .85rem; margin-top: 6px; }
        .bs-note.ok { color: #16a34a; }
        .bs-note.err { color: #dc2626; }
        .bs-wrap { overflow-x: auto; }
        .bs-table { width: 100%; border-collapse: collapse; font-size: .9rem; }
        .bs-table th, .bs-table td { padding: 10px 12px; border-top: 1px solid #e2e8f0; text-align: left; vertical-align: top; }
        .bs-table th { border-top: 0; color: #64748b; font-size: .8rem; text-transform: uppercase; }
        .bs-msg { max-width: 360px; white-space: pre-wrap; word-break: break-word; }
        .bs-st { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: .78rem; font-weight: 800; white-space: nowrap; }
        .bs-st.sending { background: #dbeafe; color: #1d4ed8; }
        .bs-st.sent { background: #dcfce7; color: #166534; }
        .bs-st.partial { background: #fef3c7; color: #92400e; }
        .bs-st.failed { background: #fee2e2; color: #991b1b; }
        .bs-modal { position: fixed; inset: 0; background: rgba(15, 23, 42, .55); display: none; align-items: center; justify-content: center; z-index: 2000; padding: 16px; }
        .bs-modal.on { display: flex; }
        .bs-modal-box { background: #fff; color: #0f172a; border-radius: 16px; max-width: 460px; width: 100%; padding: 22px; box-shadow: 0 20px 50px rgba(0,0,0,.25); }
        .bs-modal-box h3 { margin: 0 0 10px; font-size: 1.2rem; }
        .bs-modal-box .preview { white-space: pre-wrap; word-break: break-word; background: #f1f5f9; border-radius: 10px; padding: 10px 12px; max-height: 160px; overflow: auto; margin: 10px 0; font-size: .9rem; }
        .bs-modal-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 16px; }
    </style>
@endpush

@section('content')
    <div class="dashboard-page">
    @if (session('success'))
        <div class="alert-premium success" data-persist-alert="true">
            <i class="bi bi-check-circle-fill"></i><span>{{ session('success') }}</span>
        </div>
    @endif
    @if (session('error'))
        <div class="alert-premium danger" data-persist-alert="true">
            <i class="bi bi-exclamation-triangle-fill"></i><span>{{ session('error') }}</span>
        </div>
    @endif
    @if (!$configured)
        <div class="alert-premium danger" data-persist-alert="true">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <span>The SMS account is not set for this institute (SMS_USER_ID, SMS_API_KEY, SMS_SENDER_ID). SMS cannot be sent.</span>
        </div>
    @endif

    <form method="POST" action="{{ route('bulk-sms.send') }}" id="bs-form" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="expected_recipients" id="bs-expected" value="0">

        <div class="bs-grid">
            <div>
                <div class="nx-card" style="margin-bottom:16px">
                    <div class="nx-card-header">
                        <div>
                            <h5 class="nx-card-title"><i class="bi bi-people-fill"></i> 1. Who gets the SMS</h5>
                            <p class="nx-card-subtitle">System students (their guardian number) and / or numbers in an Excel / CSV file. One SMS per number.</p>
                        </div>
                    </div>
                    <div class="bs-body">
                        <label class="bs-source">
                            <input type="hidden" name="use_students" value="0">
                            <input type="checkbox" name="use_students" value="1" id="bs-use-students" @checked(old('use_students', '1') === '1')>
                            <b>System students</b>
                        </label>
                        <div id="bs-students-box">
                        <div class="bs-radios">
                            @foreach (['all' => 'All students', 'grades' => 'Grade wise', 'teachers' => 'Teacher wise'] as $value => $text)
                                <label class="bs-radio">
                                    <input type="radio" name="who" value="{{ $value }}" @checked(old('who', 'all') === $value)> {{ $text }}
                                </label>
                            @endforeach
                        </div>

                        <div class="bs-picks" data-for="grades">
                            <div class="bs-pick-tools"><button type="button" data-all>Select all</button><button type="button" data-none>Clear</button></div>
                            @foreach ($grades as $grade)
                                <label class="bs-pick">
                                    <input type="checkbox" name="ids[]" value="{{ $grade->id }}" data-group="grades"
                                        @checked(old('who') === 'grades' && in_array($grade->id, (array) old('ids', [])))>
                                    {{ ctype_digit((string) $grade->grade_name) ? 'Grade ' . $grade->grade_name : $grade->grade_name }}
                                </label>
                            @endforeach
                        </div>

                        <div class="bs-picks" data-for="teachers">
                            <div class="bs-pick-tools"><button type="button" data-all>Select all</button><button type="button" data-none>Clear</button></div>
                            @foreach ($teachers as $teacher)
                                <label class="bs-pick">
                                    <input type="checkbox" name="ids[]" value="{{ $teacher->id }}" data-group="teachers"
                                        @checked(old('who') === 'teachers' && in_array($teacher->id, (array) old('ids', [])))>
                                    {{ $teacher->full_name }}
                                </label>
                            @endforeach
                            <div class="bs-pick-tools" style="color:#64748b">Students in the teacher's classes now.</div>
                        </div>

                        <span class="bs-label">2. Students</span>
                        <div class="bs-radios" style="margin-bottom:0">
                            @foreach (['active' => 'Active', 'inactive' => 'Inactive', 'all' => 'All'] as $value => $text)
                                <label class="bs-radio">
                                    <input type="radio" name="status" value="{{ $value }}" @checked(old('status', 'active') === $value)> {{ $text }}
                                </label>
                            @endforeach
                        </div>
                        </div>

                        <label class="bs-source" style="margin-top:16px">
                            <input type="hidden" name="use_file" value="0">
                            <input type="checkbox" name="use_file" value="1" id="bs-use-file">
                            <b>Excel / CSV file</b> <span style="color:#64748b;font-weight:400">(people not in the system)</span>
                        </label>
                        <div id="bs-file-box" style="display:none">
                            <input type="file" name="numbers_file" id="bs-file" class="ui-form-control" accept=".xlsx,.xls,.csv">
                            <div class="bs-note" id="bs-file-note">A column with mobile numbers (07XXXXXXXX). Other columns, like names, are not used. The file is not saved.</div>
                        </div>
                    </div>
                </div>

                <div class="nx-card">
                    <div class="nx-card-header">
                        <div>
                            <h5 class="nx-card-title"><i class="bi bi-chat-text-fill"></i> 3. Message</h5>
                            <p class="nx-card-subtitle">English or Sinhala, as you type it. English: 160 letters = 1 SMS. Sinhala / Tamil: 70 letters = 1 SMS.</p>
                        </div>
                    </div>
                    <div class="bs-body">
                        <textarea name="message" id="bs-message" class="ui-form-control bs-text" maxlength="{{ \App\Http\Controllers\Web\BulkSms\BulkSmsController::MAX_LENGTH }}"
                            placeholder="Dear Parent, ...">{{ old('message') }}</textarea>
                        <div class="bs-meter">
                            <span id="bs-type"></span>
                            <span><b id="bs-length">0</b> letters</span>
                            <span><b id="bs-parts">0</b> SMS per number</span>
                            <span id="bs-next"></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="nx-card">
                <div class="nx-card-header">
                    <div>
                        <h5 class="nx-card-title"><i class="bi bi-calculator-fill"></i> 4. Summary</h5>
                        <p class="nx-card-subtitle">Rs. {{ number_format($price, 2) }} per SMS</p>
                    </div>
                </div>
                <div class="bs-body">
                    <div class="bs-sum">
                        <span>Students</span><b id="bs-students">-</b>
                        <span class="muted">No guardian number</span><span class="muted" id="bs-nonumber">-</span>
                        <span class="muted">Same number (one SMS)</span><span class="muted" id="bs-same">-</span>
                        <span>Student numbers</span><b id="bs-student-numbers">-</b>
                        <span class="bs-file-row">File numbers</span><b class="bs-file-row" id="bs-file-numbers">-</b>
                        <span class="muted bs-file-row">In both (one SMS)</span><span class="muted bs-file-row" id="bs-in-both">-</span>
                        <span><b>Numbers (SMS to)</b></span><b id="bs-recipients">-</b>
                        <span>SMS per number</span><b id="bs-sparts">-</b>
                        <span>SMS in all</span><b id="bs-smscount">-</b>
                    </div>
                    <div class="bs-total">
                        <span>Cost</span>
                        <span class="big" id="bs-cost">Rs. 0.00</span>
                    </div>
                    <div class="bs-note" id="bs-balance">SMS balance: checking...</div>

                    <div class="bs-actions">
                        <div class="bs-test">
                            <input type="tel" id="bs-test-number" class="ui-form-control" placeholder="Test number, e.g. 07XXXXXXXX" maxlength="20">
                            <button type="button" class="nx-btn nx-btn-light" id="bs-test">Send test SMS</button>
                        </div>
                        <div class="bs-note" id="bs-test-note"></div>
                        <button type="button" class="nx-btn nx-btn-primary" id="bs-send" disabled style="padding:12px;font-size:1rem">
                            <i class="bi bi-send-fill"></i> <span id="bs-send-text">Send</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </form>

    <div class="nx-card" style="margin-top:16px">
        <div class="nx-card-header">
            <div>
                <h5 class="nx-card-title"><i class="bi bi-clock-history"></i> Sent messages</h5>
                <p class="nx-card-subtitle">The last 30.</p>
            </div>
        </div>
        <div class="bs-wrap">
            <table class="bs-table">
                <thead>
                    <tr><th>When</th><th>Message</th><th>To</th><th>SMS</th><th>Cost</th><th>Status</th></tr>
                </thead>
                <tbody>
                    @forelse ($history as $row)
                        <tr data-id="{{ $row->id }}">
                            <td style="white-space:nowrap">{{ $row->created_at->timezone('Asia/Colombo')->format('d M Y, h:i A') }}<div class="muted" style="color:#64748b">{{ $row->user?->name }}</div></td>
                            <td><div class="bs-msg">{{ $row->message }}</div></td>
                            <td>{{ number_format($row->recipients) }} numbers<div style="color:#64748b;font-size:.82rem">{{ $row->audience_label }}</div></td>
                            <td>{{ number_format($row->sms_count) }}<div style="color:#64748b;font-size:.82rem">{{ $row->parts }} each{{ $row->is_unicode ? ' · Sinhala' : '' }}</div></td>
                            <td style="white-space:nowrap">Rs. {{ number_format((float) $row->cost, 2) }}</td>
                            <td>
                                <span class="bs-st {{ $row->status }}" data-status>{{ ucfirst($row->status) }}</span>
                                <div style="color:#64748b;font-size:.82rem" data-counts>{{ $row->sent }} sent{{ $row->failed ? ', ' . $row->failed . ' failed' : '' }}</div>
                                @if ($row->last_error)
                                    <div style="color:#dc2626;font-size:.8rem" data-error>{{ $row->last_error }}</div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" style="color:#64748b">No SMS sent yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="bs-modal" id="bs-modal" role="dialog" aria-modal="true" aria-labelledby="bs-modal-title">
        <div class="bs-modal-box">
            <h3 id="bs-modal-title">Send this SMS?</h3>
            <div id="bs-modal-text"></div>
            <div class="preview" id="bs-modal-preview"></div>
            <div style="color:#64748b;font-size:.85rem">SMS cannot be taken back after sending.</div>
            <div class="bs-modal-actions">
                <button type="button" class="nx-btn nx-btn-light" id="bs-cancel">Cancel</button>
                <button type="button" class="nx-btn nx-btn-primary" id="bs-confirm"><i class="bi bi-send-fill"></i> Yes, send</button>
            </div>
        </div>
    </div>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            const form = document.getElementById('bs-form');
            const $ = (id) => document.getElementById(id);
            const token = document.querySelector('meta[name="csrf-token"]')?.content || form.querySelector('[name=_token]').value;
            const money = (n) => 'Rs. ' + Number(n || 0).toLocaleString('en-LK', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            const num = (n) => Number(n || 0).toLocaleString('en-LK');
            let last = null;
            let timer = null;
            let seq = 0;

            // the same rules as App\Support\SmsText::measure (the server checks again)
            function measure(text) {
                text = text.replace(/\r\n?/g, '\n').replace(/\n{3,}/g, '\n\n').trim();
                const unicode = /[^\x20-\x7E\n]/.test(text);
                let length;
                if (unicode) {
                    length = text.length; // UTF-16 units, as the network counts
                } else {
                    length = text.length + (text.match(/[\^{}\\\[\]~|]/g) || []).length;
                }
                const single = unicode ? 70 : 160;
                const part = unicode ? 67 : 153;
                const parts = length === 0 ? 0 : (length <= single ? 1 : Math.ceil(length / part));
                const next = parts <= 1 ? single - length : parts * part - length;
                return { unicode, length, parts, next };
            }

            function who() { return form.querySelector('[name=who]:checked').value; }

            function showPicks() {
                const w = who();
                form.querySelectorAll('.bs-picks').forEach((box) => {
                    const on = box.dataset.for === w;
                    box.classList.toggle('on', on);
                    box.querySelectorAll('input[type=checkbox]').forEach((c) => { c.disabled = !on; });
                });
            }

            function meter() {
                const m = measure($('bs-message').value);
                $('bs-type').innerHTML = m.length === 0 ? '' : (m.unicode
                    ? '<span class="bs-tag si">Sinhala / Unicode SMS: 70 letters = 1 SMS</span>'
                    : '<span class="bs-tag en">English SMS: 160 letters = 1 SMS</span>');
                $('bs-length').textContent = m.length;
                $('bs-parts').textContent = m.parts;
                $('bs-next').textContent = m.length ? m.next + ' letters left before ' + (m.parts + 1) + ' SMS' : '';
            }

            function payload() {
                const data = new FormData(form);
                data.delete('expected_recipients');
                return data;
            }

            function sources() {
                $('bs-students-box').classList.toggle('off', !$('bs-use-students').checked);
                $('bs-file-box').style.display = $('bs-use-file').checked ? '' : 'none';
                form.querySelector('.bs-sum').classList.toggle('has-file', $('bs-use-file').checked);
            }

            async function preview() {
                const mine = ++seq;
                try {
                    const res = await fetch(@json(route('bulk-sms.preview')), {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' },
                        body: payload(),
                    });
                    const s = await res.json();
                    if (mine !== seq) return;
                    const fileNote = $('bs-file-note');
                    if (!res.ok) {
                        if (s.file_error) { fileNote.className = 'bs-note err'; fileNote.textContent = s.file_error; }
                        last = null;
                        $('bs-send').disabled = true;
                        return;
                    }
                    if (s.file) {
                        fileNote.className = 'bs-note ok';
                        fileNote.textContent = s.file.name + ': ' + num(s.file.rows) + ' numbers, ' + num(s.file.unique) + ' different'
                            + (s.file.invalid ? ', ' + num(s.file.invalid) + ' rows not a mobile number (left out)' : '');
                    }
                    $('bs-student-numbers').textContent = num(s.student_numbers);
                    $('bs-file-numbers').textContent = s.file ? num(s.file.unique) : '-';
                    $('bs-in-both').textContent = num(s.in_both);
                    last = s;
                    $('bs-students').textContent = num(s.students);
                    $('bs-nonumber').textContent = num(s.no_number);
                    $('bs-same').textContent = num(s.same_number);
                    $('bs-recipients').textContent = num(s.recipients);
                    $('bs-sparts').textContent = s.parts;
                    $('bs-smscount').textContent = num(s.sms_count);
                    $('bs-cost').textContent = money(s.cost);
                    $('bs-expected').value = s.recipients;
                    const ready = s.recipients > 0 && s.parts > 0 && @json($configured);
                    $('bs-send').disabled = !ready;
                    $('bs-send-text').textContent = s.recipients > 0 ? 'Send to ' + num(s.recipients) + ' numbers' : 'Send';
                    checkBalance();
                } catch (e) { /* try again on the next change */ }
            }

            function later() {
                meter();
                clearTimeout(timer);
                timer = setTimeout(preview, 350);
            }

            let balance = null;
            function checkBalance() {
                const el = $('bs-balance');
                if (balance === null) return;
                if (typeof balance !== 'number') { el.className = 'bs-note'; el.textContent = 'SMS balance: ' + balance; return; }
                const enough = !last || balance >= last.cost;
                el.className = 'bs-note ' + (enough ? 'ok' : 'err');
                el.textContent = 'SMS balance: ' + money(balance) + (enough ? '' : ' - not enough for this SMS');
            }

            fetch(@json(route('bulk-sms.balance')), { headers: { 'Accept': 'application/json' } })
                .then((r) => r.json())
                .then((b) => {
                    if (b.ok && b.balance !== null && b.balance !== undefined) { balance = b.balance; checkBalance(); }
                    else { $('bs-balance').className = 'bs-note err'; $('bs-balance').textContent = 'SMS balance: ' + (b.error || 'could not check'); }
                })
                .catch(() => { $('bs-balance').textContent = 'SMS balance: could not check'; });

            form.addEventListener('change', later);
            $('bs-message').addEventListener('input', later);
            form.querySelectorAll('[name=who]').forEach((r) => r.addEventListener('change', showPicks));
            ['bs-use-students', 'bs-use-file'].forEach((id) => $(id).addEventListener('change', sources));
            form.querySelectorAll('.bs-picks').forEach((box) => {
                box.querySelector('[data-all]').addEventListener('click', () => { box.querySelectorAll('input[type=checkbox]').forEach((c) => c.checked = true); later(); });
                box.querySelector('[data-none]').addEventListener('click', () => { box.querySelectorAll('input[type=checkbox]').forEach((c) => c.checked = false); later(); });
            });

            $('bs-test').addEventListener('click', async () => {
                const note = $('bs-test-note');
                const message = $('bs-message').value.trim();
                const number = $('bs-test-number').value.trim();
                if (!message || !number) { note.className = 'bs-note err'; note.textContent = 'Type the message and a test number.'; return; }
                $('bs-test').disabled = true;
                note.className = 'bs-note'; note.textContent = 'Sending test SMS...';
                try {
                    const res = await fetch(@json(route('bulk-sms.test')), {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                        body: JSON.stringify({ number, message }),
                    });
                    const r = await res.json();
                    note.className = 'bs-note ' + (r.ok ? 'ok' : 'err');
                    note.textContent = r.ok ? 'Test SMS sent to ' + number + '. Check the phone.' : (r.error || r.message || 'Could not send.');
                } catch (e) {
                    note.className = 'bs-note err'; note.textContent = 'Could not send. Check the connection.';
                } finally {
                    $('bs-test').disabled = false;
                }
            });

            const modal = $('bs-modal');
            $('bs-send').addEventListener('click', () => {
                if (!last || !last.recipients) return;
                $('bs-modal-text').innerHTML = '<b>' + num(last.recipients) + '</b> numbers &times; <b>' + last.parts + '</b> SMS = <b>'
                    + num(last.sms_count) + ' SMS</b>, <b>' + money(last.cost) + '</b>';
                $('bs-modal-preview').textContent = $('bs-message').value.trim();
                modal.classList.add('on');
                $('bs-confirm').focus();
            });
            $('bs-cancel').addEventListener('click', () => modal.classList.remove('on'));
            modal.addEventListener('click', (e) => { if (e.target === modal) modal.classList.remove('on'); });
            document.addEventListener('keydown', (e) => { if (e.key === 'Escape') modal.classList.remove('on'); });
            $('bs-confirm').addEventListener('click', () => {
                $('bs-confirm').disabled = true;
                form.submit();
            });

            // history: follow the messages still sending
            function followHistory() {
                if (!document.querySelector('.bs-st.sending')) return;
                setTimeout(async () => {
                    try {
                        const rows = await (await fetch(@json(route('bulk-sms.history')), { headers: { 'Accept': 'application/json' } })).json();
                        rows.forEach((r) => {
                            const tr = document.querySelector('tr[data-id="' + r.id + '"]');
                            if (!tr) return;
                            const st = tr.querySelector('[data-status]');
                            st.className = 'bs-st ' + r.status;
                            st.textContent = r.status.charAt(0).toUpperCase() + r.status.slice(1);
                            tr.querySelector('[data-counts]').textContent = r.sent + ' sent' + (r.failed ? ', ' + r.failed + ' failed' : '');
                        });
                    } catch (e) { /* next time */ }
                    followHistory();
                }, 4000);
            }

            showPicks();
            sources();
            meter();
            preview();
            followHistory();
        })();
    </script>
@endpush
