@extends('admin.app')

@section('title', 'Rekap Pengajuan Guru & Bahan Ajar')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/index.css') }}">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css">
    <style>
        /* ---- Kartu ringkasan yang bisa diklik ---- */
        a.stat-card { text-decoration: none; color: inherit; display: block; cursor: pointer;
                      transition: transform .15s ease, box-shadow .15s ease; }
        a.stat-card:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(15, 23, 42, .08); }
        a.stat-card:focus-visible { outline: 2px solid var(--primary, #f26a1b); outline-offset: 2px; }
        a.stat-card.is-active {transform: translateY(-2px) scale(1.03); outline-offset:-2px; }

        /* ---- Filter tanggal (kalender rentang) ---- */
        .range-picker { position: relative; display: inline-flex; align-items: center; min-width: 215px; }
        .range-picker > i.fa-calendar { position: absolute; left: 14px; color: #64748b; pointer-events: none; font-size: 14px; }
        .range-picker input.select-chip { width: 100%; padding-left: 38px; padding-right: 32px; cursor: pointer; background: #fff; }
        .range-picker input.select-chip:focus, .range-picker input.select-chip.active { outline: none; border-color: var(--primary, #f26a1b); }
        .range-picker .range-clear { position: absolute; right: 10px; border: 0; background: none; color: #9ca3af; cursor: pointer; display: none; padding: 4px; }
        .range-picker.has-value .range-clear { display: inline-block; }
        .range-picker .range-clear:hover { color: #ef4444; }

        /* ---- Toolbar filter: satu baris di layar lebar ---- */
        @media (min-width: 1100px) {
            .toolbar:has(.range-picker) { flex-wrap: nowrap; align-items: center; }
            .toolbar:has(.range-picker) > * { min-width: 0; }
            .toolbar:has(.range-picker) > div:first-child { min-width: 160px !important; }
            .toolbar:has(.range-picker) .select-chip { text-overflow: ellipsis; }
            .toolbar:has(.range-picker) .range-picker { flex: 0 0 215px; min-width: 215px; }
        }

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

        /* Warna status tambahan khusus halaman Rekap Pengajuan */
        .badge-owner { background: rgba(168, 85, 247, .12); color: #9333ea; }
        .badge-paid  { background: rgba(20, 184, 166, .12); color: #0f766e; }
        .badge-done  { background: #e5e7eb; color: #111827; }

        .stat-row-4 {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 20px;
        }
        @media (max-width: 1100px) {
            .stat-row-4 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 560px) {
            .stat-row-4 { grid-template-columns: 1fr; }
        }
        .stat-card.c-blue { border-left-color: #3b82f6; }
        .stat-card.c-green { border-left-color: #22a05a; }
        .stat-card.c-red { border-left-color: #ef4444; }
        .stat-card.c-yellow { border-left-color: #e8a317; }
        .stat-card.c-gray { border-left-color: #8b8fa8; }
        .stat-note.down { color: #ef4444; }
        .stat-value.is-negative { color: #ef4444 !important; }

        .period-header-line {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 12px;
            font-size: 13px;
            flex-wrap: wrap;
        }
        .period-badge-chip {
            background: #fff;
            border: 1px solid #e5e7eb;
            padding: 4px 12px;
            border-radius: 99px;
            font-weight: 600;
            color: #111827;
        }
        .period-note {
            color: #6b7280;
            font-size: 12px;
        }
    </style>
@endpush

@section('content')
@php
    // Status => [class badge, ikon, keterangan tahap]
    $stageMap = [
        'Diajukan'         => ['badge-pending', 'Kurikulum'],
        'Review Kurikulum' => ['badge-cold', 'Kurikulum'],
        'Review Admin'     => ['badge-warning',' Admin'],
        'Review Owner'     => ['badge-owner', 'Owner'],
        'Disetujui'        => ['badge-completed', 'Owner'],
        'Dibayar'          => ['badge-paid', 'Owner'],
        'Selesai'          => ['badge-done', ''],
        'Ditolak'          => ['badge-hot', 'Ditolak'],
    ];

    $statusOptions = array_keys($stageMap);
    $typeOptions   = ['Reimburse Bahan Ajar', 'Pembelian Bahan Ajar', 'Pembelian Sertifikat'];

    // Link kartu ringkasan: pertahankan periode/jenis/pengaju/pencarian, ganti filter status saja
    $cardLink = fn (?string $st) => url()->current() . '?' . http_build_query(
        array_filter(array_merge(request()->except('page', 'status'), ['status' => $st]), fn ($v) => $v !== null && $v !== '')
    );
@endphp

{{-- HEADER --}}
<div class="dashboard-header">
    <div>
        <div class="eyebrow">Keuangan</div>
        <h1>Rekap Pengajuan Bahan Ajar &amp; Reimburse</h1>
        <p>Monitoring dan persetujuan pengajuan reimburse bahan ajar, pengadaan buku/kit, dan sertifikat.</p>
    </div>
</div>

{{-- ALERT --}}
@if (session('success'))
    <div class="success-banner">
        <i class="fa-solid fa-circle-check"></i> {{ session('success') }}
    </div>
@endif

@if (session('error'))
    <div class="alert-error">
        <i class="fa-solid fa-circle-exclamation"></i> {{ session('error') }}
    </div>
@endif

@if ($errors->any())
    <div class="alert-error">
        <strong>Terjadi kesalahan:</strong>
        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

{{-- RINGKASAN: 4 kartu --}}
<div class="period-header-line">
    <span class="period-badge-chip">
        <i class="fa-regular fa-calendar me-1"></i> Periode: <strong>{{ $periodLabel }}</strong>
    </span>
    <span class="period-note">Angka ringkasan mengikuti filter yang aktif</span>
    @if ($semuaPeriode)
        <a href="{{ url()->current() }}" class="period-note" style="text-decoration:underline;">Kembali ke bulan ini</a>
    @else
        <a href="{{ url()->current() }}?periode=all" class="period-note" style="text-decoration:underline;">Lihat semua periode</a>
    @endif
</div>

<div class="stat-row-4">
    {{-- Total Pengeluaran --}}
    <a href="{{ $cardLink('disetujui-semua') }}" class="stat-card c-red {{ $status === 'disetujui-semua' ? 'is-active' : '' }}" title="Lihat pengajuan yang sudah disetujui">
        <div class="stat-top">
            <span class="stat-label">Total Pengeluaran</span>
            <i class="fa-solid fa-arrow-trend-down stat-icon"></i>
        </div>
        <div class="stat-value money">{{ format_rupiah($totalPengeluaran ?? 0) }}</div>
        <div class="stat-note down">Reimburse &amp; pengadaan disetujui</div>
    </a>

    {{-- Total Pengajuan --}}
    <a href="{{ $cardLink(null) }}" class="stat-card c-gray {{ ! $status ? 'is-active' : '' }}" title="Lihat semua pengajuan">
        <div class="stat-top">
            <span class="stat-label">Total Pengajuan</span>
            <i class="fa-solid fa-folder-open stat-icon"></i>
        </div>
        <div class="stat-value">{{ $totalPengajuan ?? 0 }}</div>
        <div class="stat-note">Pengajuan sudah ACC Kurikulum</div>
    </a>

    {{-- Perlu Review Owner --}}
    <a href="{{ $cardLink('Review Owner') }}" class="stat-card c-yellow {{ $status === 'Review Owner' ? 'is-active' : '' }}" title="Lihat pengajuan yang menunggu review Owner">
        <div class="stat-top">
            <span class="stat-label">Perlu Review Owner</span>
            <i class="fa-solid fa-hourglass-half stat-icon"></i>
        </div>
        <div class="stat-value">{{ $perluReviewOwner ?? 0 }}</div>
        <div class="stat-note">Status Review Owner</div>
    </a>

    {{-- Telah Disetujui --}}
    <a href="{{ $cardLink('disetujui-semua') }}" class="stat-card c-green {{ $status === 'disetujui-semua' ? 'is-active' : '' }}" title="Lihat pengajuan Disetujui, Dibayar & Selesai">
        <div class="stat-top">
            <span class="stat-label">Telah Disetujui</span>
            <i class="fa-solid fa-circle-check stat-icon"></i>
        </div>
        <div class="stat-value">{{ $telahDisetujui ?? 0 }}</div>
        <div class="stat-note up">Disetujui, Dibayar &amp; Selesai</div>
    </a>
</div>

{{-- FILTER (otomatis terfilter saat pilihan diubah) --}}
<form method="GET" class="toolbar" id="filterForm">
    @if ($semuaPeriode)
        <input type="hidden" name="periode" id="filterPeriode" value="all">
    @endif
    <div style="position: relative; flex: 1; min-width: 200px;">
        <input type="text" name="q" class="select-chip" style="width: 100%; padding-left: 28px;"
               placeholder="Cari item, pengaju, catatan..." value="{{ $search ?? '' }}">
        <i class="fa-solid fa-magnifying-glass" style="position: absolute; left: 10px; top: 50%; transform: translateY(-50%); color: #9ca3af; font-size: 12px;"></i>
    </div>

    <select name="status" class="select-chip">
        <option value="">Semua Status</option>
        @foreach ($statusOptions as $opt)
            <option value="{{ $opt }}" @selected($status === $opt)>{{ $opt }}</option>
        @endforeach
        <option value="disetujui-semua" @selected($status === 'disetujui-semua')>Disetujui, Dibayar &amp; Selesai</option>
    </select>

    <select name="type" class="select-chip">
        <option value="">Semua Jenis Pengajuan</option>
        @foreach ($typeOptions as $opt)
            <option value="{{ $opt }}" @selected($type === $opt)>{{ $opt }}</option>
        @endforeach
    </select>

    <select name="teacher_id" class="select-chip">
        <option value="">Semua Nama Pengaju</option>
        @foreach ($teachers as $t)
            <option value="{{ $t->id }}" @selected($teacherId == $t->id)>{{ $t->name }}</option>
        @endforeach
    </select>

    <input type="month" name="bulan" id="filterBulan" class="select-chip" value="{{ $bulan ?? '' }}" title="Pilih per Bulan">

    {{-- Kalender rentang tanggal pengajuan (date_from & date_to dikirim lewat input hidden) --}}
    <div class="range-picker {{ ($dateFrom || $dateTo) ? 'has-value' : '' }}" title="Filter rentang tanggal pengajuan">
        <i class="fa-regular fa-calendar"></i>
        <input type="text" id="filterRange" class="select-chip" placeholder="Rentang tanggal" readonly>
        <input type="hidden" name="date_from" id="filterFrom" value="{{ $dateFrom }}">
        <input type="hidden" name="date_to" id="filterTo" value="{{ $dateTo }}">
        <button type="button" class="range-clear" id="filterRangeClear" aria-label="Hapus rentang tanggal"><i class="fa-solid fa-xmark"></i></button>
    </div>
</form>

{{-- TABEL REKAP --}}
<div class="card">
    <div class="sd-scroll">
        <table>
            <thead>
                <tr>
                    <th>Nama Pengaju</th>
                    <th  style="text-align: center; vertical-align: middle;">Jenis</th>
                    <th  style="text-align: center; vertical-align: middle;">Item / Barang</th>
                    <th  style="text-align: center; vertical-align: middle;">Nominal</th>
                    <th  style="text-align: center; vertical-align: middle;">Tanggal</th>
                    <th  style="text-align: center; vertical-align: middle;">Status</th>
                    <th  style="text-align: center; vertical-align: middle;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($submissions as $sub)
                    @php
                        $teacherName = $sub->teacher->name ?? $sub->creator?->display_name ?? '-';

                        [$badgeClass, $stageText] = $stageMap[$sub->status] ?? ['badge-neutral', $sub->status];

                        // Pada status Ditolak: tampilkan di tahap mana ditolaknya
                        $rejectNote = null;
                        if ($sub->status === 'Ditolak') {
                            if ($sub->owner_id) {
                                $stageText = 'Ditolak di tahap Owner';
                                $rejectNote = $sub->owner_note;
                            } elseif ($sub->admin_verified_at) {
                                $stageText = 'Ditolak di tahap Admin';
                                $rejectNote = $sub->admin_note;
                            } else {
                                $stageText = 'Ditolak di tahap Kurikulum';
                                $rejectNote = $sub->curriculum_note;
                            }
                        }

                        $canAdminVerify = $sub->status === 'Review Admin';

                        $verifyHint = match (true) {
                            in_array($sub->status, ['Diajukan', 'Review Kurikulum']) => 'Belum bisa diverifikasi: masih di tahap Kurikulum',
                            $sub->status === 'Ditolak'                               => 'Pengajuan ditolak',
                            default                                                  => 'Sudah diverifikasi Admin',
                        };
                    @endphp
                    <tr>
                        <td>
                            <div class="name-cell">
                                <div class="cand-name">{{ $teacherName }}</div>
                            </div>
                        </td>

                        <td class="cell-nowrap" style="text-align: center; vertical-align: middle;">
                            <span class="pay-type-tag no-margin">{{ $sub->type }}</span>
                        </td>

                        <td>
                            <div class="cell-stack-main">{{ $sub->item_name }}</div>
                        </td>

                        <td style="text-align: center; vertical-align: middle;">
                            <span class="money money-main">{{ $sub->formatted_amount }}</span>
                        </td>

                        <td class="cell-nowrap" style="text-align: center; vertical-align: middle;">
                            {{ $sub->date?->translatedFormat('d M Y') ?? '-' }}
                        </td>

                        <td style="text-align: center; vertical-align: middle;">
                            <span class="badge {{ $badgeClass }}">{{ $sub->status }}</span>
                            <div class="cell-stack-sub" @if($rejectNote) title="Catatan: {{ $rejectNote }}" @endif>
                                {{ $stageText }}
                            </div>
                        </td>

                        <td style="text-align: center; vertical-align: middle;">
                            <div class="row-actions" style="align-items:center;">
                                <a href="{{ route('kurikulum.review-pengajuan.print-submission', $sub->id) }}"
                                   target="_blank" class="icon-btn" title="Cetak / Dokumen TTD">
                                    <i class="fa-solid fa-file-invoice"></i>
                                </a>

                                {{-- ADMIN: kuning bila bisa verifikasi, abu bila belum/tidak bisa --}}
                                @if ($canAdminVerify)
                                    <button type="button" class="sd-icon-btn" title="Verifikasi &amp; TTD Admin"
                                            data-open-modal="modalAdminVerify{{ $sub->id }}">
                                        <i class="fa-solid fa-clipboard-check"></i>
                                    </button>
                                @else
                                    <span class="sd-icon-btn is-disabled" title="{{ $verifyHint }}">
                                        <i class="fa-solid fa-clipboard-check"></i>
                                    </span>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">
                            <div class="x-empty">
                                <i class="fa-solid fa-receipt"></i>
                                Tidak ada data pengajuan yang cocok dengan filter.
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="table-footer">
        <span class="table-footer-info">
            Menampilkan
            <strong>{{ $submissions->firstItem() ?? 0 }}</strong>
            -
            <strong>{{ $submissions->lastItem() ?? 0 }}</strong>
            dari
            <strong>{{ $submissions->total() }}</strong>
            pengajuan
        </span>

        <div class="table-footer-pagination">
            @if ($submissions->hasPages())
                @php
                    $current = $submissions->currentPage();
                    $last = $submissions->lastPage();
                    $onEachSide = 1;
                @endphp

                <nav class="pagination-nav" aria-label="Pagination">
                    <ul class="pagination-list">
                        @if ($submissions->onFirstPage())
                            <li class="page-item disabled"><span class="page-btn"><i class="fa-solid fa-chevron-left"></i></span></li>
                        @else
                            <li class="page-item"><a class="page-btn" href="{{ $submissions->previousPageUrl() }}" rel="prev"><i class="fa-solid fa-chevron-left"></i></a></li>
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
                                    <li class="page-item"><a class="page-btn" href="{{ $submissions->url($page) }}">{{ $page }}</a></li>
                                @endif
                            @elseif ($page == 2 && $current - $onEachSide > 2)
                                <li class="page-item disabled"><span class="page-btn dots">...</span></li>
                            @elseif ($page == $last - 1 && $current + $onEachSide < $last - 1)
                                <li class="page-item disabled"><span class="page-btn dots">...</span></li>
                            @endif
                        @endfor

                        @if ($submissions->hasMorePages())
                            <li class="page-item"><a class="page-btn" href="{{ $submissions->nextPageUrl() }}" rel="next"><i class="fa-solid fa-chevron-right"></i></a></li>
                        @else
                            <li class="page-item disabled"><span class="page-btn"><i class="fa-solid fa-chevron-right"></i></span></li>
                        @endif
                    </ul>
                </nav>
            @endif
        </div>
    </div>
</div>

{{-- ========================= MODAL (di luar tabel) ========================= --}}
@foreach ($submissions as $sub)
    @php
        $teacherName = $sub->teacher->name ?? $sub->creator?->display_name ?? '-';
    @endphp

    {{-- MODAL VERIFIKASI ADMIN --}}
    @if ($sub->status === 'Review Admin')
        <div class="modal-overlay" id="modalAdminVerify{{ $sub->id }}">
            <div class="modal">
                <form action="{{ route('admin.pengajuan.verify', $sub->id) }}" method="POST" class="js-sign-form">
                    @csrf

                    <div class="modal-head">
                        <div>
                            <div class="modal-title">Verifikasi Pengajuan</div>
                            <div class="modal-sub">Periksa dokumen, lalu tanda tangani untuk meneruskan ke Owner.</div>
                        </div>
                        <button type="button" class="modal-close" data-close-modal aria-label="Tutup">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>

                    <div class="modal-body">
                        <div class="form-section">
                            <div class="form-section-title"><i class="fa-solid fa-receipt"></i> Detail Pengajuan</div>
                            <div class="x-detail-grid">
                                <div>
                                    <div class="x-detail-label">Nama Pengaju</div>
                                    <div class="x-detail-value">{{ $teacherName }}</div>
                                </div>
                                <div>
                                    <div class="x-detail-label">Jenis Pengajuan</div>
                                    <div class="x-detail-value">{{ $sub->type }}</div>
                                </div>
                                <div>
                                    <div class="x-detail-label">Item / Keperluan</div>
                                    <div class="x-detail-value">{{ $sub->item_name }}</div>
                                </div>
                                <div>
                                    <div class="x-detail-label">Nominal</div>
                                    <div class="x-detail-value money money-main">{{ $sub->formatted_amount }}</div>
                                </div>
                                <div>
                                    <div class="x-detail-label">Tanggal Pengajuan</div>
                                    <div class="x-detail-value">{{ $sub->date?->translatedFormat('d F Y') ?? '-' }}</div>
                                </div>
                                <div>
                                    <div class="x-detail-label">ACC Kurikulum</div>
                                    <div class="x-detail-value">
                                        {{ $sub->curriculum_approved_at?->translatedFormat('d M Y H:i') ?? '-' }}
                                        ({{ $sub->curriculum->display_name ?? 'OK' }})
                                    </div>
                                </div>
                                @if ($sub->description)
                                    <div class="full">
                                        <div class="x-detail-label">Keterangan</div>
                                        <div class="x-pre">{{ $sub->description }}</div>
                                    </div>
                                @endif
                            </div>
                        </div>

                        @if ($sub->receipt_path || $sub->photo_path)
                            <div class="form-section">
                                <div class="form-section-title"><i class="fa-solid fa-paperclip"></i> Lampiran</div>
                                <div class="sd-icon-row">
                                    @if ($sub->receipt_path)
                                        <a href="{{ asset('storage/' . $sub->receipt_path) }}" target="_blank" class="btn btn-secondary">
                                            <i class="fa-solid fa-receipt"></i> Cek Nota Pembelian
                                        </a>
                                    @endif
                                    @if ($sub->photo_path)
                                        <a href="{{ asset('storage/' . $sub->photo_path) }}" target="_blank" class="btn btn-secondary">
                                            <i class="fa-solid fa-image"></i> Cek Foto Fisik Barang
                                        </a>
                                    @endif
                                </div>
                            </div>
                        @endif

                        <div class="form-section">
                            <div class="form-section-title"><i class="fa-solid fa-clipboard-check"></i> Keputusan Verifikasi</div>
                            <div class="form-grid">
                                <div class="form-field full">
                                    <label>Keputusan Verifikasi Administrasi *</label>
                                    <select name="decision" class="js-decision" required>
                                        <option value="Approved">Verifikasi Sesuai &amp; Teruskan ke Owner</option>
                                        <option value="Rejected">Tolak / Dokumen Tidak Lengkap</option>
                                    </select>
                                </div>
                                <div class="form-field full">
                                    <label>Catatan Admin <span class="opt">(opsional)</span></label>
                                    <textarea name="note" rows="2" maxlength="1000"
                                              placeholder="Contoh: Nota dan foto barang fisik telah dicek lengkap dan sesuai."></textarea>
                                </div>
                            </div>
                        </div>

                        <div class="form-section js-sig-section">
                            <div class="form-section-title"><i class="fa-solid fa-signature"></i> Tanda Tangan Admin</div>
                            <div class="form-grid">
                                <div class="form-field full">
                                    <label>Tanda Tangan * <span class="opt">(khusus pengajuan #{{ $sub->id }})</span></label>
                                    <canvas class="js-sig-canvas"
                                            style="width:100%;height:170px;border:1px dashed #d1d5db;border-radius:10px;background:#fff;touch-action:none;cursor:crosshair;"></canvas>
                                    <input type="hidden" name="signature" class="js-sig-input">
                                    <div>
                                        <button type="button" class="btn btn-secondary btn-sm js-sig-clear">
                                            <i class="fa-solid fa-eraser"></i> Hapus &amp; ulangi
                                        </button>
                                    </div>
                                    <span class="form-hint">Tanda tangan di kotak di atas dengan mouse atau jari. TTD ini hanya berlaku untuk pengajuan ini.</span>
                                </div>
                                <div class="form-field full">
                                    <label>Nama Penandatangan * <span class="opt">(tercetak di bawah TTD)</span></label>
                                    <input type="text" name="signer_name" maxlength="120"
                                           value="{{ auth()->user()->display_name ?? auth()->user()->username }}">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="modal-foot">
                        <div class="modal-foot-left">
                            <a href="{{ route('kurikulum.review-pengajuan.print-submission', $sub->id) }}" target="_blank" class="btn btn-secondary">
                                <i class="fa-solid fa-file-invoice"></i> Lihat Dokumen
                            </a>
                        </div>
                        <div class="modal-foot-right">
                            <button type="button" class="btn btn-secondary" data-close-modal>Batal</button>
                            <button type="submit" class="btn btn-primary">
                                <i class="fa-solid fa-check"></i> Kirim Hasil Verifikasi
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endforeach
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/l10n/id.js"></script>
<script>
    (function () {
        var fForm   = document.getElementById('filterForm');
        var rFrom   = document.getElementById('filterFrom');
        var rTo     = document.getElementById('filterTo');
        var rBulan  = document.getElementById('filterBulan');
        var rPeriode = document.getElementById('filterPeriode');
        var rClear  = document.getElementById('filterRangeClear');
        if (!fForm || !rFrom || !rTo || typeof flatpickr === 'undefined') { return; }

        var picker = flatpickr('#filterRange', {
            mode: 'range',
            locale: 'id',
            showMonths: window.innerWidth >= 768 ? 2 : 1,
            dateFormat: 'Y-m-d',
            altInput: true,
            altFormat: 'd M Y',
            defaultDate: (rFrom.value || rTo.value) ? [rFrom.value || rTo.value, rTo.value || rFrom.value] : null,
            onReady: function (sel, str, fp) {
                fp.altInput.classList.add('select-chip');
                fp.altInput.placeholder = 'Rentang tanggal';
                fp.altInput.readOnly = true;
            },
            onClose: function (selected) {
                if (!selected.length) { return; }
                var f = flatpickr.formatDate(selected[0], 'Y-m-d');
                var t = flatpickr.formatDate(selected[1] || selected[0], 'Y-m-d');
                if (f === rFrom.value && t === rTo.value) { return; }
                rFrom.value = f;
                rTo.value = t;
                // rentang tanggal dan bulan tidak dipakai bersamaan
                if (rBulan) { rBulan.value = ''; }
                if (rPeriode) { rPeriode.disabled = true; }
                fForm.submit();
            },
        });

        if (rClear) {
            rClear.addEventListener('click', function () {
                picker.clear();
                rFrom.value = '';
                rTo.value = '';
                fForm.submit();
            });
        }
    })();

    (function () {
        function openModal(id) {
            var el = document.getElementById(id);
            if (el) {
                el.classList.add('open');
                initSignaturePad(el);
            }
        }
        function closeModal(el) {
            if (el) { el.classList.remove('open'); }
        }

        // ---------- Pad tanda tangan (per modal verifikasi Admin) ----------
        function initSignaturePad(overlay) {
            var canvas = overlay.querySelector('.js-sig-canvas');
            if (!canvas || canvas.dataset.ready) { return; }

            var input   = overlay.querySelector('.js-sig-input');
            var section = overlay.querySelector('.js-sig-section');
            var form    = overlay.querySelector('.js-sign-form');
            var select  = overlay.querySelector('.js-decision');
            var clear   = overlay.querySelector('.js-sig-clear');

            // Ukuran canvas baru bisa dihitung setelah modal tampil
            var ratio = window.devicePixelRatio || 1;
            canvas.width  = canvas.clientWidth * ratio;
            canvas.height = canvas.clientHeight * ratio;
            canvas.dataset.ready = '1';

            var ctx = canvas.getContext('2d');
            ctx.scale(ratio, ratio);
            ctx.lineWidth = 2.2;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.strokeStyle = '#111827';

            var drawing = false;

            function pos(e) {
                var r = canvas.getBoundingClientRect();
                return { x: e.clientX - r.left, y: e.clientY - r.top };
            }

            canvas.addEventListener('pointerdown', function (e) {
                drawing = true;
                canvas.setPointerCapture(e.pointerId);
                var p = pos(e);
                ctx.beginPath();
                ctx.moveTo(p.x, p.y);
                ctx.lineTo(p.x + 0.01, p.y + 0.01); // titik tunggal tetap terlihat
                ctx.stroke();
            });
            canvas.addEventListener('pointermove', function (e) {
                if (!drawing) { return; }
                var p = pos(e);
                ctx.lineTo(p.x, p.y);
                ctx.stroke();
            });
            function endStroke() {
                if (!drawing) { return; }
                drawing = false;
                input.value = canvas.toDataURL('image/png');
            }
            canvas.addEventListener('pointerup', endStroke);
            canvas.addEventListener('pointercancel', endStroke);

            clear.addEventListener('click', function () {
                ctx.clearRect(0, 0, canvas.width, canvas.height);
                input.value = '';
            });

            // TTD hanya diperlukan saat keputusan = Approved
            select.addEventListener('change', function () {
                section.style.display = select.value === 'Approved' ? '' : 'none';
            });

            form.addEventListener('submit', function (e) {
                if (select.value === 'Approved' && !input.value) {
                    e.preventDefault();
                    alert('Tanda tangan Admin wajib diisi sebelum verifikasi dikirim.');
                }
            });
        }

        document.addEventListener('click', function (e) {
            var opener = e.target.closest('[data-open-modal]');
            if (opener) {
                openModal(opener.getAttribute('data-open-modal'));
                return;
            }
            if (e.target.closest('[data-close-modal]')) {
                closeModal(e.target.closest('.modal-overlay'));
                return;
            }
            // klik area gelap di luar modal
            if (e.target.classList && e.target.classList.contains('modal-overlay')) {
                closeModal(e.target);
            }
        });

        // ---------- Filter: bulan dan rentang tanggal tidak dipakai bersamaan ----------
        var fBulan = document.getElementById('filterBulan');
        var fFrom  = document.getElementById('filterFrom');
        var fTo    = document.getElementById('filterTo');
        var fPeriode = document.getElementById('filterPeriode');
        if (fBulan && fFrom && fTo) {
            fBulan.addEventListener('change', function () {
                if (fBulan.value) { fFrom.value = ''; fTo.value = ''; if (fPeriode) fPeriode.disabled = true; }
            });
            [fFrom, fTo].forEach(function (el) {
                el.addEventListener('change', function () {
                    if (el.value) { fBulan.value = ''; if (fPeriode) fPeriode.disabled = true; }
                });
            });
        }

        // ---------- Filter otomatis: langsung terfilter saat pilihan diubah ----------
        var filterForm = document.getElementById('filterForm');
        if (filterForm) {
            var timer = null;
            filterForm.addEventListener('change', function (e) {
                // kalender rentang mengirim form sendiri saat ditutup
                if (e.target.id === 'filterRange' || (e.target.classList && e.target.classList.contains('flatpickr-input'))) { return; }
                clearTimeout(timer);
                // input tanggal/bulan diberi jeda agar tidak terkirim saat tahun masih diketik
                var isDate = e.target.type === 'date' || e.target.type === 'month';
                timer = setTimeout(function () { filterForm.submit(); }, isDate ? 700 : 0);
            });
        }

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('.modal-overlay.open').forEach(closeModal);
            }
        });
    })();
</script>
@endpush