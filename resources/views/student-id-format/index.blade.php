@extends('layouts.app')

@section('title', 'Student ID')
@section('page-title', 'Student ID')

@section('content')
    <div class="dashboard-page">
        <div class="hero-section tw:mb-6!">
            <div class="hero-content">
                <div class="hero-left">
                    <span class="greeting-badge">nexoraEDU</span>
                    <h1 class="hero-title">Student ID</h1>
                    <p class="hero-subtitle">
                        The letters at the start of a new student's ID: letters + grade + number
                        (for example {{ $example }}). The ID is also the card QR code and the parent portal username.
                    </p>
                </div>
                <div class="hero-right">
                    <small class="hero-updated">Super Admin only</small>
                </div>
            </div>
        </div>

        @if (session('success'))
            <div class="ui-alert ui-alert-success">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="ui-alert ui-alert-danger">{{ $errors->first() }}</div>
        @endif

        <div class="tw:flex tw:flex-wrap tw:-mt-6 tw:-mx-3">
            <div class="tw:shrink-0 tw:max-w-full tw:px-3 tw:mt-6 tw:w-full tw:lg:flex-[0_0_auto] tw:lg:w-[58.33333333%]">
                <form method="POST" action="{{ route('student-id-format.update') }}">
                    @csrf
                    @method('PUT')

                    <div class="nx-card tw:mb-4!">
                        <div class="nx-card-header">
                            <div>
                                <h5 class="nx-card-title"><i class="bi bi-person-vcard tw:text-(color:--nx-blue)!"></i> ID letters</h5>
                                <p class="nx-card-subtitle">1 to 4 English capital letters. Default: {{ $default }}.</p>
                            </div>
                        </div>
                        <div class="tw:p-4! tw:pt-0!">
                            <label class="ui-form-label" for="prefix">Letters</label>
                            <input type="text" class="ui-form-control tw:uppercase!" id="prefix" name="prefix"
                                maxlength="4" required autocomplete="off"
                                value="{{ old('prefix', $prefix) }}" placeholder="{{ $default }}">
                            <p class="cell-sub tw:mt-2!">
                                A new Grade 10 student: <strong id="prefix-example">{{ $example }}</strong>
                            </p>

                            <div class="ui-alert ui-alert-warning tw:mt-3! tw:mb-0!">
                                Only <strong>new</strong> students get the new letters. The IDs already given,
                                and the cards printed with them, do not change. Numbers start from 001 for the new letters.
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="ui-btn ui-btn-primary">
                        <i class="bi bi-check2-circle"></i> Save
                    </button>
                </form>
            </div>

            <div class="tw:shrink-0 tw:max-w-full tw:px-3 tw:mt-6 tw:w-full tw:lg:flex-[0_0_auto] tw:lg:w-[41.66666667%]">
                <div class="nx-card">
                    <div class="nx-card-header">
                        <div>
                            <h5 class="nx-card-title"><i class="bi bi-clock-history"></i> Latest IDs given</h5>
                        </div>
                    </div>
                    <div class="tw:p-4! tw:pt-0!">
                        @forelse ($latest as $id)
                            <div class="tw:py-1!"><span class="id-badge">{{ $id }}</span></div>
                        @empty
                            <p class="cell-sub tw:mb-0!">No students yet.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        (function () {
            const input = document.getElementById('prefix');
            const out = document.getElementById('prefix-example');
            if (!input || !out) return;
            input.addEventListener('input', function () {
                const letters = input.value.toUpperCase().replace(/[^A-Z]/g, '').slice(0, 4);
                input.value = letters;
                out.textContent = (letters || @json($default)) + '10001';
            });
        })();
    </script>
@endsection
