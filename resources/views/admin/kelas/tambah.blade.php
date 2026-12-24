@extends('admin.app')

@section('title', 'Tambah Kelas | Akademik')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/index.css') }}">
@endpush

@section('content')
<div class="kelas-create-page">
    <div class="dashboard-header">
        <div>
            <div class="eyebrow">AKADEMIK</div>
            <h1>Tambah Kelas</h1>
            <p>Buat kelas Reguler atau Private beserta jadwal mingguannya.</p>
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

    <div class="kelas-form-card">
            <form action="{{ route('admin.kelas.store') }}" method="POST" id="addKelasForm">
                @csrf
                <input type="hidden" name="_form" value="add">

                <div class="kelas-form-body">

                    <div class="form-section">
                        <div class="form-section-title"><i class="fa-solid fa-chalkboard"></i> Informasi Kelas</div>
                        <div class="form-grid">
                            <div class="form-field full">
                                <label>Nama Kelas *</label>
                                <input type="text" name="class_name" id="add_class_name" required placeholder="mis. Maochong 1A">
                            </div>
                            <div class="form-field full">
                                <label>Tipe Kelas *</label>
                                <div class="form-radio-group">
                                    <label class="form-radio">
                                        <input type="radio" name="type" value="Reguler" id="add_type_reguler" checked onchange="toggleKelasType('add')"> Reguler
                                    </label>
                                    <label class="form-radio">
                                        <input type="radio" name="type" value="Private" id="add_type_private" onchange="toggleKelasType('add')"> Private
                                    </label>
                                </div>
                            </div>
                            <div class="form-field full">
                                <label>Mode Kelas *</label>
                                <select name="delivery_mode" id="add_delivery_mode" required onchange="syncRooms('add')">
                                    <option value="Offline">Offline</option>
                                    <option value="Online">Online</option>
                                </select>
                            </div>

                            {{-- LINK KELAS ONLINE (hanya tampil saat mode Online) --}}
                            <div class="form-row-two" id="add_zoom_fields" style="display: none;">

                                <div class="form-field full">
                                    <label for="add_meeting_platform">Platform Online</label>
                                    <select name="meeting_platform" id="add_meeting_platform" onchange="syncMeetingPlatform('add')">
                                        <option value="zoom">Zoom</option>
                                        <option value="google_meet">Google Meet</option>
                                        <option value="discord">Discord</option>
                                        <option value="other">Lainnya</option>
                                    </select>
                                </div>

                                <div class="form-field" id="add_link_field">
                                    <label for="add_zoom_link">
                                        <span id="add_link_label">Link Zoom</span> <span class="opt">(opsional)</span>
                                    </label>

                                    <input
                                        type="url"
                                        name="zoom_link"
                                        id="add_zoom_link"
                                        placeholder="https://zoom.us/j/..."
                                    >
                                </div>

                                <div class="form-field" id="add_passcode_field">
                                    <label for="add_zoom_passcode">
                                        Passcode <span class="opt">(opsional)</span>
                                    </label>

                                    <input
                                        type="text"
                                        name="zoom_passcode"
                                        id="add_zoom_passcode"
                                        maxlength="50"
                                    >
                                </div>

                                <div class="form-hint zoom-hint">
                                    Link ini akan muncul sebagai tombol di dashboard siswa. Kalau Zoom bermasalah, ganti platform lalu isi link Google Meet atau Discord.
                                </div>
                            </div>

                            <div class="form-field">
                                <label>Tanggal Mulai *</label>
                                <input type="date" name="start_date" id="add_start_date" required>
                            </div>
                            <div class="form-field">
                                <label>Tanggal Selesai <span class="opt">(opsional)</span></label>
                                <input type="date" name="end_date" id="add_end_date">
                            </div>

                            {{-- LINK KELAS ONLINE (hanya tampil saat mode Online)
                            <div class="form-row-two" id="add_zoom_fields" style="display: none;">

                                <div class="form-field full">
                                    <label for="add_meeting_platform">Platform Online</label>
                                    <select name="meeting_platform" id="add_meeting_platform" onchange="syncMeetingPlatform('add')">
                                        <option value="zoom">Zoom</option>
                                        <option value="google_meet">Google Meet</option>
                                        <option value="discord">Discord</option>
                                        <option value="other">Lainnya</option>
                                    </select>
                                </div>

                                <div class="form-field" id="add_link_field">
                                    <label for="add_zoom_link">
                                        <span id="add_link_label">Link Zoom</span> <span class="opt">(opsional)</span>
                                    </label>

                                    <input
                                        type="url"
                                        name="zoom_link"
                                        id="add_zoom_link"
                                        placeholder="https://zoom.us/j/..."
                                    >
                                </div>

                                <div class="form-field" id="add_passcode_field">
                                    <label for="add_zoom_passcode">
                                        Passcode <span class="opt">(opsional)</span>
                                    </label>

                                    <input
                                        type="text"
                                        name="zoom_passcode"
                                        id="add_zoom_passcode"
                                        maxlength="50"
                                    >
                                </div>

                                <div class="form-hint zoom-hint">
                                    Link ini akan muncul sebagai tombol di dashboard siswa. Kalau Zoom bermasalah, ganti platform lalu isi link Google Meet atau Discord.
                                </div>

                            </div> --}}
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-section-title"><i class="fa-solid fa-graduation-cap"></i> Program &amp; Guru</div>
                        <div class="form-grid">

                            {{-- Reguler --}}
                            <div class="form-field full" id="add_regular_fields">
                                <div class="form-row-program-level">

                                    {{-- Paket Program --}}
                                    <div class="form-group">
                                        <label for="add_program_package_id">
                                            Paket Program *
                                        </label>

                                        <select
                                            name="program_package_id"
                                            id="add_program_package_id"
                                            required
                                            onchange="onPackageChange('add')"
                                        >
                                            <option value="">Pilih Paket Program</option>

                                            @foreach ($programPackages as $package)
                                                @continue(! $package->is_active)

                                                <option
                                                    value="{{ $package->id }}"
                                                    data-program-id="{{ $package->program_id }}"
                                                    data-level-id="{{ $package->level_id }}"
                                                    data-max="{{ $package->max_students }}"
                                                    data-min="{{ $package->min_students }}"
                                                data-total="{{ $package->total_meetings }}"
                                                    data-months="{{ $package->duration_months }}"
                                                    data-per-week="{{ $programPerWeek[$package->id] ?? 1 }}"
                                                >
                                                    {{ $package->program?->program_name }}
                                                    — {{ $package->package_name }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>

                                    {{-- Level --}}
                                    <div class="form-group">
                                        <label for="add_level_id">
                                            Level *
                                        </label>

                                        <select
                                            name="level_id"
                                            id="add_level_id"
                                            required
                                        >
                                            <option value="">Pilih Level</option>

                                            @foreach ($levels as $level)
                                                <option
                                                    value="{{ $level->id }}"
                                                    data-program-id="{{ $level->program_id }}"
                                                >
                                                    {{ $level->category_name ? $level->category_name . ' — ' : '' }}{{ $level->level_name }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <div class="form-field">
                                        <label>Kapasitas Minimum</label>
                                        <input type="number" id="add_capacity_min" readonly tabindex="-1"
                                            placeholder="Mengikuti paket"
                                            style="background:#f8fafc;color:#6b7280;cursor:not-allowed;">
                                    </div>

                                    <div class="form-field">
                                        <label>Kapasitas Maksimal</label>
                                        <input type="number" id="add_capacity" readonly tabindex="-1"
                                            placeholder="Mengikuti paket"
                                            style="background:#f8fafc;color:#6b7280;cursor:not-allowed;">
                                    </div>

                                </div>
                            </div>

                            {{-- Private --}}
                            <div class="form-field full" id="add_private_fields" style="display:none;">
                                <label>Paket Private *</label>
                                <select name="private_package_id" id="add_private_package_id" onchange="onPackageChange('add')">
                                    <option value="">Pilih Paket Private</option>
                                    @foreach ($privatePackages as $package)
                                        @continue(! $package->is_active)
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
                                <div class="form-section-title"><i class="fa-solid fa-calendar-week"></i> Jadwal Mingguan</div>
                                <div id="add_schedule_rows"></div>
                                <button type="button" class="add-schedule-btn" onclick="addScheduleRowChecked('add')">
                                    <i class="fa-solid fa-plus"></i> Tambah Jadwal
                                </button>
                                <div class="form-hint" id="add_schedule_hint" style="margin-top:8px;"></div>
                                <div class="avail-warn" id="add_avail_warn" style="display:none;"></div>
                                <div class="auto-note">
                                    <i class="fa-solid fa-circle-info"></i>
                                    Jadwal ini menjadi pola sesi mingguan kelas dan dipakai untuk mencatat jurnal mengajar.
                                </div>
                            </div>

                        </div>
                    </div>
                </div>

                <div class="kelas-form-actions">
                    <a href="{{ route('admin.kelas') }}" class="btn btn-secondary">Batal</a>
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> Simpan Kelas</button>
                </div>
            </form>
    </div>
</div>
@endsection

@push('scripts')
<datalist id="focus_options"><option value="Membaca"><option value="Menulis"><option value="Mendengarkan"><option value="Berbicara"></datalist>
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

// "Kelas Atas", "kelas atas" dan "Atas" dianggap satu ruangan
function normRoom(r) {
    return String(r ?? '').toLowerCase().replace(/\s+/g, ' ').trim().replace(/^kelas\s+/, '');
}

function canonicalRoom(r) {
    const key = normRoom(r);
    return ROOM_OPTIONS.find(o => normRoom(o) === key) || r;
}

function roomOptionsHtml(selected) {
    const list = [...ROOM_OPTIONS];

    if (selected && selected !== 'Online') {
        selected = canonicalRoom(selected);

        if (!list.includes(selected)) list.push(selected);
    }

    return '<option value="">Pilih ruangan</option>' + list.map(r =>
        `<option value="${attrEscape(r)}" ${r === selected ? 'selected' : ''}>${escapeHtml(r)}</option>`
    ).join('');
}

function addRoomOption(btn) {
    const name = (prompt('Nama ruangan baru:') || '').trim();
    if (!name) return;

    const existing = ROOM_OPTIONS.find(
        r => normRoom(r) === normRoom(name)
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

        // Saat edit, paket selalu terkunci
        if (prefix === 'edit') {
            document.getElementById('edit_program_package_id').disabled = true;
            document.getElementById('edit_private_package_id').disabled = true;
        }

        onPackageChange(prefix, true);
    }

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

        if (document.getElementById(prefix + '_type_private').checked) {
            const valid = count >= 1 && count <= info.total;
            hint.style.color = valid ? '#16a34a' : '#dc2626';
            hint.textContent = 'Private: jadwal bebas, boleh lebih dari sekali seminggu (maksimal '
                + info.total + ', sekarang ' + count + '). Total tetap ' + info.total + ' pertemuan.';
            return;
        }

        hint.style.color = count === info.perWeek ? '#16a34a' : '#dc2626';
        hint.textContent = 'Paket ini ' + info.total + ' pertemuan dalam ' + info.months + ' bulan, '
            + 'jadi jadwal mingguan harus ' + info.perWeek + '\u00d7 per minggu (sekarang ' + count + ').';
    }

    function addScheduleRowChecked(prefix) {
        const info = packageInfo(prefix);

        const isPrivate = document.getElementById(prefix + '_type_private').checked;
        const limit = info ? (isPrivate ? info.total : info.perWeek) : 0;

        if (info && scheduleRowCount(prefix) >= limit) {
            alert('Maksimal ' + limit + ' jadwal untuk paket ini. Hapus jadwal lain dulu kalau ingin menggantinya.');
            return;
        }

        addScheduleRow(prefix + '_schedule_rows');
        updateScheduleHint(prefix);
    }

    // Saat paket berubah: isi kapasitas, siapkan jadwal per minggu, filter level sesuai program, isi otomatis level HSK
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

    // Ruangan hanya untuk Offline, field link online hanya untuk Online
    function syncRooms(prefix) {
        const online = document.getElementById(prefix + '_delivery_mode').value === 'Online';

        document.querySelectorAll('#' + prefix + '_schedule_rows .room-field').forEach(el => {
            el.style.display = online ? 'none' : '';
        });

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

    /* ============================================================
       AJUKAN KE GURU, per baris jadwal (per hari)
    ============================================================ */
    const OFFER_TEACHERS = {{ Illuminate\Support\Js::from($teachers->where('status', 'Active')->values()) }};

    function addOfferSection(row, i, values) {
        const picked = Object.values(values.offer_teacher_ids || {}).map(String);
        const box = document.createElement('div');
        box.className = 'form-field schedule-offer';
        box.style.cssText = 'grid-column:1/-1; flex:0 0 100%;';
        box.innerHTML = `
            <label>Ajukan ke Guru (hari ini)</label>
            <select name="schedules[${i}][offer_mode]" class="offer-mode">
                <option value="selected">Guru yang dicentang</option>
                <option value="matching">Semua guru yang cocok</option>
                <option value="all">Semua guru</option>
                <option value="none">Jangan ajukan dulu</option>
            </select>
            <div class="offer-list">${OFFER_TEACHERS.map(t => `
                <label class="form-radio offer-item">
                    <input type="checkbox" name="schedules[${i}][offer_teacher_ids][]" value="${t.id}">
                    ${escapeHtml(t.name)} <span class="offer-badge"></span>
                </label>`).join('')}</div>`;

        const mode = box.querySelector('.offer-mode');
        if (values.offer_mode) {
            mode.value = values.offer_mode;
            row.dataset.modeTouched = '1';
            row.dataset.picked = '1';
            box.querySelectorAll('input').forEach(cb => cb.checked = picked.includes(cb.value));
        }
        mode.addEventListener('change', () => row.dataset.modeTouched = '1');
        box.querySelector('.offer-list').addEventListener('change', () => row.dataset.picked = '1');

        row.style.flexWrap = 'wrap';
        row.appendChild(box);
    }

    // Fokus hanya untuk kelas reguler Daily Activity
    function toggleFocus() {
        const opt = document.getElementById('add_program_package_id').selectedOptions[0];
        const daily = ! document.getElementById('add_type_private').checked
            && /daily activity/i.test(opt ? opt.textContent : '');

        document.querySelectorAll('#add_schedule_rows .focus-field').forEach(el => {
            el.style.display = daily ? '' : 'none';
            el.querySelector('input').disabled = ! daily;
        });
    }
    document.addEventListener('change', () => toggleFocus());

    function refreshOfferList() {
        toggleFocus();
        document.querySelectorAll('#add_schedule_rows .schedule-row').forEach(row => {
            const day   = row.querySelector('select[name$="[day]"]').value;
            const start = row.querySelector('input[name$="[start_time]"]').value;
            const end   = row.querySelector('input[name$="[end_time]"]').value;
            const ready = start && end && end > start;
            const list  = row.querySelector('.offer-list');
            const mode  = row.querySelector('.offer-mode');
            let fitCount = 0;

            list.querySelectorAll('.offer-item').forEach(el => {
                const id    = el.querySelector('input').value;
                const clash = ready && busySlotsFor(id, 'add')
                    .some(b => b.day === day && timesOverlap(start, end, b.start, b.end));
                const fits  = ready && ! clash && slotCovered(TEACHER_AVAIL[id] || [], day, start, end);

                if (fits) fitCount++;
                el.dataset.fits = fits ? '1' : '';
                el.classList.toggle('fits', fits);
                el.querySelector('.offer-badge').textContent =
                    ! ready ? '' : (fits ? 'cocok' : (clash ? 'bentrok' : 'di luar jadwal'));
            });

            if (ready && ! row.dataset.modeTouched) mode.value = fitCount ? 'selected' : 'all';

            list.querySelectorAll('.offer-item').forEach(el => {
                const cb = el.querySelector('input');
                if (mode.value === 'all') cb.checked = true;
                else if (mode.value === 'matching') cb.checked = !! el.dataset.fits;
                else if (mode.value === 'none') cb.checked = false;
                else if (! row.dataset.picked) cb.checked = !! el.dataset.fits;
            });
            list.classList.toggle('is-disabled', mode.value !== 'selected');
        });
    }

    // Gambar panel "Jadwal Tersedia Guru" + peringatan jadwal yang tidak cocok
    function refreshTeacherAvailability(prefix) {
        // Halaman Tambah tidak punya pilihan guru tunggal: yang diperbarui daftar pengajuan
        if (prefix === 'add') { refreshOfferList(); return; }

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

            const focus = document.createElement('div');
            focus.className = 'form-field focus-field';
            focus.style.cssText = 'grid-column:1/-1; flex:0 0 100%;';
            focus.innerHTML = `<label>Fokus Pembelajaran</label>
                <input type="text" name="schedules[${i}][focus]" list="focus_options" maxlength="100" placeholder="mis. Membaca">`;
            focus.querySelector('input').value = values.focus || '';
            row.appendChild(focus);

            addOfferSection(row, i, values);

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
            hint.textContent = data.students_count !== undefined
                ? 'Siswa terdaftar saat ini: ' + data.students_count
                : '';
        }
    }


    // Inisialisasi form tambah kelas saat halaman dibuka.
    document.addEventListener('DOMContentLoaded', function () {
        fillKelasForm('add', Object.assign(
            { type: 'Reguler', delivery_mode: 'Offline', schedules: [] },
            @json(session()->getOldInput())
        ));

        // Jumlah jadwal mingguan harus sesuai kali per minggu paket
        document.getElementById('addKelasForm').addEventListener('submit', function (e) {
            const info = packageInfo('add');

            // Private dikecualikan: batasnya dicek di server
            if (document.getElementById('add_type_private').checked) return;

            if (info && scheduleRowCount('add') !== info.perWeek) {
                e.preventDefault();
                alert('Jadwal mingguan harus ' + info.perWeek + '\u00d7 per minggu sesuai paket (sekarang '
                    + scheduleRowCount('add') + ').');
            }
        });
    });
</script>
@endpush 