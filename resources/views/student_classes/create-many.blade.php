@extends('layouts.app')

@section('title', 'Add Many Classes')
@section('page-title', 'Add Many Classes')

@section('content')
@php
    $perDayEnabled = \App\Support\PerDayFee::enabled();
    $oldRows = old('rows', []);
    $usedGrades = collect($oldRows)->filter(fn ($row) => !empty($row['use']))->keys()->map(fn ($id) => (int) $id)->all();
    $gradeShort = function ($name) {
        return preg_match('/(\d+)/', (string) $name, $m) ? 'G' . $m[1] : $name;
    };
@endphp
<div class="dashboard-page">

    <div class="hero-section tw:mb-6!">
        <div class="hero-content">
            <div class="hero-left">
                <span class="greeting-badge">nexoraEDU</span>
                <h1 class="hero-title">Add Many Classes</h1>
                <p class="hero-subtitle">One teacher and subject for several grades. Each grade gets its own class, percentages and fees.</p>
            </div>
            <div class="hero-right">
                <div class="hero-actions">
                    <a href="{{ route('student-classes.index') }}" class="nx-btn nx-btn-light"><i class="bi bi-arrow-left"></i> Back</a>
                </div>
            </div>
        </div>
    </div>

    @if ($errors->any())
        <div class="ui-alert ui-alert-danger custom-alert tw:mb-6!">
            <i class="bi bi-exclamation-triangle-fill tw:mr-2!"></i>
            <strong>Please fix the following errors (rows in red):</strong>
            <ul class="tw:mb-0! tw:mt-2!">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('student-classes.store-many') }}" id="manyForm">
        @csrf

        {{-- 1. Same for every class --}}
        <div class="nx-card tw:mb-6!">
            <div class="nx-card-header">
                <div>
                    <h5 class="nx-card-title"><i class="bi bi-1-circle-fill tw:text-(color:--nx-blue)!"></i> Same for every class</h5>
                </div>
            </div>
            <div class="tw:p-4!">
                <div class="tw:flex tw:flex-wrap tw:-mt-4 tw:-mx-2">
                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[25%]">
                        <label class="nx-label">Branch</label>
                        <select name="branch_id" class="ui-form-select nx-input" required>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected((int) old('branch_id', auth()->user()->branch_id ?? 0) === (int) $branch->id)>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[25%]">
                        <label class="nx-label">Teacher</label>
                        <select name="teacher_id" class="ui-form-select nx-input" required>
                            <option value="">Select Teacher</option>
                            @foreach ($teachers as $teacher)
                                <option value="{{ $teacher->id }}" @selected((int) old('teacher_id') === (int) $teacher->id)>{{ $teacher->full_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[25%]">
                        <label class="nx-label">Subject</label>
                        <select name="subject_id" id="subjectSelect" class="ui-form-select nx-input" required>
                            <option value="">Select Subject</option>
                            @foreach ($subjects as $subject)
                                <option value="{{ $subject->id }}" @selected((int) old('subject_id') === (int) $subject->id)>{{ $subject->subject_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[25%]">
                        <label class="nx-label">Medium</label>
                        <input type="text" name="medium" maxlength="50" class="nx-input" value="{{ old('medium', 'Sinhala') }}" required>
                    </div>
                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[25%]">
                        <label class="nx-label">Class type</label>
                        <select name="class_type" class="ui-form-select nx-input" required>
                            @foreach (['offline' => 'Offline', 'online' => 'Online', 'hybrid' => 'Hybrid'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('class_type', 'offline') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[25%]">
                        <label class="nx-label">Organizer (if a grade has organizer %)</label>
                        <select name="organizer_id" class="ui-form-select nx-input">
                            <option value="">None</option>
                            @foreach ($organizers as $organizer)
                                <option value="{{ $organizer->id }}" @selected((int) old('organizer_id') === (int) $organizer->id)>{{ $organizer->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[16.66666667%]">
                        <label class="nx-label">Year (for the names)</label>
                        <input type="number" id="nameYear" min="2020" max="2100" class="nx-input" value="{{ now()->month >= 11 ? now()->year + 1 : now()->year }}">
                    </div>
                    @if ($perDayEnabled)
                        <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[16.66666667%]">
                            <label class="nx-label">Payment</label>
                            <select name="payment_type" class="ui-form-select nx-input">
                                <option value="monthly" @selected(old('payment_type', 'monthly') === 'monthly')>Monthly</option>
                                <option value="per_day" @selected(old('payment_type') === 'per_day')>Per class day</option>
                            </select>
                        </div>
                    @endif
                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[16.66666667%]">
                        <label class="nx-label">Active</label>
                        <input type="hidden" name="is_active" value="0">
                        <label class="tw:flex tw:items-center tw:gap-2 tw:mt-2!">
                            <input type="checkbox" name="is_active" value="1" class="ui-form-check-input" @checked(old('is_active', '1') === '1')> Active (ongoing)
                        </label>
                    </div>
                </div>
            </div>
        </div>

        {{-- 2. One row per grade --}}
        <div class="nx-card tw:mb-6!">
            <div class="nx-card-header">
                <div>
                    <h5 class="nx-card-title"><i class="bi bi-2-circle-fill tw:text-(color:--nx-blue)!"></i> Grades</h5>
                    <p class="nx-card-subtitle">Tick the grades. Leave a category fee empty if that grade does not have it. Other fee options (half, free card) can be added later by editing the class.</p>
                </div>
                <button type="button" class="nx-btn nx-btn-light" id="copyFirst"><i class="bi bi-files"></i> Copy first ticked row to all</button>
            </div>
            <div class="ui-table-responsive">
                <table class="ui-table premium-table tw:mb-0!">
                    <thead>
                        <tr>
                            <th>Use</th>
                            <th>Grade</th>
                            <th>Class name</th>
                            <th>Teacher %</th>
                            <th>Organizer %</th>
                            <th>Institute %</th>
                            @foreach ($categories as $category)
                                <th>{{ $category->category_name }} fee</th>
                            @endforeach
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($grades->sortBy('grade_name', SORT_NATURAL) as $grade)
                            @php
                                $old = $oldRows[$grade->id] ?? [];
                                $rowHasError = collect($errors->keys())->contains(fn ($key) => str_starts_with($key, 'rows.' . $grade->id . '.'));
                            @endphp
                            <tr class="grade-row" data-short="{{ $gradeShort($grade->grade_name) }}" @if ($rowHasError) style="background:#fef2f2" @endif>
                                <td>
                                    <input type="hidden" name="rows[{{ $grade->id }}][grade_id]" value="{{ $grade->id }}">
                                    <input type="checkbox" name="rows[{{ $grade->id }}][use]" value="1" class="ui-form-check-input row-use" @checked(in_array($grade->id, $usedGrades, true))>
                                </td>
                                <td><strong>{{ $grade->grade_name }}</strong></td>
                                <td>
                                    <input type="text" name="rows[{{ $grade->id }}][class_name]" maxlength="150" class="nx-input row-name tw:min-w-[180px]!"
                                        value="{{ $old['class_name'] ?? '' }}" data-touched="{{ isset($old['class_name']) ? '1' : '' }}">
                                </td>
                                <td><input type="number" step="0.01" min="0" max="100" name="rows[{{ $grade->id }}][teacher_percentage]" class="nx-input row-pct row-teacher tw:max-w-[90px]!" value="{{ $old['teacher_percentage'] ?? '' }}"></td>
                                <td><input type="number" step="0.01" min="0" max="100" name="rows[{{ $grade->id }}][organizer_percentage]" class="nx-input row-pct row-organizer tw:max-w-[90px]!" value="{{ $old['organizer_percentage'] ?? 0 }}"></td>
                                <td><input type="number" step="0.01" min="0" max="100" name="rows[{{ $grade->id }}][institution_percentage]" class="nx-input row-pct row-institution tw:max-w-[90px]!" value="{{ $old['institution_percentage'] ?? '' }}"></td>
                                @foreach ($categories as $category)
                                    <td>
                                        <input type="number" step="0.01" min="0" name="rows[{{ $grade->id }}][fees][{{ $category->id }}]" class="nx-input row-fee tw:max-w-[110px]!"
                                            data-category="{{ $category->id }}" value="{{ $old['fees'][$category->id] ?? '' }}" placeholder="-">
                                    </td>
                                @endforeach
                                <td class="row-total tw:text-bs-secondary-color!">-</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <button type="submit" class="nx-btn nx-btn-primary tw:w-full!">
            <i class="bi bi-check-circle-fill"></i> Create <span id="useCount">0</span> classes
        </button>
    </form>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const rows = Array.from(document.querySelectorAll('.grade-row'));
        const subject = document.getElementById('subjectSelect');
        const year = document.getElementById('nameYear');

        function autoName(row) {
            const name = row.querySelector('.row-name');
            if (name.dataset.touched === '1') return;
            const subjectName = subject.selectedIndex > 0 ? subject.options[subject.selectedIndex].text.trim() : '';
            name.value = row.querySelector('.row-use').checked && subjectName
                ? subjectName + ' ' + row.dataset.short + ' (' + year.value + ')'
                : '';
        }

        function check(row) {
            const used = row.querySelector('.row-use').checked;
            row.style.opacity = used ? '1' : '.55';
            const total = ['.row-teacher', '.row-organizer', '.row-institution']
                .reduce((sum, sel) => sum + (parseFloat(row.querySelector(sel).value) || 0), 0);
            const cell = row.querySelector('.row-total');
            cell.textContent = used ? (Math.round(total * 100) / 100) + '%' : '-';
            cell.style.color = !used ? '' : (Math.abs(total - 100) < 0.001 ? 'var(--nx-green)' : '#dc3545');
            document.getElementById('useCount').textContent = rows.filter((r) => r.querySelector('.row-use').checked).length;
        }

        rows.forEach((row) => {
            row.querySelector('.row-use').addEventListener('change', () => { autoName(row); check(row); });
            row.querySelector('.row-name').addEventListener('input', (e) => { e.target.dataset.touched = '1'; });
            row.querySelectorAll('.row-pct').forEach((input) => input.addEventListener('input', () => check(row)));
            check(row);
        });

        [subject, year].forEach((el) => el.addEventListener('change', () => rows.forEach(autoName)));

        document.getElementById('copyFirst').addEventListener('click', () => {
            const used = rows.filter((r) => r.querySelector('.row-use').checked);
            if (used.length < 2) return;
            const first = used[0];
            used.slice(1).forEach((row) => {
                ['.row-teacher', '.row-organizer', '.row-institution'].forEach((sel) => {
                    row.querySelector(sel).value = first.querySelector(sel).value;
                });
                row.querySelectorAll('.row-fee').forEach((input) => {
                    input.value = first.querySelector('.row-fee[data-category="' + input.dataset.category + '"]').value;
                });
                check(row);
            });
        });

        document.getElementById('manyForm').addEventListener('submit', (e) => {
            const count = rows.filter((r) => r.querySelector('.row-use').checked).length;
            if (!count) { e.preventDefault(); alert('Tick at least one grade.'); return; }
            if (!confirm('Create ' + count + ' classes?')) e.preventDefault();
        });
    })();
</script>
@endpush
