@extends('admin.app')

@section('title', 'Edit Kelas | Akademik')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/index.css') }}">
@endpush

@section('content')
    @php
        $isPrivate = ! is_null($kelas->private_package_id);

        $editData = [
            'id'                 => $kelas->id,
            'class_name'         => $kelas->class_name,
            'type'               => $isPrivate ? 'Private' : 'Reguler',
            'delivery_mode'      => $kelas->delivery_mode,
            'zoom_link'          => $kelas->zoom_link,
            'zoom_passcode'      => $kelas->zoom_passcode,
            'meeting_platform'   => $kelas->meeting_platform ?? 'zoom',
            'capacity'           => $kelas->capacity,
            'status'             => $kelas->status,
            'start_date'         => $kelas->start_date ? \Illuminate\Support\Carbon::parse($kelas->start_date)->format('Y-m-d') : '',
            'end_date'           => $kelas->end_date ? \Illuminate\Support\Carbon::parse($kelas->end_date)->format('Y-m-d') : '',
            'program_package_id' => $kelas->program_package_id,
            'private_package_id' => $kelas->private_package_id,
            'level_id'           => $kelas->level_id,
            'teacher_id'         => $kelas->teacher_id,
            'students_count'     => $kelas->students_count,
            'schedules'          => $kelas->schedules->map(fn ($s) => [
                'id'         => $s->id,
                'day'        => $s->day,
                'start_time' => substr($s->start_time, 0, 5),
                'end_time'   => substr($s->end_time, 0, 5),
                'room'       => $s->room,
                'focus'      => $s->focus,
            ])->values(),
        ];
    @endphp

<div class="kelas-create-page">
    <div class="dashboard-header">
        <div>
            <div class="eyebrow">AKADEMIK</div>
            <h1>Edit Kelas</h1>
            <p>{{ $kelas->class_name }} &mdash; perbarui data kelas dan kelola siswanya.</p>
        </div>
        <div class="dashboard-header-actions">
            <a href="{{ route('admin.kelas') }}" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
        </div>
    </div>

    @if (session('success'))
        <div class="alert-success">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="alert-error" style="margin-bottom:16px;">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert-error" style="margin-bottom:16px;">
            <strong>Data belum bisa disimpan:</strong>
            <ul style="margin:6px 0 0 18px;">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- ========================= DATA KELAS ========================= --}}
    <div class="kelas-form-card kelas-edit-card">
        <form action="{{ route('admin.kelas.update', $kelas->id) }}" method="POST" id="editKelasForm">
            @csrf
            @method('PUT')
            <input type="hidden" name="_form" value="edit">
            <input type="hidden" name="_kelas_id" id="edit_kelas_id" value="{{ $kelas->id }}">

            <div class="kelas-form-body">

                <div class="form-section">
                    <div class="form-section-title"><i class="fa-solid fa-chalkboard"></i> Informasi Kelas</div>
                    <div class="form-grid">
                        <div class="form-field full">
                            <label>Nama Kelas *</label>
                            <input type="text" name="class_name" id="edit_class_name" required>
                        </div>
                        <div class="form-field full">
                            <label>Tipe Kelas</label>
                            <div class="form-radio-group">
                                <label class="form-radio">
                                    <input type="radio" name="edit_type_display" id="edit_type_reguler" disabled> Reguler
                                </label>
                                <label class="form-radio">
                                    <input type="radio" name="edit_type_display" id="edit_type_private" disabled> Private
                                </label>
                            </div>
                            <span class="form-hint">Tipe dan paket tidak dapat diubah setelah kelas dibuat.</span>
                        </div>
                        <div class="form-field">
                            <label>Mode Kelas *</label>
                            <select name="delivery_mode" id="edit_delivery_mode" required onchange="syncRooms('edit')">
                                <option value="Offline">Offline</option>
                                <option value="Online">Online</option>
                                <option value="Home Visit">Home Visit (khusus private; per pertemuan lewat Ubah Jadwal)</option>
                            </select>
                            <span class="form-hint" id="edit_mode_hint"></span>
                        </div>
                        <div class="form-field">
                            <label>Kapasitas Minimum</label>
                            <input type="number" id="edit_capacity_min" readonly tabindex="-1" style="background:#f8fafc;color:#6b7280;cursor:not-allowed;">
                            <span class="form-hint">Mengikuti paket, tidak bisa diubah.</span>
                        </div>
                        <div class="form-field">
                            <label>Kapasitas Maksimal</label>
                            <input type="number" id="edit_capacity" readonly tabindex="-1" style="background:#f8fafc;color:#6b7280;cursor:not-allowed;">
                            <span class="form-hint" id="edit_capacity_hint"></span>
                        </div>
                        <div class="form-field">
                            <label>Status *</label>
                            <select name="status" id="edit_status" required>
                                <option value="Open">Open</option>
                                <option value="Running">Running</option>
                                <option value="Completed">Completed</option>
                                <option value="Closed">Closed</option>
                            </select>
                        </div>
                        <div class="form-field">
                            <label>Tanggal Mulai *</label>
                            <input type="date" name="start_date" id="edit_start_date" required>
                        </div>
                        <div class="form-field">
                            <label>Tanggal Selesai <span class="opt">(opsional)</span></label>
                            <input type="date" name="end_date" id="edit_end_date">
                        </div>

                        {{-- LINK KELAS ONLINE (hanya tampil saat mode Online) --}}
                        <div class="form-row-two" id="edit_zoom_fields" style="display: none;">
                            <div class="form-field full">
                                <label for="edit_meeting_platform">Platform Online</label>
                                <select name="meeting_platform" id="edit_meeting_platform" onchange="syncMeetingPlatform('edit')">
                                    <option value="zoom">Zoom</option>
                                    <option value="google_meet">Google Meet</option>
                                    <option value="discord">Discord</option>
                                    <option value="other">Lainnya</option>
                                </select>
                            </div>
                            <div class="form-field" id="edit_link_field">
                                <label for="edit_zoom_link"><span id="edit_link_label">Link Zoom</span> <span class="opt">(opsional)</span></label>
                                <input type="url" name="zoom_link" id="edit_zoom_link" placeholder="https://zoom.us/j/...">
                            </div>
                            <div class="form-field" id="edit_passcode_field">
                                <label for="edit_zoom_passcode">Passcode <span class="opt">(opsional)</span></label>
                                <input type="text" name="zoom_passcode" id="edit_zoom_passcode" maxlength="50">
                            </div>
                            <div class="form-hint zoom-hint">
                                Link ini akan muncul sebagai tombol di dashboard siswa. Kalau Zoom bermasalah, ganti platform lalu isi link Google Meet atau Discord.
                            </div>
                        </div>

                        {{-- ALAMAT HOME VISIT (hanya tampil saat mode Home Visit). Alamat diisi saat pendaftaran siswa; di sini bisa dikoreksi --}}
                        <div class="form-field full" id="edit_hv_address_wrap" style="display: none;">
                            <label>Alamat Home Visit *</label>
                            @forelse ($homeVisitEnrollments as $hv)
                                <div style="margin-bottom: 8px;">
                                    <div class="form-hint" style="margin-bottom: 2px;">{{ $hv['name'] }}</div>
                                    @if (filled($hv['address']) || $kelas->delivery_mode !== 'Home Visit')
                                        <textarea name="home_visit_addresses[{{ $hv['id'] }}]" rows="2" maxlength="500"
                                                  placeholder="Alamat lengkap rumah siswa tempat guru mengajar"
                                                  disabled>{{ old('home_visit_addresses.' . $hv['id'], $hv['address']) }}</textarea>
                                    @else
                                        <div class="form-hint">Bergabung ke kelas ini: tidak ditagih Home Visit dan tidak punya alamat sendiri.</div>
                                    @endif
                                </div>
                            @empty
                                <span class="form-hint">Belum ada siswa di kelas ini. Alamat diisi saat pendaftaran siswa.</span>
                            @endforelse
                            <span class="form-hint">Alamat ini tercetak di invoice tagihan.</span>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <div class="form-section-title"><i class="fa-solid fa-graduation-cap"></i> Program &amp; Guru</div>
                    <div class="form-grid">

                        {{-- Reguler --}}
                        <div class="form-field full" id="edit_regular_fields">
                            <div class="form-row-program-level">
                                <div class="form-group">
                                    <label for="edit_program_package_id">Paket Program</label>
                                    <select id="edit_program_package_id" disabled onchange="onPackageChange('edit')">
                                        <option value="">-</option>
                                        @foreach ($programPackages as $package)
                                            <option value="{{ $package->id }}"
                                                    data-program-id="{{ $package->program_id }}"
                                                    data-level-id="{{ $package->level_id }}"
                                                    data-max="{{ $package->max_students }}"
                                                    data-min="{{ $package->min_students }}"
                                                    data-total="{{ $package->total_meetings }}"
                                                    data-months="{{ $package->duration_months }}"
                                                    data-per-week="{{ $programPerWeek[$package->id] ?? 1 }}">
                                                {{ $package->program?->program_name }} — {{ $package->package_name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label for="edit_level_id">Level *</label>
                                    <select name="level_id" id="edit_level_id" required>
                                        <option value="">Pilih Level</option>
                                        @foreach ($levels as $level)
                                            <option value="{{ $level->id }}" data-program-id="{{ $level->program_id }}">
                                                {{ $level->category_name ? $level->category_name . ' — ' : '' }}{{ $level->level_name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>

                        {{-- Private --}}
                        <div class="form-field full" id="edit_private_fields" style="display:none;">
                            <label>Paket Private</label>
                            <select id="edit_private_package_id" disabled onchange="onPackageChange('edit')">
                                <option value="">-</option>
                                @foreach ($privatePackages as $package)
                                    <option value="{{ $package->id }}" data-max="{{ $package->max_students }}"
                                            data-min="{{ $package->min_students }}"
                                                    data-total="{{ $package->total_meetings }}"
                                            data-months="{{ $package->duration_months }}"
                                            data-per-week="{{ $privatePerWeek[$package->id] ?? 1 }}">
                                        {{ $package->package_name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="form-field full">
                            <label>Guru Pengampu</label>
                            <div class="teacher-readonly">
                                @foreach ($kelas->schedules->whereNull('effective_until') as $sc)
                                    <div>{{ $sc->day }}: {{ $sc->teacher?->name ?? 'Belum ada guru' }}</div>
                                @endforeach
                            </div>
                            <span class="form-hint">
                                Terisi otomatis setelah guru menerima. Jadwal yang masih kosong bisa diajukan di bawah.
                            </span>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <div class="form-section-title"><i class="fa-solid fa-calendar-week"></i> Jadwal Mingguan</div>

                    @if ($hasSessions)
                        <div class="lock-note">
                            <i class="fa-solid fa-lock"></i>
                            Untuk perubah jadwal pertemuan klik
                            <a href="{{ route('admin.kelas.ubah-jadwal', $kelas->id) }}">Ubah Jadwal</a>.
                        </div>
                    @endif

                    <div id="edit_schedule_rows"></div>
                    <button type="button" class="add-schedule-btn" id="edit_add_schedule_btn" onclick="addScheduleRowChecked('edit')">
                        <i class="fa-solid fa-plus"></i> Tambah Jadwal
                    </button>
                    <div class="form-hint" id="edit_schedule_hint" style="margin-top:8px;"></div>

                    @unless ($hasSessions)
                        <div class="auto-note">
                            <i class="fa-solid fa-circle-info"></i>
                            Jadwal yang sudah punya jurnal mengajar tidak bisa dihapus, hanya bisa diubah hari/jamnya.
                        </div>
                    @endunless
                </div>

                {{-- ===== Cuti & Guru Pengganti =====
                     Tampil begitu guru pengganti sudah ACC, walau Kurikulum belum review (agar tidak terlewat). --}}
                @php
                    $cutiRows = \App\Support\AdminLeaveVisibility::apply(
                        \App\Models\TeacherLeave::with(['teacher', 'replacementTeacher', 'classSchedule'])
                            ->whereHas('classSchedule', fn ($q) => $q->where('class_id', $kelas->id))
                            ->whereDate('leave_date', '>=', today())
                    )->orderBy('leave_date')->get();
                @endphp

                @if ($cutiRows->isNotEmpty())
                    <div class="form-section">
                        <div class="form-section-title"><i class="fa-solid fa-user-clock"></i> Cuti &amp; Guru Pengganti</div>

                        <div class="sd-scroll">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>Jadwal</th>
                                        <th>Guru Kelas</th>
                                        <th>Guru Pengganti</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($cutiRows as $c)
                                        <tr>
                                            <td>
                                                <div class="cand-name">{{ $c->leave_date->translatedFormat('d M Y') }}</div>
                                                <div class="cand-sub">{{ $c->request_type }}</div>
                                            </td>
                                            <td>
                                                {{ $c->classSchedule?->day }}
                                                {{ substr($c->classSchedule?->start_time ?? '', 0, 5) }}–{{ substr($c->classSchedule?->end_time ?? '', 0, 5) }}
                                            </td>
                                            <td>{{ $c->teacher?->name ?? '-' }}</td>
                                            <td>
                                                @if ($c->replacement_teacher_id)
                                                    <span class="cand-name">{{ $c->replacementTeacher?->name ?? '-' }}</span>
                                                @else
                                                    <span class="x-muted">Tanpa pengganti</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if ($c->status === 'Approved')
                                                    <span class="badge badge-completed">Disetujui Kurikulum</span>
                                                @else
                                                    <span class="badge badge-pending">Menunggu ACC Kurikulum</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        @if ($cutiRows->contains(fn ($c) => $c->status !== 'Approved'))
                            <div class="auto-note">
                                <i class="fa-solid fa-circle-info"></i>
                                Guru pengganti sudah menerima, tetapi Kurikulum belum mereview. Jika mendekati tanggal cuti, ingatkan Kurikulum.
                            </div>
                        @endif
                    </div>
                @endif
            </div>

            <div class="kelas-form-actions">
                {{-- Hapus kelas (pojok kiri). Form-nya terpisah (#deleteKelasForm) karena form tidak boleh bersarang. --}}
                {{-- Selalu bisa diklik: kalau kelas belum boleh dihapus, yang tampil adalah alasannya --}}
                <button type="button" id="deleteKelasBtn" class="btn btn-secondary" onclick="onDeleteKelasClick()"
                        style="margin-right:auto;color:#dc2626;border-color:#fecaca;@if ($deleteBlocker) opacity:.6; @endif">
                    <i class="fa-regular fa-trash-can"></i> Hapus Kelas
                </button>

                <a href="{{ route('admin.kelas') }}" class="btn btn-secondary">Batal</a>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> Simpan Perubahan</button>
            </div>
        </form>
    </div>

    {{-- ========================= AJUKAN KE GURU / GANTI GURU ========================= --}}
    @php
        $offerStatusLabel = ['Pending' => 'Menunggu jawaban', 'Rejected' => 'Ditolak', 'Accepted' => 'Diterima', 'Closed' => 'Ditutup'];

        $offerGroups = [];
        if ($offerFit->isNotEmpty()) {
            $offerGroups[] = ['title' => 'Guru yang cocok', 'count' => $offerFit->count(), 'list' => $offerFit,
                              'mode' => 'matching', 'label' => 'Ajukan Semua yang Cocok', 'empty' => null];
        } else {
            $offerGroups[] = ['title' => 'Belum ada guru yang cocok', 'count' => null, 'list' => collect(),
                              'mode' => 'all', 'label' => 'Ajukan ke Semua Guru',
                              'empty' => 'Tidak ada guru yang jam tersedianya menutup jadwal kelas ini tanpa bentrok. Ajukan ke semua guru, atau pilih guru satu per satu di bawah.'];
        }
        if ($offerOthers->isNotEmpty()) {
            $offerGroups[] = ['title' => 'Guru lain (di luar jadwal tersedia atau bentrok)', 'count' => $offerOthers->count(), 'list' => $offerOthers,
                              'mode' => $offerFit->isNotEmpty() ? 'all' : null, 'label' => 'Ajukan ke Semua Guru', 'empty' => null];
        }
    @endphp

    @php
        $offerRows  = \App\Models\ClassTeacherOffer::where('class_id', $kelas->id)->latest('updated_at')->get();
        $offerNames = \App\Models\Teacher::whereIn('id', $offerRows->pluck('teacher_id'))->pluck('name', 'id');
        $offerBadge = ['Pending' => 'badge-pending', 'Accepted' => 'badge-completed'];
    @endphp

    {{-- ========================= SUDAH DIAJUKAN KE ========================= --}}
    <div class="kelas-form-card kelas-edit-card">
        <div class="form-section">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:12px;">
                <div class="form-section-title" style="margin:0;"><i class="fa-solid fa-paper-plane"></i> Sudah Diajukan ke</div>
                <button type="button" class="btn btn-primary" onclick="openOfferModal()"
                        @disabled($openSchedules->isEmpty())
                        @style(['opacity:.5;cursor:not-allowed' => $openSchedules->isEmpty()])>
                    <i class="fa-solid fa-user-plus"></i> Ajukan ke Guru Lain
                </button>
            </div>

            @if ($openSchedules->isEmpty())
                <p class="form-hint">Semua jadwal sudah memiliki guru.</p>
            @endif

            <div class="sd-scroll">
                <table style="width:100%;text-align:left;">
                    <thead>
                        <tr><th>Guru</th><th>Hari</th><th>Status</th><th>Alasan</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($offerRows as $o)
                            @php $hari = $kelas->schedules->firstWhere('id', $o->class_schedule_id); @endphp
                            <tr>
                                <td><span class="cand-name">{{ $offerNames[$o->teacher_id] ?? '-' }}</span></td>
                                <td>{{ $o->class_schedule_id ? ($hari?->day ?? 'Jadwal lama') : 'Semua hari' }}</td>
                                <td><span class="badge {{ $offerBadge[$o->status] ?? '' }}">{{ $offerStatusLabel[$o->status] ?? $o->status }}</span></td>
                                <td>{{ $o->response_note ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4"><span class="x-muted">Belum diajukan ke guru mana pun.</span></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Modal: pilih guru untuk diajukan --}}
    <div id="offerModal" class="dk-modal" hidden>
        <div class="dk-box" role="dialog" aria-modal="true" aria-labelledby="offerTitle"
             style="max-width:640px;max-height:90vh;overflow-y:auto;">
            <h3 id="offerTitle">Ajukan ke Guru</h3>

            <div class="form-field full" style="margin:0 0 12px;">
                <label>Pengajuan di bawah ini untuk hari</label>
                <select onchange="location.href = (this.value ? '?jadwal=' + this.value : location.pathname) + '#ajukan'">
                    @if ($openSchedules->count() === $kelas->schedules->whereNull('effective_until')->count())
                        <option value="">Semua hari (1 guru)</option>
                    @endif
                    @foreach ($openSchedules as $sc)
                        <option value="{{ $sc->id }}" @selected($offerScheduleId == $sc->id)>
                            {{ $sc->day }} {{ substr($sc->start_time, 0, 5) }}
                        </option>
                    @endforeach
                </select>
            </div>

            @foreach ($offerGroups as $group)
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-top:8px;">
                    <strong>{{ $group['title'] }} @if ($group['count']) ({{ $group['count'] }}) @endif</strong>
                    @if ($group['mode'])
                        <button type="button" class="btn btn-secondary" onclick="submitOffer('{{ $group['mode'] }}')">{{ $group['label'] }}</button>
                    @endif
                </div>
                @if ($group['empty'])
                    <p class="form-hint" style="margin-bottom:8px;">{{ $group['empty'] }}</p>
                @endif
                @foreach ($group['list'] as $t)
                    <label style="display:flex;gap:8px;align-items:center;padding:6px 0;border-top:1px solid #f3f4f6;">
                        <input type="checkbox" class="offer-pick" value="{{ $t->id }}" @disabled($t->status === 'Pending')>
                        <span>{{ $t->name }}</span>
                        <small style="color:#6b7280;">
                            {{ $t->reason }}
                            @if ($t->status) &middot; {{ $offerStatusLabel[$t->status] ?? $t->status }} @endif
                        </small>
                    </label>
                @endforeach
            @endforeach

            <div class="dk-actions" style="margin-top:16px;">
                <button type="button" class="btn btn-secondary" onclick="closeOfferModal()">Batal</button>
                <button type="button" class="btn btn-primary" onclick="submitPicked()">
                    <i class="fa-solid fa-paper-plane"></i> Ajukan ke yang Dicentang
                </button>
            </div>
        </div>
    </div>

    <script>
        function openOfferModal()  { document.getElementById('offerModal').hidden = false; }
        function closeOfferModal() { document.getElementById('offerModal').hidden = true; }

        function submitPicked() {
            const ids = [...document.querySelectorAll('.offer-pick:checked')].map(c => c.value);
            ids.length ? submitOffer('selected', ids) : alert('Centang minimal satu guru.');
        }

        document.getElementById('offerModal').addEventListener('click', e => {
            if (e.target.id === 'offerModal') closeOfferModal();
        });

        // Setelah ganti hari, halaman reload dan popup terbuka lagi
        if (location.hash === '#ajukan' && @json($openSchedules->isNotEmpty())) openOfferModal();
    </script>

    {{-- Form tersembunyi untuk tombol Ajukan (terpisah dari form Edit Kelas) --}}
    <form id="offerForm" method="POST" action="{{ route('admin.kelas.offer.store', $kelas->id) }}" style="display:none;">
        @csrf
        <input type="hidden" name="mode" id="offer_mode">
        <div id="offer_ids"></div>
        <input type="hidden" name="class_schedule_id" value="{{ $offerScheduleId }}">
    </form>

    {{-- Form tersembunyi untuk tombol Hapus Kelas (terpisah dari form Edit Kelas) --}}
    <form id="deleteKelasForm" method="POST" action="{{ route('admin.kelas.destroy', $kelas->id) }}"
          data-name="{{ $kelas->class_name }}" onsubmit="return confirmDeleteKelas(this)" style="display:none;">
        @csrf
        @method('DELETE')
    </form>

    {{-- Popup konfirmasi keluarkan siswa dari kelas --}}
    <div id="removeStudentModal" class="dk-modal" hidden>
        <div class="dk-box" role="dialog" aria-modal="true" aria-labelledby="rsTitle">
            <h3 id="rsTitle">Keluarkan siswa dari kelas?</h3>
            <p><strong id="rsName"></strong> akan dikeluarkan dari kelas ini dan kembali ke daftar tunggu
               (Waiting Class), sehingga bisa ditambahkan ke kelas lain. Data pembayarannya tidak berubah.</p>
            <div class="dk-actions">
                <button type="button" class="btn btn-secondary" id="rsNo">Tidak</button>
                <button type="button" class="btn btn-primary dk-yes" id="rsYes">Ya, Keluarkan</button>
            </div>
        </div>
    </div>

    {{-- Popup informasi: kelas belum bisa dihapus + alasannya --}}
    <div id="deleteInfoModal" class="dk-modal" hidden>
        <div class="dk-box" role="dialog" aria-modal="true" aria-labelledby="diTitle">
            <h3 id="diTitle">Kelas belum bisa dihapus</h3>
            <p id="diReason"></p>
            <div class="dk-actions">
                <button type="button" class="btn btn-primary" id="diOk">Mengerti</button>
            </div>
        </div>
    </div>

    {{-- Popup konfirmasi hapus kelas --}}
    <style>
        .dk-modal { position: fixed; inset: 0; z-index: 9999; display: flex; align-items: center; justify-content: center;
                    background: rgba(15, 23, 42, .45); padding: 16px; }
        .dk-modal[hidden] { display: none; }
        .dk-box { background: #fff; border-radius: 16px; padding: 24px; width: 100%; max-width: 420px;
                  box-shadow: 0 20px 50px rgba(0, 0, 0, .25); }
        .dk-box h3 { margin: 0 0 8px; font-size: 18px; }
        .dk-box p { margin: 0 0 20px; color: #4b5563; line-height: 1.5; }
        .dk-actions { display: flex; justify-content: flex-end; gap: 8px; }
        .dk-yes { background: #dc2626 !important; border-color: #dc2626 !important; color: #fff !important; }
    </style>
    <div id="deleteKelasModal" class="dk-modal" hidden>
        <div class="dk-box" role="dialog" aria-modal="true" aria-labelledby="dkTitle">
            <h3 id="dkTitle">Hapus kelas?</h3>
            <p>Kelas <strong id="dkName"></strong> akan dihapus beserta jadwal mingguan dan semua pertemuannya.
               Tindakan ini tidak bisa dibatalkan.</p>
            <div class="dk-actions">
                <button type="button" class="btn btn-secondary" id="dkNo">Tidak</button>
                <button type="button" class="btn btn-primary dk-yes" id="dkYes">Ya, Hapus</button>
            </div>
        </div>
    </div>

    {{-- ========================= SISWA KELAS ========================= --}}
    <div class="kelas-form-card kelas-edit-card edit-students" id="studentsCard">
        <div class="form-section">
            <div class="form-section-title"><i class="fa-solid fa-users-gear"></i> Siswa Kelas</div>

            <div class="auto-note" style="margin-bottom:10px;">
                <i class="fa-solid fa-circle-info"></i>
                Menambah atau mengeluarkan siswa langsung tersimpan, tidak perlu menekan "Simpan Perubahan".
            </div>

            <div class="ms-capacity" id="ms_capacity_banner">Memuat data kelas...</div>

            <div class="ms-tabs">
                <button type="button" class="ms-tab active" data-tab="waiting" onclick="switchStudentTab('waiting')">
                    Tambah Siswa
                </button>
                <button type="button" class="ms-tab" data-tab="new" onclick="switchStudentTab('new')">
                    Daftar Siswa
                </button>
            </div>

            <div class="ms-pane" data-pane="waiting">
                <div class="ms-list" id="ms_waiting_list">
                    <div class="ms-empty">Memuat...</div>
                </div>
            </div>

            <div class="ms-pane" data-pane="new" style="display:none;">
                <div class="toolbar-search" style="margin-bottom:12px;">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" id="ms_search_input" placeholder="Ketik nama siswa...">
                </div>
                <div class="ms-list" id="ms_new_list">
                    <div class="ms-empty">Memuat...</div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<datalist id="focus_options"><option value="Membaca"><option value="Menulis"><option value="Mendengarkan"><option value="Berbicara"></datalist>
<script>
    /* Alasan kelas belum bisa dihapus (null = boleh dihapus); diperbarui saat siswa dikeluarkan */
    let deleteBlockerReason = @json($deleteBlocker);

    function onDeleteKelasClick() {
        if (deleteBlockerReason) {
            const modal = document.getElementById('deleteInfoModal');
            const ok    = document.getElementById('diOk');
            const close = () => { modal.hidden = true; };

            document.getElementById('diReason').textContent = deleteBlockerReason;
            modal.hidden = false;
            ok.focus();

            ok.onclick    = close;
            modal.onclick = e => { if (e.target === modal) close(); };
            return;
        }

        confirmDeleteKelas(document.getElementById('deleteKelasForm'));
    }

    /* Konfirmasi hapus kelas: popup Ya / Tidak */
    function confirmDeleteKelas(form) {
        const modal = document.getElementById('deleteKelasModal');
        const yes   = document.getElementById('dkYes');
        const no    = document.getElementById('dkNo');

        const close = () => { modal.hidden = true; yes.disabled = false; };

        document.getElementById('dkName').textContent = form.dataset.name;
        modal.hidden = false;
        no.focus();

        no.onclick    = close;
        modal.onclick = e => { if (e.target === modal) close(); };
        yes.onclick   = () => { yes.disabled = true; form.submit(); };

        // Form dikirim hanya setelah admin menekan "Ya"
        return false;
    }

    document.addEventListener('keydown', e => {
        if (e.key !== 'Escape') return;

        ['deleteKelasModal', 'removeStudentModal', 'deleteInfoModal'].forEach(id => {
            const modal = document.getElementById(id);
            if (modal && ! modal.hidden) modal.hidden = true;
        });
    });
</script>
<script>
    let scheduleIndex = 0;

// Daftar ruangan (dari server). Ruangan baru lewat tombol + ditambahkan ke daftar ini.
const ROOM_OPTIONS = @json($roomSuggestions);

function attrEscape(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/"/g, '&quot;')
        .replace(/</g, '&lt;');
}

function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str ?? '';
    return div.innerHTML;
}

function roomOptionsHtml(selected) {
    const list = [...ROOM_OPTIONS];

    if (selected && selected !== 'Online' && !list.includes(selected)) {
        list.push(selected);
    }

    return '<option value="">Pilih ruangan</option>' + list.map(r =>
        `<option value="${attrEscape(r)}" ${r === selected ? 'selected' : ''}>${escapeHtml(r)}</option>`
    ).join('');
}

function addRoomOption(btn) {
    const name = (prompt('Nama ruangan baru:') || '').trim();
    if (!name) return;

    const existing = ROOM_OPTIONS.find(
        r => r.toLowerCase() === name.toLowerCase()
    );

    const finalName = existing || name;
    if (!existing) ROOM_OPTIONS.push(name);

    document.querySelectorAll('.room-field select').forEach(sel => {
        const selected = sel.value;
        sel.innerHTML = roomOptionsHtml(selected);
    });

    btn.closest('.room-picker').querySelector('select').value = finalName;
}

// Ketersediaan guru
const TEACHER_AVAIL = @json($teacherAvailabilities);
const TEACHER_BUSY = @json($teacherBusy);
const DAY_ORDER = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

// Platform kelas online: label field, contoh link, dan apakah memakai passcode
const MEETING_PLATFORMS = {
    zoom:        { label: 'Link Zoom',        placeholder: 'https://zoom.us/j/...',                passcode: true  },
    google_meet: { label: 'Link Google Meet', placeholder: 'https://meet.google.com/abc-defg-hij', passcode: false },
    discord:     { label: 'Link Discord',     placeholder: 'https://discord.gg/xxxxxxx',           passcode: false },
    other:       { label: 'Link Meeting',     placeholder: 'https://...',                          passcode: false },
};

    function setValue(id, value) {
        const el = document.getElementById(id);
        if (el) el.value = value ?? '';
    }

    function setControlsDisabled(container, disabled) {
        container.querySelectorAll('select, input').forEach(el => { el.disabled = disabled; });
    }

    // Tampilkan field sesuai tipe (Reguler / Private)
    function toggleKelasType(prefix) {
        const isPrivate = document.getElementById(prefix + '_type_private').checked;
        const regular = document.getElementById(prefix + '_regular_fields');
        const priv = document.getElementById(prefix + '_private_fields');

        regular.style.display = isPrivate ? 'none' : '';
        priv.style.display = isPrivate ? '' : 'none';

        // Field yang disembunyikan dinonaktifkan supaya tidak memblokir submit (required) & tidak terkirim
        setControlsDisabled(regular, isPrivate);
        setControlsDisabled(priv, ! isPrivate);

        // Mode Home Visit hanya untuk kelas private
        const modeSelect = document.getElementById(prefix + '_delivery_mode');
        const hvOption   = modeSelect ? modeSelect.querySelector('option[value="Home Visit"]') : null;
        if (hvOption) {
            // Home Visit hanya bisa dipilih kalau kelas memang sudah Home Visit (dari convert).
            // Home Visit per pertemuan dibayar lewat "Jadikan Home Visit" di Ubah Jadwal.
            hvOption.disabled = ! isPrivate || KELAS.delivery_mode !== 'Home Visit';
            if (! isPrivate && modeSelect.value === 'Home Visit') modeSelect.value = 'Offline';
        }

        // Saat edit, paket selalu terkunci
        if (prefix === 'edit') {
            document.getElementById('edit_program_package_id').disabled = true;
            document.getElementById('edit_private_package_id').disabled = true;
        }

        onPackageChange(prefix, true);
        if (typeof syncRooms === 'function') syncRooms(prefix);
    }

    // Saat paket berubah: batasi kapasitas, filter level sesuai program, isi otomatis level HSK
    /* ============================================================
       PAKET: kapasitas & jumlah jadwal per minggu
    ============================================================ */
    function packageInfo(prefix) {
        const isPrivate = document.getElementById(prefix + '_type_private').checked;
        const sel = document.getElementById(prefix + (isPrivate ? '_private_package_id' : '_program_package_id'));
        const opt = sel ? sel.selectedOptions[0] : null;

        if (! opt || ! opt.value) return null;

        return {
            perWeek: parseInt(opt.dataset.perWeek || '1', 10),
            total:   opt.dataset.total,
            months:  opt.dataset.months,
            max:     opt.dataset.max,
        };
    }

    function scheduleRowCount(prefix) {
        return document.querySelectorAll('#' + prefix + '_schedule_rows .schedule-row').length;
    }

    function updateScheduleHint(prefix) {
        const hint = document.getElementById(prefix + '_schedule_hint');
        const info = packageInfo(prefix);

        if (! hint) return;

        if (! info) {
            hint.textContent = '';
            return;
        }

        const count = scheduleRowCount(prefix);
        const ok    = count === info.perWeek;

        hint.style.color = ok ? '#16a34a' : '#dc2626';
        hint.textContent = 'Paket ini ' + info.total + ' pertemuan dalam ' + info.months + ' bulan, '
            + 'jadi jadwal mingguan harus ' + info.perWeek + '\u00d7 per minggu (sekarang ' + count + ').';
    }

    function addScheduleRowChecked(prefix) {
        const info = packageInfo(prefix);

        if (info && scheduleRowCount(prefix) >= info.perWeek) {
            alert('Paket ini hanya ' + info.perWeek + '\u00d7 pertemuan per minggu. Hapus jadwal lain dulu kalau ingin menggantinya.');
            return;
        }

        addScheduleRow(prefix + '_schedule_rows');
    }

    function capacityHintText(prefix, students) {
        return students !== undefined ? 'Siswa terdaftar saat ini: ' + students : '';
    }

    function onPackageChange(prefix, keepLevel = false) {
        const isPrivate = document.getElementById(prefix + '_type_private').checked;
        const pkgSelect = document.getElementById(prefix + (isPrivate ? '_private_package_id' : '_program_package_id'));
        const opt = pkgSelect.selectedOptions[0];
        const capacity = document.getElementById(prefix + '_capacity');

        // Kapasitas minimum & maksimal selalu mengikuti paket (tidak bisa diubah admin)
        const capMin = document.getElementById(prefix + '_capacity_min');
        const hasPkg = !! (opt && opt.value);
        capacity.value = hasPkg ? (opt.dataset.max || '') : '';
        if (capMin) capMin.value = hasPkg ? (opt.dataset.min || '') : '';

        // Paket dipilih/diganti -> siapkan baris jadwal sebanyak kali per minggu yang diwajibkan paket
        if (! keepLevel) {
            const info = packageInfo(prefix);
            while (info && scheduleRowCount(prefix) < info.perWeek) {
                addScheduleRow(prefix + '_schedule_rows');
            }
        }
        updateScheduleHint(prefix);

        if (isPrivate) return;

        const programId = opt && opt.value ? opt.dataset.programId : '';
        const levelSelect = document.getElementById(prefix + '_level_id');

        Array.from(levelSelect.options).forEach(o => {
            if (! o.value) return;
            const match = programId && o.dataset.programId === programId;
            o.hidden = ! match;
            o.disabled = ! match;
        });

        if (! keepLevel) {
            const fixedLevel = opt && opt.value ? opt.dataset.levelId : '';
            levelSelect.value = fixedLevel || '';
        }
    }

    // Label, contoh link, dan passcode mengikuti platform online yang dipilih
    function syncMeetingPlatform(prefix) {
        const modeEl     = document.getElementById(prefix + '_delivery_mode');
        const platformEl = document.getElementById(prefix + '_meeting_platform');
        if (! modeEl || ! platformEl) return;

        const online = modeEl.value === 'Online';
        const cfg    = MEETING_PLATFORMS[platformEl.value] || MEETING_PLATFORMS.zoom;

        document.getElementById(prefix + '_link_label').textContent = cfg.label;
        document.getElementById(prefix + '_zoom_link').placeholder  = cfg.placeholder;

        const passField = document.getElementById(prefix + '_passcode_field');
        const linkField = document.getElementById(prefix + '_link_field');

        passField.style.display = cfg.passcode ? '' : 'none';
        // Tanpa passcode, kolom link melebar penuh
        linkField.classList.toggle('full', ! cfg.passcode);
        // Passcode yang disembunyikan tidak ikut terkirim
        document.getElementById(prefix + '_zoom_passcode').disabled = ! (online && cfg.passcode);
    }

    // Ruangan hanya untuk Offline (Online & Home Visit tanpa ruangan), field link online hanya untuk Online
    function syncRooms(prefix) {
        const mode      = document.getElementById(prefix + '_delivery_mode').value;
        const online    = mode === 'Online';
        const homeVisit = mode === 'Home Visit';
        const noRoom    = online || homeVisit;

        // Kelas yang sudah punya pertemuan: jadwal terkunci, KECUALI ruangan saat berganti dari Online / Home Visit -> Offline
        // (admin wajib memilih ruangan fisik). Ke Online: ruangan otomatis "Online". Ke Home Visit: ruangan dikosongkan.
        const locked = typeof HAS_SESSIONS !== 'undefined' && HAS_SESSIONS;
        const needsRooms = locked && mode === 'Offline' && KELAS.delivery_mode !== 'Offline';

        document.querySelectorAll('#' + prefix + '_schedule_rows .room-field').forEach(el => {
            el.style.display = noRoom ? 'none' : '';

            if (locked) {
                el.querySelectorAll('select, button').forEach(c => { c.disabled = ! needsRooms; });
                const add = el.querySelector('.room-add');
                if (add) add.style.display = needsRooms ? '' : 'none';
            }
        });

        const hint = document.getElementById(prefix + '_mode_hint');
        if (hint && locked) {
            if (needsRooms) {
                hint.textContent = 'Berganti ke Offline: ruangan tiap jadwal di bawah boleh dikosongkan. Kalau diisi, pertemuan yang belum berlangsung dipindah ke ruangan itu.';
            } else if (online && KELAS.delivery_mode !== 'Online') {
                hint.textContent = 'Berganti ke Online: ruangan dikosongkan dan pertemuan yang belum berlangsung memakai link online. Link bisa diisi di bawah.';
            } else if (homeVisit && KELAS.delivery_mode !== 'Home Visit') {
                hint.textContent = 'Berganti ke Home Visit: ruangan dikosongkan dan pertemuan yang belum berlangsung dijadikan Home Visit (guru ke rumah murid).';
            } else {
                hint.textContent = 'Mode bisa diganti. Pertemuan yang sudah berlangsung tidak berubah.';
            }
        }

        // Alamat Home Visit: hanya untuk mode Home Visit (yang disembunyikan tidak ikut tervalidasi/terkirim)
        const hvWrap = document.getElementById(prefix + '_hv_address_wrap');
        if (hvWrap) {
            hvWrap.style.display = homeVisit ? '' : 'none';
            hvWrap.querySelectorAll('textarea').forEach(t => { t.disabled = ! homeVisit; t.required = homeVisit; });
        }

        const zoom = document.getElementById(prefix + '_zoom_fields');
        if (zoom) {
            zoom.style.display = online ? 'grid' : 'none';
            // field tersembunyi dinonaktifkan agar tidak ikut tervalidasi/terkirim
            zoom.querySelectorAll('input, select').forEach(el => { el.disabled = ! online; });
            // passcode & label mengikuti platform (dipanggil setelah disabled di atas)
            syncMeetingPlatform(prefix);
        }
    }

    /* ============================================================
       KETERSEDIAAN GURU
       Slot yang menyambung digabung (08:00–10:00 + 10:00–12:00 = 08:00–12:00),
       logikanya sama dengan TeacherAvailability::teacherCovers() di server.
    ============================================================ */
    function slotCovered(slots, day, start, end) {
        const list = slots
            .filter(s => s.day === day)
            .sort((a, b) => a.start.localeCompare(b.start));

        let cursor = start;
        for (const s of list) {
            if (s.start > cursor) break;
            if (s.end > cursor) cursor = s.end;
            if (cursor >= end) return true;
        }
        return false;
    }

    function readScheduleRows(prefix) {
        return Array.from(document.querySelectorAll(`#${prefix}_schedule_rows .schedule-row`))
            .map(r => ({
                day:   r.querySelector('select[name$="[day]"]').value,
                start: r.querySelector('input[name$="[start_time]"]').value,
                end:   r.querySelector('input[name$="[end_time]"]').value,
            }))
            .filter(r => r.start && r.end && r.end > r.start);
    }

    function timesOverlap(aStart, aEnd, bStart, bEnd) {
        return aStart < bEnd && bStart < aEnd;
    }

    // Slot guru yang dipakai kelas lain (kelas yang sedang diedit tidak dihitung)
    function busySlotsFor(teacherId, prefix) {
        const selfId = prefix === 'edit'
            ? (Number(document.getElementById('edit_kelas_id').value) || null)
            : null;
        return (TEACHER_BUSY[teacherId] || []).filter(b => b.class_id !== selfId);
    }

    // Gambar panel "Jadwal Tersedia Guru" + peringatan jadwal yang tidak cocok
    function refreshTeacherAvailability(prefix) {
        const select = document.getElementById(prefix + '_teacher_id');
        const panel  = document.getElementById(prefix + '_avail_panel');
        const warn   = document.getElementById(prefix + '_avail_warn');
        if (! select || ! panel || ! warn) return;

        const teacherId = select.value;

        if (! teacherId) {
            panel.innerHTML = '<div class="avail-empty">Pilih guru pengampu untuk melihat jadwal tersedianya.</div>';
            warn.style.display = 'none';
            return;
        }

        const slots = TEACHER_AVAIL[teacherId] || [];
        const busy  = busySlotsFor(teacherId, prefix);

        if (! slots.length) {
            panel.innerHTML = '<div class="avail-empty">Guru ini belum memiliki jadwal tersedia. Atur ketersediaan guru terlebih dahulu.</div>';
        } else {
            const days = DAY_ORDER.filter(d => slots.some(s => s.day === d));
            panel.innerHTML = days.map(d => {
                const chips = slots.filter(s => s.day === d)
                    .map(s => `<span class="avail-chip ok">${s.start}–${s.end}</span>`)
                    .concat(busy.filter(b => b.day === d)
                        .map(b => `<span class="avail-chip busy">${b.start}–${b.end} · ${escapeHtml(b.class_name)}</span>`))
                    .join('');
                return `<div class="avail-row"><div class="avail-day">${d}</div><div class="avail-chips">${chips}</div></div>`;
            }).join('') + `<div class="avail-legend">
                <span class="avail-chip ok">tersedia</span>
                <span class="avail-chip busy">sudah terpakai kelas lain</span>
            </div>`;
        }

        // Peringatan per baris jadwal yang diisi
        const messages = [];
        readScheduleRows(prefix).forEach(r => {
            const label = `${r.day} ${r.start}–${r.end}`;

            if (! slotCovered(slots, r.day, r.start, r.end)) {
                messages.push(`${label}: di luar jadwal tersedia guru.`);
            }

            const clash = busy.find(b => b.day === r.day && timesOverlap(r.start, r.end, b.start, b.end));
            if (clash) {
                messages.push(`${label}: bentrok dengan kelas "${clash.class_name}" (${clash.start}–${clash.end}).`);
            }
        });

        warn.innerHTML = messages.map(m => `<div>⚠ ${escapeHtml(m)}</div>`).join('');
        warn.style.display = messages.length ? '' : 'none';
    }

    function addScheduleRow(containerId, values = {}) {
        const wrap = document.getElementById(containerId);
        const prefix = containerId.replace('_schedule_rows', '');
        const i = scheduleIndex++;
        const room = values.room && values.room !== 'Online' ? values.room : '';

        const row = document.createElement('div');
        row.className = 'schedule-row';
        row.innerHTML = `
            <input type="hidden" name="schedules[${i}][id]" value="${values.id ?? ''}">
            <div class="form-field">
                <label>Hari</label>
                <select name="schedules[${i}][day]" required>
                    <option>Senin</option><option>Selasa</option><option>Rabu</option>
                    <option>Kamis</option><option>Jumat</option><option>Sabtu</option><option>Minggu</option>
                </select>
            </div>
            <div class="form-field">
                <label>Jam Mulai</label>
                <input type="time" name="schedules[${i}][start_time]" required>
            </div>
            <div class="form-field">
                <label>Jam Selesai</label>
                <input type="time" name="schedules[${i}][end_time]" required>
            </div>
            <div class="form-field room-field">
                <label>Ruangan</label>
                <div class="room-picker">
                    <select name="schedules[${i}][room]">${roomOptionsHtml(room)}</select>
                    <button type="button" class="room-add" title="Tambah ruangan baru" onclick="addRoomOption(this)">+</button>
                </div>
            </div>
            <button type="button" class="schedule-remove">
                <i class="fa-solid fa-trash"></i>
            </button>`;
            if (values.day) {
                row.querySelector('select[name$="[day]"]').value = values.day;
            }
            if (values.start_time) {
                row.querySelector('input[name$="[start_time]"]').value = values.start_time;
            }
            if (values.end_time) {
                row.querySelector('input[name$="[end_time]"]').value = values.end_time;
            }

            @if (\Illuminate\Support\Str::contains($kelas->programPackage?->program?->program_name ?? '', 'daily activity', true))
                const focus = document.createElement('div');
                focus.className = 'form-field focus-field';
                focus.style.cssText = 'grid-column:1/-1; flex:0 0 100%;';
                focus.innerHTML = `<label>Fokus Pembelajaran</label>
                    <input type="text" name="${values.id ? `focus[${values.id}]` : `schedules[${i}][focus]`}" list="focus_options" maxlength="100">`;
                const focusInput = focus.querySelector('input');
                focusInput.value = values.focus || '';
                row.style.flexWrap = 'wrap';
                row.appendChild(focus);
                // tetap bisa diisi walau hari/jam dikunci
                setTimeout(() => focusInput.disabled = false);
            @endif

            // Setiap perubahan jadwal -> hitung ulang guru yang tersedia
            row.addEventListener('input', () => refreshTeacherAvailability(prefix));
            row.addEventListener('change', () => refreshTeacherAvailability(prefix));

            row.querySelector('.schedule-remove').addEventListener('click', () => {
                row.remove();
                refreshTeacherAvailability(prefix);
                updateScheduleHint(prefix);
            });

            wrap.appendChild(row);
            syncRooms(prefix);
            refreshTeacherAvailability(prefix);
            updateScheduleHint(prefix);

    }

    // Isi seluruh field form dari satu objek data
    function fillKelasForm(prefix, data) {
        setValue(prefix + '_class_name', data.class_name);
        document.getElementById(prefix + (data.type === 'Private' ? '_type_private' : '_type_reguler')).checked = true;
        setValue(prefix + '_delivery_mode', data.delivery_mode || 'Offline');
        setValue(prefix + '_capacity', data.capacity);
        setValue(prefix + '_start_date', data.start_date);
        setValue(prefix + '_end_date', data.end_date);
        setValue(prefix + '_status', data.status || 'Open');
        setValue(prefix + '_teacher_id', data.teacher_id);
        setValue(prefix + '_meeting_platform', data.meeting_platform || 'zoom');
        setValue(prefix + '_zoom_link', data.zoom_link);
        setValue(prefix + '_zoom_passcode', data.zoom_passcode);
        setValue(prefix + '_program_package_id', data.program_package_id);
        setValue(prefix + '_private_package_id', data.private_package_id);

        toggleKelasType(prefix);
        onPackageChange(prefix, true);
        setValue(prefix + '_level_id', data.level_id);

        const rows = document.getElementById(prefix + '_schedule_rows');
        rows.innerHTML = '';
        const schedules = Object.values(data.schedules || {});
        if (schedules.length) {
            schedules.forEach(s => addScheduleRow(prefix + '_schedule_rows', s));
        } else {
            addScheduleRow(prefix + '_schedule_rows');
        }

        syncRooms(prefix);
        refreshTeacherAvailability(prefix);

        if (prefix === 'edit') {
            const hint = document.getElementById('edit_capacity_hint');
            hint.textContent = capacityHintText('edit', data.students_count);
        }
    }


    /* ============================================================
       HALAMAN EDIT: isi form + kunci jadwal bila sudah ada pertemuan
    ============================================================ */
    const KELAS        = @json($editData);
    const HAS_SESSIONS = @json($hasSessions);
    const OLD_INPUT    = @json(old());
    const CSRF_TOKEN   = @json(csrf_token());
    const URL_STUDENTS = {
        list:   @json(route('admin.kelas.students', $kelas->id)),
        search: @json(route('admin.kelas.students.search', $kelas->id)),
        enroll: @json(route('admin.kelas.students.store', $kelas->id)),
        remove: @json(route('admin.kelas.students.destroy', [$kelas->id, '__ID__'])),
    };

    function lockSchedule() {
        // Mode kelas (edit_delivery_mode) sengaja TIDAK dikunci: boleh diganti Offline / Online / Home Visit
        ['edit_start_date', 'edit_end_date'].forEach(id => {
            document.getElementById(id).disabled = true;
        });
        // input hidden (id jadwal) tetap aktif supaya ruangan baru bisa dicocokkan di server
        document.querySelectorAll('#edit_schedule_rows input:not([type=hidden]), #edit_schedule_rows select, #edit_schedule_rows button')
            .forEach(el => { el.disabled = true; });
        document.querySelectorAll('#edit_schedule_rows .schedule-remove, #edit_schedule_rows .room-add')
            .forEach(el => { el.style.display = 'none'; });
        document.getElementById('edit_add_schedule_btn').style.display = 'none';

        // Setelah dikunci, atur ulang ruangan sesuai mode yang dipilih
        syncRooms('edit');
    }

    document.addEventListener('DOMContentLoaded', function () {
        const editForm = document.getElementById('editKelasForm');
        if (editForm) {
            editForm.addEventListener('submit', function (e) {
                // Jadwal belum dikunci: jumlahnya harus sesuai kali per minggu paket
                if (! HAS_SESSIONS) {
                    const info = packageInfo('edit');
                    if (info && scheduleRowCount('edit') !== info.perWeek) {
                        e.preventDefault();
                        alert('Jadwal mingguan harus ' + info.perWeek + '\u00d7 per minggu sesuai paket (sekarang '
                            + scheduleRowCount('edit') + ').');
                        return;
                    }
                }

                const mode = document.getElementById('edit_delivery_mode').value;
                if (HAS_SESSIONS && mode !== KELAS.delivery_mode) {
                    const msg = 'Mode kelas diganti dari ' + KELAS.delivery_mode + ' ke ' + mode + '.\n'
                        + 'Ruangan dan pertemuan yang belum berlangsung akan ikut diubah. Lanjutkan?';
                    if (! confirm(msg)) e.preventDefault();
                }
            });
        }

        // Tipe & paket tidak bisa diubah: selalu ikut data kelas, abaikan input lama
        fillKelasForm('edit', Object.assign({}, KELAS, OLD_INPUT, {
            type: KELAS.type,
            program_package_id: KELAS.program_package_id,
            private_package_id: KELAS.private_package_id,
        }));

        if (HAS_SESSIONS) lockSchedule();

        loadStudentsPanel();
    });

    /* ============================================================
       SISWA KELAS
    ============================================================ */
    let msIsFull = false;
    let msSearchTimer;
    let msEnrolledStudents = [];

    function loadStudentsPanel(keepTab = false) {
        msIsFull = false;
        msEnrolledStudents = [];

        document.getElementById('ms_capacity_banner').textContent = 'Memuat data kelas...';
        document.getElementById('ms_capacity_banner').className = 'ms-capacity';
        document.getElementById('ms_waiting_list').innerHTML = '<div class="ms-empty">Memuat...</div>';
        document.getElementById('ms_new_list').innerHTML = '<div class="ms-empty">Memuat...</div>';
        document.getElementById('ms_search_input').value = '';

        if (! keepTab) switchStudentTab('waiting');

        fetch(URL_STUDENTS.list, { headers: { 'Accept': 'application/json' } })
            .then(r => { if (! r.ok) throw new Error(); return r.json(); })
            .then(data => {
                msIsFull = data.kelas.is_full;
                renderCapacityBanner(data.kelas);

                // Siswa yang sudah terdaftar ditampilkan di tab "Siswa Baru" (nonaktif, tanpa jadwal)
                msEnrolledStudents = data.enrolled.map(s => ({
                    enrollment_id: s.enrollment_id,
                    student_id: s.student_id,
                    name: s.name,
                    status: s.status,
                    remove_blocker: s.remove_blocker,
                    already_in_class: true,
                    schedules: [],
                }));
                renderNewListDefault();
                setDeleteBlocker(data.delete_blocker);

                const list = document.getElementById('ms_waiting_list');
                if (! data.waiting.length) {
                    list.innerHTML = '<div class="ms-empty">Tidak ada siswa di daftar tunggu untuk program/level ini.</div>';
                    return;
                }
                list.innerHTML = data.waiting.map(s => renderStudentItem(s, 'waiting')).join('');
            })
            .catch(() => {
                document.getElementById('ms_waiting_list').innerHTML = '<div class="ms-empty">Gagal memuat data.</div>';
                document.getElementById('ms_new_list').innerHTML = '<div class="ms-empty">Gagal memuat data.</div>';
            });
    }

    function formatScheduleList(schedules) {
        if (! schedules || ! schedules.length) return 'Belum ada jadwal tersimpan';
        return schedules.map(s => `${s.day} ${s.start_time}–${s.end_time}`).join(', ');
    }

    // Tampilan awal tab "Siswa Baru": siswa yang sudah terdaftar (nonaktif), sebelum admin mengetik pencarian
    function renderNewListDefault() {
        const list = document.getElementById('ms_new_list');
        const hint = '<div class="ms-new-hint">Ketik nama untuk mencari siswa lain yang bisa ditambahkan.</div>';

        if (! msEnrolledStudents.length) {
            list.innerHTML = hint + '<div class="ms-empty">Belum ada siswa di kelas ini.</div>';
            return;
        }
        list.innerHTML = hint + msEnrolledStudents.map((s, i) => renderEnrolledItem(s, i)).join('');
    }

    // Tombol Hapus Kelas aktif hanya kalau tidak ada penghalang (mis. semua siswa sudah dikeluarkan)
    function setDeleteBlocker(reason) {
        const btn = document.getElementById('deleteKelasBtn');
        if (! btn) return;

        deleteBlockerReason = reason || null;
        btn.style.opacity = reason ? '.6' : '';
    }

    // Siswa yang sudah di kelas ini: tombol "Keluarkan" (nonaktif + alasan kalau belum boleh)
    function renderEnrolledItem(s, index) {
        const blocker = s.remove_blocker;

        return `<div class="ms-item">
            <div>
                <div class="ms-item-name">${escapeHtml(s.name)}</div>
                <div class="ms-item-sub">${escapeHtml(s.status || '')}</div>
                ${blocker ? `<div class="ms-item-schedule" style="color:#b45309;">${escapeHtml(blocker)}</div>` : ''}
            </div>
            <button type="button" class="btn btn-secondary btn-sm"
                style="color:#dc2626;border-color:#fecaca;" ${blocker ? 'disabled' : ''}
                onclick="askRemoveStudent(${index})">
                Keluarkan
            </button>
        </div>`;
    }

    function askRemoveStudent(index) {
        const s     = msEnrolledStudents[index];
        const modal = document.getElementById('removeStudentModal');
        const yes   = document.getElementById('rsYes');
        const no    = document.getElementById('rsNo');
        const close = () => { modal.hidden = true; yes.disabled = false; yes.textContent = 'Ya, Keluarkan'; };

        if (! s) return;

        document.getElementById('rsName').textContent = s.name;
        modal.hidden = false;
        no.focus();

        no.onclick    = close;
        modal.onclick = e => { if (e.target === modal) close(); };
        yes.onclick   = () => {
            yes.disabled = true;
            yes.textContent = 'Menyimpan...';

            fetch(URL_STUDENTS.remove.replace('__ID__', s.enrollment_id), {
                method: 'DELETE',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN },
            })
                .then(async (r) => {
                    const data = await r.json().catch(() => ({}));
                    close();

                    if (! r.ok) {
                        alert(data.errors ? Object.values(data.errors).flat().join(' ') : (data.message || 'Gagal mengeluarkan siswa.'));
                    }
                    // Isian form di atas tidak ikut hilang: cukup muat ulang panel siswa
                    loadStudentsPanel(true);
                })
                .catch(() => {
                    close();
                    alert('Gagal menghubungi server.');
                });
        };
    }

    function renderCapacityBanner(kelas) {
        const el = document.getElementById('ms_capacity_banner');
        el.textContent = `Siswa terdaftar: ${kelas.students_count}/${kelas.capacity}`
            + (kelas.is_full ? ' — Kelas penuh, tidak bisa menambah siswa lagi.' : '');
        el.className = 'ms-capacity' + (kelas.is_full ? ' is-full' : '');

        document.getElementById('edit_capacity_hint').textContent = capacityHintText('edit', kelas.students_count);
    }

    function switchStudentTab(tab) {
        document.querySelectorAll('.ms-tab').forEach(b => b.classList.toggle('active', b.dataset.tab === tab));
        document.querySelectorAll('.ms-pane').forEach(p => p.style.display = p.dataset.pane === tab ? '' : 'none');
    }

    document.getElementById('ms_search_input').addEventListener('input', function () {
        clearTimeout(msSearchTimer);
        const q = this.value.trim();
        msSearchTimer = setTimeout(() => searchNewStudents(q), 400);
    });

    function searchNewStudents(q) {
        const list = document.getElementById('ms_new_list');

        if (! q) {
            renderNewListDefault();
            return;
        }
        list.innerHTML = '<div class="ms-empty">Mencari...</div>';

        fetch(`${URL_STUDENTS.search}?q=${encodeURIComponent(q)}`, { headers: { 'Accept': 'application/json' } })
            .then(r => r.json())
            .then(data => {
                if (! data.students.length) {
                    list.innerHTML = '<div class="ms-empty">Tidak ada siswa yang cocok.</div>';
                    return;
                }
                list.innerHTML = data.students.map(s => renderStudentItem(s, 'new')).join('');
            })
            .catch(() => {
                list.innerHTML = '<div class="ms-empty">Gagal mencari data.</div>';
            });
    }

    function renderStudentItem(s, source) {
        const disabled = s.already_in_class || msIsFull;
        const label = s.already_in_class ? 'Sudah di kelas ini' : (msIsFull ? 'Kelas penuh' : 'Tambahkan');
        const idValue = source === 'waiting' ? s.enrollment_id : s.student_id;

        // Jadwal hanya relevan untuk siswa yang BELUM masuk kelas ini
        const scheduleHtml = s.already_in_class
            ? ''
            : `<div class="ms-item-schedule">${escapeHtml(formatScheduleList(s.schedules))}</div>`;

        return `<div class="ms-item">
            <div>
                <div class="ms-item-name">${escapeHtml(s.name)}</div>
                ${s.join_date ? `<div class="ms-item-sub">Bergabung ${s.join_date}</div>` : ''}
                ${scheduleHtml}
            </div>
            <button type="button" class="btn btn-primary btn-sm" ${disabled ? 'disabled' : ''}
                onclick="submitEnroll('${source}', ${idValue}, this)">
                ${label}
            </button>
        </div>`;
    }

    function submitEnroll(source, id, button) {
        button.disabled = true;
        button.textContent = 'Menyimpan...';

        const body = source === 'waiting' ? { source, enrollment_id: id } : { source, student_id: id };

        fetch(URL_STUDENTS.enroll, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': CSRF_TOKEN,
            },
            body: JSON.stringify(body),
        })
            .then(async (r) => {
                const data = await r.json().catch(() => ({}));
                if (! r.ok) {
                    const msg = data.errors ? Object.values(data.errors).flat().join(' ') : (data.message || 'Gagal menambahkan siswa.');
                    alert(msg);
                    button.disabled = false;
                    button.textContent = 'Tambahkan';
                    return;
                }
                // Isian form di atas tidak ikut hilang: cukup muat ulang panel siswa
                loadStudentsPanel(true);
            })
            .catch(() => {
                alert('Gagal menghubungi server.');
                button.disabled = false;
                button.textContent = 'Tambahkan';
            });
    }

    // Enter di kolom cari jangan menggeser halaman / men-submit apa pun
    document.getElementById('ms_search_input').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') e.preventDefault();
    });

    /* ============================================================
       AJUKAN KE GURU (panel di bawah form)
    ============================================================ */
    function submitOffer(mode, ids = []) {
        document.getElementById('offer_mode').value = mode;
        document.getElementById('offer_ids').innerHTML = ids
            .map(id => `<input type="hidden" name="teacher_ids[]" value="${id}">`)
            .join('');
        document.getElementById('offerForm').submit();
    }
</script>
@endpush