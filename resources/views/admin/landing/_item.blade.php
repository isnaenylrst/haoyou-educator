@php
    $item = is_array($item) ? $item : [];
    $tf   = $f['title_field'] ?? null;
    $ttl  = $tf ? trim((string) ($item[$tf] ?? '')) : '';
@endphp

<details class="lp-item card mb-2" @if ($isNew) open @endif>
    <summary class="lp-sum">
        <i class="fa-solid fa-chevron-right lp-caret"></i>
        <span class="fw-semibold small"><span class="lp-label">{{ $f['singular'] ?? 'Item' }}</span> <span class="lp-idx">{{ $num }}</span></span>
        <span class="text-muted small text-truncate lp-ttl">{{ $ttl !== '' ? '— ' . Str::limit($ttl, 50) : '' }}</span>
        <span class="ms-auto d-flex gap-1 flex-shrink-0">
            <button type="button" class="btn btn-sm btn-light border lp-up" title="Naik"><i class="fa-solid fa-arrow-up"></i></button>
            <button type="button" class="btn btn-sm btn-light border lp-down" title="Turun"><i class="fa-solid fa-arrow-down"></i></button>
            <button type="button" class="btn btn-sm btn-outline-danger lp-del" title="Hapus"><i class="fa-solid fa-trash"></i></button>
        </span>
    </summary>
    <div class="card-body pb-1">
        @foreach ($f['item'] as $sf)
            @include('admin.landing._field', ['f' => $sf, 'value' => $item, 'path' => $path, 'depth' => $depth])
        @endforeach
    </div>
</details>