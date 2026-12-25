<?php

namespace App\Http\Controllers\Kurikulum;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\LetterType;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LetterController extends Controller
{
    private const PER_PAGE = 10;

    /** Pastikan dokumen yang diakses memang surat, bukan SOP atau dokumen lain. */
    private function letter(Document $document): Document
    {
        abort_unless(in_array($document->document_type, Document::letterTypeCodes(), true), 404);

        return $document;
    }

    private function fileName(Document $document): string
    {
        return (Str::slug($document->title) ?: 'surat-' . $document->id) . '.' . $document->file_extension;
    }

    // ------------------------------------------------------------------ LIST

    public function index(Request $request)
    {
        $letterTypes  = LetterType::options();
        $allowedCodes = Document::letterTypeCodes();

        $request->validate([
            'type' => ['nullable', Rule::in($allowedCodes)],
            'q'    => ['nullable', 'string', 'max:100'],
        ]);

        $type = $request->query('type');
        $q    = trim((string) $request->query('q', ''));

        $letters = Document::letters()
            ->with(['uploader', 'recipients.teacher'])
            ->withCount([
                'recipients as recipients_total',
                'recipients as recipients_read' => fn ($x) => $x->whereNotNull('document_recipients.read_at'),
            ])
            ->when($type, fn ($x) => $x->where('document_type', $type))
            ->when($q !== '', fn ($x) => $x->where(function ($w) use ($q) {
                $w->where('title', 'like', "%{$q}%")->orWhere('description', 'like', "%{$q}%");
            }))
            ->latest('uploaded_at')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $teachers = Teacher::where('status', 'Active')
            ->whereNotNull('user_id')
            ->orderBy('name')
            ->get();

        $teachersWithoutAccount = Teacher::where('status', 'Active')->whereNull('user_id')->count();

        $totalLetters     = Document::letters()->count();
        $lettersThisMonth = Document::letters()
            ->whereMonth('uploaded_at', now()->month)
            ->whereYear('uploaded_at', now()->year)
            ->count();

        // Jumlah penerima yang belum membuka suratnya
        $unreadLetters = DB::table('document_recipients as r')
            ->join('documents as d', 'd.id', '=', 'r.document_id')
            ->whereIn('d.document_type', $allowedCodes)
            ->whereNull('r.read_at')
            ->count();

        return view('kurikulum.surat', compact(
            'letters', 'teachers', 'teachersWithoutAccount',
            'totalLetters', 'lettersThisMonth', 'unreadLetters', 'type', 'q', 'letterTypes'
        ));
    }

    // ------------------------------------------------------------------ BERKAS (butuh login)

    public function file(Document $document)
    {
        $this->letter($document);
        abort_unless($document->file_exists, 404, 'File surat tidak ditemukan di server.');

        return response()->file(storage_path('app/public/' . $document->file_path));
    }

    public function download(Document $document)
    {
        $this->letter($document);

        if (!$document->file_exists) {
            return back()->with('error', 'File surat tidak ditemukan di server.');
        }

        return response()->download(storage_path('app/public/' . $document->file_path), $this->fileName($document));
    }
}