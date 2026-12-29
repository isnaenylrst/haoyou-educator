@extends('admin.app')

@section('title', 'Siswa Retention')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/index.css') }}">
    <style>
        .back-link { display:inline-flex; align-items:center; gap:6px; font-size:13px; color:#6b7280; text-decoration:none; margin-bottom:8px; }
        .back-link:hover { color:#111827; }
        .tabs { display:flex; gap:8px; flex-wrap:wrap; padding:18px 20px 12px; }
        .tab { font-size:13px; padding:6px 14px; border-radius:999px; background:#f1f5f9; color:#374151; text-decoration:none; white-space:nowrap; }
        .tab:hover { background:#e5e7eb; }
        .tab.active { background:#111827; color:#fff; }
        .tab .count { opacity:.7; margin-left:4px; }
        .muted { color:#9ca3af; }
        .sub { font-size:12px; color:#6b7280; margin-top:2px; }
        .date-sub { font-size:12px; color:#6b7280; margin-top:2px; }
        tfoot td { padding: 14px 20px; }
        .rt-filter { display:grid; grid-template-columns:2fr 1.5fr 1fr; gap:10px; padding:0 20px 14px; }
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
        .rt-cards {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 20px;
        }

        .rt-cards .stat-card {
            text-decoration: none;
            color: inherit;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .rt-cards .stat-card:hover,
        .rt-cards .stat-card:focus,
        .rt-cards .stat-card:visited,
        .rt-cards .stat-card.active {
            text-decoration: none;
            color: inherit;
        }

        .rt-cards .stat-card.active {
            /* box-shadow: 0 0 0 2px #eab308, 0 8px 20px rgba(234, 179, 8, 0.18); */
            transform: scale(1.03);
            z-index: 1;
        }
        @media (max-width:768px) { .rt-cards { grid-template-columns:repeat(2, 1fr); } }
        .rt-filter { padding-top:18px; }
    </style>
@endpush

@section('content')

    @php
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
        $query  = ['dari' => $start->toDateString(), 'sampai' => $end->toDateString()];

        $tabs = [
            null      => ['Semua',                'all'],
            'paid'    => ['Lanjut',               'paid'],
            'none'    => ['Belum lanjut',         'none'],
            'expired' => ['Expired',              'expired'],
        ];
    @endphp

    <div class="dashboard-header">
        <div>
            <a href="{{ route('admin.retention.index', $query) }}" class="back-link">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Retention Rate
            </a>
            <div class="eyebrow">Retention Rate - {{ $periodLabel }}</div>
            <h1>Daftar Siswa</h1>
            <p>Siswa yang kelasnya berakhir pada {{ $periodLabel }}, beserta program sebelum dan sesudah yang diikuti.</p>
        </div>
    </div>

    <div class="rt-cards">
        @foreach ($tabs as $key => [$label, $countKey])
            <a href="{{ route('admin.retention.students', $query + ($key ? ['status' => $key] : [])) }}"
               class="stat-card {{ ['all' => 'c-blue', 'paid' => 'c-green', 'none' => 'c-yellow', 'expired' => 'c-red'][$countKey] }} {{ ($state ?? '') === (string) $key ? 'active' : '' }}">
                <div class="stat-top"><span class="stat-label">{{ $label }}</span></div>
                <div class="stat-value">{{ $counts[$countKey] }}</div>
            </a>
        @endforeach
    </div>

    <div class="card">

        @php
            $all = collect($students);
            $programs = $all->pluck('prev_program')->filter()->unique()->sort();
            $statuses = $all->map(fn ($s) => $s['state'] === 'paid' ? 'Lanjut' : $s['follow_up'])->unique()->sort();
        @endphp
        <div class="rt-filter">
            <input type="search" id="rtSearch" class="select-chip" placeholder="Cari nama siswa...">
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

        <table>
            <thead>
                <tr>
                    <th style="width:48px; text-align:center;">#</th>
                    <th>Siswa</th>
                    <th>Program Sebelumnya</th>
                    <th>Program Sesudahnya</th>
                    <th style="text-align: center; vertical-align: middle;">Status</th>
                    <th style="text-align: center; vertical-align: middle;">Pembayaran Lanjutan</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($students as $i => $st)
                    @php
                        $prevClass = $st['prev_class'] ? $cleanClass($st['prev_class']) : null;
                        $nextClass = $st['next_class'] ? $cleanClass($st['next_class']) : null;

                        [$badge, $label] = match ($st['state']) {
                            'paid'    => ['badge-completed', 'Lanjut'],
                            'expired' => ['badge-cancelled', $st['follow_up']],
                            default   => ['badge-pending',   $st['follow_up']],
                        };
                    @endphp
                    <tr class="rt-row" data-name="{{ $st['name'] }}" data-program="{{ $st['prev_program'] }}"
                        data-status="{{ $st['state'] === 'paid' ? 'Lanjut' : $st['follow_up'] }}"
                        data-expired="{{ $st['state'] === 'expired' ? 1 : 0 }}">
                        <td style="text-align:center;"><span class="muted">{{ $i + 1 }}</span></td>

                        <td>
                            <div class="name-cell">
                                <div class="avatar-sm">{{ strtoupper(substr($st['name'], 0, 1)) }}</div>
                                <div>
                                    <div class="cand-name">{{ $st['name'] }}</div>
                                    @if ($st['teacher'])
                                        <div class="cand-sub">Guru: {{ $st['teacher'] }}</div>
                                    @endif
                                </div>
                            </div>
                        </td>

                        {{-- PROGRAM SEBELUMNYA --}}
                        <td>
                            <div>{{ $st['prev_program'] }}</div>
                            @if ($prevClass && $prevClass !== $st['prev_program'])
                                <div class="sub">{{ $prevClass }}</div>
                            @endif
                            <div class="date-sub">
                                @if ($st['prev_start'])
                                    {{ $st['prev_start']->translatedFormat('d M Y') }} –
                                @endif
                                {{ $st['prev_end']?->translatedFormat('d M Y') ?? '-' }}
                            </div>
                        </td>

                        {{-- PROGRAM SESUDAHNYA --}}
                        <td>
                            @if ($st['next_program'])
                                <div>{{ $st['next_program'] }}</div>
                                @if ($nextClass && $nextClass !== $st['next_program'])
                                    <div class="sub">{{ $nextClass }}</div>
                                @endif
                                <div class="date-sub">
                                    Daftar {{ $st['next_date']?->translatedFormat('d M Y') ?? '-' }}
                                    @if ($st['next_status'] === 'Waiting Class')
                                        · Menunggu kelas
                                    @endif
                                </div>
                                @if ($st['state'] === 'expired')
                                    <div class="date-sub">Lewat 1 bulan, tidak dihitung</div>
                                @endif
                            @else
                                <span class="muted">-</span>
                            @endif
                        </td>

                        <td style="text-align: center; vertical-align: middle;">
                            <span class="st-badge st-{{ $colorOf($st) }}">{{ $label }}</span>
                            @if ($st['state'] === 'expired')
                                <div class="date-sub">Expired</div>
                            @endif
                        </td>

                        <td style="text-align: center; vertical-align: middle;">
                            @if ($st['paid_total'] > 0)
                                <div>{{ $rupiah($st['paid_total']) }}</div>
                                @if ($st['paid_date'])
                                    <div class="date-sub">Bayar pertama {{ $st['paid_date']->translatedFormat('d M Y') }}</div>
                                @endif
                            @else
                                <span class="muted">-</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="text-align:center;padding:50px;color:#888;">
                            Tidak ada siswa untuk filter ini.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>


    <div id="rtNone" style="display:none;text-align:center;padding:30px;color:#888;">Tidak ada siswa yang cocok.</div>

    <script>
        (() => {
            const q = document.getElementById('rtSearch');
            const program = document.getElementById('rtProgram');
            const status = document.getElementById('rtStatus');

            function apply() {
                const text = q.value.trim().toLowerCase();
                let shown = 0;

                document.querySelectorAll('tr.rt-row').forEach(row => {
                    const d = row.dataset;
                    const ok = d.name.toLowerCase().includes(text)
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
            program.addEventListener('change', apply);
            status.addEventListener('change', apply);
        })();
    </script>

        <div class="table-footer">
            <span class="table-footer-info">
                Menampilkan <strong id="rtCount">{{ $students->count() }}</strong> siswa
                dengan kelas berakhir pada <strong>{{ $periodLabel }}</strong>
            </span>
        </div>
    </div>

@endsection