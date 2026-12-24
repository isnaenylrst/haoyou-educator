@extends('layouts.dashboard')

@section('title', 'Surat Masuk')

@section('page-heading')
    <h1 class="mt-2 text-[28px] md:text-[34px] font-bold leading-tight">Surat Masuk</h1>
    <p class="text-sm text-[#6b6652] mt-1">{{ $unreadCount }} surat belum dibaca</p>
@endsection

@section('dashboard-content')
    @php
        $pill   = 'px-4 py-1.5 rounded-full text-sm border';
        $on     = 'bg-ink text-white border-ink';
        $off    = 'bg-white border-line';
        $button = 'px-3 py-1.5 rounded-lg text-sm border border-ink';
    @endphp

    @if (session('success'))
        <div class="mb-4 rounded-xl bg-pale px-4 py-3 text-sm">{{ session('success') }}</div>
    @endif

    <div class="flex flex-wrap gap-2 mb-4">
        <a href="{{ route($base.'.index') }}" class="{{ $pill }} {{ !$status && !$type ? $on : $off }}">Semua</a>
        <a href="{{ route($base.'.index', ['status' => 'unread']) }}" class="{{ $pill }} {{ $status === 'unread' ? $on : $off }}">Belum dibaca</a>
        @foreach ($letterTypes as $lt)
            <a href="{{ route($base.'.index', ['type' => $lt->code]) }}" class="{{ $pill }} {{ $type === $lt->code ? $on : $off }}">{{ $lt->name }}</a>
        @endforeach

        @if ($unreadCount > 0)
            <form action="{{ route($base.'.read-all') }}" method="POST" class="ml-auto">
                @csrf @method('PATCH')
                <button class="{{ $button }}">Tandai semua dibaca</button>
            </form>
        @endif
    </div>

    <div class="bg-white rounded-2xl border border-line divide-y divide-line">
        @forelse ($letters as $letter)
            @php $unread = $letter->my_read_at === null; @endphp
            <div class="p-5 {{ $unread ? 'bg-pale/40' : '' }}">
                <h2 class="font-semibold">
                    {{ $letter->title }}
                    @if ($unread)
                        <span class="ml-1 rounded-full bg-pale px-2 py-0.5 text-xs">Baru</span>
                    @endif
                </h2>
                <p class="text-xs text-[#6b6652] mt-1">
                    {{ $letterTypes->firstWhere('code', $letter->document_type)->name ?? $letter->type_label }}
                    · {{ $letter->uploaded_at?->translatedFormat('d F Y H:i') }}
                </p>
                @if ($letter->description)
                    <p class="text-sm mt-2">{!! nl2br(e($letter->description)) !!}</p>
                @endif

                <div class="flex flex-wrap gap-2 mt-3">
                    @if ($letter->file_exists)
                        <a href="{{ route($base.'.show', $letter) }}" target="_blank" class="{{ $button }} bg-ink text-white">Buka Surat</a>
                        <a href="{{ route($base.'.download', $letter) }}" class="{{ $button }}">Unduh</a>
                    @else
                        <span class="text-sm text-[#6b6652]">File belum tersedia</span>
                    @endif
                    @if ($unread)
                        <form action="{{ route($base.'.read', $letter) }}" method="POST">
                            @csrf @method('PATCH')
                            <button class="{{ $button }}">Tandai dibaca</button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <p class="p-10 text-center text-[#6b6652]">Belum ada surat.</p>
        @endforelse
    </div>

    <div class="mt-4">{{ $letters->links() }}</div>
@endsection