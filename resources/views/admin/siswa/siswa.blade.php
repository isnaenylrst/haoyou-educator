@extends('admin.app')

@section('title', 'Siswa | Akademik')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/index.css') }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/flatpickr/4.6.13/flatpickr.min.css">
    <style>
        a.stat-card { display:block; text-decoration:none; color:inherit; cursor:pointer; transition:transform .12s, box-shadow .12s; }
        a.stat-card:hover {transform:translateY(-2px); box-shadow:0 6px 16px rgba(0,0,0,.08); }
        a.stat-card.is-active {transform: translateY(-2px) scale(1.03); outline-offset:-2px; }
        .date-range-chip { display:flex; align-items:center; gap:6px; flex-shrink:0; }
        .date-range-chip > i.fa-calendar { color:#888; }
        .date-range-chip .select-chip { width:210px; min-width:0; cursor:pointer; }
        .flatpickr-calendar { font-family:inherit; }
        .fu-cell { cursor:pointer; }
        .fu-date { font-size:12px; color:#6b7280; margin-top:2px; }

        /* Ikon kolom Aksi: selalu 1 baris, tepat di tengah sejajar tulisan "Aksi" (kolom melebar mengikuti jumlah ikon) */
        .row-actions { display:flex; align-items:center; justify-content:center; flex-wrap:nowrap; gap:6px;
                       width:max-content; margin:0 auto; }
        .import-report { margin:0 0 16px; padding:14px 16px; border-radius:12px; border:1px solid #e5e7eb; background:#fff; }
        .import-report.ok  { border-color:#bbf7d0; background:#f0fdf4; }
        .import-report.err { border-color:#fecaca; background:#fef2f2; }
        .import-report h4 { margin:0 0 6px; font-size:15px; }
        .import-report ul.sum { margin:0; padding-left:18px; font-size:13px; color:#374151; }
        .import-errors { margin-top:10px; max-height:240px; overflow:auto; border-top:1px dashed #e5e7eb; padding-top:8px; font-size:13px; }
        .import-errors div { padding:3px 0; }
        .import-errors b { color:#b91c1c; }        
    </style>
@endpush

@section('content')

    <div class="dashboard-header">
        <div>
            <div class="eyebrow">AKADEMIK</div>
            <h1>Siswa</h1>
            <p>
                Kelola data siswa aktif, kelas, dan jadwal pembelajaran dengan mudah dan terorganisir.
            </p>
        </div>

        <div class="dashboard-header-actions">
            <a href="{{ route('admin.siswa.import.template') }}" class="btn btn-secondary" title="Unduh template kosong (dengan dropdown)">
                <i class="fa-solid fa-file-arrow-down"></i>
                Template
            </a>

            <a href="{{ route('admin.siswa.export', request()->only('status')) }}" class="btn btn-secondary" title="Export data siswa ke Excel">
                <i class="fa-solid fa-file-export"></i>
                Export
            </a>

            <button type="button" class="btn btn-primary" onclick="openImportModal()">
                <i class="fa-solid fa-file-import"></i>
                Import
            </button>
        </div>
    </div>

    @if (session('success'))
        <div class="sd-alert ok">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="sd-alert err">{{ session('error') }}</div>
    @endif

    {{-- ========================= STATISTIK ========================= --}}
    @php
        // Klik kartu = filter; klik lagi pada kartu yang sama = lepas filter
        $cardUrl = fn (array $params) => route('admin.siswa', array_filter(
            array_merge(request()->only('search', 'program', 'dari', 'sampai'), $params),
            fn ($v) => $v !== null && $v !== ''
        ));
        $isBaru = request()->boolean('baru');
    @endphp

    @if ($errors->has('file') || $errors->has('mode'))
        <div class="import-report err">
            <h4>Impor tidak dijalankan</h4>
            <div>{{ $errors->first('file') ?: $errors->first('mode') }}</div>
        </div>
    @endif

    @if ($r = session('import_report'))
        @php $isCheck = ($r['mode'] ?? '') === 'check'; @endphp
        <div class="import-report {{ ! empty($r['fatal']) || ($r['error_count'] ?? 0) > 0 ? 'err' : 'ok' }}">
            @if (! empty($r['fatal']))
                <h4>File tidak bisa diproses</h4>
                <div>{{ $r['fatal'] }}</div>
            @else
                <h4>{{ $isCheck ? 'Hasil pemeriksaan (belum ada data yang disimpan)' : 'Impor selesai' }}</h4>
                <ul class="sum">
                    <li>Baris dibaca: <b>{{ $r['total'] }}</b></li>
                    <li>{{ $isCheck ? 'Akan ditambahkan' : 'Ditambahkan' }}: <b>{{ $r['new_enrollments'] }}</b> enrollment
                        ({{ $r['new_students'] }} siswa baru)</li>
                    <li>{{ $isCheck ? 'Akan diperbarui' : 'Diperbarui' }}: <b>{{ $r['updated_enrollments'] ?? 0 }}</b> enrollment,
                        <b>{{ $r['updated_students'] ?? 0 }}</b> data siswa</li>
                    <li>Tidak berubah / baris kembar di file: <b>{{ $r['skipped'] }}</b></li>
                    <li>Error: <b>{{ $r['error_count'] }}</b>{{ $r['error_count'] > 0 ? ' (baris ini tidak diimpor, perbaiki lalu unggah ulang file yang sama)' : '' }}</li>
                </ul>

                @if (! empty($r['errors']))
                    <div class="import-errors">
                        @foreach ($r['errors'] as $err)
                            <div><b>Baris {{ $err['row'] }}</b>{{ $err['username'] ? ' (' . $err['username'] . ')' : '' }}: {{ $err['message'] }}</div>
                        @endforeach
                        @if ($r['error_count'] > count($r['errors']))
                            <div>... dan {{ $r['error_count'] - count($r['errors']) }} error lainnya.</div>
                        @endif
                    </div>
                @endif
            @endif
        </div>
    @endif    

    <div class="stat-row">
        <a class="stat-card c-green {{ request('status') === 'Active' ? 'is-active' : '' }}"
           href="{{ $cardUrl(request('status') === 'Active' ? [] : ['status' => 'Active']) }}">
            <div class="stat-top">
                <span class="stat-label">Siswa Aktif</span>
                <i class="fa-solid fa-users stat-icon"></i>
            </div>
            <div class="stat-value">{{ $stats['aktif'] }}</div>
            <div class="stat-note">Masih mengikuti kelas</div>
        </a>

        <a class="stat-card c-yellow {{ request('status') === 'Inactive' ? 'is-active' : '' }}"
           href="{{ $cardUrl(request('status') === 'Inactive' ? [] : ['status' => 'Inactive']) }}">
            <div class="stat-top">
                <span class="stat-label">Siswa Cuti</span>
                <i class="fa-solid fa-pause stat-icon"></i>
            </div>
            <div class="stat-value">{{ $stats['cuti'] }}</div>
            <div class="stat-note">Kelas selesai, belum melewati 30 hari</div>
        </a>

        <a class="stat-card c-blue {{ request('status') === 'Graduated' ? 'is-active' : '' }}"
           href="{{ $cardUrl(request('status') === 'Graduated' ? [] : ['status' => 'Graduated']) }}">
            <div class="stat-top">
                <span class="stat-label">Siswa Lulus</span>
                <i class="fa-solid fa-user-graduate stat-icon"></i>
            </div>
            <div class="stat-value">{{ $stats['lulus'] }}</div>
            <div class="stat-note">lewat 30 hari setelah kelas terakhir</div>
        </a>

        <a class="stat-card c-red {{ $isBaru ? 'is-active' : '' }}"
           href="{{ $cardUrl($isBaru ? [] : ['baru' => 1]) }}">
            <div class="stat-top">
                <span class="stat-label">Siswa Baru</span>
                <i class="fa-solid fa-user-plus stat-icon"></i>
            </div>
            <div class="stat-value">{{ $stats['baru'] }}</div>
            <div class="stat-note">Bergabung {{ $rangeLabel }}</div>
        </a>
    </div>

    {{-- ========================= FILTER ========================= --}}
    <form method="GET" action="{{ route('admin.siswa') }}" id="filterForm">
        <div class="toolbar">
            <div class="toolbar-search">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input
                    type="text"
                    id="searchInput"
                    name="search"
                    value="{{ request('search') }}"
                    placeholder="Cari nama, telepon, sekolah...">
            </div>

            <select name="status" class="select-chip" onchange="this.form.submit()">
                <option value="">Semua Status</option>
                <option value="Active" {{ request('status') == 'Active' ? 'selected' : '' }}>Aktif</option>
                <option value="Inactive" {{ request('status') == 'Inactive' ? 'selected' : '' }}>Cuti</option>
                <option value="Graduated" {{ request('status') == 'Graduated' ? 'selected' : '' }}>Lulus</option>
            </select>

            <select name="program" class="select-chip" onchange="this.form.submit()">
                <option value="">Semua Program</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" {{ (string) request('program') === (string) $category->id ? 'selected' : '' }}>
                        {{ $category->category_name }}
                    </option>
                @endforeach
                <option value="private" {{ request('program') === 'private' ? 'selected' : '' }}>Private</option>
            </select>

            <div class="date-range-chip">
                <i class="fa-regular fa-calendar"></i>
                <input type="text" id="dateRange" class="select-chip"
                       placeholder="Bergabung: {{ $rangeLabel }}" autocomplete="off"
                       title="Tanggal bergabung. Hapus isinya untuk kembali ke bulan ini.">
                <input type="hidden" name="dari" id="dateFrom" value="{{ request('dari') }}">
                <input type="hidden" name="sampai" id="dateTo" value="{{ request('sampai') }}">
            </div>

            @if (request()->boolean('baru'))
                <input type="hidden" name="baru" value="1">
            @endif
        </div>
    </form>

    {{-- ========================= TABLE ========================= --}}
    <div class="card">
        {{-- Tabel bisa digeser ke samping kalau lebih lebar dari layar (kolom Aksi tidak lagi terpotong) --}}
        <div style="overflow-x:auto;-webkit-overflow-scrolling:touch;">
        <table style="min-width:1180px;">
            <thead>
                <tr>
                    <th width="48" style="text-align: center;">No</th>
                    <th>Siswa</th>
                    <th style="text-align: center;">Program</th>
                    <th style="text-align: center;">Hadir</th>
                    <th style="text-align: center;">Tidak Hadir</th>
                    <th style="text-align: center;">Status</th>
                    <th style="text-align: center;">Poin</th>
                    <th style="text-align: center;">Follow Up</th>
                    <th style="text-align: center;">Catatan</th>
                    <th width="170" style="text-align: center;">Aksi</th>
                </tr>
            </thead>

            <tbody>
                @forelse ($students as $student)
                    @php
                        $activeEnrollment = $student->activeEnrollment;
                        $isPrivate = $activeEnrollment?->private_package_id;
                        $isWaitingClass = $activeEnrollment?->status === 'Waiting Class';

                        $kelasAktifLabel = $isPrivate
                            ? ($activeEnrollment->privatePackage->package_name ?? 'Private')
                            : ($activeEnrollment?->class->class_name ?? ($isWaitingClass ? ' ' : '-'));

                        $programLabel = $isPrivate
                            ? 'Private'
                            : ($activeEnrollment?->class?->programPackage?->program?->program_name
                                ?? $activeEnrollment?->programPackage?->program?->program_name
                                ?? '-');

                        // Kategori program yang diikuti (mis. Maochong); Private tetap "Private"
                        $categoryLabel = $isPrivate
                            ? 'Private'
                            : ($student->currentLevel?->category?->category_name ?? $programLabel);

                        $programBadgeClass = match ($programLabel) {
                            'HSK' => 'badge-warning',
                            'Daily Activity' => 'badge-cold',
                            'Private' => 'badge-completed',
                            default => 'badge-program-other',
                        };

                        // Program baru (di luar HSK/Daily Activity/Private, mis. Bisnis) tidak punya kelas warna di CSS,
                        // jadi diberi gaya netral inline supaya badge tetap terlihat.
                        $programBadgeStyle = $programBadgeClass === 'badge-program-other'
                            ? 'background:#eef2ff;color:#3730a3;border:1px solid #c7d2fe;'
                            : '';

                        // Satu baris per program yang sedang diikuti (siswa bisa mengikuti lebih dari satu program).
                        // Poin, follow up, catatan, dan aksi tetap satu per siswa.
                        // Tinggi tiap baris program sama di kolom Siswa, Program, Hadir, dan Tidak Hadir supaya sejajar
                        $lineStyle  = 'height:48px;display:flex;align-items:center;justify-content:center;gap:4px;';
                        $lineBorder = 'border-top:1px dashed #e5e7eb;';

                        $lines = $student->activeEnrollments->map(function ($e) use ($student, $attendedMap, $absentMap, $activeEnrollment) {
                            $priv = (bool) $e->private_package_id;
                            $pkg  = $priv ? $e->privatePackage : ($e->class?->programPackage ?? $e->programPackage);

                            $programName = $priv ? 'Private' : ($pkg?->program?->program_name ?? '-');
                            $category    = $priv
                                ? 'Private'
                                : ($pkg?->category?->category_name
                                    // Paket Daily Activity tidak punya kategori sendiri: pakai kategori level siswa untuk semua barisnya
                                    ?? ($programName === 'Daily Activity' ? $student->currentLevel?->category?->category_name : null)
                                    ?? $programName);

                            $badge = match ($programName) {
                                'HSK' => 'badge-warning',
                                'Daily Activity' => 'badge-cold',
                                'Private' => 'badge-completed',
                                default => 'badge-program-other',
                            };

                            $classId = $e->class_id;

                            return [
                                'id'       => $e->id,
                                'enrollment' => $e,
                                'outstanding' => (bool) $e->has_outstanding,
                                'waiting'  => $e->status === 'Waiting Class',
                                'kelas'    => $priv ? ($e->privatePackage->package_name ?? 'Private') : ($e->class?->class_name ?? '-'),
                                'category' => $category,
                                'badge'    => $badge,
                                'style'    => $badge === 'badge-program-other' ? 'background:#eef2ff;color:#3730a3;border:1px solid #c7d2fe;' : '',
                                'class_id' => $classId,
                                'attended' => $classId ? (int) ($attendedMap[$student->id][$classId] ?? 0) : 0,
                                'absent'   => ($classId && isset($absentMap)) ? (int) ($absentMap[$student->id][$classId] ?? 0) : null,
                                'total'    => (int) (
                                    $e->class?->programPackage?->total_meetings
                                    ?? $e->programPackage?->total_meetings
                                    ?? $e->privatePackage?->total_meetings
                                    ?? 0
                                ),
                            ];
                        })->values();
                    @endphp
                    <tr>
                        <td style="text-align: center; vertical-align: middle; color:#6b7280;">
                            {{ $students->firstItem() + $loop->index }}
                        </td>

                        <td>
                            <div class="name-cell">
                                <div style="min-width:0;max-width:230px;">
                                    @forelse ($lines as $line)
                                        {{-- Satu baris per program; baris pertama memuat nama siswa --}}
                                        <div style="height:48px;display:flex;flex-direction:column;justify-content:center;min-width:0;{{ $loop->index > 0 ? $lineBorder : '' }}">
                                            @if ($loop->first)
                                                <div class="cand-name" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="{{ $student->name }}">{{ $student->name }}</div>
                                            @endif
                                            <div class="cand-sub" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"
                                                 title="{{ $line['waiting'] ? 'Menunggu Kelas' : $line['kelas'] }}">
                                                @if ($line['waiting'])
                                                    <span style="color:#dc2626;font-weight:600;">Menunggu Kelas</span>
                                                @else
                                                    {{ $line['kelas'] }}
                                                @endif
                                            </div>
                                        </div>
                                    @empty
                                        <div class="cand-name">{{ $student->name }}</div>
                                        <div class="cand-sub">-</div>
                                    @endforelse
                                </div>
                            </div>
                        </td>

                        <td style="text-align: center; vertical-align: middle;">
                            @forelse ($lines as $line)
                                <div style="{{ $lineStyle }}{{ $loop->index > 0 ? $lineBorder : '' }}">
                                    @if ($line['category'] && $line['category'] !== '-')
                                        <span class="badge {{ $line['badge'] }}" @if ($line['style']) style="{{ $line['style'] }}" @endif>{{ $line['category'] }}</span>
                                    @else
                                        -
                                    @endif
                                </div>
                            @empty
                                @php
                                    // Tidak ada program aktif: tampilkan program terakhir (abu-abu) sebagai riwayat
                                    $last = $student->lastEnrollment;
                                    $lastPriv = (bool) ($last?->private_package_id);
                                    $lastPkg  = $lastPriv ? $last?->privatePackage : ($last?->class?->programPackage ?? $last?->programPackage);
                                    $lastName = $lastPriv ? 'Private' : ($lastPkg?->program?->program_name ?? null);
                                    $lastLabel = $lastPriv
                                        ? 'Private'
                                        : ($lastPkg?->category?->category_name ?? $lastName);
                                @endphp
                                @if ($lastLabel)
                                    <span class="badge" style="background:#f3f4f6;color:#6b7280;border:1px solid #e5e7eb;"
                                          title="Program terakhir (sudah tidak aktif)">{{ $lastLabel }}</span>
                                    <div class="cand-sub" style="margin-top:2px;">selesai</div>
                                @else
                                    -
                                @endif
                            @endforelse
                        </td>

                        {{-- Hadir (satu baris per program) --}}
                        <td style="text-align: center; vertical-align: middle;">
                            @forelse ($lines as $line)
                                <div style="{{ $lineStyle }}{{ $loop->index > 0 ? $lineBorder : '' }}">
                                    @if ($line['class_id'])
                                        <div class="meet-label">
                                            <strong>{{ $line['attended'] }}</strong>@if ($line['total'] > 0)<span>/{{ $line['total'] }}</span>@endif
                                            <span>(hadir)</span>
                                        </div>
                                    @else
                                        <span class="cand-sub">-</span>
                                    @endif
                                </div>
                            @empty
                                <span class="cand-sub">-</span>
                            @endforelse
                        </td>

                        {{-- Tidak Hadir (satu baris per program) --}}
                        <td style="text-align: center; vertical-align: middle;">
                            @forelse ($lines as $line)
                                <div style="{{ $lineStyle }}{{ $loop->index > 0 ? $lineBorder : '' }}">
                                    @if ($line['class_id'] && $line['absent'] !== null)
                                        <div class="meet-label absent">
                                            <strong>{{ $line['absent'] }}</strong>@if ($line['total'] > 0)<span>/{{ $line['total'] }}</span>@endif
                                            <span>(tidak hadir)</span>
                                        </div>
                                    @else
                                        <span class="cand-sub">-</span>
                                    @endif
                                </div>
                            @empty
                                <span class="cand-sub">-</span>
                            @endforelse
                        </td>

                        {{-- Status (satu baris per program) --}}
                        <td style="text-align: center; vertical-align: middle;">
                            @forelse ($lines as $line)
                                @php
                                    $e   = $line['enrollment'];
                                    $end = $e->class?->end_date ? \Illuminate\Support\Carbon::parse($e->class->end_date) : null;
                                    $done = $e->status === 'Completed' || in_array($e->class?->status, ['Completed', 'Closed'], true);

                                    // Status manual siswa (Cuti/Lulus) tetap diutamakan; selebihnya mengikuti kelas program ini
                                    [$statusLabel, $statusClass] = match (true) {
                                        $student->status === 'Graduated' => ['Lulus', 'badge-cold'],
                                        $student->status === 'Inactive'  => ['Cuti', 'badge-hot'],
                                        $done && $end && $end->lt(today()->subDays(30)) => ['Lulus', 'badge-cold'],
                                        $done   => ['Cuti', 'badge-hot'],
                                        default => ['Aktif', 'badge-completed'],
                                    };
                                @endphp
                                <div style="{{ $lineStyle }}{{ $loop->index > 0 ? $lineBorder : '' }}">
                                    <span class="badge {{ $statusClass }}"><span class="badge-dot"></span>{{ $statusLabel }}</span>
                                </div>
                            @empty
                                @php
                                    // Tidak ada program aktif: status mengikuti status siswa, lalu program terakhirnya
                                    $lastEnr = $student->lastEnrollment;
                                    $lastEnd = $lastEnr?->class?->end_date ? \Illuminate\Support\Carbon::parse($lastEnr->class->end_date) : null;
                                    $idle = match (true) {
                                        $student->status === 'Graduated' => ['Lulus', 'badge-cold'],
                                        $student->status === 'Inactive'  => ['Cuti', 'badge-hot'],
                                        ! $lastEnr                       => null,
                                        $lastEnd && $lastEnd->lt(today()->subDays(30)) => ['Lulus', 'badge-cold'],
                                        default                          => ['Cuti', 'badge-hot'],
                                    };
                                @endphp
                                @if ($idle)
                                    <span class="badge {{ $idle[1] }}"><span class="badge-dot"></span>{{ $idle[0] }}</span>
                                @else
                                    <span class="cand-sub">-</span>
                                @endif
                            @endforelse
                        </td>

                        <td style="text-align: center; vertical-align: middle;">{{ $student->points }}</td>

                        {{-- Follow Up (satu per siswa) --}}
                        <td style="text-align: center; vertical-align: middle;">
                            @if ($student->enrollments->isNotEmpty())
                                @php
                                    // Follow up terbaru dari program mana pun milik siswa
                                    $fu = $student->enrollments->map(fn ($e) => $followUps[$e->id] ?? null)->filter()->sortByDesc('id')->first();

                                    // Untuk template WhatsApp: kelas yang aktif, atau program terakhir kalau cuti/lulus
                                    $fuSources = $student->activeEnrollments->isNotEmpty()
                                        ? $student->activeEnrollments
                                        : collect([$student->lastEnrollment])->filter();

                                    $fuProgram = $fuSources->map(fn ($e) => $e->class?->class_name
                                            ?? $e->programPackage?->program?->program_name
                                            ?? $e->privatePackage?->package_name)
                                        ->filter()->unique()->implode(' dan ');

                                    $fuEnd = $fuSources->map(fn ($e) => $e->class?->end_date)->filter()->max();
                                @endphp
                                <div class="fu-cell" style="{{ $lineStyle }}flex-direction:column;gap:0;cursor:pointer;"
                                     data-url="{{ route('admin.siswa.followup', $student) }}"
                                     data-name="{{ $student->name }}"
                                     data-status="{{ $fu?->status }}"
                                     data-program="{{ $fuProgram }}"
                                     data-end-date="{{ $fuEnd ? \Illuminate\Support\Carbon::parse($fuEnd)->translatedFormat('d M Y') : '' }}"
                                     data-phone="{{ $student->user?->phone ?? $student->candidateStudent?->phone }}"
                                     data-parent-phone="{{ $student->candidateStudent?->parent_phone }}"
                                     onclick="openFollowUpModal(this)" title="Follow up {{ $student->name }}">
                                    @if ($fu)
                                        <span class="badge {{ $followUpStatusColors[$fu->status] ?? 'badge-pending' }}">{{ $fu->status }}</span>
                                        <div class="fu-date">{{ $fu->followed_up_at->translatedFormat('d M Y') }}</div>
                                    @else
                                        <span class="note-empty"><i class="fa-solid fa-plus"></i> Tambah</span>
                                    @endif
                                </div>
                            @endif
                        </td>

                        {{-- Catatan Admin (satu per siswa) --}}
                        <td style="vertical-align: middle;">
                            @php
                                // Gabungkan catatan siswa dengan catatan lama per program supaya tidak ada yang hilang
                                $adminNote = collect([$student->admin_note])
                                    ->concat($student->enrollments->pluck('admin_note'))
                                    ->map(fn ($n) => trim($n ?? ''))
                                    ->filter()->unique()->implode("\n");
                            @endphp
                            <div class="note-cell {{ $adminNote !== '' ? 'has-note' : '' }}"
                                 style="{{ $lineStyle }}cursor:pointer;"
                                 data-url="{{ route('admin.siswa.note', $student) }}"
                                 data-name="{{ $student->name }}"
                                 data-note="{{ $adminNote }}"
                                 onclick="openNoteModal(this)" title="{{ $adminNote ?: 'Tulis catatan' }}">
                                @if ($adminNote !== '')
                                    <span style="max-width:160px;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;">{{ $adminNote }}</span>
                                @else
                                    <span class="note-empty"><i class="fa-solid fa-plus"></i> Tambah</span>
                                @endif
                            </div>
                        </td>

                        {{-- Aksi (satu set tombol per program) --}}
                        <td style="text-align: center; vertical-align: middle;">
                            @forelse ($lines as $line)
                                @php
                                    $canReplace = $student->status === 'Active' && ! $line['waiting']
                                        && in_array($line['enrollment']->class?->status, ['Open', 'Running'], true);
                                    $q = [$student, 'enrollment' => $line['id']];
                                @endphp
                                <div class="row-actions" style="{{ $lineStyle }}{{ $loop->index > 0 ? $lineBorder : '' }}">
                                    <a class="icon-btn hv hv-edit" title="Detail & Edit" href="{{ route('admin.siswa.detail', $student) }}">
                                        <i class="fa-regular fa-pen-to-square"></i>
                                    </a>

                                    @if ($canReplace)
                                        <a class="icon-btn hv hv-replace" title="Tambah Kelas Pengganti" href="{{ route('admin.siswa.replacement', $q) }}">
                                            <i class="fa-solid fa-calendar-plus"></i>
                                        </a>
                                    @else
                                        <button type="button" class="icon-btn is-disabled" disabled title="Kelas pengganti tidak tersedia">
                                            <i class="fa-solid fa-calendar-plus"></i>
                                        </button>
                                    @endif

                                    @if ($line['waiting'])
                                        <button type="button" class="icon-btn hv hv-assign" title="Assign Kelas"
                                                onclick="openAssignClassModal({{ $line['id'] }})">
                                            <i class="fa-solid fa-chalkboard-user"></i>
                                        </button>
                                    @elseif ($line['outstanding'])
                                        {{-- Pembayaran hanya lewat menu Pembayaran --}}
                                        <button type="button" class="icon-btn is-disabled" disabled
                                                title="Masih ada tagihan. Selesaikan pembayaran di menu Pembayaran dulu.">
                                            <i class="fa-solid fa-forward"></i>
                                        </button>
                                    @else
                                        <a class="icon-btn hv hv-next" title="Lanjut Program Berikutnya"
                                           href="{{ route('admin.siswa.continue.program', $q) }}">
                                            <i class="fa-solid fa-forward"></i>
                                        </a>
                                    @endif

                                    @if ($canReplace)
                                        <a class="icon-btn hv hv-add" title="Tambah Program"
                                           href="{{ route('admin.siswa.continue.program', $q + ['tambah' => 1]) }}">
                                            <i class="fa-solid fa-layer-group"></i>
                                        </a>
                                    @else
                                        <button type="button" class="icon-btn is-disabled" disabled title="Tambah program tidak tersedia">
                                            <i class="fa-solid fa-layer-group"></i>
                                        </button>
                                    @endif
                                    @if ($loop->first)
                                        <form method="POST" action="{{ route('admin.siswa.destroy', $student) }}" style="margin:0;"
                                              data-confirm="Hapus siswa {{ $student->name }}? Pembayaran, absensi, progress report, enrollment, dan akun loginnya akan ikut terhapus permanen dari sistem."
                                              onsubmit="return confirm(this.dataset.confirm)">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="icon-btn hv" title="Hapus Siswa" style="color:#dc2626;">
                                                <i class="fa-regular fa-trash-can"></i>
                                            </button>
                                        </form>
                                    @else
                                        {{-- penyeimbang supaya ikon antar baris tetap sejajar --}}
                                        <span class="icon-btn" style="visibility:hidden;" aria-hidden="true"></span>
                                    @endif
                                </div>
                            @empty
                                <div class="row-actions">
                                    <a class="icon-btn hv hv-edit" title="Detail & Edit" href="{{ route('admin.siswa.detail', $student) }}">
                                        <i class="fa-regular fa-pen-to-square"></i>
                                    </a>
                                    <a class="icon-btn hv hv-next" title="Lanjut Program Berikutnya" href="{{ route('admin.siswa.continue.program', $student) }}">
                                        <i class="fa-solid fa-forward"></i>
                                    </a>
                                    <form method="POST" action="{{ route('admin.siswa.destroy', $student) }}" style="margin:0;"
                                          data-confirm="Hapus siswa {{ $student->name }}? Pembayaran, absensi, progress report, enrollment, dan akun loginnya akan ikut terhapus permanen dari sistem."
                                          onsubmit="return confirm(this.dataset.confirm)">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="icon-btn hv" title="Hapus Siswa" style="color:#dc2626;">
                                            <i class="fa-regular fa-trash-can"></i>
                                        </button>
                                    </form>
                                </div>
                            @endforelse
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" style="text-align:center;padding:50px;color:#888;">
                            Belum ada data siswa.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        </div>

        <div class="table-footer">
            <span class="table-footer-info">
                Menampilkan
                <strong>{{ $students->firstItem() ?? 0 }}</strong>
                -
                <strong>{{ $students->lastItem() ?? 0 }}</strong>
                dari
                <strong>{{ $students->total() }}</strong>
                siswa
            </span>

            <div class="table-footer-pagination">
                @if ($students->hasPages())
                    @php
                        $current = $students->currentPage();
                        $last = $students->lastPage();
                        $onEachSide = 1;
                    @endphp

                    <nav class="pagination-nav" aria-label="Pagination">
                        <ul class="pagination-list">
                            @if ($students->onFirstPage())
                                <li class="page-item disabled"><span class="page-btn"><i class="fa-solid fa-chevron-left"></i></span></li>
                            @else
                                <li class="page-item"><a class="page-btn" href="{{ $students->previousPageUrl() }}" rel="prev"><i class="fa-solid fa-chevron-left"></i></a></li>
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
                                        <li class="page-item"><a class="page-btn" href="{{ $students->url($page) }}">{{ $page }}</a></li>
                                    @endif
                                @elseif ($page == 2 && $current - $onEachSide > 2)
                                    <li class="page-item disabled"><span class="page-btn dots">...</span></li>
                                @elseif ($page == $last - 1 && $current + $onEachSide < $last - 1)
                                    <li class="page-item disabled"><span class="page-btn dots">...</span></li>
                                @endif
                            @endfor

                            @if ($students->hasMorePages())
                                <li class="page-item"><a class="page-btn" href="{{ $students->nextPageUrl() }}" rel="next"><i class="fa-solid fa-chevron-right"></i></a></li>
                            @else
                                <li class="page-item disabled"><span class="page-btn"><i class="fa-solid fa-chevron-right"></i></span></li>
                            @endif
                        </ul>
                    </nav>
                @endif
            </div>
        </div>
    </div>

    {{-- ========================= MODAL ASSIGN KELAS ========================= --}}
    <div class="modal-overlay" id="assignClassModalOverlay">
        <div class="modal">
            <form id="assignClassForm" method="POST">
                @csrf
                @method('PATCH')

                <div class="modal-head">
                    <div>
                        <div class="modal-title">Assign Kelas</div>
                        <div class="modal-sub">Pilih kelas untuk siswa yang masih menunggu.</div>
                    </div>
                    <button type="button" class="modal-close" onclick="closeAssignClassModal()" aria-label="Tutup">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div class="modal-body">
                    <div class="form-section">
                        <div class="form-field full">
                            <label>Detail Pendaftaran</label>
                            <div id="assign_registration_detail" style="font-size:13px;color:#374151;display:grid;grid-template-columns:110px 1fr;gap:4px 10px;">
                                <span>Tanggal Daftar</span><strong id="assign_reg_date">-</strong>
                                <span>Program</span><strong id="assign_reg_program">-</strong>
                                <span>Paket</span><strong id="assign_reg_package">-</strong>
                                <span>Kategori</span><strong id="assign_reg_category">-</strong>
                                <span>Level</span><strong id="assign_reg_level">-</strong>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-field full">
                            <label>Jadwal Siswa</label>
                            <div id="assign_student_schedule" style="font-size:13px;color:#374151;">-</div>
                        </div>
                    </div>

                    <div class="form-section" style="margin-bottom: 0;">
                        <div class="form-field full">
                            <label>Kelas *</label>
                            <select name="class_id" id="assign_class_id" required>
                                <option value="">- Pilih Kelas -</option>
                            </select>
                            <small id="assign_class_empty_note" style="display:none; color:#b45309;">
                                Belum ada kelas Open/Running untuk paket ini.
                            </small>
                        </div>
                    </div>
                </div>

                <div class="modal-foot">
                    <div class="modal-foot-right">
                        <button type="button" class="btn btn-secondary" onclick="closeAssignClassModal()">Batal</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-check"></i>
                            Assign Kelas
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

{{-- ========================= MODAL FOLLOW UP LANJUT PROGRAM ========================= --}}
<div class="modal-overlay" id="followUpModalOverlay">
    <div class="modal">
        <form id="followUpForm" method="POST">
            @csrf

            <div class="modal-head">
                <div>
                    <div class="modal-title">Follow Up Lanjut Program</div>
                    <div class="modal-sub" id="fu_student_name">-</div>
                </div>
                <button type="button" class="modal-close" onclick="closeFollowUpModal()" aria-label="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="modal-body">
                <div class="form-section">
                    <div class="form-field full">
                        <label for="fu_status">Status *</label>
                        <select name="status" id="fu_status" required>
                            @foreach ($followUpStatuses as $st)
                                <option value="{{ $st }}">{{ $st }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="form-section">
                    <div class="form-field full">
                        <label for="fu_date">Tanggal Follow Up</label>
                        <input type="date" name="followed_up_at" id="fu_date" max="{{ now()->toDateString() }}">
                    </div>
                </div>

                <div class="form-section">
                    <div class="form-field full">
                        <label for="fu_note">Catatan</label>
                        <textarea name="note" id="fu_note" rows="4" maxlength="500"
                                  placeholder="Hasil percakapan, kendala, atau rencana lanjut."></textarea>
                    </div>
                </div>

                {{-- Pesan WhatsApp dari template (diatur di halaman Template Follow Up) --}}
                <div class="form-section" style="margin-bottom: 0; border-top: 1px dashed #e5e7eb; padding-top: 14px;">
                    <div class="form-field full">
                        <label for="fu_wa_template"><i class="fa-brands fa-whatsapp"></i> Pesan WhatsApp</label>
                        <select id="fu_wa_template" onchange="fillFollowUpMessage()">
                            <option value="">- Pilih template -</option>
                            @foreach ($waTemplates as $tpl)
                                <option value="{{ $tpl->id }}">{{ $tpl->template_name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="form-field full" style="margin-top: 10px;">
                        <textarea id="fu_wa_message" rows="5" placeholder="Pilih template atau tulis pesan sendiri."></textarea>
                        <small style="color: #6b7280;">
                            Placeholder yang belum terisi (mis. nominal, jatuh tempo) diisi manual sebelum dikirim.
                        </small>
                    </div>

                    <div class="form-field full" style="margin-top: 10px; display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                        <select id="fu_wa_target" style="flex: 1; min-width: 180px;"></select>
                        <button type="button" class="btn btn-secondary" onclick="sendFollowUpWa()">
                            <i class="fa-brands fa-whatsapp"></i> Kirim via WhatsApp
                        </button>
                    </div>
                </div>
            </div>

            <div class="modal-foot">
                <div class="modal-foot-right">
                    <button type="button" class="btn btn-secondary" onclick="closeFollowUpModal()">Batal</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-check"></i> Simpan
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

{{-- ========================= MODAL CATATAN ADMIN ========================= --}}
<div class="modal-overlay" id="noteModalOverlay">
    <div class="modal">
        <form id="noteForm" method="POST">
            @csrf
            @method('PATCH')

            <div class="modal-head">
                <div>
                    <div class="modal-title">Catatan Admin</div>
                    <div class="modal-sub" id="note_student_name">-</div>
                </div>
                <button type="button" class="modal-close" onclick="closeNoteModal()" aria-label="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="modal-body">
                <div class="form-section" style="margin-bottom: 0;">
                    <div class="form-field full">
                        <label for="note_text">Catatan / Kendala</label>
                        <textarea name="admin_note" id="note_text" rows="5" maxlength="1000"
                                  placeholder="Tulis kendala siswa di sini. Kosongkan untuk menghapus catatan."></textarea>
                    </div>
                </div>
            </div>

            <div class="modal-foot">
                <div class="modal-foot-right">
                    <button type="button" class="btn btn-secondary" onclick="closeNoteModal()">Batal</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-check"></i> Simpan
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

{{-- ========================= MODAL IMPORT SISWA ========================= --}}
<div class="modal-overlay" id="importModalOverlay">
    <div class="modal">
        <form id="importForm" method="POST" action="{{ route('admin.siswa.import') }}" enctype="multipart/form-data">
            @csrf

            <div class="modal-head">
                <div>
                    <div class="modal-title">Import Data Siswa</div>
                    <div class="modal-sub">Satu baris = satu program yang diikuti siswa</div>
                </div>
                <button type="button" class="modal-close" onclick="closeImportModal()" aria-label="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="modal-body">
                <div class="form-section">
                    <div class="form-field full">
                        <label for="import_file">File Excel (.xlsx) *</label>
                        <input type="file" name="file" id="import_file" accept=".xlsx" required>
                        <small style="color:#6b7280;">
                            Gunakan template dari tombol <b>Template</b>. Nama program, paket, dan level harus sama dengan
                            data sistem (pilih dari dropdown). Yang tidak cocok akan ditolak, tidak membuat paket baru.
                        </small>
                    </div>
                </div>

                <div class="form-section" style="margin-bottom:0;">
                    <small style="color:#6b7280;">
                        <b>Periksa File</b> hanya mengecek dan menampilkan error, tidak menyimpan apa pun.
                        <b>Impor</b> menyimpan baris yang valid dan melewati baris yang error.
                        Siswa dicocokkan lewat <b>username</b>: yang sudah ada <b>diperbarui</b>, yang belum ada <b>ditambahkan</b>.
                        Sel yang dikosongkan tidak menghapus data lama. Disarankan klik <b>Periksa File</b> dulu karena impor mengubah data di database.
                    </small>
                </div>
            </div>

            <div class="modal-foot">
                <div class="modal-foot-right">
                    <button type="button" class="btn btn-secondary" onclick="closeImportModal()">Batal</button>
                    <button type="submit" name="mode" value="check" class="btn btn-secondary">
                        <i class="fa-solid fa-magnifying-glass-chart"></i> Periksa File
                    </button>
                    <button type="submit" name="mode" value="import" class="btn btn-primary">
                        <i class="fa-solid fa-check"></i> Impor
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

@endsection


@push('scripts')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/flatpickr/4.6.13/flatpickr.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/flatpickr/4.6.13/l10n/id.js"></script>
    <script>
        /* IMPORT SISWA */
        function openImportModal()  { document.getElementById('importModalOverlay').classList.add('open'); }
        function closeImportModal() { document.getElementById('importModalOverlay').classList.remove('open'); }

        // Cegah klik ganda saat file besar sedang diproses
        document.getElementById('importForm').addEventListener('submit', function (e) {
            const btn = e.submitter;
            setTimeout(() => this.querySelectorAll('button').forEach(b => b.disabled = true), 0);
            if (btn) btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Memproses...';
        });
    </script>
    <script>
        /* FILTER: rentang tanggal bergabung (2 bulan, pilih awal lalu akhir) */
        (function () {
            const form = document.getElementById('filterForm');
            const from = document.getElementById('dateFrom');
            const to   = document.getElementById('dateTo');

            flatpickr('#dateRange', {
                mode: 'range',
                locale: 'id',
                showMonths: 2,
                monthSelectorType: 'static',
                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: 'j M Y',
                altInputClass: 'select-chip',
                allowInput: true, // hapus teks tanggal = kembali ke bulan ini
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
        })();

        /* ============================================================
        PENCARIAN (auto-submit)
        ============================================================ */
        (function () {
            const searchInput = document.getElementById('searchInput');
            const filterForm = document.getElementById('filterForm');
            let debounceTimer;

            searchInput.addEventListener('input', function () {
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(function () {
                    filterForm.submit();
                }, 600);
            });

            searchInput.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    clearTimeout(debounceTimer);
                    filterForm.submit();
                }
            });
        })();

        /* ============================================================
        MODAL: ASSIGN KELAS
        ============================================================ */
        function openAssignClassModal(enrollmentId) {
            const overlay = document.getElementById('assignClassModalOverlay');
            const form = document.getElementById('assignClassForm');
            const select = document.getElementById('assign_class_id');
            const emptyNote = document.getElementById('assign_class_empty_note');
            const scheduleBox = document.getElementById('assign_student_schedule');

            form.action = `/admin/enrollments/${enrollmentId}/assign-class`;
            select.innerHTML = '<option value="">- Pilih Kelas -</option>';
            emptyNote.style.display = 'none';
            scheduleBox.textContent = '-';
            ['date', 'program', 'package', 'category', 'level'].forEach(k => {
                document.getElementById(`assign_reg_${k}`).textContent = '-';
            });
            overlay.classList.add('open');

            fetch(`/admin/enrollments/${enrollmentId}/waiting-class-options`, {
                headers: { 'Accept': 'application/json' }
            })
            .then(response => {
                if (!response.ok) throw new Error('Gagal memuat data');
                return response.json();
            })
            .then(data => {
                const m = data.match ?? {};
                document.getElementById('assign_reg_date').textContent     = m.registered_at || '-';
                document.getElementById('assign_reg_program').textContent  = m.program || '-';
                document.getElementById('assign_reg_package').textContent  = m.package || '-';
                document.getElementById('assign_reg_category').textContent = m.category || '-';
                document.getElementById('assign_reg_level').textContent    = m.level || '-';

                const schedules = data.student_schedules ?? [];
                scheduleBox.textContent = schedules.length
                    ? schedules.map(s => `${s.day} ${s.start_time}–${s.end_time}`).join(', ')
                    : 'Belum ada jadwal tersimpan';

                const options = data.class_options ?? [];

                if (options.length === 0) {
                    emptyNote.style.display = 'block';
                    return;
                }

                options.forEach(opt => {
                    const option = document.createElement('option');
                    option.value = opt.id;

                    const scheduleText = opt.schedule_text ? ` — ${opt.schedule_text}` : '';
                    const kuotaText = opt.kuota_text ? ` [${opt.kuota_text}]` : '';

                    option.textContent = `${opt.class_name} (${opt.delivery_mode}, ${opt.status})${kuotaText}${scheduleText}${opt.is_full ? ' — PENUH' : ''}`;
                    option.disabled = opt.is_full;

                    select.appendChild(option);
                });
            })
            .catch(() => {
                alert('Gagal memuat daftar kelas.');
                closeAssignClassModal();
            });
        }

        function closeAssignClassModal() {
            document.getElementById('assignClassModalOverlay').classList.remove('open');
        }

        document.getElementById('assignClassModalOverlay').addEventListener('click', function (e) {
            if (e.target === this) closeAssignClassModal();
        });

        /* Tombol Esc menutup pop-up yang sedang terbuka */
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;

            closeAssignClassModal();
            closeNoteModal();
            closeFollowUpModal();
        });
        /* ============================================================
            MODAL: CATATAN ADMIN
            ============================================================ */
            function openNoteModal(cell) {
                document.getElementById('noteForm').action = cell.dataset.url;
                document.getElementById('note_student_name').textContent = cell.dataset.name;
                document.getElementById('note_text').value = cell.dataset.note || '';
                document.getElementById('noteModalOverlay').classList.add('open');
                document.getElementById('note_text').focus();
            }

            function closeNoteModal() {
                document.getElementById('noteModalOverlay').classList.remove('open');
            }

            document.getElementById('noteModalOverlay').addEventListener('click', function (e) {
                if (e.target === this) closeNoteModal();
            });

        /* ============================================================
        MODAL: FOLLOW UP LANJUT PROGRAM
        ============================================================ */
        const FU_TEMPLATES = @json($waTemplates);
        const FU_FIRST_CONTACT = @json(\App\Models\FollowUpTemplate::FIRST_CONTACT);
        const FU_ADMIN_NAME = @json(auth()->user()->name ?? '');
        let fuWaContext = {};

        function openFollowUpModal(cell) {
            if (!cell.dataset.url) return;

            document.getElementById('followUpForm').action = cell.dataset.url;
            document.getElementById('fu_student_name').textContent = cell.dataset.name;
            document.getElementById('fu_note').value = '';
            document.getElementById('fu_date').value = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);

            if (cell.dataset.status) {
                document.getElementById('fu_status').value = cell.dataset.status;
            }

            prepareFollowUpWa(cell);

            document.getElementById('followUpModalOverlay').classList.add('open');
        }

        /* Pesan WhatsApp: template dipilih otomatis sesuai status follow up terakhir */
        function prepareFollowUpWa(cell) {
            fuWaContext = {
                nama: cell.dataset.name || '',
                program: cell.dataset.program || '',
                tanggal: cell.dataset.endDate || '',
                nama_admin: FU_ADMIN_NAME,
            };

            const target = document.getElementById('fu_wa_target');
            target.innerHTML = '';

            [['Siswa', cell.dataset.phone], ['Orang tua', cell.dataset.parentPhone]].forEach(([label, phone]) => {
                if (!phone) return;
                const option = document.createElement('option');
                option.value = phone;
                option.textContent = label + ' (' + phone + ')';
                target.appendChild(option);
            });

            if (!target.options.length) {
                const option = document.createElement('option');
                option.value = '';
                option.textContent = 'Nomor WhatsApp belum ada';
                target.appendChild(option);
            }

            const trigger = cell.dataset.status || FU_FIRST_CONTACT;
            const match = FU_TEMPLATES.find(t => t.status_trigger === trigger);
            document.getElementById('fu_wa_template').value = match ? String(match.id) : '';
            fillFollowUpMessage();
        }

        function fillFollowUpMessage() {
            const id = document.getElementById('fu_wa_template').value;
            const tpl = FU_TEMPLATES.find(t => String(t.id) === id);
            let text = tpl ? (tpl.message_body || '') : '';

            Object.entries(fuWaContext).forEach(([key, value]) => {
                if (value) text = text.split('{' + key + '}').join(value);
            });

            document.getElementById('fu_wa_message').value = text;
        }

        function normalizeWaNumber(raw) {
            let n = String(raw || '').replace(/\D/g, '');
            if (n.startsWith('0')) n = '62' + n.slice(1);
            else if (n.startsWith('8')) n = '62' + n;
            return n;
        }

        function sendFollowUpWa() {
            const number = normalizeWaNumber(document.getElementById('fu_wa_target').value);
            const message = document.getElementById('fu_wa_message').value.trim();

            if (!number) { alert('Nomor WhatsApp belum ada.'); return; }
            if (!message) { alert('Pesan masih kosong.'); return; }
            if (/\{[a-z_]+\}/.test(message) && !confirm('Masih ada placeholder yang belum diisi. Tetap kirim?')) return;

            const query = 'phone=' + number + '&text=' + encodeURIComponent(message);
            const isMobile = /Android|iPhone|iPad/i.test(navigator.userAgent);
            const url = (isMobile ? 'https://api.whatsapp.com/send?' : 'https://web.whatsapp.com/send?') + query;

            // nama tab tetap (bukan _blank) supaya tab yang sama dipakai lagi
            window.open(url, 'waFollowUp');
        }

        function closeFollowUpModal() {
            document.getElementById('followUpModalOverlay').classList.remove('open');
        }

        document.getElementById('followUpModalOverlay').addEventListener('click', function (e) {
            if (e.target === this) closeFollowUpModal();
        });
    </script>
@endpush