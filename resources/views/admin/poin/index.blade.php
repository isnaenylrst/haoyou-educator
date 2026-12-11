@extends('admin.app')

@section('title', 'Poin Siswa | Akademik')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/index.css') }}">
@endpush

@section('content')

    <div class="dashboard-header">
        <div>
            <div class="eyebrow">AKADEMIK &raquo; POIN SISWA</div>
            <h1>Poin Siswa</h1>
            <p>Tambah atau koreksi poin siswa secara manual, satu per satu atau lewat Excel.</p>
        </div>
    </div>

    @if (session('success'))
        <div class="sd-alert ok">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="sd-alert err">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="sd-alert err">
            <ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif
    @if (session('import_errors'))
        <div class="sd-alert err">
            Impor dibatalkan, tidak ada data yang tersimpan. Perbaiki baris berikut:
            <ul>@foreach (session('import_errors') as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    {{-- ===== Input manual ===== --}}
    <form method="POST" action="{{ route('admin.poin.store') }}" class="sd-card" id="manualForm">
        @csrf
        <div class="form-section" style="margin-bottom:0;">
            <div class="form-section-title"><i class="fa-solid fa-star"></i> Input Poin Manual</div>

            <div class="form-grid">
                <div class="form-field">
                    <label for="studentSearch">Siswa *</label>
                    <input type="text" id="studentSearch" list="studentList" placeholder="Ketik nama siswa..."
                           autocomplete="off" value="{{ old('student_label') }}" required>
                    <datalist id="studentList">
                        @foreach ($students as $s)
                            <option value="{{ $s->name }} (#{{ $s->id }})"></option>
                        @endforeach
                    </datalist>
                    <input type="hidden" name="student_id" id="studentId" value="{{ old('student_id') }}">
                </div>

                <div class="form-field">
                    <label for="action">Aksi *</label>
                    <select name="action" id="action" required>
                        <option value="tambah"  @selected(old('action') === 'tambah')>Tambah poin</option>
                        <option value="kurangi" @selected(old('action') === 'kurangi')>Kurangi poin</option>
                    </select>
                </div>

                <div class="form-field">
                    <label for="points">Jumlah Poin *</label>
                    <input type="number" name="points" id="points" min="1" step="1" value="{{ old('points') }}" required>
                </div>

                <div class="form-field">
                    <label for="note">Keterangan *</label>
                    <input type="text" name="note" id="note" maxlength="255"
                           placeholder="Contoh: Poin awal dari sistem lama" value="{{ old('note') }}" required>
                </div>

                <div class="form-field" style="grid-column:1/-1;">
                    <div class="sd-info" id="preview">Pilih siswa untuk melihat poin saat ini.</div>
                </div>
            </div>
        </div>

        <div class="sd-actions">
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> Simpan Poin</button>
        </div>
    </form>

    {{-- ===== Impor Excel ===== --}}
    <form method="POST" action="{{ route('admin.poin.import') }}" enctype="multipart/form-data" class="sd-card">
        @csrf
        <div class="form-section" style="margin-bottom:0;">
            <div class="form-section-title"><i class="fa-solid fa-file-excel"></i> Impor dari Excel</div>

            <p style="margin:0 0 10px;">
                Kolom: <strong>ID Siswa</strong> (boleh kosong), <strong>Nama Siswa</strong>, <strong>Aksi</strong> (tambah/kurangi),
                <strong>Jumlah Poin</strong>, <strong>Keterangan</strong>.
                Kalau ID kosong, siswa dicari dari nama (harus persis dan unik).
                Kalau ada satu baris salah, seluruh impor dibatalkan.
            </p>

            <div class="form-grid">
                <div class="form-field">
                    <label for="file">File (.xlsx / .xls / .csv)</label>
                    <input type="file" name="file" id="file" accept=".xlsx,.xls,.csv" required>
                </div>
            </div>
        </div>

        <div class="sd-actions">
            <a href="{{ route('admin.poin.template') }}" class="btn btn-secondary">
                <i class="fa-solid fa-download"></i> Unduh Template
            </a>
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-upload"></i> Impor</button>
        </div>
    </form>

    {{-- ===== Riwayat poin manual ===== --}}
    <div class="sd-card">
        <div class="form-section" style="margin-bottom:0;">
            <div class="form-section-title"><i class="fa-solid fa-clock-rotate-left"></i> Riwayat Poin Manual</div>

            <form method="GET" style="margin-bottom:12px;">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama siswa...">
                <button class="btn btn-secondary" type="submit">Cari</button>
            </form>

            <div class="sd-scroll">
                <table class="table-mini">
                    <thead>
                        <tr>
                            <th>Siswa</th>
                            <th style="text-align:center;">Poin</th>
                            <th style="text-align:center;">Sebelum → Sesudah</th>
                            <th>Keterangan</th>
                            <th>Diinput Oleh</th>
                            <th style="text-align:center;">Waktu Input</th>
                            <th style="text-align:center;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($logs as $log)
                            <tr>
                                <td>{{ $log->student->name ?? '-' }}</td>
                                <td style="text-align:center;">{{ $log->signed_points }}</td>
                                <td style="text-align:center;">{{ $log->points_before }} → {{ $log->points_after }}</td>
                                <td>{{ $log->note ?? '-' }}</td>
                                <td>{{ $log->inputter_label }}</td>
                                <td style="text-align:center;">{{ $log->created_at->format('d/m/Y H:i') }}</td>
                                <td style="text-align:center;">
                                    <form method="POST" action="{{ route('admin.poin.destroy', $log) }}" style="display:inline;"
                                          onsubmit="return confirm('Hapus entri ini? Total poin siswa akan disesuaikan.')">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="sd-icon-btn" title="Hapus" aria-label="Hapus">
                                            <i class="fa-regular fa-trash-can"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" style="text-align:center;">Belum ada poin manual.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div style="margin-top:12px;">{{ $logs->links() }}</div>
        </div>
    </div>

@endsection

@push('scripts')
    <script>
        const students = @json($students->mapWithKeys(fn ($s) => [$s->name . ' (#' . $s->id . ')' => ['id' => $s->id, 'points' => (int) $s->points]]));

        const search = document.getElementById('studentSearch');
        const hidden = document.getElementById('studentId');
        const action = document.getElementById('action');
        const pts    = document.getElementById('points');
        const prev   = document.getElementById('preview');

        function refresh() {
            const s = students[search.value];
            hidden.value = s ? s.id : '';

            if (!s) { prev.textContent = 'Pilih siswa dari daftar untuk melihat poin saat ini.'; return; }

            const n = parseInt(pts.value || 0, 10);
            const after = s.points + (action.value === 'kurangi' ? -n : n);
            prev.textContent = n > 0
                ? `Poin saat ini: ${s.points}  →  Setelah disimpan: ${after}`
                : `Poin saat ini: ${s.points}`;
        }

        [search, action, pts].forEach(el => el.addEventListener('input', refresh));
        refresh();
    </script>
@endpush