@extends('admin.app')

@section('title', 'Detail Retention ' . $teacherName)

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/index.css') }}">
    <style>
        .back-link { display:inline-flex; align-items:center; gap:6px; font-size:13px; color:#6b7280; text-decoration:none; margin-bottom:8px; }
        .back-link:hover { color:#111827; }
        .class-head { display:flex; justify-content:space-between; align-items:flex-start; gap:16px; padding:18px 20px 6px; flex-wrap:wrap; }
        .class-name { font-size:16px; font-weight:700; }
        .class-meta { font-size:13px; color:#6b7280; margin-top:2px; }
        .class-chips { display:flex; gap:8px; flex-wrap:wrap; }
        .chip { font-size:12px; padding:4px 10px; border-radius:999px; background:#f1f5f9; color:#374151; white-space:nowrap; }
        .chip.green { background:#dcfce7; color:#166534; }
        .chip.amber { background:#fef3c7; color:#92400e; }
        .chip.gray  { background:#f3f4f6; color:#4b5563; }
        .chip.red   { background:#fee2e2; color:#991b1b; }
        .muted { color:#9ca3af; }

        /* Tabel siswa: lebar kolom tetap, jadi kolom di semua kelas selalu lurus */
        .rt-table { width:100%; table-layout:fixed; }
        .rt-table th, .rt-table td { vertical-align:middle; }
        .rt-table td { overflow-wrap:anywhere; }
        .rt-table .col-center { text-align:center; }
        .rt-table .badge { white-space:nowrap; }

        /* Cara membaca */
        .rt-guide { margin-top:8px; }
        .rt-guide-head { padding:18px 20px 4px; }
        .rt-guide-title { font-size:16px; font-weight:700; display:flex; align-items:center; gap:8px; }
        .rt-guide-title i { color:#b45309; }
        .rt-guide-sub { font-size:13px; color:#6b7280; margin-top:4px; line-height:1.5; }
        .rt-guide-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:12px; padding:14px 20px 8px; }
        .rt-guide-item { border:1px solid #eef0f3; border-radius:12px; padding:14px; background:#fafafa; display:flex; flex-direction:column; gap:8px; }
        .rt-guide-item p { margin:0; font-size:13px; color:#4b5563; line-height:1.55; flex:1; }
        .rt-guide-item .rt-count { font-size:12px; font-weight:600; }
        .rt-count.yes { color:#166534; }
        .rt-count.no  { color:#6b7280; }
    </style>
@endpush

@section('content')

    @php
        $s = $detail['summary'];
        $rupiah = fn ($n) => 'Rp ' . number_format($n, 0, ',', '.');
        // Nama kelas tanpa nomor urut di belakang (mis. "... #38")
        $cleanClass = fn ($n) => trim(preg_replace('/\s*#\d+\s*$/u', '', (string) $n));
    @endphp

    <div class="dashboard-header">
        <div>
            <a href="{{ route('admin.retention.index', ['dari' => $start->toDateString(), 'sampai' => $end->toDateString()]) }}" class="back-link">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Retention Rate
            </a>
            <div class="eyebrow">Retention Rate - {{ $periodLabel }}</div>
            <h1>{{ $teacherName }}</h1>
            <p>Kelas yang berakhir pada {{ $periodLabel }} dan nasib tiap siswanya setelah kelas selesai.</p>
        </div>
    </div>

    {{-- ========================= RINGKASAN ========================= --}}
    <div class="stat-row">
        <div class="stat-card c-blue">
            <div class="stat-top">
                <span class="stat-label">Siswa Selesai</span>
                <i class="fa-solid fa-flag-checkered stat-icon"></i>
            </div>
            <div class="stat-value">{{ $s['selesai'] }}</div>
            <div class="stat-note">{{ $detail['classes']->count() }} kelas berakhir</div>
        </div>

        <div class="stat-card c-green">
            <div class="stat-top">
                <span class="stat-label">Lanjut &amp; Sudah Bayar</span>
                <i class="fa-solid fa-user-check stat-icon"></i>
            </div>
            <div class="stat-value">{{ $s['lanjut'] }}</div>
            <div class="stat-note">Dihitung di retention</div>
        </div>

        <div class="stat-card c-yellow">
            <div class="stat-top">
                <span class="stat-label">Minat Lanjut, Belum Bayar</span>
                <i class="fa-solid fa-hourglass-half stat-icon"></i>
            </div>
            <div class="stat-value">{{ $s['menunggu_bayar'] }}</div>
            <div class="stat-note">Sudah daftar lanjut, belum ada pembayaran</div>
        </div>

        <div class="stat-card c-red">
            <div class="stat-top">
                <span class="stat-label">Retention Rate</span>
                <i class="fa-solid fa-arrow-trend-up stat-icon"></i>
            </div>
            <div class="stat-value">
                {{ is_null($s['rate']) ? '-' : number_format($s['rate'], 1, ',', '.') . '%' }}
            </div>
            <div class="stat-note">
                {{ $s['tidak_lanjut'] }} belum lanjut · {{ $s['expired'] ?? 0 }} expired
            </div>
        </div>
    </div>

    {{-- ========================= PER KELAS ========================= --}}
    @forelse ($detail['classes'] as $class)
        <div class="card" style="margin-bottom:24px;">
            <div class="class-head">
                <div>
                    <div class="class-name">{{ $cleanClass($class['name']) }}</div>
                    <div class="class-meta">
                        Berakhir {{ \Carbon\Carbon::parse($class['end_date'])->translatedFormat('d F Y') }}
                    </div>
                </div>

                <div class="class-chips">
                    <span class="chip">{{ $class['selesai'] }} siswa selesai</span>
                    <span class="chip green">{{ $class['lanjut'] }} lanjut &amp; bayar</span>
                    @if ($class['menunggu_bayar'] > 0)
                        <span class="chip amber">{{ $class['menunggu_bayar'] }} belum bayar</span>
                    @endif
                    @if ($class['tidak_lanjut'] > 0)
                        <span class="chip gray">{{ $class['tidak_lanjut'] }} belum lanjut</span>
                    @endif
                    @if (($class['expired'] ?? 0) > 0)
                        <span class="chip red">{{ $class['expired'] }} expired</span>
                    @endif
                    <span class="chip">
                        RR {{ is_null($class['rate']) ? '-' : number_format($class['rate'], 1, ',', '.') . '%' }}
                    </span>
                </div>
            </div>

            <table class="rt-table">
                <colgroup>
                    <col style="width:32%;">
                    <col style="width:28%;">
                    <col style="width:24%;">
                    <col style="width:16%;">
                </colgroup>
                <thead>
                    <tr>
                        <th>Siswa</th>
                        <th class="col-center">Status</th>
                        <th>Lanjut ke</th>
                        <th class="col-center">Sudah Dibayar</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($class['students'] as $st)
                        @php
                            [$badge, $label] = match ($st['state']) {
                                'paid'    => ['badge-completed', 'Lanjut & sudah bayar'],
                                'unpaid'  => ['badge-pending',   'Minat lanjut, belum bayar'],
                                'expired' => ['badge-cancelled', 'Expired (> 1 bulan)'],
                                default   => ['badge-cancelled', 'Belum lanjut (< 1 bulan)'],
                            };
                        @endphp
                        <tr>
                            <td>
                                <div class="name-cell">
                                    <div class="avatar-sm">{{ strtoupper(substr($st['name'], 0, 1)) }}</div>
                                    <div class="cand-name">{{ $st['name'] }}</div>
                                </div>
                            </td>

                            <td class="col-center">
                                <span class="badge {{ $badge }}">
                                    <span class="badge-dot"></span>
                                    {{ $label }}
                                </span>
                            </td>

                            <td>
                                @if ($st['next_label'])
                                    {{ $cleanClass($st['next_label']) }}
                                    @if ($st['next_status'] === 'Waiting Class')
                                        <div class="cand-sub">Menunggu kelas</div>
                                    @endif
                                    @if ($st['state'] === 'expired')
                                        <div class="cand-sub">Daftar lewat 1 bulan, tidak dihitung</div>
                                    @endif
                                @else
                                    <span class="muted">-</span>
                                @endif
                            </td>

                            <td class="col-center">
                                {{ $st['paid_total'] > 0 ? $rupiah($st['paid_total']) : '-' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @empty
        <div class="card">
            <div style="text-align:center;padding:50px;color:#888;">
                Tidak ada kelas yang berakhir pada {{ $periodLabel }} untuk guru ini.
            </div>
        </div>
    @endforelse

    {{-- ========================= CARA MEMBACA ========================= --}}
    <div class="card rt-guide">
        <div class="rt-guide-head">
            <div class="rt-guide-title"><i class="fa-solid fa-circle-info"></i> Cara membaca halaman ini</div>
            <div class="rt-guide-sub">
                Setiap siswa dinilai dari satu hal: apakah ia mendaftar program berikutnya <strong>dan sudah membayar</strong>
                dalam <strong>1 bulan setelah kelasnya berakhir</strong>. Ada empat kemungkinan status:
            </div>
        </div>

        <div class="rt-guide-grid">
            <div class="rt-guide-item">
                <span class="badge badge-completed"><span class="badge-dot"></span> Lanjut &amp; sudah bayar</span>
                <p>Punya pendaftaran program baru dalam 1 bulan setelah kelas berakhir, dan pembayarannya sudah masuk.</p>
                <span class="rt-count yes"><i class="fa-solid fa-check"></i> Dihitung sebagai retention</span>
            </div>

            <div class="rt-guide-item">
                <span class="badge badge-pending"><span class="badge-dot"></span> Minat lanjut, belum bayar</span>
                <p>Sudah didaftarkan lanjut, tetapi belum ada pembayaran. Baru dihitung kalau pembayaran masuk sebelum batas 1 bulan.</p>
                <span class="rt-count no"><i class="fa-solid fa-minus"></i> Belum dihitung</span>
            </div>

            <div class="rt-guide-item">
                <span class="badge badge-cancelled"><span class="badge-dot"></span> Belum lanjut (&lt; 1 bulan)</span>
                <p>Belum ada pendaftaran baru, tetapi batas 1 bulan setelah kelas berakhir belum lewat. Siswa masih bisa lanjut.</p>
                <span class="rt-count no"><i class="fa-solid fa-minus"></i> Belum dihitung</span>
            </div>

            <div class="rt-guide-item">
                <span class="badge badge-cancelled"><span class="badge-dot"></span> Expired (&gt; 1 bulan)</span>
                <p>Batas 1 bulan terlewat tanpa lanjut dan bayar tepat waktu, termasuk yang baru daftar lagi setelah batas. Siswa harus daftar ulang.</p>
                <span class="rt-count no"><i class="fa-solid fa-xmark"></i> Tidak dihitung lanjut</span>
            </div>
        </div>
    </div>

@endsection