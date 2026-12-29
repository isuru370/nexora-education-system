@extends('layouts.app')

@section('title', 'Settings - ' . config('app.name', 'EDU NEXORA'))
@section('page-title', 'Settings')

@section('content')
    <div class="dashboard-page">

        {{-- HERO --}}
        <div class="hero-section tw:mb-6!">
            <div class="hero-content">
                <div class="hero-left">
                    <span class="greeting-badge">nexoraEDU</span>
                    <h1 class="hero-title">Settings</h1>
                    <p class="hero-subtitle">Parent notifications and database backups.</p>
                </div>
                <div class="hero-right">
                    @php
                        $settingsRole = strtoupper(optional(optional(auth()->user())->userType)->code ?? '');
                    @endphp
                    <div class="hero-actions tw:flex! tw:flex-wrap! tw:gap-2!">
                        <a href="{{ route('admin.setting.notifications') }}" class="nx-btn nx-btn-light">
                            <i class="bi bi-bell-fill"></i> Parent Notifications
                        </a>
                        <a href="{{ route('admin.setting.sms-templates') }}" class="nx-btn nx-btn-light">
                            <i class="bi bi-chat-dots-fill"></i> SMS Messages
                        </a>
                        <a href="{{ route('app-setup.index') }}" class="nx-btn nx-btn-light">
                            <i class="bi bi-qr-code"></i> Staff App QR
                        </a>
                        <a href="{{ route('admin.setting.receipt') }}" class="nx-btn nx-btn-light">
                            <i class="bi bi-receipt"></i> Receipt
                        </a>
                        <a href="{{ route('admin.setting.teacher-app') }}" class="nx-btn nx-btn-light">
                            <i class="bi bi-person-video3"></i> Teacher App
                            @if (($teacherRequests = \App\Models\TeacherScheduleRequest::query()->where('status', 'pending')->count()) > 0)
                                <span class="ui-badge tw:[background:var(--nx-red)]! tw:ml-1!">{{ $teacherRequests }}</span>
                            @endif
                        </a>
                        @if ($settingsRole === 'SUPER_ADMIN')
                            <a href="{{ route('payment-rules.index') }}" class="nx-btn nx-btn-light">
                                <i class="bi bi-sliders"></i> Payment &amp; Attendance Rules
                            </a>
                            <a href="{{ route('card-designer.index') }}" class="nx-btn nx-btn-light">
                                <i class="bi bi-person-badge"></i> ID Card Designer
                            </a>
                        @endif
                    </div>
                    @if ($settingsRole === 'SUPER_ADMIN')
                        <div class="hero-date-time">
                            <div class="date-box">
                                <i class="bi bi-database"></i>
                                <span>Backup Management</span>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- ALERTS --}}
        @if (session('success'))
            <div class="nx-alert nx-alert-green tw:mb-6!">
                <i class="bi bi-check-circle-fill"></i>
                <span>{{ session('success') }}</span>
            </div>
        @endif
        @if (session('error'))
            <div class="nx-alert nx-alert-red tw:mb-6!">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <span>{{ session('error') }}</span>
            </div>
        @endif

        {{-- PARENT NOTIFICATIONS --}}
        @php
            try {
                $notificationSettings = \App\Models\NotificationSetting::query()->orderBy('sort_order')->get();
            } catch (\Throwable $e) {
                $notificationSettings = collect(); // table not migrated yet
            }
        @endphp

        <div class="nx-card tw:mb-12!">
            <div class="nx-card-header">
                <div>
                    <h5 class="nx-card-title"><i class="bi bi-bell-fill tw:text-(color:--nx-blue)!"></i> Parent Notifications</h5>
                    <p class="nx-card-subtitle">What parents are told, and whether it goes to the parent app or by SMS</p>
                </div>
                <a href="{{ route('admin.setting.notifications') }}" class="nx-btn nx-btn-primary">
                    <i class="bi bi-sliders"></i> Manage
                </a>
            </div>

            @if ($notificationSettings->isEmpty())
                <div class="tw:p-4!">
                    <div class="nx-alert nx-alert-amber tw:mb-0!">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        <span>Notification settings are not set up yet. Run <code>php artisan migrate</code>.</span>
                    </div>
                </div>
            @else
                <div class="notify-summary">
                    @foreach ($notificationSettings as $setting)
                        <a href="{{ route('admin.setting.notifications') }}" class="notify-pill {{ $setting->is_enabled ? '' : 'is-off' }}">
                            <span class="notify-pill-label">{{ $setting->label }}</span>
                            @if (!$setting->is_enabled)
                                <span class="nx-badge nx-badge-gray">Off</span>
                            @elseif ($setting->channel === 'sms')
                                <span class="nx-badge nx-badge-blue"><i class="bi bi-chat-dots"></i> SMS</span>
                            @else
                                <span class="nx-badge nx-badge-green"><i class="bi bi-phone"></i> Parent app</span>
                            @endif
                        </a>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- DATABASE BACKUP: Super Admin (Nexora) only --}}
        @if ($settingsRole === 'SUPER_ADMIN')
        {{-- SECTION HEADER --}}
        <div class="nx-section-header tw:mb-4!" id="backup">
            <h2 class="nx-section-title"><i class="bi bi-database tw:text-(color:--nx-blue)!"></i> Database Backup Management</h2>
            <p class="nx-section-subtitle">Manage your database backups securely</p>
        </div>

        {{-- BACKUP CARDS --}}
        <div class="tw:flex tw:flex-wrap tw:-mt-6 tw:-mx-3 tw:mb-12!">
            <div class="tw:shrink-0 tw:max-w-full tw:px-3 tw:mt-6 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%]">
                <div class="nx-card tw:h-full!">
                    <div class="tw:p-6! tw:flex! tw:flex-col! tw:h-full!">
                        <div class="backup-card-icon icon-export tw:mb-4!"><i class="bi bi-download"></i></div>
                        <h4 class="backup-card-title">Export Backup</h4>
                        <p class="backup-card-desc">
                            Create and download a complete database backup instantly.
                            The backup will include all your data in a compressed ZIP format.
                        </p>
                        <div class="tw:mt-auto!">
                            <a href="{{ route('admin.setting.backup.export') }}" class="nx-btn nx-btn-success">
                                <i class="bi bi-download"></i> Export Database
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="tw:shrink-0 tw:max-w-full tw:px-3 tw:mt-6 tw:w-full tw:md:flex-[0_0_auto] tw:md:w-[50%]">
                <div class="nx-card tw:h-full!">
                    <div class="tw:p-6! tw:flex! tw:flex-col! tw:h-full!">
                        <div class="backup-card-icon icon-import tw:mb-4!"><i class="bi bi-upload"></i></div>
                        <h4 class="backup-card-title">Import Backup</h4>
                        <p class="backup-card-desc">
                            Restore your database from a previously created backup ZIP file.
                            This will replace your current data.
                        </p>
                        <form action="{{ route('admin.setting.backup.import') }}" method="POST"
                            enctype="multipart/form-data" id="importForm" class="tw:mt-auto!">
                            @csrf
                            <div class="file-upload-wrapper tw:mb-4!">
                                <div class="file-upload-area" onclick="document.getElementById('backup_file').click()">
                                    <i class="bi bi-cloud-upload"></i>
                                    <p>Click to choose backup file</p>
                                    <small>ZIP files only (Max 50MB)</small>
                                    <input type="file" name="backup_file" id="backup_file" class="tw:hidden!" accept=".zip" required>
                                </div>
                                <div id="selectedFileName" class="selected-file-name tw:mt-2!" style="display: none;">
                                    <i class="bi bi-file-zip"></i>
                                    <span></span>
                                </div>
                            </div>
                            @error('backup_file')
                                <div class="nx-error tw:mb-4!"><i class="bi bi-exclamation-circle"></i>{{ $message }}</div>
                            @enderror
                            <button type="submit" class="nx-btn nx-btn-primary tw:w-full!" onclick="return confirmImport()">
                                <i class="bi bi-upload"></i> Import Database
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        {{-- BACKUP LOGS --}}
        <div class="nx-card tw:mb-6!">
            <div class="nx-card-header">
                <div>
                    <h5 class="nx-card-title"><i class="bi bi-clock-history tw:text-(color:--nx-blue)!"></i> Backup Activity Logs</h5>
                    <p class="nx-card-subtitle">Track all backup and restore operations</p>
                </div>
                <div class="logs-stats">
                    <span class="nx-badge nx-badge-green"><i class="bi bi-check-circle"></i> {{ \App\Models\BackupLog::where('status', 'success')->count() }} Success</span>
                    <span class="nx-badge nx-badge-red"><i class="bi bi-x-circle"></i> {{ \App\Models\BackupLog::where('status', 'failed')->count() }} Failed</span>
                </div>
            </div>

            @php
                $logs = \App\Models\BackupLog::latest()->paginate(20);
            @endphp

            @if ($logs->count() > 0)
                <div class="ui-table-responsive">
                    <table class="ui-table premium-table tw:mb-0!">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>User</th>
                                <th>Action</th>
                                <th>Status</th>
                                <th>File Name</th>
                                <th>IP Address</th>
                                <th>Message</th>
                                <th>Date & Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($logs as $log)
                                <tr>
                                    <td class="row-number">{{ $log->id }}</td>
                                    <td>
                                        <div class="tw:flex! tw:items-center! tw:gap-2!">
                                            <div class="user-avatar">{{ strtoupper(substr(optional($log->user)->name ?? 'S', 0, 1)) }}</div>
                                            <span class="cell-title">{{ optional($log->user)->name ?? 'System' }}</span>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="nx-badge {{ $log->action == 'export' ? 'nx-badge-green' : 'nx-badge-blue' }}">
                                            <i class="bi bi-{{ $log->action == 'export' ? 'download' : ($log->action == 'files' ? 'images' : 'upload') }}"></i>
                                            {{ $log->action == 'files' ? 'PHOTOS' : strtoupper($log->action) }}
                                        </span>
                                    </td>
                                    <td>
                                        @if ($log->status == 'success')
                                            <span class="nx-badge nx-badge-green"><i class="bi bi-check-circle"></i> Success</span>
                                        @else
                                            <span class="nx-badge nx-badge-red"><i class="bi bi-x-circle"></i> Failed</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="id-badge" title="{{ $log->file_name }}">
                                            <i class="bi bi-file-zip"></i> {{ Str::limit($log->file_name, 30) }}
                                        </span>
                                    </td>
                                    <td>
                                        <span class="id-badge">
                                            <i class="bi bi-wifi"></i> {{ $log->ip_address ?? 'N/A' }}
                                        </span>
                                    </td>
                                    <td>
                                        <div class="cell-sub message-text" title="{{ $log->message }}">
                                            {{ Str::limit($log->message, 40) }}
                                        </div>
                                    </td>
                                    <td>
                                        <div class="date-time">
                                            <span class="cell-title tw:block!">
                                                <i class="bi bi-calendar"></i> {{ $log->created_at?->format('Y-m-d') }}
                                            </span>
                                            <small class="cell-sub">{{ $log->created_at?->format('H:i:s') }}</small>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="empty-table">
                                        <i class="bi bi-database tw:text-[length:calc(1.325rem_+_0.9vw)]! tw:xl:text-[length:2rem]! tw:block! tw:mb-2!"></i>
                                        <strong class="tw:block!">No Backup Logs Found</strong>
                                        <span class="cell-sub">Backup activities will appear here</span>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="tw:p-4! tw:bs-border-t!">{{ $logs->links() }}</div>
            @else
                <div class="empty-table">
                    <i class="bi bi-database tw:text-[length:calc(1.325rem_+_0.9vw)]! tw:xl:text-[length:2rem]! tw:block! tw:mb-2!"></i>
                    <strong class="tw:block!">No Backup Logs Found</strong>
                    <span class="cell-sub">Backup activities will appear here</span>
                </div>
            @endif
        </div>
        @endif

    </div>
@endsection


@push('styles')
<style>
    /* ============================================================
       Settings — page-specific styles only.
       ============================================================ */

    .dashboard-page .backup-card-icon {
        width: 56px; height: 56px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.5rem;
    }
    .dashboard-page .icon-export { background: var(--nx-green-soft); color: var(--nx-green); }
    .dashboard-page .icon-import { background: var(--nx-blue-soft); color: var(--nx-blue); }

    .dashboard-page .backup-card-title {
        font-size: 1.05rem;
        font-weight: 700;
        color: var(--nx-text);
        margin: 0 0 .5rem;
    }
    .dashboard-page .backup-card-desc {
        color: var(--nx-muted);
        font-size: .82rem;
        line-height: 1.5;
        margin: 0 0 1.25rem;
    }

    .dashboard-page .file-upload-wrapper { width: 100%; }
    .dashboard-page .file-upload-area {
        border: 2px dashed var(--nx-border);
        border-radius: 10px;
        padding: 1.25rem;
        text-align: center;
        cursor: pointer;
        transition: all .15s ease;
        background: #fafbfd;
    }
    .dashboard-page .file-upload-area:hover {
        border-color: var(--nx-blue);
        background: var(--nx-blue-soft);
    }
    .dashboard-page .file-upload-area i {
        font-size: 1.75rem;
        color: var(--nx-blue);
        margin-bottom: .4rem;
        display: block;
    }
    .dashboard-page .file-upload-area p {
        margin: 0;
        font-weight: 600;
        color: var(--nx-text);
        font-size: .85rem;
    }
    .dashboard-page .file-upload-area small {
        color: var(--nx-muted);
        font-size: .7rem;
    }
    .dashboard-page .selected-file-name {
        background: #f1f3f7;
        padding: .5rem .85rem;
        border-radius: 8px;
        font-size: .78rem;
        color: var(--nx-text);
        display: flex;
        align-items: center;
        gap: .5rem;
    }

    .dashboard-page .nx-error {
        color: var(--nx-red);
        font-size: .75rem;
        display: flex;
        align-items: center;
        gap: .3rem;
    }

    .dashboard-page .logs-stats {
        display: flex;
        gap: .5rem;
        flex-wrap: wrap;
    }

    .dashboard-page .user-avatar {
        width: 30px; height: 30px;
        border-radius: 8px;
        background: var(--nx-violet-soft);
        color: var(--nx-violet);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: .72rem;
        font-weight: 700;
        flex-shrink: 0;
    }

    .dashboard-page .message-text {
        max-width: 200px;
        line-height: 1.4;
    }

    .dashboard-page .date-time { line-height: 1.3; }

    /* Parent notifications summary */
    .dashboard-page .notify-summary {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
        gap: .75rem;
        padding: 1rem 1.25rem;
    }
    .dashboard-page .notify-pill {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .5rem;
        padding: .7rem .85rem;
        border: 1px solid var(--nx-border);
        border-radius: 10px;
        background: #fafbfd;
        text-decoration: none;
        transition: border-color .15s ease;
    }
    .dashboard-page .notify-pill:hover { border-color: var(--nx-blue); }
    .dashboard-page .notify-pill.is-off .notify-pill-label { color: var(--nx-muted); }
    .dashboard-page .notify-pill-label {
        font-size: .82rem;
        font-weight: 700;
        color: var(--nx-text);
    }

    @media (max-width: 768px) {
        .dashboard-page .message-text { max-width: 150px; }
        .dashboard-page .premium-table { min-width: 900px; }
    }
</style>
@endpush

@push('scripts')
    <script>
        // File upload handler
        document.getElementById('backup_file')?.addEventListener('change', function (e) {
            const fileName = e.target.files[0]?.name;
            const selectedDiv = document.getElementById('selectedFileName');
            const fileNameSpan = selectedDiv.querySelector('span');

            if (fileName) {
                fileNameSpan.textContent = fileName;
                selectedDiv.style.display = 'flex';
            } else {
                selectedDiv.style.display = 'none';
            }
        });

        // Confirm import function
        function confirmImport() {
            const fileInput = document.getElementById('backup_file');
            if (!fileInput.files.length) {
                alert('Please select a backup file first.');
                return false;
            }
            return confirm('⚠️ WARNING: This will replace your current database data!\n\nAre you sure you want to restore this backup?');
        }
    </script>
@endpush
