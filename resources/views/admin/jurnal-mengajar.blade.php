@extends('admin.app')

@section('title', 'Jurnal Mengajar | Akademik')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/index.css') }}">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css">
    <style>
        /* ---- Stat card yang bisa diklik ---- */
        a.stat-card { display:block; text-decoration:none; color:inherit; cursor:pointer; transition:transform .12s, box-shadow .12s; }
        a.stat-card:hover { transform:translateY(-2px); box-shadow:0 6px 16px rgba(0,0,0,.08); }
        a.stat-card:focus-visible { outline: 2px solid var(--primary, #f26a1b); outline-offset: 2px; }
        a.stat-card.is-active { transform: translateY(-2px) scale(1.03); outline-offset:-2px; }

        /* ---- Filter tanggal (range) ---- */
        .date-range { position: relative; display: inline-flex; align-items: center; min-width: 250px; }
        .date-range i { position: absolute; left: 14px; color: #64748b; pointer-events: none; font-size: 14px; }
        .date-range input { width: 100%; padding-left: 38px; cursor: pointer; background: #fff; }
        .date-range input:focus, .date-range input.active { outline: none; border-color: var(--primary, #f26a1b); }

        .flatpickr-calendar { border-radius: 14px; box-shadow: 0 12px 32px rgba(15, 23, 42, .14); border: 1px solid #e5e7eb; font-family: inherit; padding: 8px 6px; }
        .flatpickr-calendar:before, .flatpickr-calendar:after { display: none; }
        .flatpickr-months .flatpickr-month { height: 40px; }
        .flatpickr-current-month { font-size: 112%; }
        .flatpickr-current-month .cur-month { font-weight: 700; }
        span.flatpickr-weekday { font-weight: 600; color: #64748b; }
        .flatpickr-day { border-radius: 50%; max-width: 40px; height: 40px; line-height: 40px; }
        .flatpickr-day.today { border-color: #94a3b8; }
        .flatpickr-day.selected, .flatpickr-day.startRange, .flatpickr-day.endRange {
            background: var(--primary, #f26a1b); border-color: var(--primary, #f26a1b); color: #fff; }
        .flatpickr-day.inRange { background: #fff1e8; border-color: #fff1e8; box-shadow: -5px 0 0 #fff1e8, 5px 0 0 #fff1e8; }
        .flatpickr-day.selected.startRange + .endRange:not(:nth-child(7n+1)),
        .flatpickr-day.startRange.startRange + .endRange:not(:nth-child(7n+1)),
        .flatpickr-day.endRange.startRange + .endRange:not(:nth-child(7n+1)) { box-shadow: -10px 0 0 var(--primary, #f26a1b); }
    </style>
@endpush

@section('content')

    @php
        $statusMap = [
            'Conducted'   => ['Berjalan', 'badge-completed'],
            'Cancelled'   => ['Dibatalkan', 'badge-cancelled'],
            'Rescheduled' => ['Dijadwal Ulang', 'badge-pending'],
        ];
        $attendanceMap = ['Present' => 'Hadir', 'Absent' => 'Alpa', 'Sick' => 'Sakit', 'Permission' => 'Izin'];
        $programOf = fn ($class) => $class?->private_package_id
            ? 'Private'
            : ($class?->programPackage?->program?->program_name ?? $class?->level?->program?->program_name ?? '-');
        $keepQuery = request()->except('page', 'tab');
        // Query untuk kartu statistik: pertahankan periode / laoshi / pencarian, buang filter status
        $cardQuery = request()->except('page', 'tab', 'class_status', 'ketepatan');
        $cardLink  = fn (string $cardTab, array $extra = []) => route('admin.jurnal-mengajar', array_merge($cardQuery, ['tab' => $cardTab], $extra));
        $noStatusFilter = ! request('class_status') && ! request('ketepatan');
    @endphp

    <div class="dashboard-header">
        <div>
            <div class="eyebrow">AKADEMIK</div>
            <h1>Jurnal Mengajar</h1>
            <p>
                Pantau jurnal yang diisi laoshi. Sesi yang sudah lewat tapi jurnalnya kosong
                bisa langsung diingatkan lewat notifikasi.
            </p>
        </div>
    </div>

    @include('admin.partials.flash')

    {{-- ========================= STATISTIK ========================= --}}
    <div class="stat-row">
        <a href="{{ $cardLink('masuk') }}"
           class="stat-card c-green {{ $tab === 'masuk' && $noStatusFilter ? 'is-active' : '' }}"
           title="Lihat semua jurnal masuk">
            <div class="stat-top">
                <span class="stat-label">Jurnal Masuk</span>
                <i class="fa-solid fa-book-open stat-icon"></i>
            </div>
            <div class="stat-value">{{ $stats['masuk'] }}</div>
            <div class="stat-note">Pada periode yang dipilih</div>
        </a>

        <a href="{{ $cardLink('masuk', ['class_status' => 'Conducted']) }}"
           class="stat-card c-blue {{ $tab === 'masuk' && request('class_status') === 'Conducted' ? 'is-active' : '' }}"
           title="Lihat jurnal kelas yang terlaksana">
            <div class="stat-top">
                <span class="stat-label">Kelas Terlaksana</span>
                <i class="fa-solid fa-chalkboard-user stat-icon"></i>
            </div>
            <div class="stat-value">{{ $stats['conducted'] }}</div>
            <div class="stat-note">{{ $stats['not_conducted'] }} dibatalkan / dijadwal ulang</div>
        </a>

        <a href="{{ $cardLink('belum') }}"
           class="stat-card c-red {{ $tab === 'belum' ? 'is-active' : '' }}"
           title="Lihat sesi yang jurnalnya belum diisi">
            <div class="stat-top">
                <span class="stat-label">Belum Diisi</span>
                <i class="fa-solid fa-circle-exclamation stat-icon"></i>
            </div>
            <div class="stat-value">{{ $stats['belum'] }}</div>
            <div class="stat-note">Sesi sudah lewat, jurnal kosong</div>
        </a>

        <a href="{{ $cardLink('belum') }}#laoshi-tertunggak"
           class="stat-card c-yellow"
           title="Lihat laoshi yang perlu diingatkan">
            <div class="stat-top">
                <span class="stat-label">Laoshi Tertunggak</span>
                <i class="fa-solid fa-user-clock stat-icon"></i>
            </div>
            <div class="stat-value">{{ $stats['teachers_late'] }}</div>
            <div class="stat-note">Perlu diingatkan</div>
        </a>
    </div>

    {{-- ========================= FILTER ========================= --}}
    <form method="GET" action="{{ route('admin.jurnal-mengajar') }}" id="filterForm">
        <input type="hidden" name="tab" value="{{ $tab }}">

        <div class="toolbar">
            <div class="toolbar-search">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" id="searchInput" name="search" value="{{ request('search') }}" placeholder="Cari nama kelas">
            </div>

            {{-- Filter tanggal: satu kalender rentang (from & to dikirim lewat input hidden) --}}
            <div class="date-range">
                <i class="fa-regular fa-calendar"></i>
                <input type="text" id="dateRange" class="select-chip" placeholder="Pilih rentang tanggal" readonly>
                <input type="hidden" name="from" id="dateFrom" value="{{ $from->toDateString() }}">
                <input type="hidden" name="to" id="dateTo" value="{{ $to->toDateString() }}">
            </div>

            <select name="teacher_id" class="select-chip" onchange="this.form.submit()">
                <option value="">Semua Laoshi</option>
                @foreach ($teachers as $teacher)
                    <option value="{{ $teacher->id }}" {{ request('teacher_id') == $teacher->id ? 'selected' : '' }}>
                        {{ $teacher->name }}
                    </option>
                @endforeach
            </select>

            @if ($tab === 'masuk')
                <select name="class_status" class="select-chip" onchange="this.form.submit()">
                    <option value="">Semua Status</option>
                    @foreach ($statusMap as $value => $meta)
                        <option value="{{ $value }}" {{ request('class_status') == $value ? 'selected' : '' }}>{{ $meta[0] }}</option>
                    @endforeach
                </select>

                <select name="ketepatan" class="select-chip" onchange="this.form.submit()">
                    <option value="">Semua Ketepatan</option>
                    <option value="terlambat" {{ request('ketepatan') === 'terlambat' ? 'selected' : '' }}>Terlambat Mengisi</option>
                    <option value="tepat" {{ request('ketepatan') === 'tepat' ? 'selected' : '' }}>Tepat Waktu</option>
                </select>
            @endif
        </div>
    </form>

    {{-- ========================= LAOSHI TERLAMBAT MENGISI ========================= --}}
    @if ($lateFillers->isNotEmpty())
        <div class="x-muted" style="margin: 4px 0 12px; display:flex; flex-wrap:wrap; gap:6px; align-items:center;">
            <strong style="margin-right:4px;">
                <i class="fa-solid fa-user-clock"></i>
                Laoshi yang terlambat mengisi ({{ $stats['late_filled'] }} jurnal):
            </strong>
            @foreach ($lateFillers as $row)
                <a href="{{ route('admin.jurnal-mengajar', array_merge($keepQuery, ['tab' => 'masuk', 'teacher_id' => $row['teacher']->id, 'ketepatan' => 'terlambat'])) }}"
                   class="badge badge-cancelled" style="text-decoration:none;">
                    {{ $row['teacher']->name }} · {{ $row['count'] }}
                </a>
            @endforeach
        </div>
    @endif

    {{-- ========================= TAB ========================= --}}
    <div class="pkg-tabs">
        <a class="pkg-tab {{ $tab === 'masuk' ? 'active' : '' }}"
        href="{{ route('admin.jurnal-mengajar', array_merge($keepQuery, ['tab' => 'masuk'])) }}">
            <i class="fa-solid fa-book-open"></i> Jurnal Masuk
            <span class="pkg-tab-count">{{ $stats['masuk'] }}</span>
        </a>
        <a class="pkg-tab {{ $tab === 'belum' ? 'active' : '' }}"
        href="{{ route('admin.jurnal-mengajar', array_merge($keepQuery, ['tab' => 'belum'])) }}">
            <i class="fa-solid fa-hourglass-half"></i> Belum Diisi
            <span class="pkg-tab-count {{ $stats['belum'] ? 'pkg-tab-count-red' : '' }}">{{ $stats['belum'] }}</span>
        </a>
    </div>

    {{-- ========================= TAB: JURNAL MASUK ========================= --}}
    @if ($tab === 'masuk')
        <div class="card">
            <table>
                <thead>
                    <tr>
                        <th>Kelas</th>
                        <th>Laoshi</th>
                        <th style="text-align: center; vertical-align: middle;">Pertemuan</th>
                        <th style="text-align: center; vertical-align: middle;">Status</th>
                        <th style="text-align: center; vertical-align: middle;">Kehadiran</th>
                        <th width="80" style="text-align:center;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($journals as $j)
                        @php
                            [$statusLabel, $statusClass] = $statusMap[$j->class_status] ?? [$j->class_status, ''];
                            $schedule = $j->classSchedule;
                            $scheduleText = $schedule
                                ? $schedule->day . ' ' . substr($schedule->start_time, 0, 5) . '–' . substr($schedule->end_time, 0, 5)
                                : '-';
                            $presentCount = $j->attendances->where('status', 'Present')->count();

                            $meetingNo  = $j->meeting_number ?? $j->material?->meeting_number;
                            $meetingSub = $j->material?->title ?? $j->material_taught;

                            $detail = [
                                'date'       => $j->session_date->copy()->locale('id')->translatedFormat('l, d F Y'),
                                'class'      => $j->class?->class_name ?? '-',
                                'teacher'    => $j->teacher?->name ?? '-',
                                'substitute' => $j->is_substitute ? ($j->substituteTeacher?->name ?? 'Ya') : null,
                                'schedule'   => $scheduleText . ($schedule?->room ? ' · ' . $schedule->room : ''),
                                'meeting'    => $meetingNo
                                                    ? 'Pertemuan ' . $meetingNo
                                                        . ($meetingSub ? ' — ' . $meetingSub : '')
                                                        . ($j->is_last_meeting ? ' (Pertemuan terakhir)' : '')
                                                    : '-',
                                'status'     => $statusLabel,
                                'activities' => $j->learning_activities,
                                'problems'   => $j->problems,
                                'solutions'  => $j->solutions,
                                'results'    => $j->results,
                                'notes'      => $j->notes,
                                'attendance' => $j->attendances->map(fn ($a) => [
                                    'name'   => $a->student?->name ?? '-',
                                    'status' => $attendanceMap[$a->status] ?? $a->status,
                                    'note'   => $a->note,
                                ])->values(),
                            ];
                        @endphp
                        <tr>
                            <td>
                                <div class="cand-name">{{ $j->class?->class_name ?? '-' }}</div>
                                <div class="cand-sub">{{ $programOf($j->class) }}@if ($j->class?->level) · {{ $j->class->level->level_name }}@endif</div>
                                @if ($j->location)
                                    <div class="cand-sub"><i class="fa-solid fa-location-dot"></i> {{ config('journal.locations')[$j->location] ?? $j->location }}</div>
                                @endif
                            </td>
                            <td>
                                {{ $j->teacher?->name ?? '-' }}
                                @if ($j->is_substitute)
                                    <span class="badge badge-warning" style="margin-left:4px;">Pengganti</span>
                                    @if ($j->substituteTeacher)
                                        <div class="cand-sub">{{ $j->substituteTeacher->name }}</div>
                                    @endif
                                @endif
                            </td>
                            <td style="text-align: center; vertical-align: middle;">
                                @if ($meetingNo)
                                    Pertemuan {{ $meetingNo }}
                                    @if ($j->is_last_meeting)
                                        <span class="badge badge-warning" style="margin-left:4px;">Terakhir</span>
                                    @endif
                                @else
                                    <span class="x-muted">-</span>
                                @endif
                                <div class="cand-sub">{{ $j->session_date->copy()->locale('id')->translatedFormat('d M Y') }}</div>
                            </td>
                            <td style="text-align: center; vertical-align: middle;">
                                <span class="badge {{ $statusClass }}"><span class="badge-dot"></span>{{ $statusLabel }}</span>
                                @if ($j->is_late)
                                    <div style="margin-top:4px;"><span class="badge badge-cancelled">Terlambat Mengisi</span></div>
                                @endif
                            </td>
                            <td style="text-align: center; vertical-align: middle;">
                                @if ($j->attendances->count())
                                    {{ $presentCount }}/{{ $j->attendances->count() }} hadir
                                @else
                                    <span class="x-muted">-</span>
                                @endif
                            </td>
                            <td style="text-align: center; vertical-align: middle;">
                                <div class="row-actions" style="display: flex; justify-content: center; align-items: center;">
                                    <button type="button" class="icon-btn" title="Lihat detail"
                                            data-journal="{{ json_encode($detail) }}"
                                            onclick="openJournalModal(this)">
                                        <i class="fa-regular fa-eye"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="x-empty">
                                <i class="fa-regular fa-folder-open"></i>
                                Belum ada jurnal pada periode ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            @include('admin.partials.pagination', ['paginator' => $journals, 'noun' => 'jurnal'])
        </div>
    @endif

    {{-- ========================= TAB: BELUM DIISI ========================= --}}
    @if ($tab === 'belum')

        @if ($byTeacher->isNotEmpty())
            <div class="card x-summary" id="laoshi-tertunggak">
                <div class="x-summary-title"><i class="fa-solid fa-bell"></i> Laoshi dengan jurnal tertunggak</div>
                <div class="x-summary-list">
                    @foreach ($byTeacher as $row)
                        <div class="x-summary-item">
                            <div class="name-cell">
                                <div class="avatar-sm">{{ strtoupper(substr($row['teacher']->name, 0, 1)) }}</div>
                                <div>
                                    <div class="cand-name">{{ $row['teacher']->name }}</div>
                                    <div class="cand-sub">
                                        <span class="x-late">{{ $row['count'] }} jurnal belum diisi</span>
                                        @if ($row['last_reminded'])
                                            · diingatkan {{ $row['last_reminded']->locale('id')->diffForHumans() }}
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <form method="POST" action="{{ route('admin.jurnal-mengajar.remind') }}" class="x-inline-form">
                                @csrf
                                <input type="hidden" name="teacher_id" value="{{ $row['teacher']->id }}">
                                <input type="hidden" name="from" value="{{ $from->toDateString() }}">
                                <input type="hidden" name="to" value="{{ $to->toDateString() }}">
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <i class="fa-regular fa-bell"></i> Ingatkan semua
                                </button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="card">
            <table>
                <thead>
                    <tr>
                        <th>Kelas</th>
                        <th>Laoshi</th>
                        <th style="text-align: center; vertical-align: middle;">Pertemuan</th>
                        <th style="text-align: center; vertical-align: middle;">Keterlambatan</th>
                        <th style="text-align: center; vertical-align: middle;">Pengingat</th>
                        <th width="110" style="text-align:center;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($missingPage as $m)
                        <tr>
                            <td>
                                <div class="cand-name">{{ $m->class->class_name }}</div>
                                <div class="cand-sub">{{ $programOf($m->class) }}@if ($m->class->level) · {{ $m->class->level->level_name }}@endif</div>
                            </td>
                            <td>
                                {{ $m->teacher->name }}
                                @if ($m->is_substitute)
                                    <span class="badge badge-warning" style="margin-left:4px;">Pengganti</span>
                                    @if ($m->awaiting_curriculum ?? false)
                                        <div class="cand-sub">Cuti menunggu ACC Kurikulum</div>
                                    @endif
                                @endif
                            </td>
                            <td style="text-align: center; vertical-align: middle;">
                                Pertemuan {{ $m->meeting_number }}
                                <div class="cand-sub">{{ $m->date->copy()->locale('id')->translatedFormat('d M Y') }}</div>
                            </td>
                            <td style="text-align: center; vertical-align: middle;">
                                <span class="{{ $m->days_late >= 3 ? 'x-late' : '' }}">
                                    {{ $m->days_late === 0 ? 'Hari ini' : $m->days_late . ' hari' }}
                                </span>
                            </td>
                            <td style="text-align: center; vertical-align: middle;">
                                @if ($m->reminded_at)
                                    <span class="x-muted"><i class="fa-solid fa-check"></i> {{ $m->reminded_at->locale('id')->diffForHumans() }}</span>
                                @else
                                    <span class="x-muted">Belum diingatkan</span>
                                @endif
                            </td>
                            <td style="text-align: center; vertical-align: middle;">
                                <div class="row-actions" style="display: flex; justify-content: center; align-items: center;">
                                    <form method="POST" action="{{ route('admin.jurnal-mengajar.remind') }}" class="x-inline-form">
                                        @csrf
                                        <input type="hidden" name="teacher_id" value="{{ $m->teacher->id }}">
                                        <input type="hidden" name="from" value="{{ $from->toDateString() }}">
                                        <input type="hidden" name="to" value="{{ $to->toDateString() }}">
                                        <input type="hidden" name="keys[]" value="{{ $m->key }}">
                                        <button type="submit" class="icon-btn wa" title="Ingatkan laoshi untuk sesi ini">
                                            <i class="fa-regular fa-bell"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="x-empty is-ok">
                                <i class="fa-solid fa-circle-check"></i>
                                Semua jurnal pada periode ini sudah terisi.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            @include('admin.partials.pagination', ['paginator' => $missingPage, 'noun' => 'sesi'])
        </div>
    @endif

    {{-- ========================= MODAL DETAIL JURNAL ========================= --}}
    <div class="modal-overlay" id="journalModalOverlay">
        <div class="modal modal-lg">
            <div class="modal-head">
                <div>
                    <div class="modal-title">Detail Jurnal Mengajar</div>
                    <div class="modal-sub" id="jr_class">-</div>
                </div>
                <button type="button" class="modal-close" onclick="closeJournalModal()" aria-label="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="modal-body">
                <div class="x-detail-grid">
                    <div><div class="x-detail-label">Tanggal</div><div class="x-detail-value" id="jr_date">-</div></div>
                    <div><div class="x-detail-label">Jadwal</div><div class="x-detail-value" id="jr_schedule">-</div></div>
                    <div><div class="x-detail-label">Laoshi</div><div class="x-detail-value" id="jr_teacher">-</div></div>
                    <div><div class="x-detail-label">Status</div><div class="x-detail-value" id="jr_status">-</div></div>
                    <div class="full" id="jr_substitute_wrap" style="display:none;">
                        <div class="x-detail-label">Guru Pengganti</div><div class="x-detail-value" id="jr_substitute">-</div>
                    </div>
                    <div class="full"><div class="x-detail-label">Pertemuan</div><div class="x-detail-value" id="jr_meeting">-</div></div>
                </div>

                <div class="form-section">
                    <div class="form-section-title"><i class="fa-solid fa-person-chalkboard"></i> Aktivitas Pembelajaran</div>
                    <div class="x-pre" id="jr_activities">-</div>
                </div>

                <div class="form-section">
                    <div class="form-section-title"><i class="fa-solid fa-clipboard-list"></i> Kendala, Solusi &amp; Hasil</div>
                    <div class="x-detail-grid">
                        <div class="full"><div class="x-detail-label">Kendala</div><div class="x-pre" id="jr_problems">-</div></div>
                        <div class="full"><div class="x-detail-label">Solusi</div><div class="x-pre" id="jr_solutions">-</div></div>
                        <div class="full"><div class="x-detail-label">Hasil</div><div class="x-pre" id="jr_results">-</div></div>
                        <div class="full"><div class="x-detail-label">Catatan</div><div class="x-pre" id="jr_notes">-</div></div>
                    </div>
                </div>

                <div class="form-section">
                    <div class="form-section-title"><i class="fa-solid fa-user-check"></i> Kehadiran Siswa</div>
                    <table class="table-mini">
                        <thead><tr><th>Siswa</th><th>Status</th><th>Catatan</th></tr></thead>
                        <tbody id="jr_attendance"><tr><td colspan="3">-</td></tr></tbody>
                    </table>
                </div>
            </div>

            <div class="modal-foot">
                <div class="modal-foot-right">
                    <button type="button" class="btn btn-secondary" onclick="closeJournalModal()">Tutup</button>
                </div>
            </div>
        </div>
    </div>

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/l10n/id.js"></script>
    <script>
        (function () {
            const filterForm = document.getElementById('filterForm');
            const fromInput = document.getElementById('dateFrom');
            const toInput = document.getElementById('dateTo');
            const fmt = (d) => flatpickr.formatDate(d, 'Y-m-d');

            flatpickr('#dateRange', {
                mode: 'range',
                locale: 'id',
                showMonths: window.innerWidth >= 768 ? 2 : 1,
                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: 'd M Y',
                maxDate: 'today',
                defaultDate: [fromInput.value, toInput.value],
                onReady: (sel, str, fp) => {
                    fp.altInput.classList.add('select-chip');
                    fp.altInput.placeholder = 'Pilih rentang tanggal';
                    fp.altInput.readOnly = true;
                },
                onClose: (selected) => {
                    if (selected.length === 0) return;
                    const start = selected[0];
                    const end = selected[1] || selected[0];
                    const f = fmt(start), t = fmt(end);
                    if (f === fromInput.value && t === toInput.value) return;
                    fromInput.value = f;
                    toInput.value = t;
                    filterForm.submit();
                },
            });
        })();

        (function () {
            const searchInput = document.getElementById('searchInput');
            const filterForm = document.getElementById('filterForm');
            let timer;

            searchInput.addEventListener('input', function () {
                clearTimeout(timer);
                timer = setTimeout(() => filterForm.submit(), 600);
            });
            searchInput.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') { e.preventDefault(); clearTimeout(timer); filterForm.submit(); }
            });
        })();

        function esc(str) {
            const div = document.createElement('div');
            div.textContent = str ?? '';
            return div.innerHTML;
        }

        function setText(id, value) {
            document.getElementById(id).textContent = (value && String(value).trim()) ? value : '-';
        }

        function openJournalModal(button) {
            const d = JSON.parse(button.dataset.journal);

            setText('jr_class', d.class);
            setText('jr_date', d.date);
            setText('jr_schedule', d.schedule);
            setText('jr_teacher', d.teacher);
            setText('jr_status', d.status);
            setText('jr_meeting', d.meeting);
            setText('jr_activities', d.activities);
            setText('jr_problems', d.problems);
            setText('jr_solutions', d.solutions);
            setText('jr_results', d.results);
            setText('jr_notes', d.notes);

            document.getElementById('jr_substitute_wrap').style.display = d.substitute ? '' : 'none';
            setText('jr_substitute', d.substitute);

            const body = document.getElementById('jr_attendance');
            body.innerHTML = (d.attendance && d.attendance.length)
                ? d.attendance.map(a => `<tr><td>${esc(a.name)}</td><td>${esc(a.status)}</td><td>${esc(a.note) || '-'}</td></tr>`).join('')
                : '<tr><td colspan="3">Belum ada data kehadiran.</td></tr>';

            document.getElementById('journalModalOverlay').classList.add('open');
        }

        function closeJournalModal() {
            document.getElementById('journalModalOverlay').classList.remove('open');
        }

        document.getElementById('journalModalOverlay').addEventListener('click', function (e) {
            if (e.target === this) closeJournalModal();
        });
    </script>
@endpush