@extends('admin.app')

@section('title', 'Kelas | Akademik')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/index.css') }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/flatpickr/4.6.13/flatpickr.min.css">
    <style>
        .date-range-chip { display: flex; align-items: center; gap: 6px; flex-shrink: 0; }
        .date-range-chip > i.fa-calendar { color: #888; }
        .date-range-chip #dateRange,
        .date-range-chip .select-chip { width: 190px; min-width: 0; cursor: pointer; }

        /* Semua filter satu baris di layar lebar; pencarian yang mengecil */
        @media (min-width: 1100px) {
            #filterForm .toolbar { flex-wrap: nowrap; }
            #filterForm .toolbar-search { flex: 1 1 140px; min-width: 120px; }
            #filterForm .toolbar > select.select-chip { flex: 0 1 auto; min-width: 0; max-width: 170px; }
        }
        .date-reset { border: 0; background: transparent; color: #888; cursor: pointer; padding: 4px; }
        .date-reset:hover { color: #dc2626; }
        .flatpickr-calendar { font-family: inherit; }

        /* Kartu statistik yang bisa diklik */
        a.stat-card { display:block; text-decoration:none; color:inherit; cursor:pointer; transition:transform .12s, box-shadow .12s; }
        a.stat-card:hover { transform:translateY(-2px); box-shadow:0 6px 16px rgba(0,0,0,.08); }
        a.stat-card.is-active { transform: translateY(-2px) scale(1.03); outline-offset:-2px; }

        /* Ikon kolom Aksi: tepat di tengah, sejajar dengan tulisan "Aksi" */
        .row-actions { display: flex; align-items: center; justify-content: center; gap: 6px; }
    </style>
@endpush

@section('content')
    @php
        $statusBadge = [
            'Open'      => 'badge-pending',
            'Running'   => 'badge-completed',
            'Completed' => 'badge-cold',
            'Closed'    => 'badge-cancelled',
        ];

        $hasExportRoute = \Illuminate\Support\Facades\Route::has('admin.kelas.export');
    @endphp

    <div class="dashboard-header">
        <div>
            <div class="eyebrow">AKADEMIK</div>
            <h1>Kelas</h1>
            <p>
                Kelola kelas Reguler &amp; Private — guru pengampu, kapasitas,
                dan pola jadwal mingguan.
            </p>
        </div>

        <div class="dashboard-header-actions">
            {{-- <a href="{{ $hasExportRoute ? route('admin.kelas.export', request()->query()) : '#' }}" class="btn btn-secondary">
                <i class="fa-solid fa-file-export"></i>
                Export
            </a> --}}

            <a href="{{ route('admin.kelas.create') }}" class="btn btn-primary">
                <i class="fa-solid fa-plus"></i>
                Tambah Kelas
            </a>
        </div>
    </div>

    @if (session('success'))
        <div class="alert-success" style="background:#f0fdf4;border:1px solid #bbf7d0;color:#16a34a;border-radius:10px;padding:12px 16px;margin-bottom:16px;font-size:13px;">
            {{ session('success') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="alert-error">
            <strong>Data belum bisa disimpan:</strong>
            <ul style="margin:6px 0 0 18px;">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- ========================= STATISTIK ========================= --}}
    @php
        // Klik kartu = filter kategori + status aktif; klik lagi pada kartu yang sama = lepas filter.
        // Filter pencarian, guru, pertemuan, dan tanggal ikut terbawa.
        $cardUrl = fn (array $params) => route('admin.kelas', array_filter(
            array_merge(request()->only('search', 'teacher_id', 'jalan', 'date_from', 'date_to'), $params),
            fn ($v) => $v !== null && $v !== ''
        ));
        $onAktif    = request('status') === 'aktif';
        $kategoriNow = request('kategori');
    @endphp

    <div class="stat-row">
        <a class="stat-card c-yellow {{ $onAktif && $kategoriNow === 'reguler' ? 'is-active' : '' }}"
           href="{{ $cardUrl($onAktif && $kategoriNow === 'reguler' ? [] : ['status' => 'aktif', 'kategori' => 'reguler']) }}">
            <div class="stat-top">
                <span class="stat-label">Daily Activity</span>
                <i class="fa-solid fa-child stat-icon"></i>
            </div>
            <div class="stat-value">{{ $kelasDailyActivity }}</div>
            <div class="stat-note">Kelas aktif</div>
        </a>

        <a class="stat-card c-blue {{ $onAktif && $kategoriNow === 'hsk' ? 'is-active' : '' }}"
           href="{{ $cardUrl($onAktif && $kategoriNow === 'hsk' ? [] : ['status' => 'aktif', 'kategori' => 'hsk']) }}">
            <div class="stat-top">
                <span class="stat-label">HSK</span>
                <i class="fa-solid fa-language stat-icon"></i>
            </div>
            <div class="stat-value">{{ $kelasHsk }}</div>
            <div class="stat-note">Kelas aktif</div>
        </a>

        <a class="stat-card c-green {{ $onAktif && $kategoriNow === 'private' ? 'is-active' : '' }}"
           href="{{ $cardUrl($onAktif && $kategoriNow === 'private' ? [] : ['status' => 'aktif', 'kategori' => 'private']) }}">
            <div class="stat-top">
                <span class="stat-label">Private</span>
                <i class="fa-solid fa-user-tie stat-icon"></i>
            </div>
            <div class="stat-value">{{ $kelasPrivate }}</div>
            <div class="stat-note">Kelas aktif</div>
        </a>

        <a class="stat-card c-red {{ $onAktif && ! $kategoriNow ? 'is-active' : '' }}"
           href="{{ $cardUrl($onAktif && ! $kategoriNow ? [] : ['status' => 'aktif']) }}">
            <div class="stat-top">
                <span class="stat-label">Kelas Aktif</span>
                <i class="fa-solid fa-chalkboard stat-icon"></i>
            </div>
            <div class="stat-value">{{ $kelasAktif }}</div>
            <div class="stat-note">Status Open &amp; Running</div>
        </a>
    </div>

    {{-- ========================= FILTER ========================= --}}
    <form method="GET" action="{{ route('admin.kelas') }}" id="filterForm">
        <div class="toolbar">
            <div class="toolbar-search">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" id="searchInput" name="search" value="{{ request('search') }}" placeholder="Cari nama kelas">
            </div>

            <select name="kategori" class="select-chip" onchange="this.form.submit()">
                <option value="">Semua Kategori</option>
                <option value="hsk" {{ request('kategori') == 'hsk' ? 'selected' : '' }}>HSK</option>
                <option value="reguler" {{ request('kategori') == 'reguler' ? 'selected' : '' }}>Reguler</option>
                <option value="private" {{ request('kategori') == 'private' ? 'selected' : '' }}>Private</option>
            </select>

            <select name="teacher_id" class="select-chip" onchange="this.form.submit()">
                <option value="">Semua Guru</option>
                @foreach ($teachers as $teacher)
                    <option value="{{ $teacher->id }}" {{ request('teacher_id') == $teacher->id ? 'selected' : '' }}>
                        {{ $teacher->name }}
                    </option>
                @endforeach
            </select>

            <select name="status" class="select-chip" onchange="this.form.submit()">
                <option value="">Semua Status</option>
                <option value="aktif" {{ request('status') == 'aktif' ? 'selected' : '' }}>Aktif (Open &amp; Running)</option>
                @foreach (['Open', 'Running', 'Completed', 'Closed'] as $st)
                    <option value="{{ $st }}" {{ request('status') == $st ? 'selected' : '' }}>{{ $st }}</option>
                @endforeach
            </select>

            <select name="jalan" class="select-chip" onchange="this.form.submit()">
                <option value="">Semua Pertemuan</option>
                <option value="berjalan" {{ request('jalan') == 'berjalan' ? 'selected' : '' }}>Ada yang berjalan</option>
                <option value="tidak_berjalan" {{ request('jalan') == 'tidak_berjalan' ? 'selected' : '' }}>Ada yang tidak berjalan</option>
            </select>

            <div class="date-range-chip">
                <i class="fa-regular fa-calendar"></i>
                <input type="text" id="dateRange" class="select-chip" placeholder="Rentang tanggal pertemuan" autocomplete="off">
                @if (request('date_from') || request('date_to'))
                    <button type="button" id="dateReset" class="date-reset" title="Hapus rentang tanggal">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                @endif
                <input type="hidden" name="date_from" id="dateFrom" value="{{ request('date_from') }}">
                <input type="hidden" name="date_to" id="dateTo" value="{{ request('date_to') }}">
            </div>
        </div>
    </form>

    <div class="card">
        <table>
            <thead>
                <tr>
                    <th>Kelas</th>
                    <th>Guru</th>
                    <th style="text-align: center; vertical-align: middle;">Pertemuan</th>
                    <th style="text-align: center; vertical-align: middle;">Dibatalkan</th>
                    <th style="text-align: center; vertical-align: middle;">Kapasitas</th>
                    <th style="text-align: center; vertical-align: middle;">Status</th>
                    <th style="text-align: center; vertical-align: middle;">Aksi</th>
                </tr>
            </thead>

            <tbody>
                @forelse ($classes as $kelas)
                    @php
                        $isPrivate = ! is_null($kelas->private_package_id);
                        $jadwalUrl = route('admin.jadwal.index', ['class_id' => $kelas->id]);
                        $isOnline  = $kelas->delivery_mode === 'Online';
                        $isHomeVisit = $kelas->delivery_mode === 'Home Visit';
                    @endphp
                    <tr>
                        <td>
                            <div class="name-cell">
                                <div class="avatar-sm">
                                    {{ strtoupper(substr($kelas->class_name, 0, 1)) }}
                                </div>
                                <div>
                                    <div class="cand-name">{{ $kelas->class_name }}</div>

                                    {{-- Jadwal: teks biasa, tanpa background --}}
                                    <div class="cand-sub">
                                        @if ($kelas->schedules->count())
                                            {{ $kelas->schedules->map(fn ($s) => $s->day . ' ' . substr($s->start_time, 0, 5) . ' - ' . substr($s->end_time, 0, 5))->implode(', ') }}
                                        @else
                                            Belum ada jadwal
                                        @endif
                                    </div>

                                    @if ($isOnline)
                                        <div class="cand-sub" style="color: {{ $kelas->zoom_link ? '#16a34a' : '#dc2626' }};">
                                            {{ $kelas->zoom_link ? 'Zoom ✓' : 'Belum ada link kelas' }}
                                        </div>
                                    @elseif ($isHomeVisit)
                                        {{-- Home Visit: guru ke rumah murid, tidak memakai ruangan --}}
                                        <div class="cand-sub" style="color:#2563eb;">Home Visit (guru ke rumah)</div>
                                    @elseif (isset($roomMissing[$kelas->id]))
                                        {{-- Kelas offline yang ruangannya belum diisi (private dari convert); isi lewat Ubah Jadwal --}}
                                        <div class="cand-sub" style="color:#dc2626;">Ruangan belum diisi</div>
                                    @endif
                                </div>
                            </div>
                        </td>

                        <td>
                            @if ($kelas->teacher)
                                {{ $kelas->teacher->name }}
                            @else
                                <span style="color:#dc2626;font-weight:600;">Belum ada guru</span>
                            @endif
                        </td>

                        <td style="text-align: center; vertical-align: middle;">
                            @php
                                $mp    = $meetingProgress[$kelas->id] ?? null;
                                $done  = (int) ($mp->done ?? 0);
                                $total = (int) ($kelas->programPackage?->total_meetings ?? $kelas->privatePackage?->total_meetings ?? 0);
                                $pct   = $total > 0 ? min(100, (int) round($done / $total * 100)) : 0;
                            @endphp

                            <div class="meet-label">
                                <strong>{{ $done }}</strong>@if ($total > 0)<span>/{{ $total }}</span>@endif
                                <span>pertemuan</span>
                            </div>
                        </td>

                        <td style="text-align: center; vertical-align: middle;">
                            @php $cc = $cancelledCounts[$kelas->id] ?? null; @endphp
                            @if ($cc && (int) $cc->total > 0)
                                <strong style="color:#dc2626;"
                                        title="Terakhir: {{ \Carbon\Carbon::parse($cc->last_date)->format('d M Y') }}">
                                    {{ (int) $cc->total }}
                                </strong>
                            @else
                                <span style="color:#aaa;">-</span>
                            @endif
                        </td>

                        <td style="text-align: center; vertical-align: middle;">
                            @php $full = $kelas->students_count >= $kelas->capacity; @endphp
                            <span class="{{ $full ? 'capacity-full' : 'capacity-ok' }}">
                                {{ $kelas->students_count }}/{{ $kelas->capacity }}
                            </span>
                        </td>

                        <td style="text-align: center; vertical-align: middle;">
                            <span class="badge {{ $statusBadge[$kelas->status] ?? '' }}">
                                <span class="badge-dot"></span>
                                {{ $kelas->status }}
                            </span>
                        </td>

                        <td style="text-align: center; vertical-align: middle;">
                            <div class="row-actions">
                                {{-- 1. Edit kelas (sudah termasuk tambah murid) --}}
                                <a href="{{ route('admin.kelas.edit', $kelas->id) }}" class="icon-btn" title="Edit Kelas &amp; Siswa">
                                    <i class="fa-regular fa-pen-to-square"></i>
                                </a>

                                {{-- 2. Ubah jadwal pertemuan --}}
                                <a href="{{ route('admin.kelas.ubah-jadwal', $kelas->id) }}" class="icon-btn" title="Ubah Jadwal">
                                    <i class="fa-solid fa-clock"></i>
                                </a>

                                {{-- 3. Lihat di halaman Jadwal --}}
                                <a href="{{ $jadwalUrl }}" class="icon-btn" title="Lihat Jadwal">
                                    <i class="fa-solid fa-calendar-days"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" style="text-align:center;padding:50px;color:#888;">
                            Belum ada data kelas.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <div class="table-footer">
            <span class="table-footer-info">
                Menampilkan
                <strong>{{ $classes->firstItem() ?? 0 }}</strong>
                -
                <strong>{{ $classes->lastItem() ?? 0 }}</strong>
                dari
                <strong>{{ $classes->total() }}</strong>
                kelas
            </span>

            <div class="table-footer-pagination">
                @if ($classes->hasPages())
                    @php
                        $current = $classes->currentPage();
                        $last = $classes->lastPage();
                        $onEachSide = 1;
                    @endphp

                    <nav class="pagination-nav" aria-label="Pagination">
                        <ul class="pagination-list">
                            @if ($classes->onFirstPage())
                                <li class="page-item disabled"><span class="page-btn"><i class="fa-solid fa-chevron-left"></i></span></li>
                            @else
                                <li class="page-item"><a class="page-btn" href="{{ $classes->previousPageUrl() }}" rel="prev"><i class="fa-solid fa-chevron-left"></i></a></li>
                            @endif

                            @for ($page = 1; $page <= $last; $page++)
                                @php
                                    $isEdge = $page == 1 || $page == $last;
                                    $isNearCurrent = abs($page - $current) <= $onEachSide;
                                @endphp

                                @if ($isEdge || $isNearCurrent)
                                    @if ($page == $current)
                                        <li class="page-item active"><span class="page-btn current">{{ $page }}</span></li>
                                    @else
                                        <li class="page-item"><a class="page-btn" href="{{ $classes->url($page) }}">{{ $page }}</a></li>
                                    @endif
                                @elseif ($page == 2 && $current - $onEachSide > 2)
                                    <li class="page-item disabled"><span class="page-btn dots">...</span></li>
                                @elseif ($page == $last - 1 && $current + $onEachSide < $last - 1)
                                    <li class="page-item disabled"><span class="page-btn dots">...</span></li>
                                @endif
                            @endfor

                            @if ($classes->hasMorePages())
                                <li class="page-item"><a class="page-btn" href="{{ $classes->nextPageUrl() }}" rel="next"><i class="fa-solid fa-chevron-right"></i></a></li>
                            @else
                                <li class="page-item disabled"><span class="page-btn"><i class="fa-solid fa-chevron-right"></i></span></li>
                            @endif
                        </ul>
                    </nav>
                @endif
            </div>
        </div>
    </div>

@endsection

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/flatpickr/4.6.13/flatpickr.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/flatpickr/4.6.13/l10n/id.js"></script>
<script>
    /* ============================================================
       FILTER: rentang tanggal (2 bulan, pilih awal lalu akhir)
    ============================================================ */
    (function () {
        const form = document.getElementById('filterForm');
        const from = document.getElementById('dateFrom');
        const to   = document.getElementById('dateTo');

        const fp = flatpickr('#dateRange', {
            mode: 'range',
            locale: 'id',
            showMonths: 2,
            monthSelectorType: 'static',
            dateFormat: 'Y-m-d',
            altInput: true,
            altFormat: 'j M Y',
            altInputClass: 'select-chip',
            defaultDate: [from.value, to.value].filter(Boolean),
            onChange: function (dates, _str, inst) {
                if (dates.length === 2) {
                    from.value = inst.formatDate(dates[0], 'Y-m-d');
                    to.value   = inst.formatDate(dates[1], 'Y-m-d');
                    form.submit();
                } else if (dates.length === 0 && (from.value || to.value)) {
                    from.value = '';
                    to.value   = '';
                    form.submit();
                }
            },
        });

        const reset = document.getElementById('dateReset');
        if (reset) reset.addEventListener('click', function () { fp.clear(); });
    })();


    /* ============================================================
       FILTER: pencarian otomatis
    ============================================================ */
    (function () {
        const searchInput = document.getElementById('searchInput');
        const filterForm = document.getElementById('filterForm');
        let debounceTimer;

        searchInput.addEventListener('input', function () {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(function () { filterForm.submit(); }, 600);
        });

        searchInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                clearTimeout(debounceTimer);
                filterForm.submit();
            }
        });
    })();
</script>
@endpush