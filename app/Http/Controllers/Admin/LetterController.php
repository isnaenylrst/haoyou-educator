<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Curriculum;
use App\Models\Document;
use App\Models\LetterType;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LetterController extends Controller
{
    private const PER_PAGE = 10;

    private const MESSAGES = [
        'jenis_surat.required' => 'Pilih jenis surat.',
        'groups.required'      => 'Pilih minimal satu kelompok penerima.',
        'judul.required'       => 'Judul surat wajib diisi.',
        'file.required'        => 'File surat wajib diunggah.',
        'file.mimes'           => 'File harus berformat PDF, JPG, JPEG, atau PNG.',
        'file.max'             => 'Ukuran file maksimal 10 MB.',
        'file.uploaded'        => 'Upload gagal. Periksa upload_max_filesize dan post_max_size di php.ini.',
    ];

    private const ATTRIBUTES = [
        'jenis_surat' => 'jenis surat',
        'groups'      => 'penerima',
        'judul'       => 'judul surat',
        'isi'         => 'isi surat',
        'file'        => 'file surat',
    ];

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

    /**
     * Daftar calon penerima per kelompok: [user_id => nama].
     * Hanya yang sudah punya akun login.
     */
    private function audiences(): array
    {
        return [
            'guru' => [
                'label'  => 'Guru',
                'url'    => '/guru/surat',
                'people' => Teacher::where('status', 'Active')->whereNotNull('user_id')
                    ->orderBy('name')->pluck('name', 'user_id'),
            ],
            'siswa' => [
                'label'  => 'Siswa',
                'url'    => '/surat-masuk',
                'people' => Student::whereNotNull('user_id')
                    ->orderBy('name')->pluck('name', 'user_id'),
            ],
            'kurikulum' => [
                'label'  => 'Kurikulum',
                'url'    => '/kurikulum/surat-masuk',
                'people' => Curriculum::whereNotNull('user_id')->where('user_id', '!=', Auth::id())
                    ->orderBy('name')->pluck('name', 'user_id'),
            ],
            'owner' => [
                'label'  => 'Owner',
                'url'    => '/owner/surat-masuk',
                'people' => User::whereHas('level', fn ($q) => $q->where('nama_level', 'Owner'))
                    ->orderBy('username')->get()
                    ->mapWithKeys(fn ($u) => [$u->id => $u->name ?: $u->username]),
            ],
        ];
    }

    /** 'admin' atau 'kurikulum', sesuai grup route yang sedang dibuka. */
    private function area(): string
    {
        return request()->routeIs('kurikulum.*') ? 'kurikulum' : 'admin';
    }

    // ------------------------------------------------------------------ LIST

    public function index(Request $request)
    {
        $letterTypes  = LetterType::where('is_active', true)->get();
        $allowedCodes = Document::letterTypeCodes();

        $request->validate([
            'type' => ['nullable', Rule::in($allowedCodes)],
            'q'    => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in(['guru', 'siswa', 'kurikulum', 'owner'])],
        ]);

        $type = $request->query('type');
        $q    = trim((string) $request->query('q', ''));
        $role = $request->query('role');

        // nama_level di tabel levels untuk tiap pilihan filter
        $levels = ['guru' => 'Teacher', 'siswa' => 'Student', 'kurikulum' => 'Curriculum', 'owner' => 'Owner'];

        $letters = Document::letters()
            ->with(['uploader', 'recipients.teacher', 'recipients.student', 'recipients.curriculum'])
            ->withCount([
                'recipients as recipients_total',
                'recipients as recipients_read' => fn ($x) => $x->whereNotNull('document_recipients.read_at'),
            ])
            ->when($type, fn ($x) => $x->where('document_type', $type))
            ->when($role, fn ($x) => $x->whereHas('recipients.level', fn ($l) => $l->where('nama_level', $levels[$role])))
            ->when($q !== '', fn ($x) => $x->where(function ($w) use ($q) {
                $w->where('title', 'like', "%{$q}%")->orWhere('description', 'like', "%{$q}%");
            }))
            ->latest('uploaded_at')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $audiences = $this->audiences();
        $names     = collect($audiences)->reduce(fn ($all, $a) => $all + $a['people']->all(), []);

        $teachersWithoutAccount = Teacher::where('status', 'Active')->whereNull('user_id')->count();
        $studentsWithoutAccount = Student::whereNull('user_id')->count();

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

        $area = $this->area();

        return view('admin.surat', compact(
            'area',
            'letters', 'audiences', 'names', 'teachersWithoutAccount', 'studentsWithoutAccount',
            'totalLetters', 'lettersThisMonth', 'unreadLetters', 'type', 'q', 'role', 'letterTypes'
        ));
    }

    // ------------------------------------------------------------------ KIRIM

    public function store(Request $request)
    {
        $allowedCodes = Document::letterTypeCodes();

        $data = $request->validate([
            'jenis_surat' => ['required', Rule::in($allowedCodes)],
            'groups'      => ['required', 'array', 'min:1'],
            'groups.*'    => [Rule::in(['guru', 'siswa', 'kurikulum', 'owner'])],
            'mode'        => ['nullable', 'array'],
            'mode.*'      => [Rule::in(['semua', 'tertentu'])],
            'user_ids'      => ['nullable', 'array'],
            'user_ids.*'    => ['array'],
            'user_ids.*.*'  => ['integer'],
            'judul'       => ['required', 'string', 'max:255'],
            'isi'         => ['nullable', 'string', 'max:5000'],
            'file'        => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], self::MESSAGES, self::ATTRIBUTES);

        // Kumpulkan penerima dari tiap kelompok yang dicentang
        $audiences  = $this->audiences();
        $recipients = [];   // [user_id => url halaman surat penerima]

        foreach ($data['groups'] as $group) {
            $ids = $audiences[$group]['people']->keys();

            if (($data['mode'][$group] ?? 'semua') === 'tertentu') {
                // intersect: id di luar kelompok tersebut diabaikan
                $ids = $ids->intersect($data['user_ids'][$group] ?? []);
            }

            if ($ids->isEmpty()) {
                return back()->withInput()->withErrors([
                    'groups' => "Belum ada penerima di kelompok {$audiences[$group]['label']}. Pilih orangnya atau hapus centang kelompoknya.",
                ]);
            }

            foreach ($ids as $id) {
                $recipients[$id] ??= $audiences[$group]['url'];
            }
        }

        $userIds = collect(array_keys($recipients));
        $path    = $request->file('file')->store('documents', 'public');
        $createdDoc = null;

        try {
            $allTeachers = $data['groups'] === ['guru'] && ($data['mode']['guru'] ?? 'semua') === 'semua';

            DB::transaction(function () use ($data, $path, $userIds, $allTeachers, &$createdDoc) {
                $createdDoc = Document::create([
                    // satu penerima: user_id diisi (kompatibel data lama); banyak: null
                    'user_id'              => $userIds->count() === 1 ? $userIds->first() : null,
                    'document_template_id' => null,
                    'title'                => trim($data['judul']),
                    'document_type'        => $data['jenis_surat'],
                    'description'          => $data['isi'] ?? null,
                    'file_path'            => $path,
                    'visibility'           => $allTeachers ? 'Teacher' : 'Private',
                    'uploaded_by'          => Auth::id(),
                    'uploaded_at'          => now(),
                ]);

                $createdDoc->recipients()->attach($userIds->all());
            });

            // Kirim Notifikasi via AppNotification ke setiap penerima (Poin 8)
            $pengirim = $this->area() === 'kurikulum' ? 'Kurikulum' : 'Admin';
            $isSp = in_array($data['jenis_surat'], ['SP1', 'SP2', 'SP3'], true);
            $typeName = LetterType::where('code', $data['jenis_surat'])->value('name') ?? $data['jenis_surat'];
            $notifTitle = $isSp
                ? "Peringatan: Anda Menerima {$typeName}"
                : "Surat Baru dari {$pengirim}";
            $notifMessage = $isSp
                ? "{$pengirim} telah menerbitkan {$typeName} dengan judul '{$createdDoc->title}'. Silakan periksa berkas surat Anda."
                : "Surat resmi '{$createdDoc->title}' telah dikirimkan untuk Anda. Silakan lihat di menu Surat.";

            $recipientUsers = User::whereIn('id', $userIds)->get();
            foreach ($recipientUsers as $recUser) {
                $recUser->notify(new AppNotification(
                    title: $notifTitle,
                    message: $notifMessage,
                    url: url($recipients[$recUser->id]),
                    type: 'surat',
                    icon: $isSp ? 'fa-triangle-exclamation' : 'fa-envelope-open-text'
                ));
            }
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($path);   // jangan sisakan file yatim
            report($e);

            return back()->withInput()->with('error', 'Gagal mengirim surat. Silakan coba lagi.');
        }

        return redirect()->route($this->area() . '.surat')
            ->with('success', 'Surat berhasil dikirim ke ' . $userIds->count() . ' penerima dan notifikasi telah terkirim.');
    }

    // ------------------------------------------------------------------ UBAH

    /** Ubah judul, jenis, isi, atau ganti file. Jika file diganti, status baca direset. */
    public function update(Request $request, Document $document)
    {
        $this->letter($document);

        $data = $request->validate([
            'jenis_surat' => ['required', Rule::in(Document::letterTypeCodes())],
            'judul'       => ['required', 'string', 'max:255'],
            'isi'         => ['nullable', 'string', 'max:5000'],
            'file'        => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], self::MESSAGES, self::ATTRIBUTES);

        $oldPath = $document->file_path;
        $newPath = $request->hasFile('file') ? $request->file('file')->store('documents', 'public') : null;

        try {
            DB::transaction(function () use ($document, $data, $newPath) {
                $attrs = [
                    'document_type' => $data['jenis_surat'],
                    'title'         => trim($data['judul']),
                    'description'   => $data['isi'] ?? null,
                ];

                if ($newPath) {
                    $attrs['file_path']   = $newPath;
                    $attrs['uploaded_at'] = now();
                }

                $document->update($attrs);

                if ($newPath) {
                    // Surat versi baru: penerima perlu membukanya lagi
                    DB::table('document_recipients')
                        ->where('document_id', $document->id)
                        ->update(['read_at' => null, 'updated_at' => now()]);
                }
            });
        } catch (\Throwable $e) {
            if ($newPath) {
                Storage::disk('public')->delete($newPath);
            }
            report($e);

            return back()->withInput()->with('error', 'Gagal memperbarui surat. Silakan coba lagi.');
        }

        if ($newPath && $oldPath && Storage::disk('public')->exists($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }

        return back()->with('success', $newPath
            ? 'Surat diperbarui. Karena file diganti, status baca penerima direset.'
            : 'Surat diperbarui.');
    }

    // ------------------------------------------------------------------ HAPUS

    public function destroy(Document $document)
    {
        $this->letter($document);

        $path = $document->file_path;

        try {
            $document->delete();   // baris penerima ikut terhapus (cascade)
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Gagal menghapus surat. Silakan coba lagi.');
        }

        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }

        return redirect()->route($this->area() . '.surat')->with('success', 'Surat berhasil dihapus.');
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