<?php

namespace App\Http\Controllers\Admin\CalonSiswa;

use App\Http\Controllers\Controller;
use App\Models\CandidateStudent;
use App\Models\FollowUpStatus;
use App\Models\FollowUpTemplate;
use App\Models\CandidateStudentAvailableSchedule;
use App\Models\PrivatePackage;
use App\Models\Program;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CalonSiswaController extends Controller
{
    /**
     * Menampilkan halaman CRM Calon Siswa
     */
    public function index(Request $request)
    {
        $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to'   => ['nullable', 'date', 'after_or_equal:date_from'],
            'kartu'     => ['nullable', Rule::in(['trial', 'konsultasi'])],
        ]);

        // ID follow-up terbaru per calon siswa
        $latestFollowUpIds = DB::table('follow_ups as f1')
            ->where('f1.followupable_type', CandidateStudent::class)
            ->whereRaw('f1.id = (
                select f2.id from follow_ups f2
                where f2.followupable_id = f1.followupable_id
                and f2.followupable_type = f1.followupable_type
                order by f2.followup_date desc, f2.id desc
                limit 1
            )')
            ->pluck('id');

        /*
        |--------------------------------------------------------------------------
        | Query Data Calon Siswa
        |--------------------------------------------------------------------------
        */

        // Semua filter toolbar dipakai bersama oleh daftar dan kartu statistik,
        // jadi angka di kartu selalu mengikuti filter yang sedang aktif.
        $applyFilters = function ($q) use ($request, $latestFollowUpIds) {
            // Search
            if ($request->filled('search')) {
                $search = $request->search;

                $q->where(function ($w) use ($search) {
                    $w->where('name', 'like', "%{$search}%");
                });
            }

            // Filter Program
            if ($request->filled('program_id')) {
                if ($request->program_id === 'private') {
                    $q->whereNotNull('private_package_id');
                } else {
                    $q->where('program_id', $request->program_id);
                }
            }

            // Filter Status Lead
            if ($request->filled('lead_status')) {
                $q->where('lead_status', $request->lead_status);
            }

            // Filter Sumber Lead
            if ($request->filled('source')) {
                $q->where('source', $request->source);
            }

            // Filter Status Trial
            if ($request->filled('trial_status')) {
                $q->where('trial_status', $request->trial_status);
            }

            // Filter rentang tanggal pertama kali masuk database (created_at)
            if ($request->filled('date_from')) {
                $q->whereDate('created_at', '>=', $request->date_from);
            }

            if ($request->filled('date_to')) {
                $q->whereDate('created_at', '<=', $request->date_to);
            }

            // Filter Follow Up
            if ($request->followup === 'today') {
                $q->whereHas('followUps', function ($f) use ($latestFollowUpIds) {
                    $f->whereIn('id', $latestFollowUpIds)->whereDate('next_followup', today());
                });
            } elseif ($request->followup === 'overdue') {
                $q->whereHas('followUps', function ($f) use ($latestFollowUpIds) {
                    $f->whereIn('id', $latestFollowUpIds)->whereDate('next_followup', '<', today());
                });
            }

            return $q;
        };

        $filtered = fn () => CandidateStudent::query()->tap($applyFilters);

        $query = $filtered()
            ->with([
                'latestFollowUp',
                'program',
                'privatePackage'
            ])
            ->whereDoesntHave('student');

        // Kartu statistik yang diklik (Trial / Konsultasi hari ini)
        if ($request->kartu === 'trial') {
            $query->whereDate('trial_date', today());
        } elseif ($request->kartu === 'konsultasi') {
            $query->whereDate('consultation_date', today());
        }

        $candidateStudents = $query
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        /*
        |--------------------------------------------------------------------------
        | Statistik Dashboard
        |--------------------------------------------------------------------------
        */

        // Semua angka kartu mengikuti filter toolbar di atas
        $totalLead = $filtered()->whereDoesntHave('student')->count();

        $trialToday = $filtered()->whereDoesntHave('student')
            ->whereDate('trial_date', today())
            ->count();

        $konsulToday = $filtered()->whereDoesntHave('student')
            ->whereDate('consultation_date', today())
            ->count();

        // Conversion rate dari calon siswa yang lolos filter (termasuk yang sudah jadi siswa)
        $totalLeadKeseluruhan = $filtered()->count();
        $convertedStudent     = $filtered()->has('student')->count();

        $conversionRate = $totalLeadKeseluruhan > 0
            ? round(($convertedStudent / $totalLeadKeseluruhan) * 100, 1)
            : 0;

        /*
        |--------------------------------------------------------------------------
        | Daftar Program & Private Package
        |--------------------------------------------------------------------------
        */

        $programs = Program::orderBy('program_name')
            ->get(['id', 'program_name']);

        $privatePackages = PrivatePackage::where('is_active', true)
            ->orderBy('package_name')
            ->get(['id', 'package_name']);

        // Daftar sumber lead (bisa ditambah manual dari form)
        // Sumber bawaan + semua sumber yang sudah pernah tersimpan di calon siswa
        $leadSources = collect(['Instagram', 'TikTok', 'Website', 'Referral', 'Walk-in'])
            ->merge(
                CandidateStudent::whereNotNull('source')
                    ->where('source', '!=', '')
                    ->distinct()
                    ->pluck('source')
            )
            ->map(fn ($n) => trim($n))
            ->unique(fn ($n) => mb_strtolower($n))
            ->values();

        // Template pesan WhatsApp untuk follow up calon siswa (diatur di halaman Template Follow Up)
        $waTemplates = FollowUpTemplate::where('target', 'calon_siswa')
            ->orderBy('id')
            ->get(['id', 'template_name', 'message_body']);

        // Status follow up diatur admin di halaman Template Follow Up
        $followUpStatuses     = FollowUpStatus::names('calon_siswa');
        $followUpStatusColors = FollowUpStatus::badgeMap('calon_siswa');

        return view('admin.calon-siswa.index', compact(
            'candidateStudents',
            'waTemplates',
            'followUpStatuses',
            'followUpStatusColors',
            'totalLead',
            'trialToday',
            'konsulToday',
            'conversionRate',
            'programs',
            'privatePackages',
            'leadSources'
        ));
    }

    /**
     * Menyimpan data calon siswa baru.
     */
    public function store(Request $request)
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($data) {

            /*
            |--------------------------------------------------------------------------
            | Simpan Candidate Student
            |--------------------------------------------------------------------------
            */

            $candidate = CandidateStudent::create([

                'name' => $data['name'],
                'gender' => $data['gender'],
                'birth_date' => $data['birth_date'],
                'phone' => $data['phone'],
                'parent_name' => $data['parent_name'] ?? null,
                'parent_phone' => $data['parent_phone'] ?? null,
                'address' => $data['address'] ?? null,
                'school' => $data['school'] ?? null,
                'source' => $data['source'] ?? null,
                'allergy' => $data['allergy'] ?? null,

                'program_id' => $data['program_id'],
                'private_package_id' => $data['private_package_id'],

                'trial_date' => $data['trial_date'] ?? null,
                'trial_status' => 'Pending',

                'consultation_date' => $data['consultation_date'] ?? null,
                'consultation_status' => !empty($data['consultation_date'])
                    ? 'Pending'
                    : null,
                'consultation_notes' => $data['consultation_notes'] ?? null,

                'lead_status' => 'Warm',

            ]);

            /*
            |--------------------------------------------------------------------------
            | Simpan Available Schedule
            |--------------------------------------------------------------------------
            */

            $this->syncSchedules($candidate, request());

            /*
            |--------------------------------------------------------------------------
            | Buat Follow Up Pertama
            |--------------------------------------------------------------------------
            */

            $defaultTemplate = $this->defaultFollowUpTemplate();

            $candidate->followUps()->create([
                'follow_up_template_id' => $defaultTemplate->id,
                'followup_date' => now(),
                'followup_method' => 'Manual',
                'note' => 'Lead baru dibuat.',
                'next_followup' => now()->addDays(3),
                'status' => FollowUpStatus::defaultName('calon_siswa'),
            ]);
        });

        return redirect()
            ->route('admin.calon-siswa.index')
            ->with('success', 'Lead berhasil ditambahkan.');
    }

    /**
     * Template default untuk follow up calon siswa. Kalau "Follow Up Lead Dingin" sudah diubah/dihapus
     * lewat halaman Template Follow Up, pakai template calon siswa pertama
     * (template untuk siswa tidak boleh terpakai di sini).
     */
    private function defaultFollowUpTemplate(): FollowUpTemplate
    {
        $template = FollowUpTemplate::where('template_name', 'Follow Up Lead Dingin')->first()
            ?? FollowUpTemplate::where('target', 'calon_siswa')->first();

        if (! $template) {
            abort(500, 'Template follow up default tidak ditemukan. Jalankan FollowUpTemplateSeeder terlebih dahulu.');
        }

        return $template;
    }

    /**
     * Catat follow up calon siswa dari kolom Follow Up di daftar.
     * Status memakai daftar status calon siswa yang diatur di halaman Template Follow Up.
     */
    public function storeFollowUp(Request $request, CandidateStudent $candidateStudent)
    {
        $data = $request->validate([
            'followup_date'         => ['nullable', 'date', 'before_or_equal:today'],
            'next_followup'         => ['nullable', 'date', 'after_or_equal:today'],
            'status'                => ['nullable', Rule::in(FollowUpStatus::names('calon_siswa'))],
            'note'                  => ['nullable', 'string', 'max:500'],
            'follow_up_template_id' => [
                'nullable',
                Rule::exists('follow_up_templates', 'id')->where('target', 'calon_siswa'),
            ],
        ], [
            'followup_date.before_or_equal' => 'Tanggal follow up tidak boleh di masa depan.',
            'next_followup.after_or_equal'  => 'Follow up berikutnya tidak boleh sebelum hari ini.',
        ]);

        $templateId = $data['follow_up_template_id'] ?? $this->defaultFollowUpTemplate()->id;
        $date       = ! empty($data['followup_date']) ? Carbon::parse($data['followup_date']) : now();

        $candidateStudent->followUps()->create([
            'follow_up_template_id' => $templateId,
            'followup_date'         => $date,
            'followup_method'       => 'Manual',
            'note'                  => $data['note'] ?? null,
            'next_followup'         => $data['next_followup'] ?? $date->copy()->addDays(3),
            'status'                => $data['status'] ?? FollowUpStatus::defaultName('calon_siswa'),
        ]);

        return back()->with('success', "Follow up {$candidateStudent->name} berhasil dicatat.");
    }

    /**
     * Mengambil data calon siswa untuk form Edit.
     */
    public function edit(CandidateStudent $candidateStudent)
    {
        $candidateStudent->load([
            'availableSchedules',
            'program',
            'privatePackage'
        ]);

        return response()->json([
            'id' => $candidateStudent->id,
            'name' => $candidateStudent->name,
            'gender' => $candidateStudent->gender,
            'birth_date' => $candidateStudent->birth_date->format('Y-m-d'),
            'phone' => $candidateStudent->phone,
            'parent_name' => $candidateStudent->parent_name,
            'parent_phone' => $candidateStudent->parent_phone,
            'address' => $candidateStudent->address,
            'school' => $candidateStudent->school,
            'source' => $candidateStudent->source,
            'allergy' => $candidateStudent->allergy,

            'interest_type' => $candidateStudent->private_package_id
                ? 'Private'
                : 'Reguler',

            'program_id' => $candidateStudent->program_id,

            'program_detail' => $candidateStudent->program ? [
                'program_name' => $candidateStudent->program->program_name,
            ] : null,

            'private_package_id' => $candidateStudent->private_package_id,

            'private_package_detail' => $candidateStudent->privatePackage ? [
                'package_name' => $candidateStudent->privatePackage->package_name,
            ] : null,

            'trial_date' => optional($candidateStudent->trial_date)->format('Y-m-d'),
            'trial_status' => $candidateStudent->trial_status,

            'consultation_date' => optional($candidateStudent->consultation_date)->format('Y-m-d'),
            'consultation_status' => $candidateStudent->consultation_status,
            'consultation_notes' => $candidateStudent->consultation_notes,

            'lead_status' => $candidateStudent->lead_status,

            'schedules' => $candidateStudent->availableSchedules->map(function ($s) {
                return [
                    'day' => $s->day,
                    'start_time' => $s->start_time,
                    'end_time' => $s->end_time,
                ];
            }),
        ]);
    }

    /**
     * Menyimpan perubahan dari form Edit.
     */
    public function update(Request $request, CandidateStudent $candidateStudent)
    {
        $data = $this->validated($request, $candidateStudent);

        DB::transaction(function () use ($data, $candidateStudent, $request) {

            $candidateStudent->update([

                'name' => $data['name'],
                'gender' => $data['gender'],
                'birth_date' => $data['birth_date'],
                'phone' => $data['phone'],
                'parent_name' => $data['parent_name'] ?? null,
                'parent_phone' => $data['parent_phone'] ?? null,
                'address' => $data['address'] ?? null,
                'school' => $data['school'] ?? null,
                'source' => $data['source'] ?? null,
                'allergy' => $data['allergy'] ?? null,

                'program_id' => $data['program_id'],
                'private_package_id' => $data['private_package_id'],

                'trial_date' => $data['trial_date'] ?? null,
                'trial_status' => $data['trial_status'],

                'consultation_date' => $data['consultation_date'] ?? null,
                'consultation_status' => !empty($data['consultation_date'])
                    ? ($data['consultation_status'] ?? 'Pending')
                    : null,
                'consultation_notes' => $data['consultation_notes'] ?? null,

                'lead_status' => $data['lead_status'],

            ]);

            $this->syncSchedules($candidateStudent, $request);
        });

        return redirect()
            ->route('admin.calon-siswa.index')
            ->with('success', 'Data calon siswa berhasil diperbarui.');
    }

    /**
     * Menghapus data calon siswa.
     */
    public function destroy(CandidateStudent $candidateStudent)
    {
        if ($candidateStudent->student()->exists()) {
            return redirect()
                ->route('admin.calon-siswa.index')
                ->with('error', 'Lead ini sudah menjadi siswa aktif dan tidak bisa dihapus.');
        }

        try {
            DB::transaction(function () use ($candidateStudent) {
                // riwayat follow up dan jadwal tersedia ikut dihapus
                $candidateStudent->followUps()->delete();
                $candidateStudent->availableSchedules()->delete();
                $candidateStudent->delete();
            });
        } catch (\Illuminate\Database\QueryException $e) {
            report($e);

            return redirect()
                ->route('admin.calon-siswa.index')
                ->with('error', 'Data calon siswa gagal dihapus karena masih terhubung dengan data lain.');
        }

        return redirect()
            ->route('admin.calon-siswa.index')
            ->with('success', 'Data calon siswa berhasil dihapus.');
    }

    /**
     * Validasi data calon siswa.
     */
    private function validated(
        Request $request,
        ?CandidateStudent $candidateStudent = null
    ): array {

        $isPrivate = $request->input('interest_type') === 'Private';

        $rules = [
            'interest_type' => [
                'required',
                Rule::in(['Reguler', 'Private'])
            ],

            'name' => 'required|string|max:255',
            'gender' => 'required|in:Male,Female',
            'birth_date' => 'required|date',
            'phone' => 'required|string|max:20',

            'parent_name' => 'nullable|string|max:255',
            'parent_phone' => 'nullable|string|max:20',

            'address' => 'nullable|string',
            'school' => 'nullable|string|max:255',
            'source' => 'nullable|string|max:100',
            'allergy' => 'nullable|string',

            'program_id' => [
                Rule::requiredIf(!$isPrivate),
                'nullable',
                'exists:programs,id'
            ],

            'private_package_id' => [
                Rule::requiredIf($isPrivate),
                'nullable',
                'exists:private_packages,id'
            ],

            'trial_date' => 'nullable|date',

            'consultation_date' => 'nullable|date',
            'consultation_notes' => 'nullable|string',

            'day.*' => 'nullable|string',
            'start_time.*' => 'nullable',
            'end_time.*' => 'nullable',
        ];

        if ($candidateStudent) {
            $rules['trial_status'] = 'required|in:Pending,Completed,Cancelled';
            $rules['consultation_status'] = 'nullable|in:Pending,Completed,Cancelled';
            $rules['lead_status'] = 'required|in:Cold,Warm,Hot';
        }

        $data = $request->validate($rules, [
            'program_id.required_if' => 'Pilih program yang diminati.',
            'private_package_id.required_if' => 'Pilih paket private yang diminati.',
        ]);

        $data['program_id'] = $isPrivate
            ? null
            : $data['program_id'];

        $data['private_package_id'] = $isPrivate
            ? $data['private_package_id']
            : null;

        return $data;
    }

    /**
     * Sinkronisasi jadwal tersedia calon siswa.
     */
    private function syncSchedules(
        CandidateStudent $candidate,
        Request $request
    ): void {

        $candidate->availableSchedules()->delete();

        if (!$request->has('day')) {
            return;
        }

        foreach ($request->day as $index => $day) {

            if (
                empty($day) ||
                empty($request->start_time[$index]) ||
                empty($request->end_time[$index])
            ) {
                continue;
            }

            CandidateStudentAvailableSchedule::create([
                'candidate_student_id' => $candidate->id,
                'day' => $day,
                'start_time' => $request->start_time[$index],
                'end_time' => $request->end_time[$index],
            ]);
        }
    }
}