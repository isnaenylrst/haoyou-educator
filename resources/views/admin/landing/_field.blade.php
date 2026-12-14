@php
    $type  = $f['type'];
    $key   = $f['key'];
    $p     = $path . '[' . $key . ']';   // contoh: [chips][3][text]
    $dn    = 'd' . $p;                   // nama input data
    $fn    = 'f' . $p;                   // nama input file (struktur sama)
    $val   = $value[$key] ?? null;
    $label = $f['label'] ?? $key;
@endphp

<div class="lp-field mb-3">
@switch($type)

    @case('text')
        <label class="form-label small fw-semibold">{{ $label }}</label>
        <input type="text" class="form-control" name="{{ $dn }}" value="{{ is_string($val) ? $val : '' }}" maxlength="300">
        @break

    @case('textarea')
        <label class="form-label small fw-semibold">{{ $label }}</label>
        <textarea class="form-control" name="{{ $dn }}" rows="{{ $f['rows'] ?? 3 }}" maxlength="6000">{{ is_string($val) ? $val : '' }}</textarea>
        @break

    @case('lines')
        <label class="form-label small fw-semibold">{{ $label }}</label>
        <textarea class="form-control" name="{{ $dn }}" rows="{{ max(3, count((array) $val) + 1) }}">{{ implode("\n", (array) $val) }}</textarea>
        @break

    @case('chk')
        <input type="hidden" name="{{ $dn }}" value="0">
        <label class="form-check">
            <input type="checkbox" class="form-check-input" name="{{ $dn }}" value="1" {{ ! empty($val) ? 'checked' : '' }}>
            <span class="form-check-label small">{{ $label }}</span>
        </label>
        @break

    @case('image')
    @case('video')
        <label class="form-label small fw-semibold">{{ $label }}</label>
        <div class="lp-media border rounded p-2 d-flex gap-3 align-items-start" data-type="{{ $type }}">
            <div class="lp-prev">
                @if ($val && file_exists(public_path($val)))
                    @if ($type === 'image')
                        <img src="{{ asset($val) }}" alt="">
                    @else
                        <video src="{{ asset($val) }}" muted preload="metadata"></video>
                    @endif
                @else
                    <span class="text-muted small">Belum ada</span>
                @endif
            </div>
            <div class="flex-grow-1" style="min-width:0">
                <input type="hidden" class="lp-path" name="{{ $dn }}" value="{{ is_string($val) ? $val : '' }}">
                <input type="file" class="form-control form-control-sm lp-file" name="{{ $fn }}"
                       accept="{{ $type === 'image' ? 'image/jpeg,image/png,image/webp,image/gif' : 'video/mp4,video/webm' }}">
                <div class="form-text">
                    {{ $type === 'image' ? 'JPG, PNG, WEBP, GIF · maks. 5 MB' : 'MP4 / WEBM · maks. 60 MB' }}
                    · <button type="button" class="btn btn-link btn-sm p-0 text-danger lp-clear">Hapus</button>
                </div>
            </div>
        </div>
        @break

    @case('list')
        <div class="lp-list" data-token="__I{{ $depth }}__" data-max="{{ $f['max'] ?? 50 }}">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="form-label small fw-semibold mb-0">{{ $label }}</span>
                <button type="button" class="btn btn-sm btn-outline-dark lp-add"><i class="fa-solid fa-plus"></i> {{ $f['add'] ?? 'Tambah' }}</button>
            </div>
            <div class="lp-items">
                @foreach ((array) $val as $idx => $item)
                    @include('admin.landing._item', ['f' => $f, 'item' => $item, 'path' => $p . '[' . $idx . ']', 'depth' => $depth + 1, 'num' => $loop->iteration, 'isNew' => false])
                @endforeach
            </div>
            <template>
                @include('admin.landing._item', ['f' => $f, 'item' => [], 'path' => $p . '[__I' . $depth . '__]', 'depth' => $depth + 1, 'num' => 'baru', 'isNew' => true])
            </template>
        </div>
        @break

@endswitch

@if (! empty($f['help']) && $type !== 'chk')
    <div class="form-text">{{ $f['help'] }}</div>
@endif
</div>