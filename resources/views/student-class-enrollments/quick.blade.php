@extends('layouts.app')

@section('title', 'Quick Enroll')
@section('page-title', 'Quick Enroll')

@section('content')
<div class="dashboard-page" id="quickEnroll">

    <div class="hero-section tw:mb-6!">
        <div class="hero-content">
            <div class="hero-left">
                <span class="greeting-badge">nexoraEDU</span>
                <h1 class="hero-title">Quick Enroll</h1>
                <p class="hero-subtitle">Find the student, tick the classes, save. Then the next student.</p>
            </div>
            <div class="hero-right">
                <div class="hero-actions">
                    <a href="{{ route('student-class-enrollments.create') }}" class="nx-btn nx-btn-light"><i class="bi bi-ui-checks"></i> Simple form</a>
                    <a href="{{ route('student-class-enrollments.index') }}" class="nx-btn nx-btn-light"><i class="bi bi-arrow-left"></i> Back</a>
                </div>
            </div>
        </div>
    </div>

    <div id="qeMessage" class="ui-alert custom-alert tw:mb-6!" style="display:none"></div>

    {{-- 1. Student --}}
    <div class="nx-card tw:mb-6!">
        <div class="tw:p-4!">
            <label class="nx-label">Student (ID, name or scan the QR, then Enter)</label>
            <div style="position:relative">
                <input type="text" id="qeSearch" class="nx-input" autocomplete="off" autofocus
                    placeholder="e.g. SD05003 or Perera" style="font-size:1.1rem;padding:12px 14px">
                <div id="qeResults" class="nx-card" style="display:none;position:absolute;left:0;right:0;top:100%;z-index:30;max-height:320px;overflow:auto;margin-top:4px"></div>
            </div>

            <div id="qeStudent" style="display:none" class="tw:mt-4!">
                <div class="tw:flex tw:items-center tw:gap-4 tw:flex-wrap">
                    <img id="qeStudentPhoto" src="" alt="" style="width:72px;height:72px;border-radius:12px;object-fit:cover;background:#f1f5f9">
                    <div style="flex:1;min-width:200px">
                        <div style="font-size:1.2rem;font-weight:700" id="qeStudentName"></div>
                        <div class="tw:text-bs-secondary-color!" id="qeStudentMeta"></div>
                        <div id="qeStudentClasses" class="tw:mt-2!"></div>
                    </div>
                    <button type="button" class="nx-btn nx-btn-light" id="qeChange"><i class="bi bi-arrow-repeat"></i> Other student</button>
                </div>
            </div>
        </div>
    </div>

    {{-- 2. Classes --}}
    <div class="nx-card tw:mb-6!" id="qeClassesCard" style="display:none">
        <div class="nx-card-header">
            <div>
                <h5 class="nx-card-title"><i class="bi bi-grid-3x3-gap-fill tw:text-(color:--nx-blue)!"></i> Classes</h5>
                <p class="nx-card-subtitle">Click a fee to choose that class. Click it again to remove it.</p>
            </div>
            <div class="tw:flex tw:gap-2 tw:flex-wrap">
                <select id="qeGrade" class="ui-form-select nx-input" style="width:auto">
                    <option value="">All grades</option>
                    @foreach ($grades as $grade)
                        <option value="{{ $grade->id }}">{{ $grade->grade_name }}</option>
                    @endforeach
                </select>
                <input type="text" id="qeClassSearch" class="nx-input" placeholder="Search class" style="width:180px">
            </div>
        </div>
        <div class="tw:p-4!">
            <div id="qeClasses" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:12px"></div>
        </div>
    </div>

    {{-- 3. Summary + save --}}
    <div class="nx-card tw:mb-6!" id="qeSummaryCard" style="display:none">
        <div class="nx-card-header">
            <div><h5 class="nx-card-title"><i class="bi bi-check2-square tw:text-(color:--nx-blue)!"></i> To enroll</h5></div>
        </div>
        <div class="tw:p-4!">
            <div id="qeSummary"></div>
            <div class="tw:flex tw:flex-wrap tw:gap-4 tw:items-end tw:mt-4!">
                <div>
                    <label class="nx-label">Enrolled date</label>
                    <input type="date" id="qeDate" class="nx-input" value="{{ now()->toDateString() }}">
                </div>
                <label class="tw:flex tw:items-center tw:gap-2">
                    <input type="checkbox" id="qeKeep" class="ui-form-check-input"> Same classes for the next student
                </label>
                <button type="button" class="nx-btn nx-btn-primary" id="qeSave" style="margin-left:auto">
                    <i class="bi bi-check-circle-fill"></i> Enroll
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const urls = {
        search: @json(route('students.search')),
        student: @json(url('student-class-enrollments/quick/student')),
        classes: @json(route('student-class-enrollments.quick.classes')),
        store: @json(route('student-class-enrollments.quick.store')),
    };
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const $ = (id) => document.getElementById(id);
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const money = (n) => 'Rs. ' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    let student = null;
    let classes = [];
    // key "classId:categoryFeeId" -> { classId, categoryFeeId, optionId | null, newFee: {label, fee, reason} | null, free }
    let picked = {};
    let searchTimer = null;
    let lastResults = [];

    function message(text, ok) {
        const box = $('qeMessage');
        box.className = 'ui-alert custom-alert tw:mb-6! ' + (ok ? 'ui-alert-success' : 'ui-alert-danger');
        box.innerHTML = text;
        box.style.display = text ? '' : 'none';
    }

    async function getJson(url) {
        const response = await fetch(url, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('Could not load (' + response.status + ')');
        return response.json();
    }

    // ---------- 1. student ----------
    async function search(term) {
        lastResults = term ? await getJson(urls.search + '?q=' + encodeURIComponent(term)) : [];
        const box = $('qeResults');
        box.innerHTML = lastResults.length
            ? lastResults.map((r) => '<div class="qe-result" data-id="' + r.id + '" style="padding:10px 14px;cursor:pointer;border-bottom:1px solid #f1f5f9">' + esc(r.text) + '</div>').join('')
            : (term ? '<div style="padding:10px 14px" class="tw:text-bs-secondary-color!">No active student found</div>' : '');
        box.style.display = term ? '' : 'none';
    }

    $('qeSearch').addEventListener('input', (e) => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => search(e.target.value.trim()), 250);
    });

    // Enter (or a QR scanner): take the only / exact match
    $('qeSearch').addEventListener('keydown', async (e) => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        clearTimeout(searchTimer);
        await search(e.target.value.trim());
        const term = e.target.value.trim().toLowerCase();
        const exact = lastResults.find((r) => r.text.toLowerCase().startsWith(term + ' '));
        if (exact || lastResults.length === 1) chooseStudent((exact || lastResults[0]).id);
    });

    $('qeResults').addEventListener('click', (e) => {
        const row = e.target.closest('.qe-result');
        if (row) chooseStudent(row.dataset.id);
    });

    async function chooseStudent(id) {
        $('qeResults').style.display = 'none';
        try {
            student = await getJson(urls.student + '/' + id);
        } catch (err) {
            message(esc(err.message), false);
            return;
        }
        $('qeSearch').value = '';
        renderStudent();
        if (!$('qeKeep').checked) picked = {};
        if (student.grade_id && ($('qeGrade').value !== String(student.grade_id) || !classes.length)) {
            $('qeGrade').value = String(student.grade_id);
            await loadClasses();
        } else {
            renderClasses();
        }
        renderSummary();
        $('qeClassesCard').style.display = '';
    }

    function renderStudent() {
        $('qeStudent').style.display = '';
        $('qeStudentPhoto').src = student.photo;
        $('qeStudentName').textContent = student.name || student.initial_name || '-';
        $('qeStudentMeta').textContent = student.custom_id + (student.grade_name ? ' • ' + student.grade_name : '');
        $('qeStudentClasses').innerHTML = student.enrollments.length
            ? '<small class="tw:text-bs-secondary-color!">In classes now:</small> ' + student.enrollments.map((e) =>
                '<span class="nx-badge nx-badge-blue" style="margin:2px">' + esc(e.class_name) + ' – ' + esc(e.category_name) + ' (' + esc(e.option_label) + ')</span>').join('')
            : '<small class="tw:text-bs-secondary-color!">Not in any class yet.</small>';
    }

    $('qeChange').addEventListener('click', () => {
        student = null;
        $('qeStudent').style.display = 'none';
        $('qeClassesCard').style.display = 'none';
        $('qeSummaryCard').style.display = 'none';
        $('qeSearch').focus();
    });

    // ---------- 2. classes ----------
    async function loadClasses() {
        const params = new URLSearchParams();
        if ($('qeGrade').value) params.set('grade_id', $('qeGrade').value);
        if ($('qeClassSearch').value.trim()) params.set('q', $('qeClassSearch').value.trim());
        $('qeClasses').innerHTML = '<div class="tw:text-bs-secondary-color!">Loading…</div>';
        try {
            classes = await getJson(urls.classes + '?' + params.toString());
        } catch (err) {
            classes = [];
        }
        renderClasses();
    }

    $('qeGrade').addEventListener('change', loadClasses);
    let classTimer = null;
    $('qeClassSearch').addEventListener('input', () => { clearTimeout(classTimer); classTimer = setTimeout(loadClasses, 300); });

    function enrolledIn(classId, categoryFeeId) {
        return student && student.enrollments.find((e) => e.student_class_id === classId && e.class_category_fee_id === categoryFeeId);
    }

    function renderClasses() {
        if (!classes.length) {
            $('qeClasses').innerHTML = '<div class="tw:text-bs-secondary-color!">No active classes with fees here. Try "All grades".</div>';
            return;
        }
        $('qeClasses').innerHTML = classes.map((c) => {
            const anyPicked = c.categories.some((cat) => picked[c.id + ':' + cat.id]);
            return '<div class="nx-card" style="padding:12px;border:2px solid ' + (anyPicked ? 'var(--nx-blue)' : 'transparent') + '">' +
                '<div style="font-weight:700">' + esc(c.class_name) + '</div>' +
                '<div class="tw:text-bs-secondary-color!" style="font-size:.85rem">' + esc([c.teacher, c.subject, c.medium].filter(Boolean).join(' • ')) + (c.branch ? ' • ' + esc(c.branch) : '') + '</div>' +
                c.categories.map((cat) => {
                    const key = c.id + ':' + cat.id;
                    const now = enrolledIn(c.id, cat.id);
                    const p = picked[key];
                    const buttons = cat.options.map((o) => {
                        const on = p && p.optionId === o.id;
                        const current = now && now.option_label === o.label;
                        return '<button type="button" class="qe-opt ui-btn ui-btn-sm ' + (on ? 'ui-btn-primary' : 'ui-btn-outline-primary') + '" style="margin:2px"' +
                            ' data-class="' + c.id + '" data-cat="' + cat.id + '" data-opt="' + o.id + '"' + (current ? ' disabled title="Already enrolled"' : '') + '>' +
                            esc(o.label) + ' ' + money(o.fee) + '</button>';
                    }).join('');
                    const isNew = p && p.newFee;
                    return '<div style="margin-top:8px">' +
                        '<div style="font-size:.85rem;font-weight:600">' + esc(cat.name) +
                        (now ? ' <span class="nx-badge nx-badge-gray">Enrolled: ' + esc(now.option_label) + '</span>' : '') + '</div>' +
                        buttons +
                        '<button type="button" class="qe-new ui-btn ui-btn-sm ' + (isNew ? 'ui-btn-primary' : 'ui-btn-outline-secondary') + '" style="margin:2px" data-class="' + c.id + '" data-cat="' + cat.id + '">+ New fee</button>' +
                        (isNew ? '<div class="tw:flex tw:gap-2 tw:mt-2!" style="flex-wrap:wrap">' +
                            '<input class="nx-input qe-new-label" data-key="' + key + '" placeholder="Name (Half card)" value="' + esc(p.newFee.label) + '" style="flex:1;min-width:110px">' +
                            '<input class="nx-input qe-new-fee" data-key="' + key + '" type="number" min="0" step="0.01" placeholder="Fee" value="' + esc(p.newFee.fee) + '" style="width:100px">' +
                            '<input class="nx-input qe-new-reason" data-key="' + key + '" placeholder="Reason (optional)" value="' + esc(p.newFee.reason) + '" style="flex:1;min-width:110px">' +
                            '</div>' : '') +
                        (p ? '<label style="font-size:.8rem;display:block;margin-top:4px"><input type="checkbox" class="qe-free" data-key="' + key + '"' + (p.free ? ' checked' : '') + '> Free card</label>' : '') +
                        '</div>';
                }).join('') +
                '</div>';
        }).join('');
    }

    $('qeClasses').addEventListener('click', (e) => {
        const opt = e.target.closest('.qe-opt');
        const neu = e.target.closest('.qe-new');
        if (!opt && !neu) return;
        const el = opt || neu;
        const classId = Number(el.dataset.class);
        const catId = Number(el.dataset.cat);
        const key = classId + ':' + catId;
        const before = picked[key];

        if (opt) {
            const optionId = Number(opt.dataset.opt);
            if (before && before.optionId === optionId) delete picked[key];
            else picked[key] = { classId, categoryFeeId: catId, optionId, newFee: null, free: before ? before.free : false };
        } else {
            if (before && before.newFee) delete picked[key];
            else picked[key] = { classId, categoryFeeId: catId, optionId: null, newFee: { label: '', fee: '', reason: '' }, free: before ? before.free : false };
        }
        renderClasses();
        renderSummary();
    });

    $('qeClasses').addEventListener('input', (e) => {
        const key = e.target.dataset.key;
        if (!key || !picked[key] || !picked[key].newFee) return;
        if (e.target.classList.contains('qe-new-label')) picked[key].newFee.label = e.target.value;
        if (e.target.classList.contains('qe-new-fee')) picked[key].newFee.fee = e.target.value;
        if (e.target.classList.contains('qe-new-reason')) picked[key].newFee.reason = e.target.value;
        renderSummary();
    });

    $('qeClasses').addEventListener('change', (e) => {
        if (e.target.classList.contains('qe-free') && picked[e.target.dataset.key]) {
            picked[e.target.dataset.key].free = e.target.checked;
            renderSummary();
        }
    });

    // ---------- 3. summary + save ----------
    function describe(p) {
        const c = classes.find((x) => x.id === p.classId);
        const cat = c && c.categories.find((x) => x.id === p.categoryFeeId);
        const o = cat && cat.options.find((x) => x.id === p.optionId);
        const fee = p.newFee ? (p.newFee.label || 'Special') + ' ' + money(p.newFee.fee) : (o ? o.label + ' ' + money(o.fee) : '-');
        return esc(c ? c.class_name : 'Class #' + p.classId) + ' – ' + esc(cat ? cat.name : '') + ' (' + esc(fee) + ')' + (p.free ? ' • Free card' : '');
    }

    function renderSummary() {
        const list = Object.values(picked);
        $('qeSummaryCard').style.display = student ? '' : 'none';
        $('qeSummary').innerHTML = list.length
            ? '<strong>' + esc(student ? (student.name || student.initial_name) : '') + '</strong> →<ul style="margin:6px 0 0">' + list.map((p) => '<li>' + describe(p) + '</li>').join('') + '</ul>'
            : '<span class="tw:text-bs-secondary-color!">Click a fee on a class above.</span>';
        $('qeSave').disabled = !list.length;
        $('qeSave').innerHTML = '<i class="bi bi-check-circle-fill"></i> Enroll into ' + list.length + ' ' + (list.length === 1 ? 'class' : 'classes');
    }

    $('qeSave').addEventListener('click', async () => {
        const list = Object.values(picked);
        if (!student || !list.length) return;
        for (const p of list) {
            if (p.newFee && (p.newFee.fee === '' || Number(p.newFee.fee) < 0)) {
                message('Enter the new fee amount.', false);
                return;
            }
        }
        $('qeSave').disabled = true;
        try {
            const response = await fetch(urls.store, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
                body: JSON.stringify({
                    student_id: student.id,
                    enrolled_at: $('qeDate').value || null,
                    items: list.map((p) => ({
                        student_class_id: p.classId,
                        class_category_fee_id: p.categoryFeeId,
                        class_category_fee_option_id: p.optionId,
                        new_fee_option: p.newFee ? { label: p.newFee.label, fee: Number(p.newFee.fee), reason: p.newFee.reason } : null,
                        is_free_card: p.free,
                    })),
                }),
            });
            const body = await response.json().catch(() => ({}));
            if (!response.ok) {
                const errors = body.errors ? Object.values(body.errors).flat() : [];
                message(esc(errors.length ? errors.join(' ') : (body.message || 'Could not save.')), false);
                $('qeSave').disabled = false;
                return;
            }
            message('✓ ' + esc(student.name || student.initial_name) + ': ' + esc(body.message) + ' Search the next student.', true);
            student = body.student;
            renderStudent();
            if (!$('qeKeep').checked) picked = {};
            // new fee options now exist: reload so they show as buttons
            await loadClasses();
            renderSummary();
            $('qeSearch').focus();
        } catch (err) {
            message(esc(err.message), false);
            $('qeSave').disabled = false;
        }
    });
})();
</script>
@endpush
