@extends($layout)

@section('title', 'Pengaturan Landing Page')

@push('styles')
<style>
    .lp-sum { display:flex; align-items:center; gap:10px; padding:.6rem .9rem; cursor:pointer; list-style:none; }
    .lp-sum::-webkit-details-marker { display:none; }
    .lp-caret { font-size:11px; transition:transform .15s; color:#8b8fa3; }
    details[open] > .lp-sum .lp-caret { transform:rotate(90deg); }
    details[open] > .lp-sum { border-bottom:1px solid rgba(0,0,0,.08); }
    .lp-item .lp-item { margin-left:6px; }
    .lp-prev { width:130px; min-height:70px; flex-shrink:0; display:flex; align-items:center; justify-content:center; background:rgba(0,0,0,.04); border-radius:8px; overflow:hidden; }
    .lp-prev img, .lp-prev video { max-width:130px; max-height:90px; object-fit:cover; display:block; }
    .lp-save { position:sticky; bottom:0; background:var(--surface, #fff); border-top:1px solid rgba(0,0,0,.08); padding:12px 0; margin-top:16px; z-index:5; }
</style>
@endpush

@section('content')
<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
        <div>
            <h2 class="fw-bold mb-1">Pengaturan landing page</h2>
            <p class="text-muted mb-0">Ubah teks, foto, dan video landing page tanpa menyentuh kode.</p>
        </div>
        <a href="{{ route('landing') }}" target="_blank" rel="noopener" class="btn btn-outline-dark btn-sm">
            <i class="fa-solid fa-arrow-up-right-from-square me-1"></i> Lihat landing page
        </a>
    </div>

    @if (session('status'))
        <div class="alert alert-success py-2">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger py-2">
            @foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-3">
            <div class="list-group">
                @foreach ($sections as $k => $s)
                    <a href="{{ route($prefix . '.landing.edit', $k) }}"
                       class="list-group-item list-group-item-action {{ $k === $section ? 'active' : '' }}">
                        <i class="fa-solid {{ $s['icon'] }} me-2"></i>{{ $s['label'] }}
                    </a>
                @endforeach
            </div>
        </div>

        <div class="col-lg-9">
            <form id="lpForm" method="POST" action="{{ route($prefix . '.landing.update', $section) }}" enctype="multipart/form-data">
                @csrf
                @method('PUT')

                <div class="card">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <strong>{{ $schema['label'] }}</strong>
                        <span class="badge {{ $customized ? 'bg-warning text-dark' : 'bg-secondary' }}">{{ $customized ? 'Sudah diubah' : 'Isi bawaan' }}</span>
                    </div>
                    <div class="card-body">
                        @foreach ($schema['fields'] as $f)
                            @include('admin.landing._field', ['f' => $f, 'value' => $data, 'path' => '', 'depth' => 0])
                        @endforeach
                    </div>
                </div>

                <div class="lp-save d-flex gap-2">
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check me-1"></i> Simpan perubahan</button>
                    @if ($customized)
                        <button type="submit" form="lpReset" class="btn btn-outline-danger ms-auto"
                                onclick="return confirm('Kembalikan bagian ini ke isi bawaan? Perubahan yang sudah disimpan akan hilang.')">
                            Kembalikan ke bawaan
                        </button>
                    @endif
                </div>
            </form>

            <form id="lpReset" method="POST" action="{{ route($prefix . '.landing.reset', $section) }}">
                @csrf
                @method('DELETE')
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const form = document.getElementById('lpForm');
    if (!form) return;
    let seq = 0;
    const uid = () => 'n' + Date.now().toString(36) + (seq++);

    function renumber(box) {
        box.querySelectorAll(':scope > .lp-item').forEach((it, i) => {
            it.querySelector(':scope > summary .lp-idx').textContent = i + 1;
        });
    }

    form.addEventListener('click', function (e) {
        const add = e.target.closest('.lp-add');
        if (add) {
            const list  = add.closest('.lp-list');
            const items = list.querySelector(':scope > .lp-items');
            const max   = parseInt(list.dataset.max, 10);
            if (items.querySelectorAll(':scope > .lp-item').length >= max) { alert('Maksimal ' + max + ' item.'); return; }
            const tpl = list.querySelector(':scope > template');
            items.insertAdjacentHTML('beforeend', tpl.innerHTML.split(list.dataset.token).join(uid()));
            renumber(items);
            return;
        }

        const btn = e.target.closest('.lp-del, .lp-up, .lp-down');
        if (btn) {
            e.preventDefault();                       // jangan ikut membuka/menutup <details>
            const item = btn.closest('.lp-item');
            const box  = item.parentElement;
            if (btn.classList.contains('lp-del')) {
                if (confirm('Hapus item ini?')) { item.remove(); renumber(box); }
            } else if (btn.classList.contains('lp-up') && item.previousElementSibling) {
                box.insertBefore(item, item.previousElementSibling); renumber(box);
            } else if (btn.classList.contains('lp-down') && item.nextElementSibling) {
                box.insertBefore(item.nextElementSibling, item); renumber(box);
            }
            return;
        }

        const clear = e.target.closest('.lp-clear');
        if (clear) {
            const box = clear.closest('.lp-media');
            box.querySelector('.lp-path').value = '';
            box.querySelector('.lp-file').value = '';
            box.querySelector('.lp-prev').innerHTML = '<span class="text-muted small">Belum ada</span>';
        }
    });

    form.addEventListener('change', function (e) {
        const input = e.target.closest('.lp-file');
        if (!input || !input.files[0]) return;
        const box  = input.closest('.lp-media');
        const isImg = box.dataset.type === 'image';
        const max  = (isImg ? 5 : 60) * 1024 * 1024;
        if (input.files[0].size > max) {
            alert('Ukuran file melebihi ' + (isImg ? '5 MB' : '60 MB') + '.');
            input.value = '';
            return;
        }
        const el = document.createElement(isImg ? 'img' : 'video');
        el.src = URL.createObjectURL(input.files[0]);
        if (!isImg) el.muted = true;
        const prev = box.querySelector('.lp-prev');
        prev.innerHTML = '';
        prev.appendChild(el);
    });
})();
</script>
@endpush