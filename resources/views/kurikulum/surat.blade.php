@extends('layouts.kurikulum')

@section('title','Pemberitahuan Surat')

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
    $waRemind = function ($user, $letter) {
        $phone = preg_replace('/\D+/', '', $user->teacher->phone ?? '');
        if ($phone === '') {
            return null;
        }
        if (str_starts_with($phone, '0')) {
            $phone = '62' . substr($phone, 1);
        }
        $text = "Halo {$user->teacher->name}, ada surat \"{$letter->title}\" yang belum Anda buka. Mohon dicek di menu Surat. Terima kasih.";

        return 'https://wa.me/' . $phone . '?text=' . rawurlencode($text);
    };
@endphp

<div class="container-fluid py-3">

    {{-- HEADER --}}
    <div class="mb-4">
        <h2 class="fw-bold mb-1">Pemberitahuan Surat</h2>
        <p class="text-muted mb-0">
            Surat dikirim oleh Admin. Di halaman ini Anda hanya dapat melihat surat dan memantau siapa yang sudah membuka.
        </p>
    </div>

    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fa-solid fa-circle-check me-2"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fa-solid fa-circle-exclamation me-2"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show">
            <strong>Terjadi Kesalahan:</strong>
            <ul class="mb-0 mt-2">
                @foreach ($errors->unique() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    {{-- STATISTIK --}}
    <div class="row g-3 mb-4">
        <div class="col-lg-3 col-md-6">
            <div class="card border-0 shadow-sm h-100"><div class="card-body">
                <small class="text-uppercase text-secondary fw-bold">Total Terkirim</small>
                <h1 class="fw-bold mb-0 mt-2">{{ $totalLetters }}</h1>
            </div></div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="card border-0 shadow-sm h-100"><div class="card-body">
                <small class="text-uppercase text-secondary fw-bold">Bulan Ini</small>
                <h1 class="fw-bold text-success mb-0 mt-2">{{ $lettersThisMonth }}</h1>
            </div></div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="card border-0 shadow-sm h-100"><div class="card-body">
                <small class="text-uppercase text-secondary fw-bold">Belum Dibaca</small>
                <h1 class="fw-bold text-warning mb-0 mt-2">{{ $unreadLetters }}</h1>
                <small class="text-muted">Penerima yang belum membuka suratnya</small>
            </div></div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="card border-0 shadow-sm h-100"><div class="card-body">
                <small class="text-uppercase text-secondary fw-bold">Jenis Surat</small>
                <h5 class="fw-bold mt-2 mb-0">Libur / Dinas / LoA</h5>
            </div></div>
        </div>
    </div>

    {{-- RIWAYAT SURAT --}}
    <div class="card border-0 shadow-sm">
        <div class="card-body">

            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <h3 class="fw-bold mb-0">Riwayat Surat Terkirim</h3>
                <span class="badge bg-primary rounded-pill px-3 py-2">{{ $letters->total() }} Surat</span>
            </div>

            <form method="GET" action="{{ route('kurikulum.surat') }}" class="row g-2 mb-3">
                <div class="col-md-3">
                    <select name="type" class="form-select form-select-sm">
                        <option value="">Semua jenis</option>
                        @foreach ($letterTypes ?? [] as $lt)
                            <option value="{{ $lt->code }}" @selected($type === $lt->code)>{{ $lt->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <input type="text" name="q" value="{{ $q }}" maxlength="100" class="form-control form-control-sm"
                           placeholder="Cari judul atau isi surat">
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button class="btn btn-primary btn-sm flex-fill">Cari</button>
                    <a href="{{ route('kurikulum.surat') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
                </div>
            </form>

            @forelse ($letters as $letter)
                @php
                    $badge   = $typeBadge[$letter->document_type] ?? ['bg-secondary', 'Surat'];
                    $total   = $letter->recipients_total;
                    $read    = $letter->recipients_read;
                    $percent = $total > 0 ? round($read / $total * 100) : 0;
                @endphp

                <div class="py-4 border-bottom">
                    <div class="row align-items-start">

                        <div class="col-lg-8">
                            <h6 class="fw-bold mb-2">{{ $letter->title }}</h6>

                            <div class="mb-2">
                                <span class="badge rounded-pill {{ $badge[0] }} px-3 py-2">{{ $badge[1] }}</span>
                                @unless ($letter->file_exists)
                                    <span class="badge rounded-pill bg-danger px-3 py-2">File hilang</span>
                                @endunless
                            </div>

                            <small class="text-muted d-block"><strong>Penerima:</strong> {{ $letter->recipient_label }}</small>
                            <small class="text-muted d-block"><strong>Dikirim:</strong> {{ $letter->uploaded_at?->translatedFormat('d M Y H:i') }}</small>
                            @if ($letter->uploader)
                                <small class="text-muted d-block"><strong>Pengirim:</strong> {{ $letter->uploader->username }}</small>
                            @endif

                            @if ($letter->description)
                                <div class="mt-2 small">{!! nl2br(e($letter->description)) !!}</div>
                            @endif

                            {{-- Status baca --}}
                            <div class="mt-3" style="max-width:420px">
                                <div class="d-flex justify-content-between small mb-1">
                                    <span>Dibaca <strong>{{ $read }}</strong> dari {{ $total }} penerima</span>
                                    <span>{{ $percent }}%</span>
                                </div>
                                <div class="progress" style="height:6px">
                                    <div class="progress-bar {{ $percent === 100 ? 'bg-success' : 'bg-warning' }}" style="width:{{ $percent }}%"></div>
                                </div>
                            </div>

                            <details class="mt-2">
                                <summary class="small text-primary" style="cursor:pointer">Lihat status baca per penerima</summary>
                                <ul class="list-unstyled small mt-2 mb-0">
                                    @foreach ($letter->recipients->sortBy(fn ($u) => $u->teacher->name ?? $u->username) as $u)
                                        <li class="py-1">
                                            @if ($u->pivot->read_at)
                                                <span class="text-success">✓</span>
                                                {{ $u->teacher->name ?? $u->username }}
                                                <span class="text-muted">— dibuka {{ \Illuminate\Support\Carbon::parse($u->pivot->read_at)->translatedFormat('d M Y H:i') }}</span>
                                            @else
                                                <span class="text-danger">○</span>
                                                {{ $u->teacher->name ?? $u->username }}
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
                        </div>

                        <div class="col-lg-4 mt-3 mt-lg-0">
                            <div class="d-flex justify-content-lg-end flex-wrap gap-2">
                                @if ($letter->file_exists)
                                    <a href="{{ route('kurikulum.surat.file', $letter) }}" target="_blank" class="btn btn-primary btn-sm">
                                        <i class="fa-solid fa-eye me-1"></i> Lihat
                                    </a>
                                    <a href="{{ route('kurikulum.surat.download', $letter) }}" class="btn btn-outline-secondary btn-sm">
                                        <i class="fa-solid fa-download me-1"></i> Unduh
                                    </a>
                                @endif

                            </div>
                        </div>

                    </div>
                </div>
            @empty
                <div class="text-center py-5">
                    <i class="fa-regular fa-envelope fa-3x text-muted mb-3"></i>
                    <h5 class="fw-bold">Belum Ada Surat</h5>
                    <p class="text-muted mb-0">
                        @if ($type || $q !== '')
                            Tidak ada surat yang cocok. <a href="{{ route('kurikulum.surat') }}">Reset filter</a>
                        @else
                            Belum ada surat yang dikirim.
                        @endif
                    </p>
                </div>
            @endforelse

            @if ($letters->hasPages())
                <div class="mt-3">{{ $letters->links() }}</div>
            @endif
        </div>
    </div>

</div>

@endsection