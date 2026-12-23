@extends('admin.app')

@section('title', 'Calon Siswa | CRM')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/index.css') }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/flatpickr/4.6.13/flatpickr.min.css">
    <style>
        .fu-cell { cursor:pointer; }
        .fu-date { font-size:12px; color:#6b7280; margin-top:2px; }

        .date-range-chip { display: flex; align-items: center; gap: 6px; flex-shrink: 0; }
        .date-range-chip > i.fa-calendar { color: #888; }
        .date-range-chip .select-chip { width: 190px; min-width: 0; cursor: pointer; }
        .date-reset { border: 0; background: transparent; color: #888; cursor: pointer; padding: 4px; }
        .date-reset:hover { color: #dc2626; }
        .flatpickr-calendar { font-family: inherit; }

        /* Kartu statistik yang bisa diklik */
        .stat-card.is-clickable { cursor: pointer; transition: transform .15s, box-shadow .15s; }
        .stat-card.is-clickable:hover { transform:translateY(-2px); box-shadow:0 6px 16px rgba(0,0,0,.08); }
        a.stat-card.is-active {transform: translateY(-2px) scale(1.03); outline-offset:-2px; }

        /* Semua filter satu baris di layar lebar; pencarian yang mengecil */
        @media (min-width: 1100px) {
            #filterForm .toolbar { flex-wrap: nowrap; }
            #filterForm .toolbar-search { flex: 1 1 140px; min-width: 120px; }
            #filterForm .toolbar > select.select-chip { flex: 0 1 auto; min-width: 0; max-width: 170px; }
        }
    </style>
@endpush

@section('content')

    <div class="dashboard-header">
        <div>
            <div class="eyebrow">CRM</div>
            <h1>Calon Siswa</h1>
            <p>
                Kelola informasi calon siswa mulai dari pendaftaran,
                jadwal trial, hingga proses konversi menjadi siswa aktif.
            </p>
        </div>

        <div class="dashboard-header-actions">
            {{-- <button class="btn">
                <i class="fa-solid fa-file-export"></i>
                Export
            </button> --}}

            <button type="button" class="btn btn-primary" onclick="openLeadModal()">
                <i class="fa-solid fa-plus"></i>
                Tambah Lead
            </button>
        </div>
    </div>

    {{-- ========================= STATISTIK ========================= --}}
    @php
        // Klik kartu = pasang/lepas filter kartu, filter toolbar tetap terbawa
        $cardUrl = fn (?string $kartu) => route(
            'admin.calon-siswa.index',
            array_filter(array_merge(request()->except('kartu', 'page'), ['kartu' => $kartu]))
        );
        $activeCard = request('kartu');
    @endphp

    <div class="stat-row">
        <div class="stat-card c-yellow is-clickable {{ ! $activeCard ? 'is-active' : '' }}"
             role="link" tabindex="0" onclick="window.location='{{ $cardUrl(null) }}'"
             onkeydown="if (event.key === 'Enter') window.location='{{ $cardUrl(null) }}'">
            <div class="stat-top">
                <span class="stat-label">Total Lead Aktif</span>
                <i class="fa-solid fa-users stat-icon"></i>
            </div>
            <div class="stat-value">{{ $totalLead }}</div>
            <div class="stat-note">Total calon siswa</div>
        </div>

        <div class="stat-card c-blue is-clickable {{ $activeCard === 'trial' ? 'is-active' : '' }}"
             role="link" tabindex="0"
             onclick="window.location='{{ $activeCard === 'trial' ? $cardUrl(null) : $cardUrl('trial') }}'"
             onkeydown="if (event.key === 'Enter') window.location='{{ $activeCard === 'trial' ? $cardUrl(null) : $cardUrl('trial') }}'">
            <div class="stat-top">
                <span class="stat-label">Trial Hari ini</span>
                <i class="fa-solid fa-flask stat-icon"></i>
            </div>
            <div class="stat-value">{{ $trialToday }}</div>
            <div class="stat-note">Jumlah Trial Hari ini</div>
        </div>

        <div class="stat-card c-red is-clickable {{ $activeCard === 'konsultasi' ? 'is-active' : '' }}"
             role="link" tabindex="0"
             onclick="window.location='{{ $activeCard === 'konsultasi' ? $cardUrl(null) : $cardUrl('konsultasi') }}'"
             onkeydown="if (event.key === 'Enter') window.location='{{ $activeCard === 'konsultasi' ? $cardUrl(null) : $cardUrl('konsultasi') }}'">
            <div class="stat-top">
                <span class="stat-label">Konsultasi</span>
                <i class="fa-solid fa-comments stat-icon"></i>
            </div>
            <div class="stat-value">{{ $konsulToday }}</div>
            <div class="stat-note">Jumlah Konsultasi Hari ini</div>
        </div>

        <div class="stat-card c-green">
            <div class="stat-top">
                <span class="stat-label">Conversion Rate</span>
                <i class="fa-solid fa-arrow-trend-up stat-icon"></i>
            </div>
            <div class="stat-value">{{ $conversionRate }}%</div>
            <div class="stat-note">Lead menjadi siswa</div>
        </div>
    </div>

    {{-- ========================= FILTER ========================= --}}
    @if (session('success'))
        <div class="sd-alert ok">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="sd-alert err">{{ session('error') }}</div>
    @endif

    <form method="GET" action="{{ route('admin.calon-siswa.index') }}" id="filterForm">
        @if (request('kartu'))
            <input type="hidden" name="kartu" value="{{ request('kartu') }}">
        @endif
        <div class="toolbar">
            <div class="toolbar-search">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input
                    type="text"
                    id="searchInput"
                    name="search"
                    value="{{ request('search') }}"
                    placeholder="Cari nama calon siswa">
            </div>

            <select name="program_id" class="select-chip" onchange="this.form.submit()">
                <option value="">Semua Program</option>
                @foreach ($programs as $program)
                    <option value="{{ $program->id }}" {{ request('program_id') == $program->id ? 'selected' : '' }}>
                        {{ $program->program_name }}
                    </option>
                @endforeach
                <option value="private" {{ request('program_id') === 'private' ? 'selected' : '' }}>Private</option>
            </select>

            <select name="lead_status" class="select-chip" onchange="this.form.submit()">
                <option value="">Status Lead</option>
                <option value="Cold" {{ request('lead_status') == 'Cold' ? 'selected' : '' }}>Cold</option>
                <option value="Warm" {{ request('lead_status') == 'Warm' ? 'selected' : '' }}>Warm</option>
                <option value="Hot" {{ request('lead_status') == 'Hot' ? 'selected' : '' }}>Hot</option>
            </select>

            <select name="source" class="select-chip" onchange="this.form.submit()">
                <option value="">Sumber Lead</option>
                @foreach ($leadSources as $src)
                    <option value="{{ $src }}" {{ request('source') === $src ? 'selected' : '' }}>{{ $src }}</option>
                @endforeach
            </select>

            <select name="trial_status" class="select-chip" onchange="this.form.submit()">
                <option value="">Status Trial</option>
                <option value="Pending" {{ request('trial_status') == 'Pending' ? 'selected' : '' }}>Pending</option>
                <option value="Completed" {{ request('trial_status') == 'Completed' ? 'selected' : '' }}>Completed</option>
                <option value="Cancelled" {{ request('trial_status') == 'Cancelled' ? 'selected' : '' }}>Cancelled</option>
            </select>

            <div class="date-range-chip">
                <i class="fa-regular fa-calendar"></i>
                <input type="text" id="dateRange" class="select-chip" placeholder="Tanggal masuk" autocomplete="off">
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
                    <th>Calon Siswa</th>
                    <th>Program</th>
                    <th style="text-align: center; vertical-align: middle;">Status Lead</th>
                    <th style="text-align: center; vertical-align: middle;">Status Trial</th>
                    <th style="text-align: center; vertical-align: middle;">Tanggal Trial</th>
                    <th style="text-align: center; vertical-align: middle;">Jadwal Konsultasi</th>
                    <th style="text-align: center; vertical-align: middle;">Follow Up</th>
                    <th style="text-align: center; vertical-align: middle;">Aksi</th>
                </tr>
            </thead>

            <tbody>
                @forelse ($candidateStudents as $candidate)
                    <tr>
                        <td>
                            <div class="name-cell">
                                <div class="avatar-sm">
                                    {{ strtoupper(substr($candidate->name, 0, 1)) }}
                                </div>
                                <div>
                                    <div class="cand-name">{{ $candidate->name }}</div>
                                    <div class="cand-sub">
                                        {{ $candidate->age ? $candidate->age . ' Tahun' : '-' }}
                                    </div>
                                </div>
                            </div>
                        </td>

                        <td>
                            @if ($candidate->program)
                                {{ $candidate->program->program_name }}
                            @elseif ($candidate->privatePackage)
                                {{ $candidate->privatePackage->package_name }}
                            @else
                                -
                            @endif
                        </td>

                        <td style="text-align: center; vertical-align: middle;">
                            @php
                                $leadClass = match ($candidate->lead_status) {
                                    'Cold' => 'badge-cold',
                                    'Warm' => 'badge-warm',
                                    'Hot' => 'badge-hot',
                                    default => '',
                                };
                            @endphp
                            <span class="badge {{ $leadClass }}">
                                <span class="badge-dot"></span>
                                {{ $candidate->lead_status }}
                            </span>
                        </td>

                        <td style="text-align: center; vertical-align: middle;">
                            @php
                                $trialClass = match ($candidate->trial_status) {
                                    'Pending' => 'badge-pending',
                                    'Completed' => 'badge-completed',
                                    'Cancelled' => 'badge-cancelled',
                                    default => '',
                                };
                            @endphp
                            <span class="badge {{ $trialClass }}">
                                <span class="badge-dot"></span>
                                {{ $candidate->trial_status }}
                            </span>
                        </td>

                        <td style="text-align: center; vertical-align: middle;">
                            {{ $candidate->trial_date ? \Carbon\Carbon::parse($candidate->trial_date)->format('d M Y') : '-' }}
                        </td>

                        <td style="text-align: center; vertical-align: middle;">
                            {{ $candidate->consultation_date ? \Carbon\Carbon::parse($candidate->consultation_date)->format('d M Y') : '-' }}
                        </td>

                        {{-- Follow Up --}}
                        @php
                            $fu          = $candidate->latestFollowUp;
                            $waProgram   = $candidate->program?->program_name ?? $candidate->privatePackage?->package_name ?? '';
                        @endphp
                        <td class="fu-cell" style="text-align: center; vertical-align: middle;"
                            data-url="{{ route('admin.calon-siswa.followup', $candidate) }}"
                            data-name="{{ $candidate->name }}"
                            data-program="{{ $waProgram }}"
                            data-status="{{ $fu?->status }}"
                            data-phone="{{ $candidate->phone }}"
                            data-parent-phone="{{ $candidate->parent_phone }}"
                            onclick="openFollowUpModal(this)"
                            title="Klik untuk mencatat follow up">
                            @if ($fu)
                                <span class="badge {{ $followUpStatusColors[$fu->status] ?? 'badge-pending' }}">
                                    <span class="badge-dot"></span>
                                    {{ $fu->status }}
                                </span>
                                <div class="fu-date">{{ \Carbon\Carbon::parse($fu->followup_date)->translatedFormat('d M Y') }}</div>
                                @if ($fu->next_followup)
                                    <div class="fu-date">Berikutnya: {{ \Carbon\Carbon::parse($fu->next_followup)->translatedFormat('d M Y') }}</div>
                                @endif
                            @else
                                <span class="note-empty"><i class="fa-solid fa-plus"></i> Tambah</span>
                            @endif
                        </td>

                        {{-- Action --}}
                        <td>
                            <div class="row-actions">
                                <button
                                    type="button"
                                    class="icon-btn"
                                    title="Edit"
                                    onclick="openEditModal({{ $candidate->id }})">
                                    <i class="fa-regular fa-pen-to-square"></i>
                                </button>

                                <a href="{{ route('admin.calon-siswa.convert', $candidate->id) }}"
                                    class="icon-btn convert"
                                    title="Jadikan Siswa">
                                    <i class="fa-solid fa-user-check"></i>
                                </a>

                                <form method="POST" action="{{ route('admin.calon-siswa.destroy', $candidate->id) }}" style="margin:0;"
                                    data-confirm="Hapus calon siswa {{ $candidate->name }}? Data diri, riwayat follow up, dan jadwal tersedianya akan ikut terhapus permanen dari sistem."
                                    onsubmit="return confirm(this.dataset.confirm)">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="icon-btn" title="Hapus" style="color:#dc2626;">
                                        <i class="fa-regular fa-trash-can"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" style="text-align:center;padding:50px;color:#888;">
                            Belum ada data calon siswa.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <div class="table-footer">
            <span class="table-footer-info">
                Menampilkan
                <strong>{{ $candidateStudents->firstItem() ?? 0 }}</strong>
                -
                <strong>{{ $candidateStudents->lastItem() ?? 0 }}</strong>
                dari
                <strong>{{ $candidateStudents->total() }}</strong>
                calon siswa
            </span>

            <div class="table-footer-pagination">
                @if ($candidateStudents->hasPages())
                    @php
                        $current = $candidateStudents->currentPage();
                        $last = $candidateStudents->lastPage();
                        $onEachSide = 1;
                    @endphp

                    <nav class="pagination-nav" aria-label="Pagination">
                        <ul class="pagination-list">
                            @if ($candidateStudents->onFirstPage())
                                <li class="page-item disabled"><span class="page-btn"><i class="fa-solid fa-chevron-left"></i></span></li>
                            @else
                                <li class="page-item"><a class="page-btn" href="{{ $candidateStudents->previousPageUrl() }}" rel="prev"><i class="fa-solid fa-chevron-left"></i></a></li>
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
                                        <li class="page-item"><a class="page-btn" href="{{ $candidateStudents->url($page) }}">{{ $page }}</a></li>
                                    @endif
                                @elseif ($page == 2 && $current - $onEachSide > 2)
                                    <li class="page-item disabled"><span class="page-btn dots">...</span></li>
                                @elseif ($page == $last - 1 && $current + $onEachSide < $last - 1)
                                    <li class="page-item disabled"><span class="page-btn dots">...</span></li>
                                @endif
                            @endfor

                            @if ($candidateStudents->hasMorePages())
                                <li class="page-item"><a class="page-btn" href="{{ $candidateStudents->nextPageUrl() }}" rel="next"><i class="fa-solid fa-chevron-right"></i></a></li>
                            @else
                                <li class="page-item disabled"><span class="page-btn"><i class="fa-solid fa-chevron-right"></i></span></li>
                            @endif
                        </ul>
                    </nav>
                @endif
            </div>
        </div>
    </div>

    {{-- ========================= MODAL — FOLLOW UP ========================= --}}
    <div class="modal-overlay" id="followUpModalOverlay">
        <div class="modal">
            <form id="followUpForm" method="POST">
                @csrf

                <div class="modal-head">
                    <div>
                        <div class="modal-title">Follow Up Calon Siswa</div>
                        <div class="modal-sub" id="fu_candidate_name">-</div>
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
                            <input type="date" name="followup_date" id="fu_date" max="{{ now()->toDateString() }}">
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-field full">
                            <label for="fu_next">Follow Up Berikutnya</label>
                            <input type="date" name="next_followup" id="fu_next" min="{{ now()->toDateString() }}">
                            <small style="color: #6b7280;">Kosong = 3 hari setelah tanggal follow up.</small>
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
                            <select name="follow_up_template_id" id="fu_wa_template" onchange="fillFollowUpMessage()">
                                <option value="">- Pilih template -</option>
                                @foreach ($waTemplates as $tpl)
                                    <option value="{{ $tpl->id }}">{{ $tpl->template_name }}</option>
                                @endforeach
                            </select>
                            <small style="color: #6b7280;">Template yang dipilih ikut tercatat di riwayat follow up.</small>
                        </div>

                        <div class="form-field full" style="margin-top: 10px;">
                            <textarea id="fu_wa_message" rows="5" placeholder="Pilih template atau tulis pesan sendiri."></textarea>
                            <small style="color: #6b7280;">
                                Placeholder yang belum terisi diisi manual sebelum dikirim.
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

    {{-- ========================= MODAL — TAMBAH LEAD ========================= --}}
<div class="modal-overlay" id="leadModalOverlay">
        <div class="modal">
            <form action="{{ route('admin.calon-siswa.store') }}" method="POST">
                @csrf

                <div class="modal-head">
                    <div>
                        <div class="modal-title">Tambah Lead Baru</div>
                        <div class="modal-sub">Isi data calon siswa yang masuk.</div>
                    </div>
                    <button type="button" class="modal-close" onclick="closeLeadModal()"><i class="fa-solid fa-xmark"></i></button>
                </div>

                <div class="modal-body">

                    <div class="form-section">
                        <div class="form-section-title"><i class="fa-solid fa-user"></i> Data Calon Siswa</div>
                        <div class="form-grid">
                            <div class="form-field full">
                                <label>Nama Lengkap *</label>
                                <input type="text" name="name" required>
                            </div>
                            <div class="form-field">
                                <label>Jenis Kelamin *</label>
                                <div class="form-radio-group">
                                    <label class="form-radio"><input type="radio" name="gender" value="Male" required> Laki-laki</label>
                                    <label class="form-radio"><input type="radio" name="gender" value="Female" checked> Perempuan</label>
                                </div>
                            </div>
                            <div class="form-field">
                                <label>Tanggal Lahir *</label>
                                <input type="date" name="birth_date">
                            </div>
                            <div class="form-field">
                                <label>No. Telepon *</label>
                                <input type="text" name="phone" required>
                            </div>
                            <div class="form-field">
                                <label>Asal Sekolah</label>
                                <input type="text" name="school">
                            </div>
                            <div class="form-field full">
                                <label>Alamat</label>
                                <textarea name="address" rows="3"></textarea>
                            </div>
                            <div class="form-field full">
                                <label>Riwayat Alergi</label>
                                <textarea name="allergy" rows="2"></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-section-title"><i class="fa-solid fa-people-roof"></i> Data Orang Tua / Wali</div>
                        <div class="form-grid">
                            <div class="form-field">
                                <label>Nama Orang Tua</label>
                                <input type="text" name="parent_name">
                            </div>
                            <div class="form-field">
                                <label>No. Telepon Orang Tua</label>
                                <input type="text" name="parent_phone">
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-section-title"><i class="fa-solid fa-graduation-cap"></i> Program Diminati</div>
                        <div class="form-grid">
                            <div class="form-field full">
                                <label>Tipe *</label>
                                <div class="form-radio-group">
                                    <label class="form-radio">
                                        <input type="radio" name="interest_type" value="Reguler" checked onchange="toggleInterestType(this, 'add')"> Reguler
                                    </label>
                                    <label class="form-radio">
                                        <input type="radio" name="interest_type" value="Private" onchange="toggleInterestType(this, 'add')"> Private
                                    </label>
                                </div>
                            </div>

                            <div class="form-field full" id="program_field_add">
                                <label>Program Diminati *</label>
                                <select name="program_id" id="program_id" required>
                                    <option value="">Pilih Program</option>
                                    @foreach ($programs as $program)
                                        <option value="{{ $program->id }}">{{ $program->program_name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="form-field full" id="private_field_add" style="display:none;">
                                <label>Paket Private Diminati *</label>
                                <select name="private_package_id" id="private_package_id">
                                    <option value="">Pilih Paket Private</option>
                                    @foreach ($privatePackages as $package)
                                        <option value="{{ $package->id }}">{{ $package->package_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-section-title"><i class="fa-solid fa-bullhorn"></i> Sumber Lead</div>
                        <div class="form-grid">
                            <div class="form-field">
                                <label>Sumber Lead</label>
                                <select name="source" class="source-select">
                                    <option value="">Pilih Sumber</option>
                                    @foreach ($leadSources as $src)
                                        <option value="{{ $src }}">{{ $src }}</option>
                                    @endforeach
                                    <option value="__new__">+ Tambah sumber baru…</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-section-title"><i class="fa-solid fa-flask"></i> Trial & Konsultasi</div>
                        <div class="form-grid">
                            <div class="form-field">
                                <label>Tanggal Trial</label>
                                <input type="date" name="trial_date">
                            </div>
                            <div class="form-field">
                                <label>Tanggal Konsultasi</label>
                                <input type="date" name="consultation_date">
                            </div>
                            <div class="form-field full">
                                <label>Catatan</label>
                                <textarea name="consultation_notes" rows="2" placeholder="Contoh: Fokus percakapan bisnis, persiapan interview kerja, atau materi khusus yang diminta..."></textarea>
                            </div>
                        </div>
                    </div>                   

                    <div class="form-section">
                        <div class="form-section-title"><i class="fa-solid fa-calendar-week"></i> Jadwal Tersedia</div>
                        <div id="scheduleRowsAdd">
                            <div class="schedule-row">
                                <div class="form-field">
                                    <label>Hari</label>
                                    <select name="day[]">
                                        <option>Senin</option><option>Selasa</option><option>Rabu</option>
                                        <option>Kamis</option><option>Jumat</option><option>Sabtu</option>
                                    </select>
                                </div>
                                <div class="form-field"><label>Jam Mulai</label><input type="time" name="start_time[]"></div>
                                <div class="form-field"><label>Jam Selesai</label><input type="time" name="end_time[]"></div>
                                <button type="button" class="schedule-remove" onclick="this.closest('.schedule-row').remove()"><i class="fa-solid fa-trash"></i></button>
                            </div>
                        </div>
                        <button type="button" class="add-schedule-btn" onclick="addScheduleRow('scheduleRowsAdd')">
                            <i class="fa-solid fa-plus"></i> Tambah Jadwal
                        </button>
                    </div>
                </div>

                <div class="modal-foot">
                    <button type="button" class="btn" onclick="closeLeadModal()">Batal</button>
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> Simpan Lead</button>
                </div>
            </form>
        </div>
    </div>

    {{-- ========================= MODAL — EDIT CALON SISWA ========================= --}}
    <div class="modal-overlay" id="editModalOverlay">
        <div class="modal">
            <form id="editForm" method="POST">
                @csrf
                @method('PUT')

                <div class="modal-head">
                    <div>
                        <div class="modal-title">Edit Calon Siswa</div>
                        <div class="modal-sub">Perbarui data calon siswa ini.</div>
                    </div>
                    <button
                        type="button"
                        class="modal-close"
                        onclick="closeEditModal()"
                        aria-label="Tutup">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div class="modal-body" id="editModalBody">

                    <div class="form-section">
                        <div class="form-section-title"><i class="fa-solid fa-user"></i> Data Calon Siswa</div>
                        <div class="form-grid">
                            <div class="form-field full">
                                <label>Nama Lengkap *</label>
                                <input type="text" name="name" id="edit_name" required>
                            </div>
                            <div class="form-field">
                                <label>Jenis Kelamin *</label>
                                <div class="form-radio-group">
                                    <label class="form-radio"><input type="radio" name="gender" value="Male" id="edit_gender_male" required> Laki-laki</label>
                                    <label class="form-radio"><input type="radio" name="gender" value="Female" id="edit_gender_female"> Perempuan</label>
                                </div>
                            </div>
                            <div class="form-field">
                                <label>Tanggal Lahir *</label>
                                <input type="date" name="birth_date" id="edit_birth_date">
                            </div>
                            <div class="form-field">
                                <label>No. Telepon *</label>
                                <input type="text" name="phone" id="edit_phone" required>
                            </div>
                            <div class="form-field">
                                <label>Asal Sekolah</label>
                                <input type="text" name="school" id="edit_school">
                            </div>
                            <div class="form-field full">
                                <label>Alamat</label>
                                <textarea name="address" id="edit_address" rows="3"></textarea>
                            </div>
                            <div class="form-field full">
                                <label>Riwayat Alergi</label>
                                <textarea name="allergy" id="edit_allergy" rows="2"></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-section-title"><i class="fa-solid fa-people-roof"></i> Data Orang Tua / Wali</div>
                        <div class="form-grid">
                            <div class="form-field">
                                <label>Nama Orang Tua</label>
                                <input type="text" name="parent_name" id="edit_parent_name">
                            </div>
                            <div class="form-field">
                                <label>No. Telepon Orang Tua</label>
                                <input type="text" name="parent_phone" id="edit_parent_phone">
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-section-title"><i class="fa-solid fa-graduation-cap"></i> Program Diminati</div>
                        <div class="form-grid">
                            <div class="form-field full">
                                <label>Tipe *</label>
                                <div class="form-radio-group">
                                    <label class="form-radio">
                                        <input type="radio" name="interest_type" value="Reguler" id="edit_interest_reguler" onchange="toggleInterestType(this, 'edit')"> Reguler
                                    </label>
                                    <label class="form-radio">
                                        <input type="radio" name="interest_type" value="Private" id="edit_interest_private" onchange="toggleInterestType(this, 'edit')"> Private
                                    </label>
                                </div>
                            </div>

                            <div class="form-field full" id="program_field_edit">
                                <label>Program Diminati *</label>
                                <select name="program_id" id="edit_program_id" required>
                                    <option value="">Pilih Program</option>
                                    @foreach ($programs as $program)
                                        <option value="{{ $program->id }}">{{ $program->program_name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="form-field full" id="private_field_edit" style="display:none;">
                                <label>Paket Private Diminati *</label>
                                <select name="private_package_id" id="edit_private_package_id">
                                    <option value="">Pilih Paket Private</option>
                                    @foreach ($privatePackages as $package)
                                        <option value="{{ $package->id }}">{{ $package->package_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-section-title"><i class="fa-solid fa-bullhorn"></i> Sumber Lead</div>
                        <div class="form-grid">
                            <div class="form-field">
                                <label>Sumber Lead</label>
                                <select name="source" id="edit_source" class="source-select">
                                    <option value="">Pilih Sumber</option>
                                    @foreach ($leadSources as $src)
                                        <option value="{{ $src }}">{{ $src }}</option>
                                    @endforeach
                                    <option value="__new__">+ Tambah sumber baru…</option>
                                </select>
                            </div>
                            <div class="form-field">
                                <label>Status Lead *</label>
                                <select name="lead_status" id="edit_lead_status" required>
                                    <option value="Cold">Cold</option>
                                    <option value="Warm">Warm</option>
                                    <option value="Hot">Hot</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-section-title"><i class="fa-solid fa-flask"></i> Trial Class</div>
                        <div class="form-grid">
                            <div class="form-field">
                                <label>Tanggal Trial</label>
                                <input type="date" name="trial_date" id="edit_trial_date">
                            </div>
                            <div class="form-field">
                                <label>Status Trial *</label>
                                <select name="trial_status" id="edit_trial_status" required>
                                    <option value="Pending">Pending</option>
                                    <option value="Completed">Completed</option>
                                    <option value="Cancelled">Cancelled</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-section-title"><i class="fa-solid fa-comments"></i> Jadwal Konsultasi</div>
                        <div class="form-grid">
                            <div class="form-field">
                                <label>Tanggal Konsultasi</label>
                                <input type="date" name="consultation_date" id="edit_consultation_date">
                            </div>
                            <div class="form-field">
                                <label>Status Konsultasi</label>
                                <select name="consultation_status" id="edit_consultation_status">
                                    <option value="Pending">Pending</option>
                                    <option value="Completed">Completed</option>
                                    <option value="Cancelled">Cancelled</option>
                                </select>
                            </div>
                            <div class="form-field full">
                                <label>Catatan</label>
                                <textarea name="consultation_notes" id="edit_consultation_notes" rows="2" placeholder="Contoh: Fokus percakapan bisnis, persiapan interview kerja, atau materi khusus yang diminta..."></textarea>
                            </div>
                        </div>
                    </div>                 

                    <div class="form-section">
                        <div class="form-section-title"><i class="fa-solid fa-calendar-week"></i> Jadwal Tersedia</div>
                        <div id="scheduleRowsEdit">
                            {{-- diisi ulang lewat JS setiap modal dibuka --}}
                        </div>
                        <button type="button" class="add-schedule-btn" onclick="addScheduleRow('scheduleRowsEdit')">
                            <i class="fa-solid fa-plus"></i> Tambah Jadwal
                        </button>
                    </div>

                </div>

                <div class="modal-foot">
                    <div class="modal-foot-left">
                            <a href="#" id="btnConvertToStudent" class="btn btn-convert">
                                <i class="fa-solid fa-user-plus"></i>
                                Jadikan Siswa
                            </a>
                    </div>

                    <div class="modal-foot-right">
                        <button type="button" class="btn btn-secondary" onclick="closeEditModal()">
                            Batal
                        </button>

                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-check"></i>
                            Simpan Perubahan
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
    /* FILTER: rentang tanggal masuk (2 bulan, pilih awal lalu akhir) */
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
       PROGRAM DIMINATI: Reguler vs Private — dipakai bareng oleh
       modal Tambah ('add') dan modal Edit ('edit'). Field yang
       sedang disembunyikan dikosongkan dan required-nya dicabut,
       supaya tidak ada nilai basi ikut terkirim atau memblokir submit.
    ============================================================ */
    function toggleInterestType(radio, prefix) {
        const isPrivate = radio.value === 'Private';

        const programField = document.getElementById(`program_field_${prefix}`);
        const privateField = document.getElementById(`private_field_${prefix}`);
        const programSelect = document.getElementById(prefix === 'add' ? 'program_id' : 'edit_program_id');
        const privateSelect = document.getElementById(prefix === 'add' ? 'private_package_id' : 'edit_private_package_id');

        programField.style.display = isPrivate ? 'none' : '';
        privateField.style.display = isPrivate ? '' : 'none';

        programSelect.required = !isPrivate;
        privateSelect.required = isPrivate;

        if (isPrivate) {
            programSelect.value = '';
        } else {
            privateSelect.value = '';
        }
    }

    /* ============================================================
       MODAL: TAMBAH LEAD
    ============================================================ */
    function openLeadModal() {
        document.getElementById('leadModalOverlay').classList.add('open');
    }

    function closeLeadModal() {
        document.getElementById('leadModalOverlay').classList.remove('open');
    }

    document.getElementById('leadModalOverlay').addEventListener('click', function (e) {
        if (e.target === this) closeLeadModal();
    });

    /* ============================================================
       JADWAL TERSEDIA — dipakai bareng oleh modal Tambah & Edit
    ============================================================ */
    function addScheduleRow(containerId, values = {}) {
        const wrap = document.getElementById(containerId);
        const row = document.createElement('div');
        row.className = 'schedule-row';
        row.innerHTML = `
            <div class="form-field">
                <label>Hari</label>
                <select name="day[]">
                    <option>Senin</option>
                    <option>Selasa</option>
                    <option>Rabu</option>
                    <option>Kamis</option>
                    <option>Jumat</option>
                    <option>Sabtu</option>
                </select>
            </div>
            <div class="form-field">
                <label>Jam Mulai</label>
                <input type="time" name="start_time[]">
            </div>
            <div class="form-field">
                <label>Jam Selesai</label>
                <input type="time" name="end_time[]">
            </div>
            <button type="button" class="schedule-remove" onclick="this.closest('.schedule-row').remove()">
                <i class="fa-solid fa-trash"></i>
            </button>`;

        if (values.day) row.querySelector('select[name="day[]"]').value = values.day;
        if (values.start_time) row.querySelector('input[name="start_time[]"]').value = values.start_time;
        if (values.end_time) row.querySelector('input[name="end_time[]"]').value = values.end_time;

        wrap.appendChild(row);
    }

    /* ============================================================
       MODAL: EDIT CALON SISWA
       (menggantikan modal Detail — field sekarang bisa disunting)
    ============================================================ */
    // Tambah sumber lead baru secara manual dari dropdown "Sumber Lead".
    // Nilainya tersimpan saat form calon siswa disimpan, lalu otomatis muncul di dropdown & filter.
    document.addEventListener('focusin', function (e) {
        const select = e.target.closest('select.source-select');
        if (select && select.value !== '__new__') select.dataset.prev = select.value;
    });

    document.addEventListener('change', function (e) {
        const select = e.target.closest('select.source-select');
        if (!select || select.value !== '__new__') return;

        const name = (prompt('Nama sumber lead baru:') || '').trim().slice(0, 100);

        if (!name) {
            select.value = select.dataset.prev ?? '';
            return;
        }

        document.querySelectorAll('select.source-select').forEach(function (sel) {
            const exists = [...sel.options].find(o => o.value.toLowerCase() === name.toLowerCase());
            if (!exists) {
                sel.insertBefore(new Option(name, name), sel.querySelector('option[value="__new__"]'));
            }
        });

        const match = [...select.options].find(o => o.value.toLowerCase() === name.toLowerCase());
        select.value = match.value;
    });

    function setSelectValue(id, value) {
        const el = document.getElementById(id);
        el.value = value ?? '';

        if (value && el.value !== value) {
            console.warn(`[Edit Calon Siswa] Nilai "${value}" untuk #${id} tidak ada di pilihan dropdown.`);
        }
    }

    // function openConvertModal(id) {
    //     document.getElementById('btnConvertToStudent').href = `/admin/calon-siswa/${id}/convert`;
    //     // munculkan modal konfirmasi convert (sesuaikan dengan cara kamu buka modal edit)
    //     document.getElementById('convertModal').style.display = 'flex';
    // }

    function openEditModal(id) {
        const overlay = document.getElementById('editModalOverlay');
        const form = document.getElementById('editForm');

        overlay.classList.add('open');
        form.action = `/admin/calon-siswa/${id}`;

        document.getElementById('scheduleRowsEdit').innerHTML = '';

        fetch(`/admin/calon-siswa/${id}/edit`, {
            headers: { 'Accept': 'application/json' }
        })
        .then(response => {
            if (!response.ok) throw new Error('Gagal memuat data');
            return response.json();
        })
        .then(data => {
            document.getElementById('edit_name').value = data.name ?? '';
            document.getElementById(data.gender === 'Male' ? 'edit_gender_male' : 'edit_gender_female').checked = true;
            document.getElementById('edit_birth_date').value = data.birth_date ?? '';
            document.getElementById('edit_phone').value = data.phone ?? '';
            document.getElementById('edit_school').value = data.school ?? '';
            document.getElementById('edit_address').value = data.address ?? '';
            document.getElementById('edit_allergy').value = data.allergy ?? '';
            document.getElementById('edit_parent_name').value = data.parent_name ?? '';
            document.getElementById('edit_parent_phone').value = data.parent_phone ?? '';

            // Program Diminati: set radio Reguler/Private dulu, baru isi field
            // yang sesuai, baru panggil toggleInterestType supaya tampilan
            // (show/hide + required) ikut disinkronkan dengan data yang di-fetch.
            const isPrivate = data.interest_type === 'Private';
            const radio = document.getElementById(isPrivate ? 'edit_interest_private' : 'edit_interest_reguler');
            radio.checked = true;
            document.getElementById('edit_program_id').value = data.program_id ?? '';
            document.getElementById('edit_private_package_id').value = data.private_package_id ?? '';
            toggleInterestType(radio, 'edit');

            setSelectValue('edit_source', data.source);
            document.getElementById('edit_lead_status').value = data.lead_status ?? 'Cold';
            document.getElementById('edit_trial_date').value = data.trial_date ?? '';
            document.getElementById('edit_trial_status').value = data.trial_status ?? 'Pending';
            document.getElementById('edit_trial_status').value = data.trial_status ?? 'Pending';
            document.getElementById('edit_consultation_date').value = data.consultation_date ?? '';
            document.getElementById('edit_consultation_status').value = data.consultation_status ?? 'Pending';
            document.getElementById('edit_consultation_notes').value = data.consultation_notes ?? '';          
            document.getElementById('btnConvertToStudent').href = `/admin/calon-siswa/${id}/convert`;

            if (data.schedules && data.schedules.length > 0) {
                data.schedules.forEach(s => addScheduleRow('scheduleRowsEdit', s));
            } else {
                addScheduleRow('scheduleRowsEdit');
            }
        })
        .catch(() => {
            alert('Gagal memuat data calon siswa untuk diedit.');
            closeEditModal();
        });
    }

    function closeEditModal() {
        document.getElementById('editModalOverlay').classList.remove('open');
    }

    document.getElementById('editModalOverlay').addEventListener('click', function (e) {
        if (e.target === this) closeEditModal();
    });

    /* ============================================================
       MODAL: FOLLOW UP CALON SISWA
    ============================================================ */
    const FU_TEMPLATES = @json($waTemplates);
    const FU_ADMIN_NAME = @json(auth()->user()->name ?? '');
    let fuWaContext = {};

    function openFollowUpModal(cell) {
        document.getElementById('followUpForm').action = cell.dataset.url;
        document.getElementById('fu_candidate_name').textContent = cell.dataset.name;
        document.getElementById('fu_note').value = '';
        document.getElementById('fu_next').value = '';

        // Pilihan awal: status follow up terakhir, kalau belum ada pakai status pertama di daftar
        if (cell.dataset.status) {
            document.getElementById('fu_status').value = cell.dataset.status;
        } else {
            document.getElementById('fu_status').selectedIndex = 0;
        }
        document.getElementById('fu_date').value = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);

        fuWaContext = {
            nama: cell.dataset.name || '',
            program: cell.dataset.program || '',
            nama_admin: FU_ADMIN_NAME,
        };

        const target = document.getElementById('fu_wa_target');
        target.innerHTML = '';

        [['Calon siswa', cell.dataset.phone], ['Orang tua', cell.dataset.parentPhone]].forEach(([label, phone]) => {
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

        document.getElementById('fu_wa_template').value = '';
        fillFollowUpMessage();

        document.getElementById('followUpModalOverlay').classList.add('open');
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

        window.open('https://web.whatsapp.com/send?phone=' + number + '&text=' + encodeURIComponent(message), '_blank', 'noopener');
    }

    function closeFollowUpModal() {
        document.getElementById('followUpModalOverlay').classList.remove('open');
    }

    document.getElementById('followUpModalOverlay').addEventListener('click', function (e) {
        if (e.target === this) closeFollowUpModal();
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeFollowUpModal();
    });

    /* ============================================================
       DIBUKA DARI DASHBOARD (?tambah=1)
    ============================================================ */
    if (new URLSearchParams(location.search).get('tambah') === '1') {
        openLeadModal();
        history.replaceState(null, '', location.pathname);
    }
</script>
@endpush