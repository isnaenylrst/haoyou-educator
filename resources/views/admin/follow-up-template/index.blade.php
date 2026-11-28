@extends('admin.app')

@section('title', 'Template Follow Up | CRM')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/index.css') }}">
    <style>
        .tpl-body { max-width: 520px; font-size: 13px; color: #374151; }
        .tpl-chip { display: inline-block; padding: 3px 9px; margin: 2px 4px 2px 0; border-radius: 999px; border: 1px solid #e5e7eb; background: #f9fafb; font-size: 12px; color: #374151; cursor: pointer; }
        .tpl-chip:hover { background: #fef3c7; border-color: #fcd34d; }
        .tpl-preview { background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px; padding: 10px 12px; font-size: 13px; color: #14532d; white-space: pre-line; min-height: 42px; }
        .tpl-actions { display: inline-flex; gap: 6px; }
    </style>
@endpush

@section('content')

    @php
        $templateData = $templates->mapWithKeys(fn ($t) => [
            $t->id => [
                'id'             => $t->id,
                'template_name'  => $t->template_name,
                'category'       => $t->category,
                'target'         => $t->target,
                'status_trigger' => $t->status_trigger,
                'description'    => $t->description,
                'message_body'   => $t->message_body,
                'update_url'     => route('admin.follow-up-template.update', $t),
            ],
        ]);
    @endphp

    <div class="dashboard-header">
        <div>
            <div class="eyebrow">CRM</div>
            <h1>Template Follow Up</h1>
            <p>
                Atur isi pesan follow up untuk calon siswa dan siswa. Perubahan langsung dipakai di tombol WhatsApp.
            </p>
        </div>
    </div>

    @include('admin.partials.flash')

    @if ($errors->any())
        <div class="sd-alert err" style="margin-bottom: 12px;">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    {{-- ========================= PLACEHOLDER ========================= --}}
    <div class="card" style="padding: 14px 16px; margin-bottom: 14px;">
        <div style="font-size: 13px; font-weight: 600; margin-bottom: 6px;">Placeholder yang bisa dipakai</div>
        <div>
            @foreach ($placeholders as $key => $sample)
                <span class="tpl-chip" style="cursor: default;" title="Contoh: {{ $sample }}">{{ '{' . $key . '}' }}</span>
            @endforeach
        </div>
        <div style="font-size: 12px; color: #6b7280; margin-top: 6px;">
            Placeholder diganti otomatis saat pesan disiapkan. Yang datanya belum tersedia (mis. nominal, jatuh tempo) dibiarkan
            dan diisi manual sebelum pesan dikirim.
        </div>
    </div>

    {{-- ========================= TAB + TOMBOL ========================= --}}
    <div style="display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; flex-wrap: wrap; margin-bottom: 12px;">
        <div class="pkg-tabs" style="margin-bottom: 0;">
            @foreach ($targets as $key => $label)
                <a class="pkg-tab {{ $target === $key ? 'active' : '' }}"
                   href="{{ route('admin.follow-up-template.index', ['target' => $key]) }}">
                    {{ $label }}
                    <span class="pkg-tab-count">{{ $counts[$key] ?? 0 }}</span>
                </a>
            @endforeach
        </div>

        <button type="button" class="btn btn-primary" onclick="openTemplateModal()">
            <i class="fa-solid fa-plus"></i> Tambah Template
        </button>
    </div>

    {{-- ========================= TABEL ========================= --}}
    <div class="card">
        <div style="overflow-x: auto;">
            <table style="min-width: 900px;">
                <thead>
                    <tr>
                        <th>Nama Template</th>
                        <th>Kategori</th>
                        @if ($target === 'siswa')
                            <th>Status Pemicu</th>
                        @endif
                        <th>Isi Pesan</th>
                        <th width="130" style="text-align: center;">Aksi</th>
                    </tr>
                </thead>

                <tbody>
                    @forelse ($templates as $t)
                        <tr>
                            <td style="vertical-align: middle;">
                                <div class="cand-name">{{ $t->template_name }}</div>
                                @if ($t->description)
                                    <div class="cand-sub">{{ $t->description }}</div>
                                @endif
                            </td>
                            <td style="vertical-align: middle;">{{ $t->category }}</td>
                            @if ($target === 'siswa')
                                <td style="vertical-align: middle;">{{ $t->status_trigger ?: '-' }}</td>
                            @endif
                            <td style="vertical-align: middle;">
                                <div class="tpl-body" title="{{ $t->message_body }}">
                                    {{ \Illuminate\Support\Str::limit($t->message_body, 140) ?: '-' }}
                                </div>
                            </td>
                            <td style="text-align: center; vertical-align: middle;">
                                <div class="tpl-actions">
                                    <button type="button" class="btn btn-secondary" onclick="openTemplateModal({{ $t->id }})" title="Ubah">
                                        <i class="fa-solid fa-pen"></i>
                                    </button>

                                    <form method="POST" action="{{ route('admin.follow-up-template.destroy', $t) }}"
                                          onsubmit="return confirm('Hapus template {{ addslashes($t->template_name) }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-secondary" title="Hapus">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $target === 'siswa' ? 5 : 4 }}" style="text-align: center; color: #6b7280; padding: 24px;">
                                Belum ada template untuk {{ $targets[$target] }}.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ========================= STATUS FOLLOW UP ========================= --}}
    @php
        $statusData = $statuses->mapWithKeys(fn ($st) => [
            $st->id => [
                'id'         => $st->id,
                'name'       => $st->name,
                'color'      => $st->color,
                'sort_order' => $st->sort_order,
                'update_url' => route('admin.follow-up-status.update', $st),
            ],
        ]);
    @endphp

    <div style="display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; flex-wrap: wrap; margin: 22px 0 12px;">
        <div>
            <div style="font-size: 16px; font-weight: 600;">Status Follow Up {{ $targets[$target] }}</div>
            <div style="font-size: 12px; color: #6b7280;">
                Pilihan status di kolom Follow Up halaman {{ $targets[$target] }}. Mengubah nama ikut memperbarui riwayat yang sudah ada.
            </div>
        </div>

        <button type="button" class="btn btn-primary" onclick="openStatusModal()">
            <i class="fa-solid fa-plus"></i> Tambah Status
        </button>
    </div>

    <div class="card">
        <div style="overflow-x: auto;">
            <table>
                <thead>
                    <tr>
                        <th width="80" style="text-align: center;">Urutan</th>
                        <th>Status</th>
                        <th width="140" style="text-align: center;">Dipakai</th>
                        <th width="130" style="text-align: center;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($statuses as $st)
                        <tr>
                            <td style="text-align: center; vertical-align: middle;">{{ $st->sort_order }}</td>
                            <td style="vertical-align: middle;">
                                <span class="badge {{ $statusColors[$st->color][1] ?? 'badge-pending' }}">
                                    <span class="badge-dot"></span>
                                    {{ $st->name }}
                                </span>
                            </td>
                            <td style="text-align: center; vertical-align: middle;">{{ $st->usage }}x</td>
                            <td style="text-align: center; vertical-align: middle;">
                                <div class="tpl-actions">
                                    <button type="button" class="btn btn-secondary" onclick="openStatusModal({{ $st->id }})" title="Ubah">
                                        <i class="fa-solid fa-pen"></i>
                                    </button>

                                    <form method="POST" action="{{ route('admin.follow-up-status.destroy', $st) }}"
                                          onsubmit="return confirm('Hapus status {{ addslashes($st->name) }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-secondary" title="Hapus">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" style="text-align: center; color: #6b7280; padding: 24px;">
                                Belum ada status untuk {{ $targets[$target] }}.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ========================= MODAL TAMBAH / UBAH ========================= --}}
    <div class="modal-overlay" id="templateModalOverlay">
        <div class="modal">
            <form id="templateForm" method="POST" action="{{ route('admin.follow-up-template.store') }}">
                @csrf
                <input type="hidden" name="_method" value="PUT" id="tpl_method" disabled>
                <input type="hidden" name="_edit_id" id="tpl_edit_id" value="">

                <div class="modal-head">
                    <div>
                        <div class="modal-title" id="tpl_modal_title">Tambah Template</div>
                        <div class="modal-sub">Isi pesan memakai placeholder, mis. {{ '{nama}' }} dan {{ '{program}' }}.</div>
                    </div>
                    <button type="button" class="modal-close" onclick="closeTemplateModal()" aria-label="Tutup">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div class="modal-body">
                    <div class="form-section">
                        <div class="form-field full">
                            <label for="tpl_name">Nama Template *</label>
                            <input type="text" name="template_name" id="tpl_name" maxlength="255" required>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-field full">
                            <label for="tpl_category">Kategori *</label>
                            <input type="text" name="category" id="tpl_category" list="tpl_categories" maxlength="100" required>
                            <datalist id="tpl_categories">
                                @foreach ($categories as $category)
                                    <option value="{{ $category }}"></option>
                                @endforeach
                            </datalist>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-field full">
                            <label for="tpl_target">Untuk *</label>
                            <select name="target" id="tpl_target" onchange="toggleTriggerField()" required>
                                @foreach ($targets as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="form-section" id="tpl_trigger_wrap" style="display: none;">
                        <div class="form-field full">
                            <label for="tpl_trigger">Status Pemicu</label>
                            <select name="status_trigger" id="tpl_trigger">
                                <option value="">- Tidak ada (pilih manual) -</option>
                                @foreach ($triggers as $trigger)
                                    <option value="{{ $trigger }}">{{ $trigger }}</option>
                                @endforeach
                            </select>
                            <small style="color: #6b7280;">
                                Template ini dipilih otomatis di halaman Siswa saat status follow up terakhir siswa sama dengan status ini.
                            </small>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-field full">
                            <label for="tpl_description">Keterangan</label>
                            <input type="text" name="description" id="tpl_description" maxlength="255"
                                   placeholder="Kapan template ini dipakai (opsional)">
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-field full">
                            <label for="tpl_message">Isi Pesan *</label>
                            <div style="margin-bottom: 6px;">
                                @foreach ($placeholders as $key => $sample)
                                    <span class="tpl-chip" onclick="insertPlaceholder('{{ $key }}')">{{ '{' . $key . '}' }}</span>
                                @endforeach
                            </div>
                            <textarea name="message_body" id="tpl_message" rows="6" maxlength="2000" required
                                      oninput="renderPreview()"></textarea>
                        </div>
                    </div>

                    <div class="form-section" style="margin-bottom: 0;">
                        <div class="form-field full">
                            <label>Pratinjau</label>
                            <div class="tpl-preview" id="tpl_preview">-</div>
                        </div>
                    </div>
                </div>

                <div class="modal-foot">
                    <div class="modal-foot-right">
                        <button type="button" class="btn btn-secondary" onclick="closeTemplateModal()">Batal</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-check"></i> Simpan
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- ========================= MODAL STATUS ========================= --}}
    <div class="modal-overlay" id="statusModalOverlay">
        <div class="modal">
            <form id="statusForm" method="POST" action="{{ route('admin.follow-up-status.store') }}">
                @csrf
                <input type="hidden" name="_method" value="PUT" id="st_method" disabled>
                <input type="hidden" name="target" value="{{ $target }}">

                <div class="modal-head">
                    <div>
                        <div class="modal-title" id="st_modal_title">Tambah Status</div>
                        <div class="modal-sub">Status follow up untuk {{ $targets[$target] }}.</div>
                    </div>
                    <button type="button" class="modal-close" onclick="closeStatusModal()" aria-label="Tutup">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div class="modal-body">
                    <div class="form-section">
                        <div class="form-field full">
                            <label for="st_name">Nama Status *</label>
                            <input type="text" name="name" id="st_name" maxlength="100" required>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-field full">
                            <label for="st_color">Warna Badge *</label>
                            <select name="color" id="st_color" required>
                                @foreach ($statusColors as $key => $color)
                                    <option value="{{ $key }}">{{ $color[0] }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="form-section" style="margin-bottom: 0;">
                        <div class="form-field full">
                            <label for="st_order">Urutan</label>
                            <input type="number" name="sort_order" id="st_order" min="0" max="9999" placeholder="Kosong = paling akhir">
                            <small style="color: #6b7280;">Status urutan pertama menjadi pilihan awal di dropdown.</small>
                        </div>
                    </div>
                </div>

                <div class="modal-foot">
                    <div class="modal-foot-right">
                        <button type="button" class="btn btn-secondary" onclick="closeStatusModal()">Batal</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-check"></i> Simpan
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

@endsection

@push('scripts')
    <script>
        const TPL_DATA = @json($templateData);
        const TPL_SAMPLES = @json($placeholders);
        const TPL_DEFAULT_TARGET = @json($target);
        const TPL_STORE_URL = @json(route('admin.follow-up-template.store'));
        const TPL_OLD = @json(old());
        const TPL_HAS_ERRORS = @json($errors->any());

        function openTemplateModal(id, preset) {
            const form = document.getElementById('templateForm');
            const row = id ? TPL_DATA[id] : null;
            const v = Object.assign({}, row || {}, preset || {});

            form.action = row ? row.update_url : TPL_STORE_URL;
            document.getElementById('tpl_method').disabled = !row;
            document.getElementById('tpl_edit_id').value = row ? row.id : '';
            document.getElementById('tpl_modal_title').textContent = row ? 'Ubah Template' : 'Tambah Template';

            document.getElementById('tpl_name').value = v.template_name || '';
            document.getElementById('tpl_category').value = v.category || '';
            document.getElementById('tpl_target').value = v.target || TPL_DEFAULT_TARGET;
            document.getElementById('tpl_trigger').value = v.status_trigger || '';
            document.getElementById('tpl_description').value = v.description || '';
            document.getElementById('tpl_message').value = v.message_body || '';

            toggleTriggerField();
            renderPreview();
            document.getElementById('templateModalOverlay').classList.add('open');
        }

        function closeTemplateModal() {
            document.getElementById('templateModalOverlay').classList.remove('open');
        }

        function toggleTriggerField() {
            const isSiswa = document.getElementById('tpl_target').value === 'siswa';
            document.getElementById('tpl_trigger_wrap').style.display = isSiswa ? '' : 'none';
        }

        function insertPlaceholder(key) {
            const box = document.getElementById('tpl_message');
            const token = '{' + key + '}';
            const start = box.selectionStart ?? box.value.length;
            const end = box.selectionEnd ?? box.value.length;

            box.value = box.value.slice(0, start) + token + box.value.slice(end);
            box.focus();
            box.selectionStart = box.selectionEnd = start + token.length;
            renderPreview();
        }

        function renderPreview() {
            let text = document.getElementById('tpl_message').value;

            Object.entries(TPL_SAMPLES).forEach(([key, sample]) => {
                text = text.split('{' + key + '}').join(sample);
            });

            document.getElementById('tpl_preview').textContent = text || '-';
        }

        document.getElementById('templateModalOverlay').addEventListener('click', function (e) {
            if (e.target === this) closeTemplateModal();
        });

        // Validasi gagal: buka lagi modal dengan isian terakhir
        if (TPL_HAS_ERRORS && TPL_OLD && TPL_OLD.template_name !== undefined) {
            openTemplateModal(TPL_OLD._edit_id || null, TPL_OLD);
        }
        /* ============================================================
           STATUS FOLLOW UP
        ============================================================ */
        const ST_DATA = @json($statusData);
        const ST_STORE_URL = @json(route('admin.follow-up-status.store'));

        function openStatusModal(id) {
            const row = id ? ST_DATA[id] : null;

            document.getElementById('statusForm').action = row ? row.update_url : ST_STORE_URL;
            document.getElementById('st_method').disabled = !row;
            document.getElementById('st_modal_title').textContent = row ? 'Ubah Status' : 'Tambah Status';
            document.getElementById('st_name').value = row ? row.name : '';
            document.getElementById('st_color').value = row ? row.color : 'yellow';
            document.getElementById('st_order').value = row ? row.sort_order : '';
            document.getElementById('statusModalOverlay').classList.add('open');
            document.getElementById('st_name').focus();
        }

        function closeStatusModal() {
            document.getElementById('statusModalOverlay').classList.remove('open');
        }

        document.getElementById('statusModalOverlay').addEventListener('click', function (e) {
            if (e.target === this) closeStatusModal();
        });
    </script>
@endpush