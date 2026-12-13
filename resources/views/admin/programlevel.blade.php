@extends('admin.app')

@section('title', 'Program & Level | Pengaturan')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/index.css') }}">
@endpush

@section('content')

    <div class="dashboard-header">
        <div>
            <div class="eyebrow">Pengaturan</div>
            <h1>Program &amp; Level</h1>
            <p>
                Kelola program pembelajaran beserta kategori dan level yang tersedia di Haoyou Educator.
            </p>
        </div>

        <div class="dashboard-header-actions">
            <a href="{{ route('admin.program-level.struktur') }}" class="btn btn-primary">
                <i class="fa-solid fa-sitemap"></i> Kelola Struktur
            </a>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert-error">
            Perubahan belum tersimpan:
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif
    @if (session('success'))
        <div class="alert-success">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="alert-error">{{ session('error') }}</div>
    @endif

    {{-- ========================= STATISTIK ========================= --}}
    <div class="stat-row">
        <div class="stat-card c-yellow">
            <div class="stat-top">
                <span class="stat-label">Total Program</span>
                <i class="fa-solid fa-layer-group stat-icon"></i>
            </div>
            <div class="stat-value">{{ $stats['total_program'] }}</div>
            <div class="stat-note">Daily Activity &amp; HSK</div>
        </div>

        <div class="stat-card c-blue">
            <div class="stat-top">
                <span class="stat-label">Total Kategori</span>
                <i class="fa-solid fa-sitemap stat-icon"></i>
            </div>
            <div class="stat-value">{{ $stats['total_category'] }}</div>
            <div class="stat-note">Maochong, Jianer, HSK Class, dst.</div>
        </div>

        <div class="stat-card c-green">
            <div class="stat-top">
                <span class="stat-label">Total Paket</span>
                <i class="fa-solid fa-box-archive stat-icon"></i>
            </div>
            <div class="stat-value">{{ $stats['total_package'] }}</div>
            <div class="stat-note">Reguler + Private</div>
        </div>

        <div class="stat-card c-yellow">
            <div class="stat-top">
                <span class="stat-label">Paket Aktif</span>
                <i class="fa-solid fa-circle-check stat-icon"></i>
            </div>
            <div class="stat-value">{{ $stats['active_package'] }}</div>
            <div class="stat-note">Bisa dipilih calon siswa</div>
        </div>
    </div>

    {{-- ========================= BIAYA PENDAFTARAN & AKTIVITAS ========================= --}}
    <div class="card" style="margin-bottom:24px;">
        <form action="{{ route('admin.program-level.biaya.update') }}" method="POST" style="padding:18px 20px;">
            @csrf
            @method('PUT')

            <div class="form-section-title" style="margin-bottom:6px;">
                <i class="fa-solid fa-coins"></i> Biaya Pendaftaran &amp; Aktivitas
            </div>
            <p style="font-size:13px;color:#6b7280;margin:0 0 14px;">
                Nominal ini otomatis dipakai saat calon siswa dikonversi atau siswa lanjut program.
                Perubahan hanya berlaku untuk pendaftaran berikutnya; enrollment yang sudah ada tidak berubah.
            </p>

            <div class="form-grid">
                <div class="form-field">
                    <label for="registration_fee">Biaya Pendaftaran (Rp) *</label>
                    <input type="number" id="registration_fee" name="registration_fee"
                           min="0" step="1000" required
                           value="{{ old('registration_fee', $fees['registration_fee']) }}">
                    @error('registration_fee')
                        <div style="color:#b91c1c;font-size:12px;margin-top:4px;">{{ $message }}</div>
                    @enderror
                </div>

                <div class="form-field">
                    <label for="activity_fee">Biaya Aktivitas (Rp) *</label>
                    <input type="number" id="activity_fee" name="activity_fee"
                           min="0" step="1000" required
                           value="{{ old('activity_fee', $fees['activity_fee']) }}">
                    @error('activity_fee')
                        <div style="color:#b91c1c;font-size:12px;margin-top:4px;">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <div style="margin-top:14px;">
                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-floppy-disk"></i> Simpan Biaya
                </button>
            </div>
        </form>
    </div>

    {{-- ========================= TAB: REGULER / PRIVATE ========================= --}}
    <div class="pkg-tabs" role="tablist">
        <button type="button" class="pkg-tab active" data-tab="reguler" onclick="switchPackageTab('reguler')">
            <i class="fa-solid fa-book"></i> Paket Reguler
            <span class="pkg-tab-count">{{ $packages->count() }}</span>
        </button>
        <button type="button" class="pkg-tab" data-tab="private" onclick="switchPackageTab('private')">
            <i class="fa-solid fa-user-graduate"></i> Paket Private
            <span class="pkg-tab-count">{{ $privatePackages->count() }}</span>
        </button>
    </div>

    {{-- ========================= PAKET REGULER ========================= --}}
    <div class="pkg-panel" id="panel-reguler">
        <div class="card">
            <div class="toolbar">
                <div class="form-field" style="margin:0;min-width:220px;">
                    <select id="programFilter" onchange="filterRegulerPackages()">
                        <option value="">Semua Program</option>
                        @foreach ($programs as $program)
                            <option value="{{ $program->id }}">{{ $program->program_name }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="button" class="btn btn-primary"
                        onclick="openAddPackageModal(document.getElementById('programFilter').value)">
                    <i class="fa-solid fa-plus"></i> Tambah Paket
                </button>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>Nama Paket</th>
                        <th style="text-align: center; vertical-align: middle;">Program</th>
                        <th style="text-align: center; vertical-align: middle;">Kategori / Level</th>
                        <th style="text-align: center; vertical-align: middle;">Durasi / Pertemuan</th>
                        <th style="text-align: center; vertical-align: middle;">Kapasitas</th>
                        <th style="text-align: center; vertical-align: middle;">Harga Lunas</th>
                        <th style="text-align: center; vertical-align: middle;">Harga Termin</th>
                        <th style="text-align: center; vertical-align: middle;">Status</th>
                        <th width="110" style="text-align:center;">Aksi</th>
                    </tr>
                </thead>
                <tbody id="regulerTbody">
                    @forelse ($packages as $package)
                        <tr class="reguler-row" data-program-id="{{ $package->program_id }}">
                            <td class="cell-name">{{ $package->package_name }}</td>
                            <td class="cell-nowrap" style="text-align: center; vertical-align: middle;">
                                {{ $package->program->program_name ?? '-' }}
                            </td>
                            <td style="text-align: center; vertical-align: middle;">
                                <div class="cell-stack-main">{{ $package->category->category_name ?? '-' }}</div>
                                @if ($package->level)
                                    <div class="cell-stack-sub">{{ $package->level->level_name }}</div>
                                @endif
                            </td>
                            <td style="text-align: center; vertical-align: middle;">
                                <div class="cell-stack-main">{{ $package->duration_minutes }} menit</div>
                                <div class="cell-stack-sub">{{ $package->total_meetings }}x pertemuan @if ($package->duration_months) &middot; {{ $package->duration_months }} bulan @endif</div>
                            </td>
                            <td style="text-align: center; vertical-align: middle;">{{ $package->min_students }}–{{ $package->max_students }} siswa</td>
                            <td>Rp{{ number_format($package->price, 0, ',', '.') }}</td>
                            <td style="text-align: center; vertical-align: middle;">
                                @if ($package->supportsInstallment())
                                    <div class="cell-stack-main">Rp{{ number_format($package->installmentAmount(), 0, ',', '.') }}</div>
                                    <div class="cell-stack-sub">{{ $package->installmentTermCount() }}x termin &middot; tiap {{ $package->installmentIntervalMonths() }} bulan</div>
                                @else
                                    -
                                @endif
                            </td>
                            <td style="text-align: center; vertical-align: middle;">
                                <span class="badge {{ $package->is_active ? 'badge-active' : 'badge-inactive' }}">
                                    <span class="badge-dot"></span>
                                    {{ $package->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td style="text-align: center; vertical-align: middle;">
                                <div class="row-actions">
                                    <button type="button" class="icon-btn" title="Edit"
                                            onclick="openEditPackageModal({{ $package->id }})">
                                        <i class="fa-regular fa-pen-to-square"></i>
                                    </button>
                                    <form action="{{ route('admin.program-level.paket.destroy', $package) }}"
                                          method="POST" style="display:inline;"
                                          onsubmit="return confirm('Hapus paket &quot;{{ $package->package_name }}&quot;? Paket tidak bisa dihapus jika masih dipakai di kelas.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="icon-btn danger" title="Hapus">
                                            <i class="fa-regular fa-trash-can"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" style="text-align:center;padding:50px;color:#888;">
                                Belum ada paket reguler.
                            </td>
                        </tr>
                    @endforelse

                    <tr id="regulerFilterEmpty" style="display:none;">
                        <td colspan="9" style="text-align:center;padding:50px;color:#888;">
                            Belum ada paket untuk program ini.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    {{-- ========================= PAKET PRIVATE ========================= --}}
    <div class="pkg-panel" id="panel-private" style="display:none;">
        <div class="card">
            <div class="toolbar">
                <div></div>
                <button type="button" class="btn btn-primary" onclick="openAddPrivateModal()">
                    <i class="fa-solid fa-plus"></i> Tambah Paket Private
                </button>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>Nama Paket</th>
                        <th style="text-align: center; vertical-align: middle;">Durasi</th>
                        <th style="text-align: center; vertical-align: middle;">Pertemuan</th>
                        <th style="text-align: center; vertical-align: middle;">Kapasitas</th>
                        <th style="text-align: center; vertical-align: middle;">Harga</th>
                        <th style="text-align: center; vertical-align: middle;">Status</th>
                        <th width="110" style="text-align:center;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($privatePackages as $pkg)
                        <tr>
                            <td class="cell-name">
                                {{ $pkg->package_name }}
                            </td>
                            <td style="text-align: center; vertical-align: middle;">
                                <div class="cell-stack-main">{{ $pkg->duration_minutes }} menit</div>
                                @if ($pkg->duration_months)
                                    <div class="cell-stack-sub">{{ $pkg->duration_months }} bulan</div>
                                @endif
                            </td>
                            <td style="text-align: center; vertical-align: middle;">
                                {{ $pkg->total_meetings }}x
                            </td>
                            <td style="text-align: center; vertical-align: middle;">
                                {{ $pkg->min_students }}–{{ $pkg->max_students }} siswa
                            </td>
                            <td style="text-align: center; vertical-align: middle;">
                                Rp{{ number_format($pkg->price, 0, ',', '.') }}
                            </td>
                            <td style="text-align: center; vertical-align: middle;">
                                <span class="badge {{ $pkg->is_active ? 'badge-active' : 'badge-inactive' }}">
                                    <span class="badge-dot"></span>
                                    {{ $pkg->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td style="text-align: center; vertical-align: middle;">
                                <div class="row-actions">
                                    <button type="button" class="icon-btn" title="Edit"
                                            onclick="openEditPrivateModal({{ $pkg->id }})">
                                        <i class="fa-regular fa-pen-to-square"></i>
                                    </button>
                                    <form action="{{ route('admin.program-level.private.destroy', $pkg) }}"
                                          method="POST" style="display:inline;"
                                          onsubmit="return confirm('Hapus paket &quot;{{ $pkg->package_name }}&quot;? Paket tidak bisa dihapus jika masih dipakai di data pendaftaran siswa.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="icon-btn danger" title="Hapus">
                                            <i class="fa-regular fa-trash-can"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" style="text-align:center;padding:50px;color:#888;">
                                Belum ada paket private.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ========================= MODAL - TAMBAH PAKET REGULER ========================= --}}
    <div class="modal-overlay" id="addPackageModalOverlay">
        <div class="modal">
            <form action="{{ route('admin.program-level.paket.store') }}" method="POST">
                @csrf
                <div class="modal-head">
                    <div>
                        <div class="modal-title">Tambah Paket Reguler</div>
                        <div class="modal-sub">Paket ini akan muncul sebagai pilihan saat mendaftarkan calon siswa.</div>
                    </div>
                    <button type="button" class="modal-close" onclick="closeModal('addPackageModalOverlay')"><i class="fa-solid fa-xmark"></i></button>
                </div>

                <div class="modal-body">
                    <div class="form-section">
                        <div class="form-section-title"><i class="fa-solid fa-layer-group"></i> Program &amp; Level</div>
                        <div class="form-grid">
                            <div class="form-field">
                                <label>Program *</label>
                                <select name="program_id" id="program_id" required onchange="onProgramChange(this.value, '')">
                                    <option value="">Pilih Program</option>
                                    @foreach ($programs as $program)
                                        <option value="{{ $program->id }}">{{ $program->program_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-field">
                                <label>Kategori</label>
                                <select name="category_id" id="category_id" onchange="onCategoryChange(this.value, '')">
                                    <option value="">- Tidak ada -</option>
                                </select>
                            </div>
                            <div class="form-field full">
                                <label>Level</label>
                                <select name="level_id" id="level_id">
                                    <option value="">- Tidak ada -</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-section-title"><i class="fa-solid fa-clipboard-list"></i> Detail Paket</div>
                        <div class="form-grid">
                            <div class="form-field full">
                                <label>Nama Paket *</label>
                                <input type="text" name="package_name" required
                                       placeholder="mis. Regular Class Anak - 1x/Minggu (1 Bulan)">
                            </div>
                            <div class="form-field">
                                <label>Durasi (menit) *</label>
                                <input type="number" name="duration_minutes" min="1" required>
                            </div>
                            <div class="form-field">
                                <label>Total Pertemuan *</label>
                                <input type="number" name="total_meetings" min="1" required>
                            </div>
                            <div class="form-field">
                                <label>Min. Siswa *</label>
                                <input type="number" name="min_students" min="1" required>
                            </div>
                            <div class="form-field">
                                <label>Maks. Siswa *</label>
                                <input type="number" name="max_students" min="1" required>
                            </div>
                            <div class="form-field">
                                <label>Harga Lunas (Rp) *</label>
                                <input type="number" name="price" min="0" step="1000" required>
                            </div>
                            <div class="form-field">
                                <label>Harga Termin (Rp)</label>
                                <input type="number" name="installment_price" min="0" step="1000">
                            </div>
                            <div class="form-field">
                                <label>Durasi Kelas (bulan) *</label>
                                <input type="number" name="duration_months" min="1" max="60" required>
                            </div>
                            <div class="form-field">
                                <label>Jumlah Termin</label>
                                <input type="number" name="installment_count" min="2" max="10" placeholder="Kosongkan jika hanya lunas">
                                <small>Jatuh tempo setiap durasi kelas ÷ jumlah termin (bulan).</small>
                            </div>
                            <div class="form-field">
                                <label class="form-checkbox">
                                    <input type="checkbox" name="is_active" value="1" checked>
                                    Paket aktif (bisa dipilih calon siswa)
                                </label>
                            </div>
                            <div class="form-field">
                                <label>Kelompok Gabungan</label>
                                <input type="text" name="gabungan_kelompok" maxlength="50" placeholder="mis. DA-MMMB (kosongkan jika tidak digabung)">
                                <small>Paket dalam kelompok yang sama digabung dalam satu invoice dan pembayaran.</small>
                            </div>                            
                        </div>
                    </div>
                </div>

                <div class="modal-foot">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('addPackageModalOverlay')">Batal</button>
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> Simpan Paket</button>
                </div>
            </form>
        </div>
    </div>

    {{-- ========================= MODAL - EDIT PAKET REGULER ========================= --}}
    <div class="modal-overlay" id="editPackageModalOverlay">
        <div class="modal">
            <form id="editPackageForm" method="POST">
                @csrf
                @method('PUT')
                <div class="modal-head">
                    <div>
                        <div class="modal-title">Edit Paket Reguler</div>
                        <div class="modal-sub">Perbarui detail paket ini.</div>
                    </div>
                    <button type="button" class="modal-close" onclick="closeModal('editPackageModalOverlay')"><i class="fa-solid fa-xmark"></i></button>
                </div>

                <div class="modal-body">
                    <div class="form-section">
                        <div class="form-section-title"><i class="fa-solid fa-layer-group"></i> Program &amp; Level</div>
                        <div class="form-grid">
                            <div class="form-field">
                                <label>Program *</label>
                                <select name="program_id" id="edit_program_id" required
                                        onchange="onProgramChange(this.value, '', true)">
                                    <option value="">Pilih Program</option>
                                    @foreach ($programs as $program)
                                        <option value="{{ $program->id }}">{{ $program->program_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-field">
                                <label>Kategori</label>
                                <select name="category_id" id="edit_category_id" onchange="onCategoryChange(this.value, '', true)">
                                    <option value="">- Tidak ada -</option>
                                </select>
                            </div>
                            <div class="form-field full">
                                <label>Level</label>
                                <select name="level_id" id="edit_level_id">
                                    <option value="">- Tidak ada -</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-section-title"><i class="fa-solid fa-clipboard-list"></i> Detail Paket</div>
                        <div class="form-grid">
                            <div class="form-field full">
                                <label>Nama Paket *</label>
                                <input type="text" name="package_name" id="edit_package_name" required>
                            </div>
                            <div class="form-field">
                                <label>Durasi (menit) *</label>
                                <input type="number" name="duration_minutes" id="edit_duration_minutes" min="1" required>
                            </div>
                            <div class="form-field">
                                <label>Total Pertemuan *</label>
                                <input type="number" name="total_meetings" id="edit_total_meetings" min="1" required>
                            </div>
                            <div class="form-field">
                                <label>Min. Siswa *</label>
                                <input type="number" name="min_students" id="edit_min_students" min="1" required>
                            </div>
                            <div class="form-field">
                                <label>Maks. Siswa *</label>
                                <input type="number" name="max_students" id="edit_max_students" min="1" required>
                            </div>
                            <div class="form-field">
                                <label>Harga Lunas (Rp) *</label>
                                <input type="number" name="price" id="edit_price" min="0" step="1000" required>
                            </div>
                            <div class="form-field">
                                <label>Harga Termin (Rp)</label>
                                <input type="number" name="installment_price" id="edit_installment_price" min="0" step="1000">
                            </div>
                            <div class="form-field">
                                <label>Durasi Kelas (bulan) *</label>
                                <input type="number" name="duration_months" id="edit_duration_months" min="1" max="60" required>
                            </div>
                            <div class="form-field">
                                <label>Jumlah Termin</label>
                                <input type="number" name="installment_count" id="edit_installment_count" min="2" max="10" placeholder="Kosongkan jika hanya lunas">
                                <small>Jatuh tempo setiap durasi kelas ÷ jumlah termin (bulan).</small>
                            </div>
                            <div class="form-field">
                                <label class="form-checkbox">
                                    <input type="checkbox" name="is_active" id="edit_is_active" value="1">
                                    Paket aktif (bisa dipilih calon siswa)
                                </label>
                            </div>
                            <div class="form-field">
                                <label>Kelompok Gabungan</label>
                                <input type="text" name="gabungan_kelompok" id="edit_gabungan_kelompok" maxlength="50" placeholder="mis. DA-MMMB (kosongkan jika tidak digabung)">
                                <small>Paket dalam kelompok yang sama digabung dalam satu invoice dan pembayaran.</small>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-foot">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('editPackageModalOverlay')">Batal</button>
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    {{-- ========================= MODAL - TAMBAH PAKET PRIVATE ========================= --}}
    <div class="modal-overlay" id="addPrivateModalOverlay">
        <div class="modal">
            <form action="{{ route('admin.program-level.private.store') }}" method="POST">
                @csrf
                <div class="modal-head">
                    <div>
                        <div class="modal-title">Tambah Paket Private</div>
                        <div class="modal-sub">Paket private berdiri sendiri, tidak terikat Program/Kategori/Level.</div>
                    </div>
                    <button type="button" class="modal-close" onclick="closeModal('addPrivateModalOverlay')"><i class="fa-solid fa-xmark"></i></button>
                </div>

                <div class="modal-body">
                    <div class="form-section">
                        <div class="form-section-title"><i class="fa-solid fa-clipboard-list"></i> Detail Paket</div>
                        <div class="form-grid">
                            <div class="form-field full">
                                <label>Nama Paket *</label>
                                <input type="text" name="package_name" required
                                       placeholder="mis. Private VIP Lokal - 4 Pertemuan">
                            </div>
                            <div class="form-field">
                                <label>Durasi (menit) *</label>
                                <input type="number" name="duration_minutes" min="1" required>
                            </div>
                            <div class="form-field">
                                <label>Total Pertemuan *</label>
                                <input type="number" name="total_meetings" min="1" required>
                            </div>
                            <div class="form-field">
                                <label>Min. Siswa *</label>
                                <input type="number" name="min_students" min="1" required>
                            </div>
                            <div class="form-field">
                                <label>Maks. Siswa *</label>
                                <input type="number" name="max_students" min="1" required>
                            </div>
                            <div class="form-field">
                                <label>Harga (Rp) *</label>
                                <input type="number" name="price" min="0" step="1000" required>
                            </div>
                            <div class="form-field">
                                <label>Durasi Kelas (bulan) *</label>
                                <input type="number" name="duration_months" min="1" max="60" required>
                            </div>
                            <div class="form-field">
                                <label class="form-checkbox">
                                    <input type="checkbox" name="is_active" value="1" checked>
                                    Paket aktif
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-foot">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('addPrivateModalOverlay')">Batal</button>
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> Simpan Paket</button>
                </div>
            </form>
        </div>
    </div>

    {{-- ========================= MODAL - EDIT PAKET PRIVATE ========================= --}}
    <div class="modal-overlay" id="editPrivateModalOverlay">
        <div class="modal">
            <form id="editPrivateForm" method="POST">
                @csrf
                @method('PUT')
                <div class="modal-head">
                    <div>
                        <div class="modal-title">Edit Paket Private</div>
                        <div class="modal-sub">Perbarui detail paket ini.</div>
                    </div>
                    <button type="button" class="modal-close" onclick="closeModal('editPrivateModalOverlay')"><i class="fa-solid fa-xmark"></i></button>
                </div>

                <div class="modal-body">
                    <div class="form-section">
                        <div class="form-section-title"><i class="fa-solid fa-clipboard-list"></i> Detail Paket</div>
                        <div class="form-grid">
                            <div class="form-field full">
                                <label>Nama Paket *</label>
                                <input type="text" name="package_name" id="edit_priv_package_name" required>
                            </div>
                            <div class="form-field">
                                <label>Durasi (menit) *</label>
                                <input type="number" name="duration_minutes" id="edit_priv_duration_minutes" min="1" required>
                            </div>
                            <div class="form-field">
                                <label>Total Pertemuan *</label>
                                <input type="number" name="total_meetings" id="edit_priv_total_meetings" min="1" required>
                            </div>
                            <div class="form-field">
                                <label>Min. Siswa *</label>
                                <input type="number" name="min_students" id="edit_priv_min_students" min="1" required>
                            </div>
                            <div class="form-field">
                                <label>Maks. Siswa *</label>
                                <input type="number" name="max_students" id="edit_priv_max_students" min="1" required>
                            </div>
                            <div class="form-field">
                                <label>Harga (Rp) *</label>
                                <input type="number" name="price" id="edit_priv_price" min="0" step="1000" required>
                            </div>
                            <div class="form-field">
                                <label>Durasi Kelas (bulan) *</label>
                                <input type="number" name="duration_months" id="edit_priv_duration_months" min="1" max="60" required>
                            </div>
                            <div class="form-field">
                                <label class="form-checkbox">
                                    <input type="checkbox" name="is_active" id="edit_priv_is_active" value="1">
                                    Paket aktif
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-foot">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('editPrivateModalOverlay')">Batal</button>
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

@endsection

@push('scripts')
@php
    $programTreeData = $programs->map(function ($p) {
        return [
            'id' => $p->id,
            'categories' => $p->categories->map(function ($c) {
                return [
                    'id' => $c->id,
                    'name' => $c->category_name,
                    'levels' => $c->levels->map(function ($l) {
                        return [
                            'id' => $l->id,
                            'name' => $l->level_name,
                        ];
                    }),
                ];
            }),
        ];
    });
@endphp

<script>
    const programTree = @json($programTreeData);

    function findProgram(programId) {
        return programTree.find(p => String(p.id) === String(programId));
    }

    function fillSelect(selectEl, items, placeholder, selectedId) {
        selectEl.innerHTML = `<option value="">${placeholder}</option>`;
        items.forEach(item => {
            const opt = document.createElement('option');
            opt.value = item.id;
            opt.textContent = item.name;
            if (selectedId && String(selectedId) === String(item.id)) opt.selected = true;
            selectEl.appendChild(opt);
        });
    }

    function onProgramChange(programId, selectedCategoryId, isEdit = false, selectedLevelId = null) {
        const prefix = isEdit ? 'edit_' : '';
        const categorySelect = document.getElementById(prefix + 'category_id');
        const levelSelect = document.getElementById(prefix + 'level_id');

        const program = findProgram(programId);
        const categories = program ? program.categories : [];

        if (categories.length === 0) {
            // Program tanpa kategori (mis. Daily Activity) - kunci ke null.
            fillSelect(categorySelect, [], '- Tidak ada -', '');
            fillSelect(levelSelect, [], '- Tidak ada -', '');
            categorySelect.disabled = true;
            levelSelect.disabled = true;
        } else {
            categorySelect.disabled = false;
            fillSelect(categorySelect, categories, 'Pilih Kategori', selectedCategoryId);
            onCategoryChange(categorySelect.value, selectedLevelId, isEdit);
        }
    }

    function onCategoryChange(categoryId, selectedLevelId, isEdit = false) {
        const prefix = isEdit ? 'edit_' : '';
        const levelSelect = document.getElementById(prefix + 'level_id');

        if (!categoryId) {
            fillSelect(levelSelect, [], '- Tidak ada -', '');
            levelSelect.disabled = true;
            return;
        }

        let levels = [];
        programTree.forEach(p => {
            const cat = p.categories.find(c => String(c.id) === String(categoryId));
            if (cat) levels = cat.levels;
        });

        levelSelect.disabled = false;
        fillSelect(levelSelect, levels, 'Pilih Level', selectedLevelId);
    }

    /* ============================================================
       MODAL HELPERS
    ============================================================ */
    function closeModal(id) {
        document.getElementById(id).classList.remove('open');
    }

    ['addPackageModalOverlay', 'editPackageModalOverlay', 'addPrivateModalOverlay', 'editPrivateModalOverlay']
        .forEach(id => {
            document.getElementById(id).addEventListener('click', function (e) {
                if (e.target === this) closeModal(id);
            });
        });

    /* ============================================================
       PAKET REGULER
    ============================================================ */
    function openAddPackageModal(programId) {
        document.getElementById('addPackageModalOverlay').classList.add('open');
        if (programId) {
            document.getElementById('program_id').value = programId;
            onProgramChange(programId, '');
        }
    }

    function openEditPackageModal(id) {
        const overlay = document.getElementById('editPackageModalOverlay');
        const form = document.getElementById('editPackageForm');
        overlay.classList.add('open');
        form.action = `/admin/program-level/paket/${id}`;

        fetch(`/admin/program-level/paket/${id}/edit`, {
            headers: { 'Accept': 'application/json' }
        })
            .then(res => {
                if (!res.ok) throw new Error('Gagal memuat data');
                return res.json();
            })
            .then(data => {
                document.getElementById('edit_package_name').value = data.package_name ?? '';
                document.getElementById('edit_duration_minutes').value = data.duration_minutes ?? '';
                document.getElementById('edit_duration_months').value = data.duration_months ?? '';
                document.getElementById('edit_total_meetings').value = data.total_meetings ?? '';
                document.getElementById('edit_min_students').value = data.min_students ?? '';
                document.getElementById('edit_max_students').value = data.max_students ?? '';
                document.getElementById('edit_price').value = data.price ?? '';
                document.getElementById('edit_installment_price').value = data.installment_price ?? '';
                document.getElementById('edit_installment_count').value = data.installment_count ?? '';
                document.getElementById('edit_gabungan_kelompok').value = data.gabungan_kelompok ?? '';
                document.getElementById('edit_is_active').checked = !!data.is_active;
                document.getElementById('edit_program_id').value = data.program_id ?? '';

                onProgramChange(data.program_id, data.category_id, true, data.level_id);
            })
            .catch(() => {
                alert('Gagal memuat data paket untuk diedit.');
                closeModal('editPackageModalOverlay');
            });
    }

    /* ============================================================
       PAKET PRIVATE
    ============================================================ */
    function openAddPrivateModal() {
        document.getElementById('addPrivateModalOverlay').classList.add('open');
    }

    function openEditPrivateModal(id) {
        const overlay = document.getElementById('editPrivateModalOverlay');
        const form = document.getElementById('editPrivateForm');
        overlay.classList.add('open');
        form.action = `/admin/program-level/private/${id}`;

        fetch(`/admin/program-level/private/${id}/edit`, {
            headers: { 'Accept': 'application/json' }
        })
            .then(res => {
                if (!res.ok) throw new Error('Gagal memuat data');
                return res.json();
            })
            .then(data => {
                document.getElementById('edit_priv_package_name').value = data.package_name ?? '';
                document.getElementById('edit_priv_duration_minutes').value = data.duration_minutes ?? '';
                document.getElementById('edit_priv_duration_months').value = data.duration_months ?? '';
                document.getElementById('edit_priv_total_meetings').value = data.total_meetings ?? '';
                document.getElementById('edit_priv_min_students').value = data.min_students ?? '';
                document.getElementById('edit_priv_max_students').value = data.max_students ?? '';
                document.getElementById('edit_priv_price').value = data.price ?? '';
                document.getElementById('edit_priv_is_active').checked = !!data.is_active;
            })
            .catch(() => {
                alert('Gagal memuat data paket private untuk diedit.');
                closeModal('editPrivateModalOverlay');
            });
    }

    /* ============================================================
       TAB REGULER / PRIVATE + FILTER PROGRAM
    ============================================================ */
    function switchPackageTab(name) {
        if (!['reguler', 'private'].includes(name)) name = 'reguler';

        document.querySelectorAll('.pkg-tab').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.tab === name);
        });
        document.querySelectorAll('.pkg-panel').forEach(panel => {
            panel.style.display = panel.id === 'panel-' + name ? '' : 'none';
        });

        try { sessionStorage.setItem('pkgTab', name); } catch (e) {}
        history.replaceState(null, '', '#' + name);
    }

    function filterRegulerPackages() {
        const programId = document.getElementById('programFilter').value;
        const rows = document.querySelectorAll('#regulerTbody .reguler-row');
        let visible = 0;

        rows.forEach(row => {
            const show = !programId || row.dataset.programId === programId;
            row.style.display = show ? '' : 'none';
            if (show) visible++;
        });

        document.getElementById('regulerFilterEmpty').style.display =
            (rows.length > 0 && visible === 0) ? '' : 'none';
    }

    (function initPackageTab() {
        let tab = location.hash.replace('#', '');
        if (!tab) {
            try { tab = sessionStorage.getItem('pkgTab') || 'reguler'; } catch (e) { tab = 'reguler'; }
        }
        switchPackageTab(tab);
    })();
</script>
@endpush