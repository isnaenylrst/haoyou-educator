@extends($area === 'kurikulum' ? 'layouts.kurikulum' : 'admin.app')

@section('title','Pemberitahuan Surat')

@push('styles')
    @if ($area === 'admin')
        <link rel="stylesheet" href="{{ asset('css/admin/index.css') }}">
    @endif
    <style>
        .srt-stats { display:grid; grid-template-columns:repeat(auto-fit,minmax(210px,1fr)); gap:18px; margin-bottom:28px; }
        .srt-stat { background:#fff; border:1px solid #edeef1; border-left:3px solid; border-radius:14px; padding:20px 24px; }
        .srt-stat .top { display:flex; justify-content:space-between; font-size:13px; color:#4b5563; }
        .srt-stat .top i { color:#9ca3af; }
        .srt-stat strong { display:block; font-size:30px; color:#111827; margin:8px 0 2px; }
        .srt-stat small { color:#9ca3af; }
        .srt-card { background:#fff; border:1px solid #edeef1; border-radius:14px; margin-bottom:28px; overflow:hidden; }
        .srt-filter { display:flex; flex-wrap:wrap; align-items:center; gap:12px; padding:14px 18px; }
        .srt-filter .form-select, .srt-filter .form-control { width:auto; border-radius:10px; padding-top:10px; padding-bottom:10px; font-size:14px; }
        .srt-filter .form-control { flex:1; min-width:200px; }
        .srt-filter a { color:#6b7280; text-decoration:none; }
        .srt-card-head { padding:22px 24px 12px; }
        .srt-card-head h5 { font-weight:700; margin-bottom:6px; }
        .srt-card-head p { color:#6b7280; margin:0; font-size:14px; }
        .srt-table { width:100%; font-size:14px; }
        .srt-table th { padding:16px 18px; font-size:12px; text-transform:uppercase; color:#9ca3af; border-bottom:1px solid #f0f1f3; white-space:nowrap; }
        .srt-table td { padding:16px 18px; border-bottom:1px solid #f0f1f3; vertical-align:middle; }
        .srt-table th:first-child, .srt-table td:first-child { padding-left:24px; }
        .srt-badge { display:inline-block; padding:4px 10px; border-radius:999px; background:#f3f4f6; font-size:12px; font-weight:600; white-space:nowrap; }
        .srt-bar { height:8px; border-radius:99px; background:#f0f2f5; overflow:hidden; }
        .srt-bar span { display:block; height:100%; background:#16a34a; }
        .srt-actions { display:flex; gap:8px; }
        .srt-icon { width:36px; height:36px; display:inline-flex; align-items:center; justify-content:center; background:#fff; border:1px solid #edeef1; border-radius:10px; color:#6b7280; }
        .srt-icon:hover { background:#f9fafb; color:#111827; }
        .srt-icon.danger { color:#dc2626; }
        .srt-foot { padding:18px 24px; color:#6b7280; font-size:14px; }

    </style>
    @if ($area === 'kurikulum')
    {{-- layout kurikulum tidak memuat css/admin/index.css --}}
    <style>
        .modal-overlay { display:none; position:fixed; inset:0; z-index:1055; background:rgba(17,24,39,.45); justify-content:center; align-items:flex-start; padding:40px 20px; overflow-y:auto; }
        .modal-overlay.open { display:flex; }
        .modal-overlay > .modal { display:flex; flex-direction:column; position:relative; width:100%; max-width:1000px; height:auto; max-height:90vh; margin:auto; background:#fff; border-radius:16px; overflow:hidden; }
        .modal-overlay .modal > form { display:flex; flex-direction:column; min-height:0; }
        .modal-overlay .modal-head, .modal-overlay .modal-foot { display:flex; justify-content:space-between; align-items:center; padding:20px 24px; }
        .modal-overlay .modal-body { padding:22px 24px; overflow-y:auto; min-height:0; }
        .modal-overlay .modal-close { border:1px solid #edeef1; background:#fff; border-radius:10px; width:38px; height:38px; }
        .form-field { display:flex; flex-direction:column; gap:6px; }
        .form-field input, .form-field select, .form-field textarea { padding:9px 12px; border:1px solid #e5e7eb; border-radius:9px; }
    </style>
    @endif
@endpush

@section('content')

@php
    $editId = (string) old('_edit_id');
    $addErr = fn (string $f) => $editId === '' ? $errors->first($f) : '';

    $typeBadge = [
        'SURAT_LIBUR' => ['bg-warning text-dark', 'Surat Libur'],
        'SURAT_DINAS' => ['bg-primary', 'Surat Dinas'],
        'LOA'         => ['bg-success', 'LoA'],
        'SP1'         => ['bg-danger text-white', 'Surat Peringatan 1 (SP1)'],
        'SP2'         => ['bg-danger text-white', 'Surat Peringatan 2 (SP2)'],
        'SP3'         => ['bg-danger text-white', 'Surat Peringatan 3 (SP3)'],
    ];

    if (isset($letterTypes)) {
        foreach ($letterTypes as $lt) {
            if (!isset($typeBadge[$lt->code])) {
                $isSp = str_starts_with($lt->code, 'SP');
                $typeBadge[$lt->code] = [$isSp ? 'bg-danger text-white' : 'bg-secondary', $lt->name];
            }
        }
    }

    // Tautan WhatsApp untuk mengingatkan guru yang belum membuka surat
    $pengirim = $area === 'kurikulum' ? 'Kurikulum' : 'Admin';
    $waRemind = function ($user, $letter) use ($pengirim) {
        $phone = preg_replace('/\D+/', '', $user->teacher->phone ?? ''); // pengingat WA hanya untuk guru
        if ($phone === '') {
            return null;
        }
        if (str_starts_with($phone, '0')) {
            $phone = '62' . substr($phone, 1);
        }
        $text = "Halo {$user->teacher->name}, ada surat \"{$letter->title}\" dari {$pengirim} yang belum Anda buka. Mohon dicek di menu Surat. Terima kasih.";

        return 'https://wa.me/' . $phone . '?text=' . rawurlencode($text);
    };
@endphp

<div>

    <div class="dashboard-header">
        <div>
            <div class="eyebrow">LAINNYA</div>
            <h1>Pemberitahuan Surat</h1>
            <p>Kirim surat ke siswa, guru, kurikulum, atau owner, lalu pantau siapa yang sudah membuka.</p>
        </div>
        <div class="dashboard-header-actions">
            <button type="button" class="btn btn-primary" data-open="addLetter">
                <i class="fa-solid fa-plus"></i> Buat Surat
            </button>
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
            Surat belum bisa disimpan:
            <ul>
                @foreach ($errors->unique() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="srt-stats">
        <div class="srt-stat" style="border-left-color:#3b82f6">
            <div class="top"><span>Total Terkirim</span><i class="fa-solid fa-envelope"></i></div>
            <strong>{{ $totalLetters }}</strong><small>Semua surat</small>
        </div>
        <div class="srt-stat" style="border-left-color:#facc15">
            <div class="top"><span>Bulan Ini</span><i class="fa-solid fa-calendar"></i></div>
            <strong>{{ $lettersThisMonth }}</strong><small>{{ now()->translatedFormat('F Y') }}</small>
        </div>
        <div class="srt-stat" style="border-left-color:#ef4444">
            <div class="top"><span>Belum Dibaca</span><i class="fa-solid fa-envelope-open"></i></div>
            <strong>{{ $unreadLetters }}</strong><small>Penerima belum membuka</small>
        </div>
    </div>

    <form method="GET" action="{{ route($area.'.surat') }}" class="srt-card srt-filter">
        <input type="text" name="q" value="{{ $q }}" maxlength="100" class="form-control" placeholder="Cari judul atau isi surat">
        <select name="role" class="form-select" onchange="this.form.submit()">
                        <option value="">Semua role</option>
                        @foreach (['guru' => 'Guru', 'siswa' => 'Siswa', 'kurikulum' => 'Kurikulum', 'owner' => 'Owner'] as $value => $label)
                            <option value="{{ $value }}" @selected($role === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
        <select name="type" class="form-select">
                        <option value="">Semua jenis</option>
                        @foreach ($letterTypes ?? [] as $lt)
                            <option value="{{ $lt->code }}" @selected($type === $lt->code)>{{ $lt->name }}</option>
                        @endforeach
                    </select>
        <button class="btn btn-secondary">Terapkan</button>
        <a href="{{ route($area.'.surat') }}">Reset</a>
    </form>

    {{-- RIWAYAT SURAT --}}
    <div class="srt-card">
        <div class="srt-card-head">
            <h5>Riwayat Surat Terkirim</h5>
            <p>Pantau penerima yang sudah dan belum membuka surat.</p>
        </div>
        <div class="table-responsive">
            <table class="srt-table">
                <thead>
                    <tr>
                        <th>Surat</th>
                        <th>Jenis</th>
                        <th>Penerima</th>
                        <th style="text-align: center; vertical-align: middle;">Status Baca</th>
                        <th style="text-align: center; vertical-align: middle;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
            @forelse ($letters as $letter)
                @php
                    $badge   = $typeBadge[$letter->document_type] ?? ['bg-secondary', 'Surat'];
                    $total   = $letter->recipients_total;
                    $read    = $letter->recipients_read;
                    $percent = $total > 0 ? round($read / $total * 100) : 0;
                @endphp

                <tr>
                    <td>
                            <div class="fw-bold">{{ $letter->title }}</div>
                            <small class="text-muted d-block">{{ $letter->uploaded_at?->translatedFormat('d M Y H:i') }}</small>
                            @if ($letter->uploader)
                                <small class="text-muted d-block">oleh {{ $letter->uploader->username }}</small>
                            @endif

                            @if ($letter->description)
                                <div class="mt-2 small">{!! nl2br(e($letter->description)) !!}</div>
                            @endif

                    </td>
                    <td>
                        <span class="srt-badge">{{ $badge[1] }}</span>
                        @unless ($letter->file_exists)
                            <span class="srt-badge text-danger">File hilang</span>
                        @endunless
                    </td>
                    <td>{{ $letter->recipient_label }}</td>
                    <td style="min-width:220px">
                            <div>
                                <div class="d-flex justify-content-between small mb-1">
                                    <span>Dibaca <strong>{{ $read }}</strong> dari {{ $total }} penerima</span>
                                    <span>{{ $percent }}%</span>
                                </div>
                                <div class="srt-bar"><span style="width:{{ $percent }}%"></span></div>
                            </div>

                            <details class="mt-2">
                                <summary class="small text-primary" style="cursor:pointer">Lihat status baca per penerima</summary>
                                <ul class="list-unstyled small mt-2 mb-0">
                                    @foreach ($letter->recipients->sortBy(fn ($u) => $names[$u->id] ?? $u->username) as $u)
                                        <li class="py-1">
                                            @if ($u->pivot->read_at)
                                                <span class="text-success">✓</span>
                                                {{ $names[$u->id] ?? $u->username }}
                                                <span class="text-muted">— dibuka {{ \Illuminate\Support\Carbon::parse($u->pivot->read_at)->translatedFormat('d M Y H:i') }}</span>
                                            @else
                                                <span class="text-danger">○</span>
                                                {{ $names[$u->id] ?? $u->username }}
                                                <span class="text-muted">— belum dibuka</span>
                                                @if ($wa = $waRemind($u, $letter))
                                                    <a href="{{ $wa }}" target="_blank" rel="noopener" class="ms-1">
                                                        <i class="fa-brands fa-whatsapp"></i> ingatkan
                                                    </a>
                                                @endif
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                    </td>
                    <td>
                            <div class="srt-actions">
                                @if ($letter->file_exists)
                                    <a href="{{ route($area.'.surat.file', $letter) }}" target="_blank" class="srt-icon" title="Lihat">
                                        <i class="fa-solid fa-eye"></i>
                                    </a>
                                    <a href="{{ route($area.'.surat.download', $letter) }}" class="srt-icon" title="Unduh">
                                        <i class="fa-solid fa-download"></i>
                                    </a>
                                @endif

                                <button type="button" class="srt-icon" title="Ubah"
                                        data-open="editLetter{{ $letter->id }}">
                                    <i class="fa-solid fa-pen"></i>
                                </button>

                                <form action="{{ route($area.'.surat.destroy', $letter) }}" method="POST"
                                      onsubmit="return confirm('Yakin ingin menghapus surat ini? File juga akan dihapus dan hilang dari halaman penerima.')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="srt-icon danger" title="Hapus">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5">
                <div class="text-center py-5">
                    <i class="fa-regular fa-envelope fa-3x text-muted mb-3"></i>
                    <h5 class="fw-bold">Belum Ada Surat</h5>
                    <p class="text-muted mb-0">
                        @if ($type || $role || $q !== '')
                            Tidak ada surat yang cocok. <a href="{{ route($area.'.surat') }}">Reset filter</a>
                        @else
                            Belum ada surat yang dikirim.
                        @endif
                    </p>
                </div>
                </td></tr>
            @endforelse
                </tbody>
            </table>
        </div>
        <div class="srt-foot">Menampilkan <strong>{{ $letters->count() }}</strong> dari {{ $letters->total() }} surat</div>
        @if ($letters->hasPages())
            <div class="px-4 pb-3">{{ $letters->links() }}</div>
        @endif
    </div>

    {{-- MODAL BUAT SURAT --}}
    <div class="modal-overlay" id="addLetter">
        <div class="modal modal-lg">
            <form action="{{ route($area.'.surat.store') }}" method="POST" enctype="multipart/form-data"
                  onsubmit="return lockSubmit(this, 'Mengirim...')">
                @csrf

                <div class="modal-head">
                    <div>
                        <div class="modal-title">Buat Surat Baru</div>
                        <div class="modal-sub">Pilih jenis surat, penerima, lalu unggah file</div>
                    </div>
                    <button type="button" class="modal-close" data-close><i class="fa-solid fa-xmark"></i></button>
                </div>

                <div class="modal-body">

            @if ($teachersWithoutAccount > 0)
                <div class="alert alert-warning py-2 small">
                    {{ $teachersWithoutAccount }} guru aktif belum terhubung dengan akun login, jadi tidak muncul sebagai penerima.
                </div>
            @endif


                <div class="form-field" style="margin-bottom:14px">
                    <label>Jenis Surat</label>
                    <select  name="jenis_surat" required>
                        <option value="">-- Pilih Jenis Surat --</option>
                        @foreach ($letterTypes ?? [] as $lt)
                            <option value="{{ $lt->code }}" @selected($editId === '' && old('jenis_surat') === $lt->code)>{{ $lt->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold d-block">Kirim ke</label>
                    <small class="text-muted d-block mb-2">Boleh pilih lebih dari satu.</small>

                    @if ($studentsWithoutAccount > 0)
                        <div class="alert alert-warning py-2 small">
                            {{ $studentsWithoutAccount }} siswa belum punya akun login, jadi tidak muncul sebagai penerima.
                        </div>
                    @endif

                    @foreach ($audiences as $key => $a)
                        @php
                            $checked = $editId === '' && in_array($key, (array) old('groups', []));
                            $mode    = old("mode.$key", 'semua');
                            $picked  = (array) old("user_ids.$key", []);
                        @endphp
                        <div class="border rounded p-3 mb-2 group-card">
                            <label class="d-flex align-items-center gap-2 fw-semibold mb-0">
                                <input type="checkbox" name="groups[]" value="{{ $key }}" class="group-check" @checked($checked)>
                                {{ $a['label'] }} <span class="text-muted fw-normal">({{ $a['people']->count() }})</span>
                            </label>

                            <div class="group-body mt-2" style="display:none">
                                <select name="mode[{{ $key }}]" class="form-select form-select-sm group-mode">
                                    <option value="semua" @selected($mode === 'semua')>Semua {{ $a['label'] }}</option>
                                    <option value="tertentu" @selected($mode === 'tertentu')>{{ $a['label'] }} tertentu</option>
                                </select>

                                <div class="group-picker mt-2" style="display:none">
                                    <div class="d-flex gap-2 mb-2">
                                        <input type="text" class="form-control form-control-sm group-search" placeholder="Cari nama...">
                                        <button type="button" class="btn btn-outline-secondary btn-sm text-nowrap check-all">Pilih semua</button>
                                        <button type="button" class="btn btn-outline-secondary btn-sm text-nowrap uncheck-all">Kosongkan</button>
                                    </div>
                                    <div style="max-height:220px;overflow-y:auto">
                                        @foreach ($a['people'] as $userId => $name)
                                            <label class="d-flex align-items-center gap-2 py-1 person-row" data-name="{{ strtolower($name) }}">
                                                <input type="checkbox" name="user_ids[{{ $key }}][]" value="{{ $userId }}" class="person-check"
                                                       @checked($editId === '' && in_array($userId, $picked))>
                                                {{ $name }}
                                            </label>
                                        @endforeach
                                    </div>
                                    <small class="text-muted"><span class="selected-count">0</span> dipilih</small>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="form-field" style="margin-bottom:14px">
                    <label>Judul Surat</label>
                    <input type="text"  name="judul" maxlength="255"
                           value="{{ $editId === '' ? old('judul') : '' }}"
                           placeholder="Contoh: Libur Nasional 17 Agustus 2026" required>
                </div>

                <div class="form-field" style="margin-bottom:14px">
                    <label>Isi Surat</label>
                    <textarea  rows="4" name="isi" maxlength="5000"
                              placeholder="Tuliskan isi pemberitahuan di sini...">{{ $editId === '' ? old('isi') : '' }}</textarea>
                    <div class="form-hint">Isi surat tampil langsung di halaman Surat penerima.</div>
                </div>

                <div class="form-field" style="margin-bottom:14px">
                    <label>Upload File Surat (PDF/Gambar)</label>
                    <input type="file"  name="file" accept=".pdf,.jpg,.jpeg,.png" required>
                    <div class="form-hint">Format: PDF, JPG, JPEG, PNG. Maksimal 10 MB.</div>
                </div>
                
                </div>

                <div class="modal-foot">
                    <button type="button" class="btn btn-secondary" data-close>Batal</button>
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-paper-plane"></i> Kirim Surat</button>
                </div>
            </form>
        </div>
    </div>

    {{-- MODAL UBAH SURAT --}}
    @foreach ($letters as $letter)
        @php $useOld = $editId === (string) $letter->id; @endphp

        <div class="modal-overlay" id="editLetter{{ $letter->id }}">
            <div class="modal">
                <form action="{{ route($area.'.surat.update', $letter) }}" method="POST" enctype="multipart/form-data"
                      onsubmit="return lockSubmit(this, 'Menyimpan...')">
                    @csrf @method('PUT')
                    <input type="hidden" name="_edit_id" value="{{ $letter->id }}">

                    <div class="modal-head">
                        <div>
                            <div class="modal-title">Ubah Surat</div>
                            <div class="modal-sub">Penerima: {{ $letter->recipient_label }} (tidak bisa diubah)</div>
                        </div>
                        <button type="button" class="modal-close" data-close><i class="fa-solid fa-xmark"></i></button>
                    </div>

                    <div class="modal-body">
                        <div class="form-grid" style="margin-bottom:14px">
                            <div class="form-field">
                                <label>Jenis Surat</label>
                                <select name="jenis_surat"  required>
                                    @foreach ($letterTypes ?? [] as $lt)
                                        <option value="{{ $lt->code }}" @selected(($useOld ? old('jenis_surat', $letter->document_type) : $letter->document_type) === $lt->code)>{{ $lt->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-field">
                                <label>Judul Surat</label>
                                <input type="text" name="judul" maxlength="255" required
                                       class="{{ $useOld && $errors->has('judul') ? 'is-invalid' : '' }}"
                                       value="{{ $useOld ? old('judul', $letter->title) : $letter->title }}">
                                @if ($useOld && $errors->has('judul'))
                                    <div class="text-danger small">{{ $errors->first('judul') }}</div>
                                @endif
                            </div>
                        </div>

                        <div class="form-field" style="margin-bottom:14px">
                            <label>Isi Surat</label>
                            <textarea name="isi" rows="4" maxlength="5000"
                                      >{{ $useOld ? old('isi', $letter->description) : $letter->description }}</textarea>
                        </div>

                        <div class="form-field">
                            <label>Ganti File (opsional)</label>
                            <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png"
                                   class="{{ $useOld && $errors->has('file') ? 'is-invalid' : '' }}">
                            <div class="form-hint">
                                File saat ini: {{ strtoupper($letter->file_extension) }} · {{ $letter->file_size_label }}.
                                Jika file diganti, status baca semua penerima direset agar mereka membuka versi terbaru.
                            </div>
                            @if ($useOld && $errors->has('file'))
                                <div class="text-danger small">{{ $errors->first('file') }}</div>
                            @endif
                        </div>
                    
                    </div>

                    <div class="modal-foot">
                        <button type="button" class="btn btn-secondary" data-close>Batal</button>
                        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    @endforeach

</div>

<script>
function lockSubmit(form, text) {
    const btn = form.querySelector('button[type=submit]');
    if (btn) { btn.disabled = true; btn.innerText = text; }
    return true;
}

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.group-card').forEach(card => {
        const group  = card.querySelector('.group-check');
        const mode   = card.querySelector('.group-mode');
        const checks = [...card.querySelectorAll('.person-check')];
        const rows   = [...card.querySelectorAll('.person-row')];

        const count = () => card.querySelector('.selected-count').textContent = checks.filter(c => c.checked).length;

        function toggle() {
            const specific = group.checked && mode.value === 'tertentu';
            card.querySelector('.group-body').style.display = group.checked ? 'block' : 'none';
            card.querySelector('.group-picker').style.display = specific ? 'block' : 'none';
            mode.disabled = !group.checked;
            checks.forEach(c => c.disabled = !specific);
            count();
        }

        group.addEventListener('change', toggle);
        mode.addEventListener('change', toggle);
        checks.forEach(c => c.addEventListener('change', count));

        card.querySelector('.check-all').addEventListener('click', () => {
            rows.filter(r => r.style.display !== 'none').forEach(r => r.querySelector('input').checked = true);
            count();
        });
        card.querySelector('.uncheck-all').addEventListener('click', () => { checks.forEach(c => c.checked = false); count(); });
        card.querySelector('.group-search').addEventListener('input', function () {
            const q = this.value.trim().toLowerCase();
            // class d-flex memakai !important, jadi display:none juga harus important
            rows.forEach(r => r.dataset.name.includes(q)
                ? r.style.removeProperty('display')
                : r.style.setProperty('display', 'none', 'important'));
        });

        toggle();
    });

    // Modal: pola yang sama dengan halaman Pembayaran (.modal-overlay + class open)
    const openModal  = id => document.getElementById(id)?.classList.add('open');
    const closeModal = el => el.classList.remove('open');

    document.querySelectorAll('[data-open]').forEach(b => b.addEventListener('click', () => openModal(b.dataset.open)));
    document.querySelectorAll('.modal-overlay').forEach(overlay => {
        overlay.addEventListener('click', e => {
            if (e.target === overlay || e.target.closest('[data-close]')) closeModal(overlay);
        });
    });
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') document.querySelectorAll('.modal-overlay.open').forEach(closeModal);
    });

    // Validasi gagal: buka kembali modal yang tadi dipakai
    @if ($errors->any())
        openModal(@json($editId === '' ? 'addLetter' : 'editLetter' . $editId));
    @endif
});
</script>

@endsection