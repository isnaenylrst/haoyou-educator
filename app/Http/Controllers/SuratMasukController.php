<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\LetterType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Surat masuk untuk siswa, owner, dan kurikulum. */
class SuratMasukController extends Controller
{
    public function index(Request $request)
    {
        $userId = Auth::id();
        $type   = $request->query('type');
        $status = $request->query('status');

        $letters = $this->mine()
            ->with('uploader')
            ->select('documents.*')
            ->addSelect(['my_read_at' => DB::table('document_recipients')
                ->select('read_at')
                ->whereColumn('document_id', 'documents.id')
                ->where('user_id', $userId)
                ->limit(1)])
            ->when($type, fn ($q) => $q->where('document_type', $type))
            ->when($status === 'unread', fn ($q) => $q->whereHas('recipients', fn ($r) => $r
                ->where('users.id', $userId)
                ->whereNull('document_recipients.read_at')))
            ->latest('uploaded_at')
            ->paginate(10)
            ->withQueryString();

        $layout = match (Auth::user()->level?->nama_level) {
            'Owner'      => 'layouts.owner',
            'Curriculum' => 'layouts.kurikulum',
            default      => 'layouts.dashboard',
        };

        // Layout siswa memakai Tailwind, jadi tampilannya terpisah
        return view($layout === 'layouts.dashboard' ? 'surat-masuk-siswa' : 'surat-masuk', [
            'letters'     => $letters,
            'type'        => $type,
            'status'      => $status,
            'unreadCount' => Document::unreadLettersFor($userId),
            'letterTypes' => LetterType::where('is_active', true)->get(),
            'layout'      => $layout,
            // 'surat-masuk', 'owner.surat-masuk', atau 'kurikulum.surat-masuk'
            'base'        => Str::beforeLast($request->route()->getName(), '.'),
        ]);
    }

    public function show(Document $document)
    {
        $this->open($document);

        return response()->file(storage_path('app/public/' . $document->file_path));
    }

    public function download(Document $document)
    {
        $this->open($document);
        $name = (Str::slug($document->title) ?: 'surat-' . $document->id) . '.' . $document->file_extension;

        return response()->download(storage_path('app/public/' . $document->file_path), $name);
    }

    public function read(Document $document)
    {
        $this->authorizeLetter($document);
        $this->markRead([$document->id]);

        return back();
    }

    public function readAll()
    {
        $this->markRead($this->mine()->pluck('documents.id')->all());

        return back()->with('success', 'Semua surat ditandai sudah dibaca.');
    }

    /** Hanya surat yang ditujukan ke user yang sedang login. */
    private function mine()
    {
        return Document::letters()->whereHas('recipients', fn ($q) => $q->where('users.id', Auth::id()));
    }

    private function authorizeLetter(Document $document): void
    {
        abort_unless($this->mine()->whereKey($document->id)->exists(), 404);
    }

    private function open(Document $document): void
    {
        $this->authorizeLetter($document);
        abort_unless($document->file_exists, 404, 'File surat tidak ditemukan di server.');
        $this->markRead([$document->id]);
    }

    private function markRead(array $ids): void
    {
        DB::table('document_recipients')
            ->whereIn('document_id', $ids)
            ->where('user_id', Auth::id())
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);
    }
}