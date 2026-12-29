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

        .rt-filter { display:grid; grid-template-columns:1.5fr 1.5fr 1.5fr 1fr; gap:10px; padding:0 20px 14px; }
        .rt-filter > * { width:100%; min-width:0; max-width:none; box-sizing:border-box; }
        @media (max-width:768px) { .rt-filter { grid-template-columns:1fr; } }
        .st-badge { display:inline-flex; align-items:center; gap:6px; font-size:12px; font-weight:600; padding:4px 10px; border-radius:999px; white-space:nowrap; }
        .st-badge::before { content:""; width:6px; height:6px; border-radius:50%; background:currentColor; }
        .st-green { background:#dcfce7; color:#166534; }
        .st-gray  { background:#f3f4f6; color:#4b5563; }
        .st-blue  { background:#dbeafe; color:#1d4ed8; }
        .st-amber { background:#fef3c7; color:#92400e; }
        .st-purple{ background:#f3e8ff; color:#7e22ce; }
        .st-pink  { background:#fce7f3; color:#be185d; }
        .st-teal  { background:#ccfbf1; color:#0f766e; }
        .st-orange{ background:#ffedd5; color:#c2410c; }
        .st-red   { background:#fee2e2; color:#991b1b; }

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
        .stat-row.rt-stats { display:grid; grid-template-columns:repeat(3, 1fr); gap:16px; }
        .rt-stats .stat-card { width:auto; max-width:none; }
        @media (max-width:768px) { .stat-row.rt-stats { grid-template-columns:1fr; } }
    </style>
@endpush

@section('content')

    @php
        $s = $detail['summary'];
        // Warna mengikuti urutan status di halaman Template Follow Up
        $palette = ['blue', 'amber', 'purple', 'pink', 'teal', 'orange', 'red'];
        $names = collect(\App\Models\FollowUpStatus::names('siswa'))
            ->reject(fn ($n) => $n === 'Belum Dihubungi')->values();
        $colorOf = function ($st) use ($palette, $names) {
            if ($st['state'] === 'paid') return 'green';
            $i = $names->search($st['follow_up']);
            return $i === false ? 'gray' : $palette[$i % count($palette)];
        };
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
    <div class="stat-row rt-stats">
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
                <span class="stat-label">Lanjut</span>
                <i class="fa-solid fa-user-check stat-icon"></i>
            </div>
            <div class="stat-value">{{ $s['lanjut'] }}</div>
            <div class="stat-note">Dihitung di retention</div>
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

    <div class="card" style="margin-bottom:16px;padding-top:14px;">
        @php
            $all = collect($detail['classes'])->flatMap(fn ($c) => $c['students']);
            $classNames = collect($detail['classes'])->map(fn ($c) => $cleanClass($c['name']))->unique()->sort();
            $programs = $all->pluck('program')->filter()->unique()->sort();
            $statuses = $all->map(fn ($s) => $s['state'] === 'paid' ? 'Lanjut' : $s['follow_up'])->unique()->sort();
        @endphp
        <div class="rt-filter">
            <input type="search" id="rtSearch" class="select-chip" placeholder="Cari nama siswa...">
            <select id="rtClass" class="select-chip">
                <option value="">Semua kelas</option>
                @foreach ($classNames as $c)
                    <option value="{{ $c }}">{{ $c }}</option>
                @endforeach
            </select>
            <select id="rtProgram" class="select-chip">
                <option value="">Semua program</option>
                @foreach ($programs as $p)
                    <option value="{{ $p }}">{{ $p }}</option>
                @endforeach
            </select>
            <select id="rtStatus" class="select-chip">
                <option value="">Semua status</option>
                @foreach ($statuses as $v)
                    <option value="{{ $v }}">{{ $v }}</option>
                @endforeach
                <option value="__expired">Expired</option>
            </select>
        </div>
    </div>

    {{-- ========================= PER KELAS ========================= --}}
    @forelse ($detail['classes'] as $class)
        <div class="card rt-class" style="margin-bottom:24px;">
            <div class="class-head">
                <div>
                    <div class="class-name">{{ $cleanClass($class['name']) }}</div>
                    <div class="class-meta">
                        Berakhir {{ \Carbon\Carbon::parse($class['end_date'])->translatedFormat('d F Y') }}
                    </div>
                </div>

                <div class="class-chips">
                    <span class="chip">{{ $class['selesai'] }} siswa selesai</span>
                    <span class="chip green">{{ $class['lanjut'] }} lanjut</span>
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
                            'paid'    => ['badge-completed', 'Lanjut'],
                            'expired' => ['badge-cancelled', $st['follow_up']],
                            default   => ['badge-pending',   $st['follow_up']],
                        };
                        @endphp
                        <tr class="rt-row" data-name="{{ $st['name'] }}" data-kelas="{{ $cleanClass($class['name']) }}"
                        data-program="{{ $st['program'] }}"
                        data-status="{{ $st['state'] === 'paid' ? 'Lanjut' : $st['follow_up'] }}"
                        data-expired="{{ $st['state'] === 'expired' ? 1 : 0 }}">
                            <td>
                                <div class="name-cell">
                                    <div class="avatar-sm">{{ strtoupper(substr($st['name'], 0, 1)) }}</div>
                                    <div class="cand-name">{{ $st['name'] }}</div>
                                </div>
                            </td>

                            <td class="col-center">
                                <span class="st-badge st-{{ $colorOf($st) }}">{{ $label }}</span>
                                @if ($st['state'] === 'expired')
                                    <div class="cand-sub">Expired</div>
                                @endif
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


    <div id="rtNone" style="display:none;text-align:center;padding:30px;color:#888;">Tidak ada siswa yang cocok.</div>

    <script>
        (() => {
            const q = document.getElementById('rtSearch');
            const kelas = document.getElementById('rtClass');
            const program = document.getElementById('rtProgram');
            const status = document.getElementById('rtStatus');

            function apply() {
                const text = q.value.trim().toLowerCase();
                let shown = 0;

                document.querySelectorAll('tr.rt-row').forEach(row => {
                    const d = row.dataset;
                    const ok = d.name.toLowerCase().includes(text)
                        && (!kelas.value || d.kelas === kelas.value)
                        && (!program.value || d.program === program.value)
                        && (!status.value
                            || (status.value === '__expired' ? d.expired === '1' : d.status === status.value));
                    row.style.display = ok ? '' : 'none';
                    if (ok) shown++;
                });

                // sembunyikan kartu kelas yang tidak punya baris cocok
                document.querySelectorAll('.rt-class').forEach(card => {
                    card.style.display = [...card.querySelectorAll('tr.rt-row')]
                        .some(r => r.style.display !== 'none') ? '' : 'none';
                });

                const count = document.getElementById('rtCount');
                if (count) count.textContent = shown;
                document.getElementById('rtNone').style.display =
                    shown || !document.querySelector('tr.rt-row') ? 'none' : '';
            }

            q.addEventListener('input', apply);
            kelas.addEventListener('change', apply);
            program.addEventListener('change', apply);
            status.addEventListener('change', apply);
        })();
    </script>

@endsection