@extends('layouts.app')

@section('title', 'Auto-disabled Students')
@section('page-title', 'Auto-disabled Students')

@section('content')
    @php
        $range = $from->isSameDay($to) ? $from->format('d M Y') : $from->format('d M Y') . ' - ' . $to->format('d M Y');
    @endphp

    <div class="dashboard-page">

        <div class="hero-section tw:mb-6!">
            <div class="hero-content">
                <div class="hero-left">
                    <span class="greeting-badge">nexoraEDU</span>
                    <h1 class="hero-title">Auto-disabled Students</h1>
                    <p class="hero-subtitle">
                        @if ($rule['on'])
                            Every night at 12:00 AM the system makes a student inactive when they have not come to any
                            class for {{ \App\Support\StudentAutoDisableRule::label() }}, and takes them out of their classes.
                        @else
                            Auto-disable is OFF: the system does not make students inactive.
                        @endif
                        These are the students it made inactive. Re-activate puts the student back in the same classes
                        (and they get {{ \App\Support\StudentAutoDisableRule::label() }} before the next check).
                    </p>
                </div>
                <div class="hero-right tw:flex! tw:flex-col! tw:items-end! tw:gap-2!">
                    @if ($lastRun)
                        <small class="hero-updated">
                            Last run: <strong>{{ \Carbon\Carbon::parse($lastRun['date'])->format('d M Y') }}</strong>
                            ({{ $lastRun['count'] }} students)
                        </small>
                    @endif
                    <a href="{{ route('auto-disabled-students.pdf', request()->query()) }}" class="nx-btn nx-btn-light">
                        <i class="bi bi-file-earmark-pdf"></i> Download PDF
                    </a>
                </div>
            </div>
        </div>

        @if (auth()->user()?->isAdmin())
            <div class="nx-card tw:mb-6!">
                <form method="POST" action="{{ route('auto-disabled-students.settings') }}" class="ads-rule">
                    @csrf
                    <div class="ads-rule-text">
                        <strong><i class="bi bi-gear-fill"></i> Auto-disable students</strong>
                        <span>Make students inactive when they have no attendance for the chosen time (every night 12:00 AM).</span>
                    </div>
                    <div class="ads-rule-fields">
                        <label class="ads-rule-opt">
                            <input type="radio" name="on" value="1" @checked($rule['on'])> ON
                        </label>
                        <label class="ads-rule-opt">
                            <input type="radio" name="on" value="0" @checked(!$rule['on'])> OFF
                        </label>
                        <label class="ads-rule-months">
                            No attendance for
                            <select name="months" class="ui-form-select nx-input">
                                @foreach (\App\Support\StudentAutoDisableRule::MONTHS as $m)
                                    <option value="{{ $m }}" @selected($rule['months'] === $m)>{{ $m }} {{ $m === 1 ? 'month' : 'months' }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit" class="nx-btn nx-btn-primary">Save</button>
                    </div>
                </form>
            </div>
            <style>
                .ads-rule { display: flex; flex-wrap: wrap; gap: 12px 24px; align-items: center; justify-content: space-between; padding: 16px 20px; }
                .ads-rule-text { display: flex; flex-direction: column; gap: 2px; }
                .ads-rule-text span { color: #64748b; font-size: .88rem; }
                .ads-rule-fields { display: flex; flex-wrap: wrap; gap: 10px 14px; align-items: center; }
                .ads-rule-opt { display: inline-flex; align-items: center; gap: 6px; font-weight: 700; cursor: pointer; }
                .ads-rule-months { display: inline-flex; align-items: center; gap: 8px; margin: 0; }
                .ads-rule-months select { width: auto; }
            </style>
        @endif

        {{-- Filters --}}
        <div class="nx-card tw:mb-6!">
            <div class="tw:p-4!">
                <form method="GET" action="{{ route('auto-disabled-students.index') }}" class="tw:flex tw:flex-wrap tw:-mt-4 tw:-mx-2 tw:items-end!">
                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[25%]">
                        <label class="nx-label" for="ads-search">Search student</label>
                        <input type="text" id="ads-search" name="search" class="ui-form-control nx-input"
                            value="{{ $filters['search'] ?? '' }}" placeholder="ID, name or mobile">
                    </div>
                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[16.66666667%]">
                        <label class="nx-label" for="ads-from">From</label>
                        <input type="date" id="ads-from" name="from" class="ui-form-control nx-input" value="{{ $from->toDateString() }}">
                    </div>
                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[16.66666667%]">
                        <label class="nx-label" for="ads-to">To</label>
                        <input type="date" id="ads-to" name="to" class="ui-form-control nx-input" value="{{ $to->toDateString() }}">
                    </div>
                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[16.66666667%]">
                        <label class="nx-label" for="ads-status">Status</label>
                        <select id="ads-status" name="status" class="ui-form-select nx-input">
                            <option value="">All</option>
                            <option value="inactive" {{ ($filters['status'] ?? '') === 'inactive' ? 'selected' : '' }}>Still inactive</option>
                            <option value="reactivated" {{ ($filters['status'] ?? '') === 'reactivated' ? 'selected' : '' }}>Re-activated</option>
                        </select>
                    </div>
                    @if ($branches->count() > 1)
                        <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[16.66666667%]">
                            <label class="nx-label" for="ads-branch">Branch</label>
                            <select id="ads-branch" name="branch_id" class="ui-form-select nx-input">
                                <option value="">All</option>
                                @foreach ($branches as $branch)
                                    <option value="{{ $branch->id }}" {{ (int) ($filters['branch_id'] ?? 0) === (int) $branch->id ? 'selected' : '' }}>{{ $branch->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="tw:shrink-0 tw:max-w-full tw:px-2 tw:mt-4 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%] tw:lg:flex-[0_0_auto] tw:lg:w-[8.33333333%]">
                        <button type="submit" class="nx-btn nx-btn-primary tw:w-full!"><i class="bi bi-funnel"></i></button>
                    </div>
                </form>
            </div>
        </div>

        <div class="nx-card tw:mb-6!">
            <div class="nx-card-header">
                <div>
                    <h5 class="nx-card-title"><i class="bi bi-person-x tw:text-(color:--nx-red)!"></i> {{ $range }}</h5>
                    <p class="nx-card-subtitle">{{ $records->total() }} students</p>
                </div>
            </div>

            <div class="ui-table-responsive">
                <table class="ui-table premium-table tw:mb-0! tw:align-middle!">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Mobile</th>
                            <th>Last attendance</th>
                            <th>Last payment</th>
                            <th>Taken out of</th>
                            <th>Disabled</th>
                            <th class="tw:text-right!"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($records as $record)
                            @php
                                $student = $record->student;
                                $img = $student && $student->img_url
                                    ? (\Illuminate\Support\Str::startsWith($student->img_url, 'http') ? $student->img_url : asset('storage/' . ltrim($student->img_url, '/')))
                                    : asset('storage/uploads/male.png');
                            @endphp
                            <tr>
                                <td>
                                    <div class="tw:flex! tw:items-center! tw:gap-2!">
                                        <img src="{{ $img }}" alt="" width="38" height="38" class="tw:rounded-[50%]! tw:[-o-object-fit:cover]! tw:object-cover!"
                                            onerror="this.style.visibility='hidden'">
                                        <div>
                                            <div class="cell-title">{{ optional($student)->initial_name ?? '-' }}</div>
                                            <small class="cell-sub">{{ optional($student)->custom_id }}
                                                @if (optional(optional($student)->grade)->grade_name)
                                                    &middot; Grade {{ $student->grade->grade_name }}
                                                @endif
                                            </small>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div>{{ optional($student)->mobile ?: '-' }}</div>
                                    <small class="cell-sub">Guardian: {{ optional($student)->guardian_mobile ?: '-' }}</small>
                                </td>
                                <td>
                                    @if ($record->last_attendance_at)
                                        <div>{{ $record->last_attendance_at->format('d M Y') }}</div>
                                        <small class="cell-sub">{{ $record->last_attendance_class }}</small>
                                    @else
                                        <span class="tw:text-(color:--nx-muted)!">Never</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($record->last_payment_at)
                                        <div>Rs. {{ number_format((float) $record->last_payment_amount, 2) }}
                                            <small class="cell-sub">for {{ optional($record->last_payment_month)->format('M Y') }}</small></div>
                                        <small class="cell-sub">{{ $record->last_payment_at->format('d M Y') }} &middot; {{ $record->last_payment_class }}</small>
                                    @else
                                        <span class="tw:text-(color:--nx-muted)!">Never</span>
                                    @endif
                                </td>
                                <td>
                                    @forelse ($record->classes ?? [] as $class)
                                        <div class="tw:text-[.875em]">{{ $class['class_name'] }}<span class="tw:text-(color:--nx-muted)!">{{ $class['category'] ? ' (' . $class['category'] . ')' : '' }}</span></div>
                                    @empty
                                        <span class="tw:text-(color:--nx-muted)!">-</span>
                                    @endforelse
                                </td>
                                <td>
                                    <div>{{ $record->disabled_at->format('d M Y') }}</div>
                                    @if ($record->reactivated_at)
                                        <span class="nx-badge nx-badge-green">Re-activated {{ $record->reactivated_at->format('d M') }}</span>
                                        <small class="cell-sub tw:block!">{{ optional($record->reactivatedBy)->name }}</small>
                                    @endif
                                </td>
                                <td class="tw:text-right!">
                                    @if (!$record->reactivated_at)
                                        <form method="POST" action="{{ route('auto-disabled-students.reactivate', $record->id) }}"
                                            onsubmit="return confirm('Re-activate {{ e(optional($student)->initial_name) }} and put them back in their {{ count($record->classes ?? []) }} class(es)?')">
                                            @csrf
                                            <button type="submit" class="nx-btn nx-btn-primary nx-btn-sm">
                                                <i class="bi bi-arrow-counterclockwise"></i> Re-activate
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="tw:text-center! tw:text-(color:--nx-muted)! tw:py-6!">No students were disabled in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($records->hasPages())
                <div class="tw:p-4!">{{ $records->links() }}</div>
            @endif
        </div>
    </div>
@endsection
