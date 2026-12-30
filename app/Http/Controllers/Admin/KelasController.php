<?php

namespace App\Http\Controllers\Admin;

use Carbon\Carbon;
use App\Http\Controllers\Controller;
use App\Models\ClassModel;
use App\Models\ClassSchedule;
use App\Models\ClassTeacherOffer;
use App\Models\PrivatePackage;
use App\Models\Program;
use App\Models\ProgramLevel;
use App\Models\ProgramPackage;
use App\Models\Teacher;
use App\Models\TeacherAvailability;
use App\Models\TeacherLeave;
use App\Support\AdminLeaveVisibility;
use App\Models\TeachingJournal;
use App\Models\ClassEnrollment;
use App\Models\ClassSession;
use App\Models\Payment;
use App\Models\Student;
use App\Services\ClassOfferService;
use App\Services\ClassScheduleService;
use App\Services\ClassSessionRescheduleService;
use App\Services\ClassSessionService;
use App\Services\ExtraFeeService;
use App\Services\TeacherAvailabilityService;
use App\Services\ClassCapacityService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class KelasController extends Controller
{
    private const DAYS = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

    private const ACTIVE_STATUSES = ['Open', 'Running'];


    private const COUNTED_ENROLLMENT_STATUSES = ['Active', 'Completed'];

    private const PAYMENT_METHODS = ['Transfer Bank', 'Cash', 'QRIS'];

    /** Platform kelas online. 'hosts' kosong = domain bebas (untuk "Lainnya"). */
    private const MEETING_PLATFORMS = [
        'zoom'        => ['label' => 'Zoom',        'hosts' => ['zoom.us']],
        'google_meet' => ['label' => 'Google Meet', 'hosts' => ['meet.google.com']],
        'discord'     => ['label' => 'Discord',     'hosts' => ['discord.gg', 'discord.com', 'discordapp.com']],
        'other'       => ['label' => 'Lainnya',     'hosts' => []],
    ];

    /** Ruangan bawaan untuk saran di form kelas dan Ubah Jadwal (Online tidak termasuk). */
    private const BASE_ROOMS = ['Beijing', 'Basement', 'Atas', 'Kaca'];

    /**
     * Tabel yang punya class_id dengan aturan FK SET NULL / CASCADE: kalau kelas dihapus, kaitannya
     * putus atau datanya ikut hilang tanpa error. Kelas yang masih punya data di sini tidak boleh dihapus.
     */
    private const DELETE_GUARDED_TABLES = [
        'class_learning_materials'      => 'materi kelas',
        'class_tasks'                   => 'tugas kelas',
        'teacher_observations'          => 'data observasi guru',
        'submissions'                   => 'pengajuan biaya / bahan ajar',
        'teacher_materials'             => 'bahan ajar guru',
        'student_learning_requests'     => 'permintaan materi siswa',
        'consultations'                 => 'data konsultasi',
        'revision_consultations'        => 'data konsultasi revisi',
        'curriculum_consultation_slots' => 'slot konsultasi kurikulum',
    ];

    /** Mode kelas. Home Visit = guru datang ke rumah murid (tanpa ruangan, tanpa link online); hanya untuk kelas private. */
    private const MODE_OFFLINE    = 'Offline';
    private const MODE_ONLINE     = 'Online';
    private const MODE_HOME_VISIT = 'Home Visit';
    private const DELIVERY_MODES  = [self::MODE_OFFLINE, self::MODE_ONLINE, self::MODE_HOME_VISIT];

    private $roomSuggestionCache = null;

    public function __construct(
        private ClassScheduleService $scheduleSvc,
        private ClassSessionService $sessionSvc,
        private ClassSessionRescheduleService $rescheduleSvc,
        private ClassOfferService $offerSvc,
    ) {
    }

    /* ============================================================
       CREATE
    ============================================================ */
    public function create()
    {
        return view('admin.kelas.tambah', $this->formLookups());
    }

    /* ============================================================
       EDIT (halaman penuh: data kelas + kelola siswa)
    ============================================================ */
    public function edit($id)
    {
        $kelas = ClassModel::query()
            ->with(['schedules', 'programPackage.program', 'privatePackage', 'teacher:id,name'])
            ->withCount([
                'enrollments as students_count' => fn ($q) => $q->whereIn('status', self::COUNTED_ENROLLMENT_STATUSES),
            ])
            ->findOrFail($id);

        // Sudah punya pertemuan bertanggal -> jadwal mingguan, tanggal & mode terkunci (diubah lewat "Ubah Jadwal")
        $hasSessions = ClassSession::where('class_id', $kelas->id)->exists();

        // Panel "Ajukan ke Guru" (kelas belum punya guru) / "Ganti Guru" (kelas sudah punya guru)
        $kelas->load('schedules.teacher:id,name');
        // Pengajuan hanya untuk jadwal yang belum punya guru
        $current         = $kelas->schedules->whereNull('effective_until');
        $openSchedules   = $current->whereNull('teacher_id')->values();
        $offerScheduleId = $openSchedules->firstWhere('id', request()->integer('jadwal'))?->id;

        // Sebagian sudah terisi: "Semua hari" tidak boleh, pakai jadwal kosong pertama
        if (! $offerScheduleId && $openSchedules->count() < $current->count()) {
            $offerScheduleId = $openSchedules->first()?->id;
        }

        [$offerFit, $offerOthers] = $this->offerCandidates($kelas, $offerScheduleId);

        // Alamat Home Visit disimpan per pendaftaran siswa (diisi saat konversi); ditampilkan & bisa dikoreksi di sini
        $homeVisitEnrollments = $kelas->private_package_id
            ? $this->homeVisitEnrollments($kelas)->map(fn ($e) => [
                'id'      => $e->id,
                'name'    => $e->student->name,
                'address' => $e->home_visit_address,
            ])->values()
            : collect();

        return view('admin.kelas.edit', array_merge(
            $this->formLookups(),
            compact('kelas', 'hasSessions', 'offerFit', 'offerOthers', 'homeVisitEnrollments', 'openSchedules', 'offerScheduleId'),
            ['deleteBlocker' => $this->deleteBlocker($kelas)]
        ));
    }

    /* ============================================================
       UBAH JADWAL (halaman penuh: daftar pertemuan + form ubah jadwal)
    ============================================================ */
    public function ubahJadwal($id)
    {
        $kelas        = ClassModel::with(['level', 'schedules.teacher:id,name'])->findOrFail($id);
        $sessionsData = $this->sessionList($kelas);

        return view('admin.kelas.ubahjadwal', [
            'kelas'           => $kelas,
            'sessionsData'    => $sessionsData,
            'teacherSlots'    => $this->teacherSlots($kelas, $sessionsData),
            'roomSuggestions' => $this->roomSuggestions(),
            'payers'          => $this->payersFor($kelas),
            'homeVisitFee'    => ExtraFeeService::FEE_HOME_VISIT,
            'homeVisitAllowed' => (bool) $kelas->private_package_id,
        ]);
    }

    /**
     * Data ketersediaan guru untuk panel "Ketersediaan Guru" di halaman Ubah Jadwal.
     * - availability: jam yang diisi guru (mingguan)
     * - weekly      : jadwal mingguan kelas aktif guru (dipakai untuk "ini dan seterusnya")
     * - dated       : pertemuan bertanggal guru + tugas sebagai guru pengganti (dipakai untuk "pertemuan ini saja")
     * Kunci memakai prefix "t" supaya JSON selalu berupa object, bukan array.
     * Aturannya mengikuti ClassSessionRescheduleService (cek guru per tanggal / per pola mingguan).
     */
    private function teacherSlots(ClassModel $kelas, $sessionsData): array
    {
        $ids = collect($sessionsData)->pluck('teacher_id')->filter()->unique()->values();

        $hm  = fn ($t) => substr((string) $t, 0, 5);
        $key = fn ($teacherId) => 't' . $teacherId;

        $availability = TeacherAvailability::whereIn('teacher_id', $ids)
            ->orderBy('start_time')
            ->get()
            ->groupBy('teacher_id')
            ->mapWithKeys(fn ($rows, $tid) => [$key($tid) => $rows->map(fn ($a) => [
                'day'   => $a->day,
                'start' => $hm($a->start_time),
                'end'   => $hm($a->end_time),
            ])->values()->all()])
            ->all();

        // Pola mingguan yang masih berlaku dari kelas yang sudah diterima guru
        $weekly = ClassSchedule::query()
            ->whereNull('effective_until')
            ->whereIn('teacher_id', $ids)
            ->whereHas('class', fn ($q) => $q->whereIn('status', self::ACTIVE_STATUSES))
            ->with('class:id,class_name')
            ->get()
            ->groupBy('teacher_id')
            ->mapWithKeys(fn ($rows, $tid) => [$key($tid) => $rows->map(fn ($sc) => [
                'schedule_id' => $sc->id,
                'class_name'  => $sc->class->class_name,
                'day'         => $sc->day,
                'start'       => $hm($sc->start_time),
                'end'         => $hm($sc->end_time),
            ])->values()->all()])
            ->all();

        // Pertemuan bertanggal guru (semua yang belum dibatalkan, sama seperti scopeOverlapping)
        $upcoming = ClassSession::query()
            ->whereIn('teacher_id', $ids)
            ->where('status', '!=', 'Cancelled')
            ->whereDate('session_date', '>=', today())
            ->get(['id', 'class_id', 'teacher_id', 'session_date', 'start_time', 'end_time']);

        // Guru pengganti (izin Pending/Approved): pertemuan tetap tercatat atas guru asal,
        // jadi jam itu harus dihitung sibuk untuk guru penggantinya.
        $leaves = TeacherLeave::query()
            ->whereIn('replacement_teacher_id', $ids)
            ->whereIn('status', ['Pending', 'Approved'])
            ->whereDate('leave_date', '>=', today())
            ->get(['id', 'class_schedule_id', 'replacement_teacher_id', 'leave_date']);

        $leaveSchedules = ClassSchedule::whereIn('id', $leaves->pluck('class_schedule_id')->filter()->unique())
            ->get(['id', 'class_id', 'start_time', 'end_time'])
            ->keyBy('id');

        $names = ClassModel::whereIn('id', $upcoming->pluck('class_id')->merge($leaveSchedules->pluck('class_id'))->filter()->unique())
            ->pluck('class_name', 'id');

        $rows = $upcoming->map(fn ($x) => [
            'teacher_id' => $x->teacher_id,
            'session_id' => $x->id,
            'label'      => $names->get($x->class_id, 'Kelas pengganti'),
            'date'       => $x->session_date->toDateString(),
            'start'      => $hm($x->start_time),
            'end'        => $hm($x->end_time),
        ])->concat(
            $leaves->filter(fn ($l) => $leaveSchedules->has($l->class_schedule_id))->map(function ($l) use ($leaveSchedules, $names, $hm) {
                $sc = $leaveSchedules[$l->class_schedule_id];

                return [
                    'teacher_id' => $l->replacement_teacher_id,
                    'session_id' => null,
                    'label'      => $names->get($sc->class_id, 'Kelas') . ' (guru pengganti)',
                    'date'       => Carbon::parse($l->leave_date)->toDateString(),
                    'start'      => $hm($sc->start_time),
                    'end'        => $hm($sc->end_time),
                ];
            })
        );

        $dated = $rows->groupBy('teacher_id')
            ->mapWithKeys(fn ($g, $tid) => [$key($tid) => $g->map(fn ($r) => [
                'session_id' => $r['session_id'],
                'class_name' => $r['label'],
                'date'       => $r['date'],
                'start'      => $r['start'],
                'end'        => $r['end'],
            ])->values()->all()])
            ->all();

        return compact('availability', 'weekly', 'dated');
    }

    /** Calon pembayar home visit: siswa Active di kelas ini. */
    private function payersFor(ClassModel $kelas)
    {
        return ClassEnrollment::with('student:id,name')
            ->where('class_id', $kelas->id)
            ->where('status', 'Active')
            ->get()
            ->filter(fn ($e) => $e->student)
            ->map(fn ($e) => ['enrollment_id' => $e->id, 'name' => $e->student->name])
            ->values();
    }

    /* ============================================================
       AJUKAN KE GURU (panel di halaman Edit; di halaman Tambah ikut tersimpan bersama kelas)
       Kelas dibuat tanpa guru. classes.teacher_id baru terisi setelah ada guru yang menerima.
    ============================================================ */

    /** Guru aktif beserta kecocokannya dengan jadwal kelas. [yang cocok (di atas), yang lain] */
    private function offerCandidates(ClassModel $kelas, ?int $scheduleId = null): array
    {
        $kelas->loadMissing('schedules');

        $existing = ClassTeacherOffer::where('class_id', $kelas->id)
            ->where('class_schedule_id', $scheduleId)->get()->keyBy('teacher_id');

        if ($scheduleId) {
            // Salinan kelas berisi satu hari saja (tidak disimpan)
            $sc    = $kelas->schedules->firstWhere('id', $scheduleId) ?? abort(404);
            $kelas = (clone $kelas)->setRelation('schedules', $kelas->newCollection([$sc]));
            $kelas->teacher_id = $sc->teacher_id;
        }

        $teachers = Teacher::with('availabilities')
            ->where('status', 'Active')
            ->when($kelas->teacher_id, fn ($q) => $q->where('id', '!=', $kelas->teacher_id))
            ->orderBy('name')
            ->get()
            ->map(function (Teacher $t) use ($kelas, $existing) {
                $slots = TeacherAvailabilityService::sortSlots($t->availabilities);
                $clash = TeacherAvailabilityService::conflictWith($t->id, $kelas);
                $fits  = TeacherAvailabilityService::coversClass($slots, $kelas) && ! $clash;
                $offer = $existing->get($t->id);

                return (object) [
                    'id'     => $t->id,
                    'name'   => $t->name,
                    'fits'   => $fits,
                    'reason' => $clash
                        ? "Bentrok dengan kelas {$clash}"
                        : ($fits ? null : 'Di luar jadwal tersedia'),
                    'status' => $offer?->status,
                    'note'   => $offer?->response_note,
                ];
            });

        return [
            $teachers->where('fits', true)->values(),
            $teachers->where('fits', false)->values(),
        ];
    }

    /** Tombol Ajukan di halaman Edit. */
    public function storeOffer(Request $request, $id)
    {
        $kelas = ClassModel::with(['schedules', 'teacher:id,name'])->findOrFail($id);

        $data = $request->validate([
            'mode'          => ['required', Rule::in(['selected', 'matching', 'all'])],
            'teacher_ids'   => ['required_if:mode,selected', 'nullable', 'array'],
            'teacher_ids.*' => ['integer', 'exists:teachers,id'],
            'class_schedule_id' => ['nullable', 'integer', Rule::exists('class_schedules', 'id')->where('class_id', $kelas->id)],
        ]);

        $scheduleId = isset($data['class_schedule_id']) ? (int) $data['class_schedule_id'] : null;

        // Dicek di server juga, bukan hanya tombol yang dimatikan
        $current = $kelas->schedules()->whereNull('effective_until')->get();
        $filled  = $scheduleId
            ? $current->firstWhere('id', $scheduleId)?->teacher_id !== null
            : $current->contains(fn ($sc) => $sc->teacher_id !== null);

        if ($filled) {
            throw ValidationException::withMessages(['offer' => 'Jadwal tersebut sudah memiliki guru.']);
        }

        $names = $this->offerSvc->offer($kelas, $data['mode'], $data['teacher_ids'] ?? [], $scheduleId);

        return back()->with('success', $this->offerMessage($names, $kelas->teacher?->name));
    }

    private function offerMessage($names, ?string $currentTeacher = null): string
    {
        $list = $names->take(5)->implode(', ') . ($names->count() > 5 ? ', ...' : '');

        return $currentTeacher
            ? "Kelas diajukan ke {$names->count()} guru: {$list}. {$currentTeacher} tetap menjadi guru sampai ada yang menerima."
            : "Kelas diajukan ke {$names->count()} guru: {$list}. Guru kelas terisi setelah ada yang menerima.";
    }

    /** Data pendukung form kelas (dipakai halaman Tambah & Edit). */
    private function formLookups(): array
    {
        $teachers = Teacher::orderBy('name')->get(['id', 'name', 'status']);

        // Ketersediaan guru: { teacher_id: [ {day, start, end}, ... ] }
        $teacherAvailabilities = TeacherAvailability::orderBy('start_time')
            ->get()
            ->groupBy('teacher_id')
            ->map(fn ($group) => $group->map(fn ($a) => [
                'day'   => $a->day,
                'start' => substr($a->start_time, 0, 5),
                'end'   => substr($a->end_time, 0, 5),
            ])->values());

        // Slot guru yang sudah terpakai kelas aktif: { teacher_id: [ {class_id, class_name, day, start, end}, ... ] }
        $teacherBusy = ClassSchedule::query()
            ->whereNull('effective_until')
            ->whereNotNull('teacher_id')
            ->whereHas('class', fn ($q) => $q->whereIn('status', self::ACTIVE_STATUSES))
            ->with('class:id,class_name')
            ->get()
            ->groupBy('teacher_id')
            ->map(fn ($rows) => $rows->map(fn ($sc) => [
                'class_id'   => $sc->class_id,
                'class_name' => $sc->class->class_name,
                'day'        => $sc->day,
                'start'      => substr($sc->start_time, 0, 5),
                'end'        => substr($sc->end_time, 0, 5),
            ])->values());

        $programPackages = ProgramPackage::with('program')
            ->orderBy('program_id')
            ->orderBy('id')
            ->get();

        $privatePackages = PrivatePackage::orderBy('id')->get();

        $levels = ProgramLevel::query()
            ->leftJoin('program_categories', 'program_levels.category_id', '=', 'program_categories.id')
            ->select('program_levels.*', 'program_categories.category_name')
            ->orderBy('program_levels.program_id')
            ->orderBy('program_levels.category_id')
            ->orderBy('program_levels.sort_order')
            ->get();

        return [
            'teachers'              => $teachers,
            'teacherAvailabilities' => $teacherAvailabilities,
            'teacherBusy'           => $teacherBusy,
            'programPackages'       => $programPackages,
            'privatePackages'       => $privatePackages,
            'roomSuggestions'       => $this->roomSuggestions(),
            'levels'                => $levels,
            // Jumlah pertemuan per minggu yang diwajibkan tiap paket (dipakai form Tambah & Edit)
            'programPerWeek'        => $programPackages->mapWithKeys(fn ($p) => [$p->id => $this->meetingsPerWeek($p)]),
            'privatePerWeek'        => $privatePackages->mapWithKeys(fn ($p) => [$p->id => $this->meetingsPerWeek($p)]),
        ];
    }

    /**
     * Berapa kali kelas harus bertemu dalam 1 minggu menurut paketnya:
     * total pertemuan / (durasi bulan x 4 minggu), dibulatkan, minimal 1.
     * Contoh: 12 pertemuan / 3 bulan = 1x; 24 pertemuan / 3 bulan = 2x.
     */
    private function meetingsPerWeek($package): int
    {
        $weeks = max(1, (int) ($package->duration_months ?? 1)) * 4;

        return max(1, (int) round(((int) $package->total_meetings) / $weeks));
    }

    /** ID paket yang boleh masuk kelas reguler ini: program sama DAN jumlah pertemuan per minggu sama. */
    private function eligiblePackageIds(ClassModel $kelas)
    {
        $package = ProgramPackage::find($kelas->program_package_id);

        if (! $package) {
            return collect();
        }

        return ProgramPackage::where('program_id', $package->program_id)->get()
            ->filter(fn ($p) => $this->meetingsPerWeek($p) === $this->meetingsPerWeek($package))
            ->pluck('id');
    }

    /**
     * Saran ruangan: ruangan bawaan + yang pernah diinput admin, tanpa dobel.
     * "Kelas Atas", "kelas atas" dan "Atas" dianggap satu ruangan; yang dipakai
     * ejaan bawaan (kalau ada), selain itu ejaan pertama yang ditemukan.
     */
    private function roomSuggestions()
    {
        if ($this->roomSuggestionCache !== null) {
            return $this->roomSuggestionCache;
        }

        $unique = [];

        foreach (self::BASE_ROOMS as $room) {
            $unique[$this->roomKey($room)] = $room;
        }

        $entered = ClassSchedule::query()
            ->whereNotNull('room')
            ->where('room', '!=', '')
            ->distinct()
            ->pluck('room')
            ->map(fn ($r) => trim((string) $r))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE);

        foreach ($entered as $room) {
            $key = $this->roomKey($room);

            if ($key === '' || $key === 'online' || isset($unique[$key])) {
                continue;
            }

            $unique[$key] = $room;
        }

        return $this->roomSuggestionCache = collect(array_values($unique))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /** Kunci pembanding nama ruangan: huruf kecil, spasi dirapikan, awalan "Kelas " dibuang. */
    private function roomKey(?string $room): string
    {
        $room = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $room)));

        return trim((string) preg_replace('/^kelas\s+/u', '', $room));
    }

    /** Samakan ejaan ruangan dengan yang sudah ada di daftar saran (mencegah ruangan dobel). */
    private function canonicalRoom(?string $room): ?string
    {
        $room = trim((string) $room);

        if ($room === '' || mb_strtolower($room) === 'online') {
            return $room === '' ? null : 'Online';
        }

        $key = $this->roomKey($room);

        return $this->roomSuggestions()->first(fn ($r) => $this->roomKey($r) === $key) ?? $room;
    }

    /** Apakah host (mis. "us02web.zoom.us") termasuk salah satu domain yang diizinkan. */
    private function hostMatches(string $host, array $allowed): bool
    {
        foreach ($allowed as $domain) {
            if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                return true;
            }
        }

        return false;
    }

    /* ============================================================
       INDEX
    ============================================================ */
    public function index(Request $request)
    {
        $request->validate([
            'kategori'  => ['nullable', Rule::in(['hsk', 'reguler', 'private'])],
            'status'    => ['nullable', Rule::in(['aktif', 'Open', 'Running', 'Completed', 'Closed'])],
            'jalan'     => ['nullable', Rule::in(['berjalan', 'tidak_berjalan'])],
            'date_from' => ['nullable', 'date'],
            'date_to'   => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        // Rentang tanggal pertemuan (dari jurnal mengajar)
        $inRange = fn ($q) => $q
            ->when($request->filled('date_from'), fn ($w) => $w->whereDate('session_date', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn ($w) => $w->whereDate('session_date', '<=', $request->date_to));

        // Filter yang dipakai bersama oleh tabel DAN kartu statistik
        $applyCommon = function ($q) use ($request, $inRange) {
            $q->when($request->filled('search'), fn ($w) => $w->where('class_name', 'like', '%' . $request->search . '%'))
              ->when($request->filled('teacher_id'), fn ($w) => $w->whereHas('schedules', fn ($s) => $s
                  ->whereNull('effective_until')->where('teacher_id', $request->teacher_id)))
              // "Ada yang berjalan / tidak berjalan" (jurnal guru), dalam rentang tanggal kalau diisi
              ->when($request->filled('jalan'), function ($w) use ($request, $inRange) {
                  $status = $request->jalan === 'berjalan' ? 'Conducted' : 'Cancelled';

                  $w->whereIn('id', TeachingJournal::query()
                      ->select('class_id')
                      ->where('class_status', $status)
                      ->tap($inRange));
              })
              // hanya rentang tanggal (tanpa pilihan berjalan/tidak): kelas yang punya jurnal di rentang itu
              ->when(
                  ! $request->filled('jalan') && ($request->filled('date_from') || $request->filled('date_to')),
                  fn ($w) => $w->whereIn('id', TeachingJournal::query()->select('class_id')->tap($inRange))
              );

            return $q;
        };

        // Kategori: HSK (program bernama HSK), Reguler (program lain, mis. Daily Activity), Private
        $applyKategori = function ($q, ?string $kategori) {
            return match ($kategori) {
                'hsk'     => $q->whereHas('programPackage.program', fn ($p) => $p->where('program_name', 'like', '%hsk%')),
                'reguler' => $q->whereNotNull('program_package_id')
                    ->whereDoesntHave('programPackage.program', fn ($p) => $p->where('program_name', 'like', '%hsk%')),
                'private' => $q->whereNotNull('private_package_id'),
                default   => $q,
            };
        };

        $classes = ClassModel::query()
            ->with(['programPackage.program', 'privatePackage', 'level', 'schedules.teacher'])
            ->withCount([
                'enrollments as students_count' => fn ($q) => $q->whereIn('status', self::COUNTED_ENROLLMENT_STATUSES),
            ])
            ->tap($applyCommon)
            ->tap(fn ($q) => $applyKategori($q, $request->kategori))
            // status "aktif" = Open + Running (dipakai kartu statistik)
            ->when($request->filled('status'), fn ($q) => $request->status === 'aktif'
                ? $q->whereIn('status', self::ACTIVE_STATUSES)
                : $q->where('status', $request->status))
            ->orderByRaw(
                DB::getDriverName() === 'mysql'
                    ? "FIELD(status, 'Running', 'Open', 'Completed', 'Closed')"
                    : "CASE status WHEN 'Running' THEN 1 WHEN 'Open' THEN 2 WHEN 'Completed' THEN 3 WHEN 'Closed' THEN 4 ELSE 5 END"
            )
            ->orderBy('class_name')
            ->paginate(10)
            ->withQueryString();

        // ---- Progres pertemuan dari jurnal mengajar (hanya sesi yang benar-benar berlangsung) ----
        $meetingProgress = TeachingJournal::query()
            ->whereIn('class_id', $classes->pluck('id'))
            ->where('class_status', 'Conducted')
            ->selectRaw('class_id, COUNT(DISTINCT COALESCE(class_session_id, id)) AS done, MAX(session_date) AS last_date')
            ->groupBy('class_id')
            ->get()
            ->keyBy('class_id');

        // ---- Pertemuan yang tidak berjalan (jurnal guru: Tidak Berjalan), mengikuti rentang tanggal ----
        $cancelledCounts = TeachingJournal::query()
            ->whereIn('class_id', $classes->pluck('id'))
            ->where('class_status', 'Cancelled')
            ->tap($inRange)
            ->selectRaw('class_id, COUNT(DISTINCT COALESCE(class_session_id, id)) AS total, MAX(session_date) AS last_date')
            ->groupBy('class_id')
            ->get()
            ->keyBy('class_id');

        // ---- Kelas yang punya pertemuan Studio mendatang tanpa ruangan (kelas private dari convert) ----
        // Home Visit tidak ikut dihitung: lokasinya memang bukan studio.
        $roomMissing = ClassSession::query()
            ->whereIn('class_id', $classes->pluck('id'))
            ->where('kind', 'Regular')
            ->where('status', 'Scheduled')
            ->whereDate('session_date', '>=', today())
            ->where('location_type', 'Studio')
            ->where(fn ($q) => $q->whereNull('room')->orWhere('room', ''))
            ->distinct()
            ->pluck('class_id')
            ->flip();

        // ---- Statistik kartu: kelas aktif (Open & Running) yang lolos filter pencarian, guru,
        // pertemuan, dan tanggal. Kategori & status tidak ikut membatasi kartu supaya tiap kartu
        // tetap menunjukkan jumlahnya sendiri (kartu itulah yang dipakai memilih kategori). ----
        $activeBase = fn () => ClassModel::query()
            ->tap($applyCommon)
            ->whereIn('status', self::ACTIVE_STATUSES);

        $kelasAktif         = $activeBase()->count();
        $kelasHsk           = $applyKategori($activeBase(), 'hsk')->count();
        $kelasDailyActivity = $applyKategori($activeBase(), 'reguler')->count();
        $kelasPrivate       = $applyKategori($activeBase(), 'private')->count();

        // ---- Data untuk filter ----
        $teachers = Teacher::orderBy('name')->get(['id', 'name', 'status']);

        return view('admin.kelas.index', compact(
            'classes',
            'meetingProgress',
            'cancelledCounts',
            'roomMissing',
            'teachers',
            'kelasAktif',
            'kelasDailyActivity',
            'kelasHsk',
            'kelasPrivate'
        ));
    }

    /* ============================================================
       STORE
       Kelas selalu dibuat tanpa guru (teacher_id kosong), lalu admin diarahkan ke halaman
       "Ajukan ke Guru". Guru baru tersimpan di kelas setelah ada yang menerima.
    ============================================================ */
    public function store(Request $request)
    {
        $data = $this->validated($request);

        $offered = [];

        $kelas = DB::transaction(function () use ($data, $request, &$offered) {
            $kelas = new ClassModel();
            $kelas->forceFill([
                'program_package_id' => $data['program_package_id'],
                'private_package_id' => $data['private_package_id'],
                'level_id'           => $data['level_id'],
                'teacher_id'         => null,
                'class_name'         => $data['class_name'],
                'delivery_mode'      => $data['delivery_mode'],
                'start_date'         => $data['start_date'],
                'end_date'           => $data['end_date'],
                'capacity'           => $data['capacity'],
                'status'             => 'Open',
                'zoom_link'          => $data['zoom_link'],
                'zoom_passcode'      => $data['zoom_passcode'],
                'meeting_platform'   => $data['meeting_platform'],
            ])->save();

            $this->scheduleSvc->createSchedules($kelas, array_map(
                fn ($row) => Arr::except($row, ['offer_mode', 'offer_teacher_ids', 'focus']),
                $data['schedules']
            ));

            // Bangkitkan pertemuan bertanggal (class_sessions) supaya kelas muncul di Jadwal.
            // Kalau jadwal bentrok (guru/ruang), seluruh transaksi dibatalkan.
            $this->generateSessions($kelas, ! $request->filled('end_date'));

            // Kelas Home Visit: semua pertemuan berlokasi di rumah murid, bukan studio
            if ($kelas->delivery_mode === self::MODE_HOME_VISIT) {
                $this->markSessionsHomeVisit($kelas);
            }

            $this->saveFocus($kelas, $data['schedules']);

            // Ajukan per hari, dalam transaksi yang sama (gagal satu = kelas batal dibuat)
            foreach ($data['schedules'] as $row) {
                $mode = $row['offer_mode'] ?? 'none';

                if ($mode === 'none') {
                    continue;
                }

                $schedule = $kelas->schedules()
                    ->where('day', $row['day'])
                    ->where('start_time', 'like', $row['start_time'] . '%')
                    ->firstOrFail();

                try {
                    $names = $this->offerSvc->offer($kelas, $mode, $row['offer_teacher_ids'] ?? [], $schedule->id);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages([
                        'offer' => "{$row['day']}: " . collect($e->errors())->flatten()->first(),
                    ]);
                }

                $offered[] = "{$row['day']} ke {$names->count()} guru";
            }

            return $kelas;
        });

        $message = 'Kelas berhasil ditambahkan. ' . ($offered
            ? 'Diajukan: ' . implode(', ', $offered) . '.'
            : 'Belum diajukan ke guru, ajukan lewat halaman Edit kelas.');

        return redirect()->route('admin.kelas')->with('success', $message);
    }

    /* ============================================================
       UPDATE
    ============================================================ */
    public function update(Request $request, $id)
    {
        $kelas = ClassModel::findOrFail($id);

        // Kelas yang sudah punya pertemuan bertanggal: jadwal mingguan dan tanggal mulai dikunci
        // (ubah lewat "Ubah Jadwal" di daftar pertemuan kelas). Mode kelas (Offline/Online/Home Visit) tetap
        // boleh diganti: ruangan jadwal dan pertemuan yang belum berlangsung ikut menyesuaikan.
        $hasSessions    = ClassSession::where('class_id', $kelas->id)->exists();
        $oldMode        = $kelas->delivery_mode;
        $data        = $this->validated($request, $kelas, $hasSessions);

        DB::transaction(function () use ($request, $kelas, $data, $hasSessions, $oldMode) {
            // Tipe & paket sengaja TIDAK diubah setelah kelas dibuat.
            $kelas->forceFill([
                'level_id'      => $data['level_id'],
                // teacher_id sengaja TIDAK diubah di sini: guru hanya berubah setelah menerima pengajuan
                'class_name'    => $data['class_name'],
                'delivery_mode' => $data['delivery_mode'],
                'start_date'    => $data['start_date'],
                'end_date'      => $data['end_date'],
                'capacity'      => $data['capacity'],
                'status'        => $data['status'],
                'zoom_link'     => $data['zoom_link'],
                'zoom_passcode' => $data['zoom_passcode'],
                'meeting_platform' => $data['meeting_platform'],
            ])->save();

            // Alamat Home Visit tiap siswa (sudah divalidasi wajib terisi kalau mode Home Visit)
            foreach ($data['home_visit_addresses'] ?? [] as $enrollmentId => $address) {
                ClassEnrollment::where('id', $enrollmentId)
                    ->where('class_id', $kelas->id)
                    ->update(['home_visit_address' => $address]);
            }

            if (! $hasSessions) {
                $this->syncSchedules($kelas, $data['schedules']);
            } elseif ($oldMode !== $data['delivery_mode']) {
                $this->applyDeliveryModeChange($kelas, $oldMode, $data['delivery_mode'], $data['schedules']);
            }

            // Fokus boleh diubah kapan saja, termasuk setelah pertemuan dibuat
            $this->saveFocus($kelas, $data['schedules'] ?? []);
            foreach ((array) $request->input('focus') as $id => $focus) {
                $kelas->schedules()->where('id', $id)->update(['focus' => $focus ?: null]);
            }
        });

        return redirect()->route('admin.kelas')->with('success', 'Kelas berhasil diperbarui.');
    }

    /* ============================================================
       DESTROY
       Hanya kelas yang belum punya data "berharga" yang boleh dihapus.
       Kelas yang sudah dipakai cukup ditutup (status Closed) lewat Edit Kelas.
    ============================================================ */
    public function destroy($id)
    {
        $kelas = ClassModel::findOrFail($id);

        if ($reason = $this->deleteBlocker($kelas)) {
            return back()->with('error', $reason);
        }

        try {
            DB::transaction(function () use ($kelas) {
                // Urutan penting: pertemuan merujuk ke jadwal, jadi dihapus lebih dulu
                ClassTeacherOffer::where('class_id', $kelas->id)->delete();
                ClassSession::where('class_id', $kelas->id)->delete();
                $kelas->schedules()->delete();
                $kelas->delete();
            });
        } catch (QueryException $e) {
            // Jaring pengaman kalau ada tabel lain yang masih merujuk kelas ini
            report($e);

            return back()->with('error', "Kelas \"{$kelas->class_name}\" masih terhubung dengan data lain sehingga belum bisa dihapus. "
                . 'Ubah status kelas menjadi "Closed" lewat Edit Kelas.');
        }

        return redirect()->route('admin.kelas')
            ->with('success', "Kelas \"{$kelas->class_name}\" berhasil dihapus.");
    }

    /** Alasan kelas tidak boleh dihapus, atau null kalau aman. */
    private function deleteBlocker(ClassModel $kelas): ?string
    {
        $name = $kelas->class_name;
        $hint = 'Ubah status kelas menjadi "Closed" lewat Edit Kelas kalau kelas ini tidak dipakai lagi.';

        // class_enrollments.class_id = SET NULL: siswa akan terputus dari kelas tanpa error, jadi harus dikeluarkan dulu
        $activeStudents = ClassEnrollment::where('class_id', $kelas->id)
            ->whereIn('status', ['Active', 'Waiting Class'])
            ->count();

        if ($activeStudents > 0) {
            return "Kelas \"{$name}\" masih punya {$activeStudents} siswa. Keluarkan semua siswa lewat panel \"Siswa Kelas\" dulu, "
                . 'lalu kelas bisa dihapus.';
        }

        if (ClassEnrollment::where('class_id', $kelas->id)->where('status', 'Completed')->exists()) {
            return "Kelas \"{$name}\" tidak bisa dihapus karena ada siswa yang sudah menyelesaikannya. {$hint}";
        }

        $hasJournal = TeachingJournal::where('class_id', $kelas->id)->exists();
        $hasDone    = ClassSession::where('class_id', $kelas->id)->where('status', 'Completed')->exists();

        if ($hasJournal || $hasDone) {
            return "Kelas \"{$name}\" tidak bisa dihapus karena sudah punya pertemuan yang berlangsung / jurnal mengajar. {$hint}";
        }

        $sessionIds = ClassSession::where('class_id', $kelas->id)->pluck('id');

        if ($sessionIds->isNotEmpty()
            && Payment::withTrashed()->whereIn('class_session_id', $sessionIds)->exists()
        ) {
            return "Kelas \"{$name}\" tidak bisa dihapus karena ada pembayaran (mis. Home Visit) pada pertemuannya. {$hint}";
        }

        // teacher_leaves.class_schedule_id = CASCADE: data izin guru akan hilang
        $scheduleIds = $kelas->schedules()->pluck('id');

        if ($scheduleIds->isNotEmpty()
            && TeacherLeave::whereIn('class_schedule_id', $scheduleIds)->exists()
        ) {
            return "Kelas \"{$name}\" tidak bisa dihapus karena ada data izin guru pada jadwalnya. {$hint}";
        }

        foreach (self::DELETE_GUARDED_TABLES as $table => $label) {
            if (DB::table($table)->where('class_id', $kelas->id)->exists()) {
                return "Kelas \"{$name}\" tidak bisa dihapus karena masih punya {$label}. {$hint}";
            }
        }

        return null;
    }

    /** Pendaftaran siswa di kelas ini yang masih aktif / menunggu kelas, lengkap dengan data siswanya. */
    private function homeVisitEnrollments(ClassModel $kelas)
    {
        return $kelas->enrollments()
            ->whereIn('status', ['Active', 'Waiting Class'])
            ->with('student:id,name')
            ->get()
            ->filter(fn ($e) => $e->student)
            ->values();
    }

    /**
     * Semua pertemuan kelas baru dijadikan Home Visit: lokasi rumah murid, tanpa ruangan.
     */
    private function markSessionsHomeVisit(ClassModel $kelas): void
    {
        ClassSession::where('class_id', $kelas->id)
            ->update(['location_type' => 'Home Visit', 'room' => null]);
    }

    /**
     * Kelas yang sudah punya pertemuan berganti mode (Offline / Online / Home Visit).
     * - Ruangan jadwal mingguan: Online -> "Online"; Home Visit -> kosong; Offline -> ruangan yang dipilih admin.
     * - Pertemuan yang BELUM berlangsung (Scheduled, tanggal hari ini ke depan) ikut menyesuaikan
     *   ruangan & jenis lokasi. Pertemuan yang sudah berlangsung/dibatalkan tidak diubah.
     *   Pertemuan yang dijadikan Home Visit per pertemuan (dibayar Rp50.000) tidak diubah, kecuali kelasnya
     *   sendiri sebelumnya bermode Home Visit (di situ semua pertemuan memang Home Visit).
     */
    private function applyDeliveryModeChange(ClassModel $kelas, ?string $oldMode, string $newMode, array $schedules): void
    {
        $roomBySchedule = collect($schedules)
            ->filter(fn ($r) => ! empty($r['id']))
            ->mapWithKeys(fn ($r) => [(int) $r['id'] => $r['room'] ?? null]);

        foreach ($kelas->schedules()->get() as $sc) {
            if ($roomBySchedule->has($sc->id)) {
                $sc->forceFill(['room' => $roomBySchedule[$sc->id]])->save();
            }
        }

        $upcoming = ClassSession::with('schedule')
            ->where('class_id', $kelas->id)
            ->where('kind', 'Regular')
            ->where('status', 'Scheduled')
            ->whereDate('session_date', '>=', today())
            ->when(
                $oldMode !== self::MODE_HOME_VISIT,
                fn ($q) => $q->where(fn ($w) => $w->whereNull('location_type')->orWhere('location_type', '!=', 'Home Visit'))
            )
            ->get();

        foreach ($upcoming as $session) {
            if ($newMode === self::MODE_ONLINE) {
                $session->forceFill(['room' => 'Online', 'location_type' => 'Online'])->save();
            } elseif ($newMode === self::MODE_HOME_VISIT) {
                $session->forceFill(['room' => null, 'location_type' => 'Home Visit'])->save();
            } else {
                $session->forceFill([
                    'room'          => $roomBySchedule[$session->class_schedule_id] ?? $session->schedule?->room,
                    'location_type' => 'Studio',
                ])->save();
            }
        }
    }

    /* ============================================================
       VALIDASI (dipakai store & update)
    ============================================================ */
    private function validated(Request $request, ?ClassModel $kelas = null, bool $lockSchedule = false): array
    {
        // Admin tidak boleh mengisi guru langsung: input teacher_id diabaikan. Kelas baru tanpa guru;
        // kelas yang sudah punya guru dicek terhadap guru yang sekarang (bukan guru dari form).
        $request->merge(['teacher_id' => $kelas?->teacher_id]);

        // Kelas yang sudah punya pertemuan: pakai jadwal dan tanggal mulai yang tersimpan (input form
        // diabaikan). Mode kelas boleh berubah. Cek guru di bawah tetap jalan terhadap jadwal yang berlaku.
        if ($kelas && $lockSchedule) {
            $newMode = in_array($request->input('delivery_mode'), self::DELIVERY_MODES, true)
                ? $request->input('delivery_mode')
                : $kelas->delivery_mode;

            // Online / Home Visit -> Offline: ruangan tiap jadwal dipilih admin di form (dicocokkan lewat id jadwal).
            // Selain itu ruangan tetap seperti tersimpan (ke Online dijadikan "Online", ke Home Visit dikosongkan di bawah).
            $postedRooms = collect($request->input('schedules', []))
                ->filter(fn ($r) => isset($r['id']))
                ->mapWithKeys(fn ($r) => [(int) $r['id'] => $r['room'] ?? null]);

            $needsRooms = $newMode === self::MODE_OFFLINE && $kelas->delivery_mode !== self::MODE_OFFLINE;

            $request->merge([
                'delivery_mode' => $newMode,
                'start_date'    => Carbon::parse($kelas->start_date)->toDateString(),
                'end_date'      => $kelas->end_date ? Carbon::parse($kelas->end_date)->toDateString() : null,
                'schedules'     => $kelas->schedules()->get()->map(fn ($sc) => [
                    'id'         => $sc->id,
                    'day'        => $sc->day,
                    'start_time' => substr($sc->start_time, 0, 5),
                    'end_time'   => substr($sc->end_time, 0, 5),
                    'room'       => $needsRooms ? ($postedRooms[$sc->id] ?? null) : $sc->room,
                ])->all(),
            ]);
        }

        // Saat edit, tipe & paket diambil dari data kelas yang sudah ada.
        if ($kelas) {
            $request->merge([
                'type'               => $kelas->private_package_id ? 'Private' : 'Reguler',
                'program_package_id' => $kelas->program_package_id,
                'private_package_id' => $kelas->private_package_id,
            ]);
        }

        $isPrivate = $request->input('type') === 'Private';

        $data = $request->validate([
            'type'          => ['required', Rule::in(['Reguler', 'Private'])],
            'class_name'    => ['required', 'string', 'max:255'],
            'delivery_mode' => ['required', Rule::in(self::DELIVERY_MODES)],
            'start_date'    => ['required', 'date'],
            'end_date'      => ['nullable', 'date', 'after_or_equal:start_date'],
            'status'        => [$kelas ? 'required' : 'nullable', Rule::in(['Open', 'Running', 'Completed', 'Closed'])],
            'teacher_id'    => ['nullable', 'exists:teachers,id'],
            'offer_mode'          => ['nullable', Rule::in(['selected', 'matching', 'all', 'none'])],
            'offer_teacher_ids'   => ['nullable', 'array'],
            'offer_teacher_ids.*' => ['integer', 'exists:teachers,id'],

            // Link kelas online: Zoom / Google Meet / Discord / lainnya. Kecocokan domain dicek di bawah.
            'meeting_platform' => ['nullable', Rule::in(array_keys(self::MEETING_PLATFORMS))],
            'zoom_link'        => ['nullable', 'url', 'max:255', 'regex:/^https:\/\//i'],
            'zoom_passcode'    => ['nullable', 'string', 'max:50'],

            'program_package_id' => [Rule::requiredIf(! $isPrivate), 'nullable', 'exists:program_packages,id'],
            'private_package_id' => [Rule::requiredIf($isPrivate), 'nullable', 'exists:private_packages,id'],
            'level_id'           => [Rule::requiredIf(! $isPrivate), 'nullable', 'exists:program_levels,id'],

            'schedules'              => ['required', 'array', 'min:1'],
            'schedules.*.id'         => ['nullable', 'integer'],
            'schedules.*.day'        => ['required', Rule::in(self::DAYS)],
            'schedules.*.start_time' => ['required', 'date_format:H:i'],
            'schedules.*.end_time'   => ['required', 'date_format:H:i', 'after:schedules.*.start_time'],
            'schedules.*.room'       => ['nullable', 'string', 'max:255'],
            'schedules.*.focus'               => ['nullable', 'string', 'max:100'],
            'focus'                           => ['nullable', 'array'],
            'focus.*'                         => ['nullable', 'string', 'max:100'],
            'schedules.*.offer_mode'          => ['nullable', Rule::in(['selected', 'matching', 'all', 'none'])],
            'schedules.*.offer_teacher_ids'   => ['nullable', 'array'],
            'schedules.*.offer_teacher_ids.*' => ['integer', 'exists:teachers,id'],

            // Alamat Home Visit per pendaftaran (kunci = id pendaftaran); hanya dipakai kalau mode Home Visit
            'home_visit_addresses'   => ['nullable', 'array'],
            'home_visit_addresses.*' => ['nullable', 'string', 'max:500'],
        ], [
            'schedules.required'                => 'Tambahkan minimal satu jadwal mingguan.',
            'schedules.min'                     => 'Tambahkan minimal satu jadwal mingguan.',
            'schedules.*.end_time.after'        => 'Jam selesai harus setelah jam mulai.',
            'end_date.after_or_equal'           => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            'program_package_id.required'       => 'Paket program wajib dipilih.',
            'private_package_id.required'       => 'Paket private wajib dipilih.',
            'level_id.required'                 => 'Level wajib dipilih.',
            'zoom_link.url'                     => 'Link kelas online tidak valid.',
            'zoom_link.regex'                   => 'Link kelas online harus diawali https://',
            'zoom_link.max'                     => 'Link kelas online maksimal 255 karakter.',
            'zoom_passcode.max'                 => 'Kode akses Zoom tidak boleh lebih dari 50 karakter.',
            'meeting_platform.in'               => 'Platform kelas online tidak dikenal.',
        ], [
            'class_name'             => 'nama kelas',
            'delivery_mode'          => 'mode kelas',
            'start_date'             => 'tanggal mulai',
            'end_date'               => 'tanggal selesai',
            'schedules.*.day'        => 'hari',
            'schedules.*.start_time' => 'jam mulai',
            'schedules.*.end_time'   => 'jam selesai',
        ]);

        $errors = [];

        // ---- Paket & level ----
        $package = $isPrivate
            ? PrivatePackage::find($data['private_package_id'] ?? null)
            : ProgramPackage::find($data['program_package_id'] ?? null);

        if (! $package) {
            throw ValidationException::withMessages(['type' => 'Paket kelas tidak ditemukan.']);
        }

        if ($data['delivery_mode'] === self::MODE_HOME_VISIT && ! $isPrivate) {
            $errors['delivery_mode'] = 'Mode Home Visit hanya dapat digunakan untuk kelas private.';
        }

        // Home Visit tidak bisa diaktifkan lewat Edit Kelas pada kelas yang belum Home Visit: Home Visit
        // dibayar dulu, per pertemuan ("Jadikan Home Visit" di Ubah Jadwal), atau dari convert siswa baru.
        if ($kelas
            && $data['delivery_mode'] === self::MODE_HOME_VISIT
            && $kelas->delivery_mode !== self::MODE_HOME_VISIT
        ) {
            $errors['delivery_mode'] = 'Home Visit tidak bisa diaktifkan lewat Edit Kelas. Untuk Home Visit per pertemuan, gunakan "Jadikan Home Visit" di Ubah Jadwal.';
        }

        // Kapasitas mengikuti paket (min_students / max_students) dan tidak bisa diisi admin
        $data['capacity'] = (int) $package->max_students;

        if ($isPrivate) {
            $data['program_package_id'] = null;
            $data['level_id'] = null; // materi kelas private lewat tabel documents, bukan materials
        } else {
            $data['private_package_id'] = null;

            // Paket HSK sudah menentukan level-nya sendiri.
            $data['level_id'] = $package->level_id ?? $data['level_id'];

            $levelMatchesProgram = ProgramLevel::where('id', $data['level_id'])
                ->where('program_id', $package->program_id)
                ->exists();

            if (! $levelMatchesProgram) {
                $errors['level_id'] = 'Level tidak sesuai dengan program pada paket yang dipilih.';
            }
        }

        // ---- Edit: kapasitas & syarat membuka kelas ----
        if ($kelas) {
            $enrolled = $kelas->enrollments()->whereIn('status', self::COUNTED_ENROLLMENT_STATUSES)->count();

            // Kapasitas kelas = kapasitas paket; siswa yang sudah terdaftar tidak boleh melebihinya
            if ($data['capacity'] < $enrolled) {
                $errors['capacity'] = "Siswa terdaftar ({$enrolled}) melebihi kapasitas maksimal paket ({$data['capacity']}). Pindahkan siswa terlebih dulu.";
            }

            // Kelas hanya boleh dibuka (status Running) kalau siswa sudah memenuhi minimum paket.
            // Dicek hanya saat status BERUBAH menjadi Running; kelas yang sudah berjalan tidak ikut terblokir.
            if (($data['status'] ?? null) === 'Running'
                && $kelas->status !== 'Running'
                && ! app(ClassCapacityService::class)->meetsMinimum($kelas)
            ) {
                $min = $package->min_students ?? 1;
                $errors['status'] = "Kelas belum bisa dibuka: minimal {$min} siswa, saat ini {$enrolled} siswa.";
            }
        }

        // ---- Ruangan mengikuti mode kelas ----
        $schedules = [];
        foreach ($data['schedules'] as $i => $row) {
            $row['room'] = isset($row['room']) ? $this->canonicalRoom($row['room']) : null;

            if ($data['delivery_mode'] === self::MODE_ONLINE) {
                $row['room'] = 'Online';
            } elseif ($data['delivery_mode'] === self::MODE_HOME_VISIT) {
                // Home Visit: guru datang ke rumah murid, tidak memakai ruangan studio
                $row['room'] = null;
            } elseif (empty($row['room']) || $row['room'] === 'Online') {
                // Offline: ruangan opsional ("Online" bukan nama ruangan fisik)
                $row['room'] = null;
            }
            $schedules[] = $row;
        }

        // ---- Jadwal saling bertabrakan di form yang sama ----
        foreach ($schedules as $i => $a) {
            foreach ($schedules as $j => $b) {
                if ($j <= $i || $a['day'] !== $b['day']) {
                    continue;
                }
                if ($a['start_time'] < $b['end_time'] && $b['start_time'] < $a['end_time']) {
                    $errors['schedules'] = "Jadwal {$a['day']} saling bertabrakan.";
                }
            }
        }

        // ---- Jumlah jadwal mingguan harus sesuai paket (mencegah kelas berlangsung jauh lebih lama) ----
        // Kelas yang sudah punya pertemuan memakai jadwal tersimpan, diubah lewat Ubah Jadwal, jadi dilewati.
        if (! $lockSchedule && ! isset($errors['schedules'])) {
            $perWeek = $this->meetingsPerWeek($package);
            $count   = count($schedules);

            if ($isPrivate) {
                // Private: jadwal bebas (boleh beberapa kali seminggu), asal tidak melebihi total pertemuan paket
                if ($count > (int) $package->total_meetings) {
                    $errors['schedules'] = "Jadwal private maksimal {$package->total_meetings} sesuai jumlah pertemuan paket.";
                }
            } elseif ($count !== $perWeek) {
                $errors['schedules'] = "Paket ini {$package->total_meetings} pertemuan dalam {$package->duration_months} bulan, "
                    . "jadi jadwal mingguan harus {$perWeek} kali per minggu (sekarang {$count}).";
            }
        }

        // ---- Guru harus tersedia pada jadwal kelas ----
        if (! empty($data['teacher_id'])) {
            foreach ($schedules as $row) {
                $available = TeacherAvailability::teacherCovers(
                    (int) $data['teacher_id'],
                    $row['day'],
                    $row['start_time'],
                    $row['end_time']
                );

                if (! $available) {
                    $errors['teacher_id'] = "Guru belum menyatakan tersedia pada {$row['day']} "
                        . "{$row['start_time']}–{$row['end_time']}. Atur ketersediaan guru terlebih dahulu.";
                    break;
                }
            }
        }

        // ---- Guru bentrok dengan kelas lain ----
        if (! empty($data['teacher_id']) && ! isset($errors['teacher_id'])) {
            foreach ($schedules as $row) {
                $clash = ClassModel::query()
                    ->where('teacher_id', $data['teacher_id'])
                    ->whereIn('status', self::ACTIVE_STATUSES)
                    ->when($kelas, fn ($q) => $q->where('id', '!=', $kelas->id))
                    ->whereHas('schedules', fn ($q) => $q
                        ->where('day', $row['day'])
                        ->where('start_time', '<', $row['end_time'] . ':00')
                        ->where('end_time', '>', $row['start_time'] . ':00'))
                    ->first(['id', 'class_name']);

                if ($clash) {
                    $errors['teacher_id'] = "Guru sudah mengajar di kelas \"{$clash->class_name}\" pada {$row['day']} {$row['start_time']}–{$row['end_time']}.";
                    break;
                }
            }
        }

        // ---- Platform & link kelas online ----
        $platform = $data['meeting_platform'] ?? 'zoom';
        $data['meeting_platform'] = $platform;

        if ($data['delivery_mode'] === 'Online' && ! empty($data['zoom_link'])) {
            $host    = strtolower((string) parse_url($data['zoom_link'], PHP_URL_HOST));
            $allowed = self::MEETING_PLATFORMS[$platform]['hosts'];

            if ($allowed && ! $this->hostMatches($host, $allowed)) {
                $errors['zoom_link'] = 'Link tidak sesuai dengan platform ' . self::MEETING_PLATFORMS[$platform]['label']
                    . ' (domain yang diharapkan: ' . implode(', ', $allowed) . '). '
                    . 'Ganti pilihan platform kalau link-nya dari layanan lain.';
            }
        }

        // ---- Home Visit: setiap siswa di kelas wajib punya alamat (diisi saat pendaftaran, bisa dikoreksi di sini) ----
        $addresses = [];

        if ($kelas && $data['delivery_mode'] === self::MODE_HOME_VISIT) {
            // Kelas yang baru berganti ke Home Visit: semua siswa wajib punya alamat.
            // Kelas Home Visit dari convert: hanya pendaftar yang punya alamat. Siswa yang bergabung
            // tidak ditagih Home Visit dan tidak mengisi alamat, jadi yang kosong dilewati.
            $becomingHomeVisit = $kelas->delivery_mode !== self::MODE_HOME_VISIT;

            foreach ($this->homeVisitEnrollments($kelas) as $enrollment) {
                $stored = trim((string) ($enrollment->home_visit_address ?? ''));

                if (! $becomingHomeVisit && $stored === '') {
                    continue;
                }

                $address = trim((string) ($data['home_visit_addresses'][$enrollment->id] ?? $stored));

                if ($address === '') {
                    $errors["home_visit_addresses.{$enrollment->id}"] = "Alamat Home Visit untuk {$enrollment->student->name} wajib diisi.";
                } else {
                    $addresses[$enrollment->id] = $address;
                }
            }
        }

        $data['home_visit_addresses'] = $addresses;

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $data['schedules'] = $schedules;
        $data['program_package_id'] = $data['program_package_id'] ?? null;
        $data['private_package_id'] = $data['private_package_id'] ?? null;
        $data['teacher_id'] = $data['teacher_id'] ?? null;
        $data['end_date'] = $data['end_date'] ?? $this->scheduleSvc->resolveEndDate($package, $data['start_date'], $schedules);
        $data['status'] = $data['status'] ?? 'Open';

        if ($data['delivery_mode'] !== self::MODE_ONLINE) {
            $data['zoom_link'] = null;
            $data['zoom_passcode'] = null;
        } else {
            $data['zoom_link'] = $data['zoom_link'] ?? null;
            // Passcode hanya dipakai Zoom
            $data['zoom_passcode'] = $platform === 'zoom' ? ($data['zoom_passcode'] ?? null) : null;
        }

        return $data;
    }

    /* ============================================================
       JADWAL
    ============================================================ */
    private function createSchedule(ClassModel $kelas, array $row)
    {
        return $kelas->schedules()->forceCreate([
            'class_id'   => $kelas->id,
            'day'        => $row['day'],
            'start_time' => $row['start_time'],
            'end_time'   => $row['end_time'],
            'room'       => $row['room'] ?? null,
        ]);
    }


    /** Simpan fokus per hari (baris dicocokkan lewat hari + jam mulai). */
    private function saveFocus(ClassModel $kelas, array $rows): void
    {
        foreach ($rows as $row) {
            if (empty($row['focus'])) {
                continue;
            }

            $kelas->schedules()
                ->where('day', $row['day'])
                ->where('start_time', 'like', substr($row['start_time'], 0, 5) . '%')
                ->update(['focus' => $row['focus']]);
        }
    }

    private function syncSchedules(ClassModel $kelas, array $rows): void
    {
        $existing = $kelas->schedules()->get()->keyBy('id');
        $keptIds  = [];

        foreach ($rows as $row) {
            $id = isset($row['id']) ? (int) $row['id'] : null;

            if ($id && $existing->has($id)) {
                $existing[$id]->forceFill([
                    'day'        => $row['day'],
                    'start_time' => $row['start_time'],
                    'end_time'   => $row['end_time'],
                    'room'       => $row['room'] ?? null,
                ])->save();
                $keptIds[] = $id;
            } else {
                $keptIds[] = $this->createSchedule($kelas, $row)->id;
            }
        }

        $removedIds = $existing->keys()->diff($keptIds)->values();

        if ($removedIds->isEmpty()) {
            return;
        }

        $inUse = TeachingJournal::whereIn('class_schedule_id', $removedIds)->exists()
            || TeacherLeave::whereIn('class_schedule_id', $removedIds)->exists();

        if ($inUse) {
            throw ValidationException::withMessages([
                'schedules' => 'Jadwal yang sudah memiliki jurnal mengajar atau data izin guru tidak bisa dihapus. '
                    . 'Ubah hari/jam-nya saja, atau biarkan jadwal tersebut.',
            ]);
        }

        $kelas->schedules()->whereIn('id', $removedIds)->delete();
    }

    /* ============================================================
       KELOLA SISWA
    ============================================================ */

    public function students($id)
    {
        $kelas = ClassModel::with('programPackage.program')->findOrFail($id);
        $isPrivate = ! is_null($kelas->private_package_id);

        $activeCount = ClassEnrollment::where('class_id', $kelas->id)
            ->whereIn('status', self::COUNTED_ENROLLMENT_STATUSES)
            ->count();

        // Siswa yang SUDAH terdaftar di kelas ini (untuk ditampilkan sebagai detail)
        $enrolled = ClassEnrollment::where('class_id', $kelas->id)
            ->whereIn('status', ['Active', 'Completed'])
            ->with('student.candidateStudent.availableSchedules')
            ->get()
            ->filter(fn ($e) => $e->student)
            ->map(fn ($e) => [
                'enrollment_id' => $e->id,
                'student_id'    => $e->student_id,
                'name'          => $e->student->name,
                'status'        => $e->status,
                'schedules'     => $this->formatSchedules($e->student),
                'remove_blocker' => $this->removeStudentBlocker($kelas, $e),
            ])
            ->values();

        $alreadyInClass = ClassEnrollment::where('class_id', $kelas->id)
            ->whereIn('status', ['Active', 'Waiting Class'])
            ->pluck('student_id');

        $waitingQuery = ClassEnrollment::query()
            ->whereNull('class_id')
            ->where('status', 'Waiting Class')
            ->with('student.candidateStudent.availableSchedules');

        if ($isPrivate) {
            $waitingQuery->where('private_package_id', $kelas->private_package_id);
        } else {
            $waitingQuery
                ->whereIn('program_package_id', $this->eligiblePackageIds($kelas))
                ->whereHas('student', fn ($q) => $q->where('current_level_id', $kelas->level_id));
        }

        $waiting = $waitingQuery->get()
            ->filter(fn ($e) => $e->student) // jaga-jaga kalau data siswa sudah terhapus
            ->map(fn ($e) => [
                'enrollment_id'    => $e->id,
                'student_id'       => $e->student_id,
                'name'             => $e->student->name,
                'join_date'        => optional($e->student->join_date)->format('d M Y'),
                'already_in_class' => $alreadyInClass->contains($e->student_id),
                'schedules'        => $this->formatSchedules($e->student),
            ])
            ->values();

        return response()->json([
            'kelas' => [
                'class_name'     => $kelas->class_name,
                'is_private'     => $isPrivate,
                'capacity'       => $kelas->capacity,
                'students_count' => $activeCount,
                'is_full'        => $activeCount >= $kelas->capacity,
            ],
            // Dipakai halaman Edit untuk mengaktifkan / menonaktifkan tombol Hapus Kelas tanpa muat ulang
            'delete_blocker' => $this->deleteBlocker($kelas),
            'enrolled' => $enrolled,
            'waiting'  => $waiting,
        ]);
    }


    private function formatSchedules(Student $student): array
    {
        return $student->candidateStudent?->availableSchedules
            ->map(fn ($s) => [
                'day'        => $s->day,
                'start_time' => substr($s->start_time, 0, 5),
                'end_time'   => substr($s->end_time, 0, 5),
            ])
            ->values()
            ->all() ?? [];
    }


    public function searchStudents(Request $request, $id)
    {
        $kelas = ClassModel::findOrFail($id);
        $isPrivate = ! is_null($kelas->private_package_id);
        $keyword = trim((string) $request->query('q', ''));

        $alreadyInClass = ClassEnrollment::where('class_id', $kelas->id)
            ->whereIn('status', ['Active', 'Waiting Class'])
            ->pluck('student_id');

        $students = Student::query()
            ->where('status', 'Active')
            ->when(! $isPrivate, fn ($q) => $q->where('current_level_id', $kelas->level_id)
                ->whereHas('enrollments', fn ($e) => $e->whereIn('program_package_id', $this->eligiblePackageIds($kelas))))
            ->when($keyword !== '', fn ($q) => $q->where('name', 'like', "%{$keyword}%"))
            ->with('candidateStudent.availableSchedules')
            ->orderBy('name')
            ->limit(20)
            ->get()
            ->map(fn ($s) => [
                'student_id'       => $s->id,
                'name'             => $s->name,
                'already_in_class' => $alreadyInClass->contains($s->id),
                'schedules'        => $this->formatSchedules($s),
            ]);

        return response()->json(['students' => $students]);
    }


    public function enrollStudent(Request $request, $id)
    {
        $kelas = ClassModel::with('programPackage')->findOrFail($id);
        $isPrivate = ! is_null($kelas->private_package_id);

        $data = $request->validate([
            'source'        => ['required', Rule::in(['waiting', 'new'])],
            'enrollment_id' => ['required_if:source,waiting', 'nullable', 'integer', 'exists:class_enrollments,id'],
            'student_id'    => ['required_if:source,new', 'nullable', 'integer', 'exists:students,id'],
        ]);

        DB::transaction(function () use ($data, $kelas, $isPrivate) {
            // Lock baris kelas supaya dua request tidak lolos kapasitas bersamaan
            $locked = ClassModel::where('id', $kelas->id)->lockForUpdate()->first();

            $activeCount = ClassEnrollment::where('class_id', $locked->id)
                ->whereIn('status', self::COUNTED_ENROLLMENT_STATUSES)
                ->count();

            if ($activeCount >= $locked->capacity) {
                throw ValidationException::withMessages([
                    'capacity' => 'Kelas sudah penuh, tidak bisa menambah siswa lagi.',
                ]);
            }

            if ($data['source'] === 'waiting') {
                $enrollment = ClassEnrollment::whereNull('class_id')
                    ->where('status', 'Waiting Class')
                    ->with(['programPackage', 'student'])
                    ->findOrFail($data['enrollment_id']);

                $matches = $isPrivate
                    ? $enrollment->private_package_id === $locked->private_package_id
                    : $this->eligiblePackageIds($locked)->contains($enrollment->program_package_id)
                        && optional($enrollment->student)->current_level_id === $locked->level_id;

                if (! $matches) {
                    throw ValidationException::withMessages([
                        'enrollment_id' => 'Program/level siswa ini tidak cocok dengan kelas.',
                    ]);
                }

                $enrollment->forceFill([
                    'class_id' => $locked->id,
                    'status'   => 'Active',
                ])->save();
            } else {
                $student = Student::findOrFail($data['student_id']);

                if (! $isPrivate && $student->current_level_id !== $locked->level_id) {
                    throw ValidationException::withMessages([
                        'student_id' => 'Level siswa ini tidak sesuai dengan level kelas.',
                    ]);
                }

                if (! $isPrivate && ! $student->enrollments()
                        ->whereIn('program_package_id', $this->eligiblePackageIds($locked))->exists()) {
                    throw ValidationException::withMessages([
                        'student_id' => 'Program yang diambil siswa ini tidak sesuai (program atau jumlah pertemuan per minggu berbeda).',
                    ]);
                }

                $duplicate = ClassEnrollment::where('class_id', $locked->id)
                    ->where('student_id', $student->id)
                    ->whereIn('status', ['Active', 'Waiting Class'])
                    ->exists();

                if ($duplicate) {
                    throw ValidationException::withMessages([
                        'student_id' => 'Siswa ini sudah terdaftar di kelas ini.',
                    ]);
                }

                ClassEnrollment::create([
                    'student_id'         => $student->id,
                    'class_id'           => $locked->id,
                    'program_package_id' => $isPrivate ? null : $locked->program_package_id,
                    'private_package_id' => $isPrivate ? $locked->private_package_id : null,
                    'enrollment_date'    => now()->toDateString(),
                    'status'             => 'Active',
                    'notes'              => ($locked->status === 'Running' || Carbon::parse($locked->start_date)->lte(today()))
                                            ? 'Daftar di tengah kelas'
                                            : null,
                ]);
            }
        });

        return response()->json(['success' => true]);
    }

    /* ============================================================
       KELUARKAN SISWA DARI KELAS
       Siswa kembali ke daftar tunggu (Waiting Class) supaya bisa ditambahkan ke kelas lain.
       Pembayaran dan paket menempel ke pendaftaran, jadi tidak berubah.
    ============================================================ */
    public function removeStudent($id, $enrollmentId)
    {
        $kelas = ClassModel::findOrFail($id);

        DB::transaction(function () use ($kelas, $enrollmentId) {
            // Kunci baris kelas supaya tidak bentrok dengan penambahan siswa di saat yang sama
            ClassModel::where('id', $kelas->id)->lockForUpdate()->first();

            $enrollment = ClassEnrollment::where('class_id', $kelas->id)->findOrFail($enrollmentId);

            if ($reason = $this->removeStudentBlocker($kelas, $enrollment)) {
                throw ValidationException::withMessages(['enrollment' => $reason]);
            }

            $enrollment->forceFill([
                'class_id' => null,
                'status'   => 'Waiting Class',
                // Catatan "tengah kelas" hanya berlaku untuk kelas yang ditinggalkan
                'notes'    => $enrollment->notes === 'Daftar di tengah kelas' ? null : $enrollment->notes,
            ])->save();
        });

        return response()->json(['success' => true]);
    }

    /** Alasan siswa belum boleh dikeluarkan dari kelas, atau null kalau boleh. */
    private function removeStudentBlocker(ClassModel $kelas, ClassEnrollment $enrollment): ?string
    {
        if ($enrollment->status === 'Completed') {
            return 'Siswa sudah menyelesaikan kelas ini, riwayatnya harus tetap di kelas.';
        }

        // Absensi: riwayat belajar tidak boleh terlepas dari kelasnya
        if (Schema::hasTable('attendances')) {
            $enrollmentColumn = collect(['class_enrollment_id', 'enrollment_id'])
                ->first(fn ($c) => Schema::hasColumn('attendances', $c));

            if ($enrollmentColumn) {
                $hasAttendance = DB::table('attendances')->where($enrollmentColumn, $enrollment->id)->exists();
            } elseif (Schema::hasColumn('attendances', 'student_id') && Schema::hasColumn('attendances', 'teaching_journal_id')) {
                $hasAttendance = DB::table('attendances')
                    ->join('teaching_journals', 'teaching_journals.id', '=', 'attendances.teaching_journal_id')
                    ->where('teaching_journals.class_id', $kelas->id)
                    ->where('attendances.student_id', $enrollment->student_id)
                    ->exists();
            } else {
                // Struktur absensi tidak dikenali: aman, blokir bila kelas sudah punya jurnal
                $hasAttendance = TeachingJournal::where('class_id', $kelas->id)->exists();
            }

            if ($hasAttendance) {
                return 'Siswa sudah punya absensi di kelas ini.';
            }
        }

        // Pembayaran Home Visit / biaya pertemuan yang terkait pertemuan kelas ini
        $paymentColumn = collect(['class_enrollment_id', 'enrollment_id'])
            ->first(fn ($c) => Schema::hasColumn('payments', $c));

        if ($paymentColumn
            && Payment::withTrashed()
                ->where($paymentColumn, $enrollment->id)
                ->whereIn('class_session_id', ClassSession::where('class_id', $kelas->id)->select('id'))
                ->exists()
        ) {
            return 'Ada pembayaran Home Visit / pertemuan di kelas ini untuk siswa tersebut.';
        }

        return null;
    }

    /* ============================================================
       PERTEMUAN KELAS (class_sessions)
    ============================================================ */

    /** Bangkitkan pertemuan bertanggal sebanyak total_meetings paket kelas. */
    private function generateSessions(ClassModel $kelas, bool $fillEndDate): void
    {
        $package = $kelas->private_package_id
            ? PrivatePackage::find($kelas->private_package_id)
            : ProgramPackage::find($kelas->program_package_id);

        $total = (int) ($package?->total_meetings ?? 0);

        if ($total < 1) {
            return;
        }

        $sessions = $this->sessionSvc->generateForNewClass($kelas, $total);
        $last     = $sessions->last();

        // Tanggal selesai mengikuti pertemuan terakhir yang benar-benar terbentuk
        if ($fillEndDate && $last) {
            $kelas->forceFill(['end_date' => $last->session_date->toDateString()])->save();
        }
    }

    /** Pertemuan kelas sebagai array: status, aksi yang boleh, pembayaran, dan jurnal mengajar. */
    private function sessionList(ClassModel $kelas)
    {
        $sessions = ClassSession::with(['schedule', 'teacher:id,name', 'journal', 'payments'])
            ->where('class_id', $kelas->id)
            ->orderBy('session_date')
            ->orderBy('start_time')
            ->get();

        // Cuti dengan guru pengganti (tampil begitu pengganti ACC, tanpa menunggu Kurikulum)
        $leaves = AdminLeaveVisibility::apply(
            TeacherLeave::query()
                ->with('replacementTeacher:id,name')
                ->whereIn('class_schedule_id', $sessions->pluck('class_schedule_id')->filter()->unique()->values())
        )->get()->keyBy(
            fn ($l) => $l->class_schedule_id . '|' . \Illuminate\Support\Carbon::parse($l->leave_date)->toDateString()
        );

        // Muat relasi jurnal hanya kalau relasinya memang ada di model TeachingJournal
        $journals = $sessions->pluck('journal')->filter()->values();

        if ($journals->isNotEmpty()) {
            $rels = array_values(array_filter(
                ['material', 'substituteTeacher'],
                fn ($r) => method_exists($journals->first(), $r)
            ));

            if ($rels) {
                (new \Illuminate\Database\Eloquent\Collection($journals->all()))->loadMissing($rels);
            }
        }

        return $sessions
            ->map(fn (ClassSession $s) => [
                'id'             => $s->id,
                'number'         => $s->session_number,
                'date'           => $s->session_date->toDateString(),
                'date_label'     => $s->session_date->locale('id')->translatedFormat('D, j M Y'),
                'original_date'  => $s->original_date?->toDateString(),
                'start'          => substr($s->start_time, 0, 5),
                'end'            => substr($s->end_time, 0, 5),
                'room'           => $s->room,
                'location_type'  => $s->location_type,
                'teacher'        => $s->teacher?->name,
                'teacher_id'     => $s->teacher_id ?? $s->schedule?->teacher_id,
                'schedule_id'    => $s->class_schedule_id,
                'replacement'    => $this->leaveReplacement($leaves, $s),
                'status'         => $s->status,
                'deviates'       => $s->deviatesFromPattern(),
                'change_reason'  => $s->change_reason,
                'can_reschedule' => $s->canBeRescheduled(),
                'can_following'  => $s->kind === 'Regular' && (bool) $s->schedule?->isCurrent(),
                'can_complete'   => $s->canBeCompleted(),
                // Home visit hanya untuk kelas private
                'hv_paid'        => $s->payments->contains('payment_type', \App\Models\Payment::TYPE_HOME_VISIT),
                'can_home_visit' => $s->canBecomeHomeVisit()
                    && (bool) $kelas->private_package_id
                    && ! $s->payments->contains('payment_type', \App\Models\Payment::TYPE_HOME_VISIT),

                // Pertemuan yang sudah berlangsung: sudah ditandai selesai ATAU sudah punya jurnal
                'started'        => $s->status === 'Completed' || $s->journal !== null,
                'is_past'        => $s->session_date->lt(today()),
                'journal'        => $s->journal ? $this->journalPayload($s) : null,

                'payments'       => $s->payments->map(fn ($p) => [
                    'type'           => $p->payment_type,
                    'amount'         => (float) $p->amount_paid,
                    'invoice_number' => $p->invoice_number,
                    'invoice_url'    => route('admin.pembayaran.invoice', $p->id),
                ])->values(),
            ])
            ->values();
    }

    /** Guru pengganti (dari cuti) untuk satu pertemuan, atau null. */
    private function leaveReplacement($leaves, ClassSession $s): ?array
    {
        $leave = $leaves->get($s->class_schedule_id . '|' . $s->session_date->toDateString())
            ?? ($s->original_date ? $leaves->get($s->class_schedule_id . '|' . $s->original_date->toDateString()) : null);

        if (! $leave || ! $leave->replacementTeacher) {
            return null;
        }

        return [
            'name'                => $leave->replacementTeacher->name,
            'awaiting_curriculum' => AdminLeaveVisibility::awaitingCurriculum($leave),
        ];
    }

    /** Ringkasan jurnal mengajar untuk satu pertemuan (admin hanya melihat). */
    private function journalPayload(ClassSession $s): array
    {
        $j = $s->journal;

        return [
            'id'         => $j->id,
            'status'     => $j->class_status,
            'material'   => method_exists($j, 'material') ? $j->material?->title : null,
            'substitute' => method_exists($j, 'substituteTeacher') ? $j->substituteTeacher?->name : null,
            'teacher'    => $s->teacher?->name,
            'activities' => $j->learning_activities,
            'problems'   => $j->problems,
            'solutions'  => $j->solutions,
            'results'    => $j->results,
        ];
    }

    /** Daftar pertemuan kelas (JSON). */
    public function sessions($id)
    {
        $kelas = ClassModel::findOrFail($id);

        return response()->json([
            'kelas'    => ['id' => $kelas->id, 'class_name' => $kelas->class_name],
            'sessions' => $this->sessionList($kelas),
            'payers'   => $this->payersFor($kelas),
            'fees'     => ['home_visit' => ExtraFeeService::FEE_HOME_VISIT],
        ]);
    }

    /**
     * Tanggal merah: pertemuan ini dan semua pertemuan sesudahnya DI HARI YANG SAMA mundur 1 minggu.
     * Pertemuan di hari lain, yang sudah selesai, atau sudah punya jurnal tidak disentuh.
     */
    public function postponeForHoliday(Request $request, ClassSession $classSession)
    {
        if (! $classSession->canBeRescheduled() || $classSession->kind !== 'Regular' || ! $classSession->class_schedule_id) {
            throw ValidationException::withMessages(['holiday' => 'Pertemuan ini tidak bisa dimundurkan.']);
        }

        $count = DB::transaction(function () use ($classSession) {
            $sessions = ClassSession::where('class_id', $classSession->class_id)
                ->where('class_schedule_id', $classSession->class_schedule_id)
                ->where('kind', 'Regular')
                ->whereNotIn('status', ['Completed', 'Cancelled'])
                ->whereDoesntHave('journal')
                ->whereDate('session_date', '>=', $classSession->session_date->toDateString())
                ->orderByDesc('session_date') // dari yang paling akhir supaya tanggal tidak bertumpuk
                ->lockForUpdate()
                ->get();

            foreach ($sessions as $s) {
                $newDate = $s->session_date->copy()->addWeek();

                // Guru atau ruangan sudah terpakai di tanggal baru -> batalkan semuanya
                $clash = ClassSession::where('class_id', '!=', $s->class_id)
                    ->whereDate('session_date', $newDate->toDateString())
                    ->where('status', '!=', 'Cancelled')
                    ->where('start_time', '<', $s->end_time)
                    ->where('end_time', '>', $s->start_time)
                    ->where(function ($q) use ($s) {
                        $q->whereRaw('1 = 0');
                        if ($s->teacher_id) {
                            $q->orWhere('teacher_id', $s->teacher_id);
                        }
                        if ($s->location_type === 'Studio' && $s->room) {
                            $q->orWhere('room', $s->room);
                        }
                    })
                    ->exists();

                if ($clash) {
                    throw ValidationException::withMessages([
                        'holiday' => 'Guru atau ruangan bentrok pada ' . $newDate->locale('id')->translatedFormat('l, j M Y') . '.',
                    ]);
                }

                $s->forceFill([
                    'original_date' => $s->original_date ?? $s->session_date->toDateString(),
                    'session_date'  => $newDate->toDateString(),
                    'change_reason' => 'Mundur karena tanggal merah',
                ])->save();
            }

            // Tanggal selesai kelas ikut pertemuan terakhir
            $last = ClassSession::where('class_id', $classSession->class_id)
                ->where('status', '!=', 'Cancelled')->max('session_date');

            ClassModel::whereKey($classSession->class_id)->update(['end_date' => $last]);

            return $sessions->count();
        });

        $message = "{$count} pertemuan dimundurkan 1 minggu.";
        session()->flash('success', $message);

        return response()->json(['message' => $message]);
    }

    /**
     * Ubah jadwal: satu pertemuan saja ("one") atau pertemuan ini dan seterusnya ("following").
     * Opsional (hanya "one"): jadikan pertemuan ini Home Visit. Dibayar dulu, lalu dijadwalkan,
     * dalam satu transaksi: kalau salah satu gagal, dua-duanya dibatalkan.
     */
    public function rescheduleSession(Request $request, ClassSession $classSession)
    {
        $wantsHv = $request->boolean('home_visit');

        $data = $request->validate([
            'scope'                        => ['required', Rule::in(['one', 'following'])],
            'session_date'                 => ['required_if:scope,one', 'nullable', 'date'],
            'day'                          => ['required_if:scope,following', 'nullable', Rule::in(self::DAYS)],
            'start_time'                   => ['required', 'date_format:H:i'],
            'end_time'                     => ['required', 'date_format:H:i', 'after:start_time'],
            'room'                         => ['nullable', 'string', 'max:255'],
            'reason'                       => ['nullable', 'string', 'max:255'],
            'confirm_outside_availability' => ['nullable', 'boolean'],

            // Ganti lokasi pertemuan yang home visit-nya sudah dibayar (tanpa biaya baru, tanpa pengembalian)
            'location_type'                => ['nullable', Rule::in(['Studio', 'Online', 'Home Visit'])],

            // Home visit (opsional)
            'home_visit'          => ['nullable', 'boolean'],
            'payer_enrollment_id' => [Rule::requiredIf($wantsHv), 'nullable', 'integer', 'exists:class_enrollments,id'],
            'payment_date'        => [Rule::requiredIf($wantsHv), 'nullable', 'date', 'before_or_equal:today'],
            'payment_method'      => [Rule::requiredIf($wantsHv), 'nullable', Rule::in(self::PAYMENT_METHODS)],
            'proof'               => [Rule::requiredIf($wantsHv), 'nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:4096'],
        ], [
            'end_time.required'            => 'Jam selesai wajib diisi.',
            'end_time.after'               => 'Jam selesai harus setelah jam mulai.',
            'proof.required'               => 'Bukti pembayaran home visit wajib diunggah.',
            'payer_enrollment_id.required' => 'Pilih siswa yang membayar home visit.',
            'payment_date.required'        => 'Tanggal pembayaran home visit wajib diisi.',
            'payment_method.required'      => 'Metode pembayaran home visit wajib dipilih.',
        ]);

        $payer = null;

        if ($wantsHv) {
            // Home visit hanya untuk kelas private
            if (! ClassModel::whereKey($classSession->class_id)->whereNotNull('private_package_id')->exists()) {
                throw ValidationException::withMessages([
                    'home_visit' => 'Home visit hanya dapat digunakan untuk program private.',
                ]);
            }

            // Biaya per pertemuan -> hanya untuk "Pertemuan ini saja"
            if ($data['scope'] !== 'one') {
                throw ValidationException::withMessages([
                    'home_visit' => 'Home visit dikenakan per pertemuan, jadi hanya bisa dipilih untuk "Pertemuan ini saja".',
                ]);
            }

            $payer = ClassEnrollment::where('class_id', $classSession->class_id)
                ->where('status', 'Active')
                ->find($data['payer_enrollment_id']);

            if (! $payer) {
                throw ValidationException::withMessages([
                    'payer_enrollment_id' => 'Pembayar harus siswa aktif di kelas ini.',
                ]);
            }

            if (! $classSession->canBecomeHomeVisit()) {
                throw ValidationException::withMessages([
                    'home_visit' => 'Pertemuan ini tidak bisa dijadikan home visit.',
                ]);
            }
        }

        // Ganti lokasi hanya untuk satu pertemuan, dan bukan bersamaan dengan membeli home visit baru
        $newLocation = (! $wantsHv && ! empty($data['location_type'])) ? $data['location_type'] : null;

        if ($newLocation && $data['scope'] !== 'one') {
            throw ValidationException::withMessages([
                'location_type' => 'Lokasi hanya bisa diubah untuk "Pertemuan ini saja".',
            ]);
        }

        // "Seterusnya": admin memilih hari. Tanggal pertemuan yang diklik = hari itu di minggu yang sama
        // (pertemuan sesudahnya mengikuti di service dengan aturan yang sama).
        if ($data['scope'] === 'following') {
            $dayIndex = array_search($data['day'], self::DAYS, true);

            $data['session_date'] = $classSession->session_date->copy()
                ->startOfWeek(Carbon::MONDAY)
                ->addDays($dayIndex)
                ->toDateString();
        }

        if (isset($data['room'])) {
            $data['room'] = $this->canonicalRoom($data['room']);
        }

        $reschedule = Arr::only($data, [
            'scope', 'session_date', 'day', 'start_time', 'end_time', 'room', 'reason', 'confirm_outside_availability',
        ]);

        // Ruangan baru dipakai saat lokasi diganti ke Studio, bukan saat memindah jadwal
        $locationRoom = $reschedule['room'] ?? null;
        if ($newLocation) {
            unset($reschedule['room']);
        }

        $proofPath = $wantsHv ? $request->file('proof')->store('payment-proofs', 'public') : null;
        $count     = 1;
        $journalCount = 0;

        try {
            DB::transaction(function () use ($wantsHv, $classSession, $payer, $data, $proofPath, $reschedule, $newLocation, $locationRoom, &$count, &$journalCount) {
                // Bayar dulu, baru dijadwalkan
                if ($wantsHv) {
                    $this->sessionSvc->makeHomeVisitMany([$classSession->id], $payer, [
                        'payment_date'       => $data['payment_date'],
                        'payment_method'     => $data['payment_method'],
                        'payment_proof_path' => $proofPath,
                        'amount'             => null, // service memakai tarif FEE_HOME_VISIT
                    ]);
                    $classSession->refresh();
                }

                if ($data['scope'] === 'one') {
                    $hasJournal = $classSession->journal()->exists();

                    // Ke Home Visit/Online dulu baru pindah jadwal (tidak perlu cek ruangan).
                    // Ke Studio: pindah jadwal dulu, ruangan dicek di tanggal dan jam yang baru.
                    if ($newLocation && $newLocation !== 'Studio') {
                        $this->sessionSvc->changeLocation($classSession, $newLocation);
                        $classSession->refresh();
                    }

                    $this->rescheduleSvc->rescheduleOne($classSession, $reschedule);

                    if ($newLocation === 'Studio') {
                        $this->sessionSvc->changeLocation($classSession->refresh(), 'Studio', $locationRoom);
                    }

                    $journalCount = $hasJournal ? 1 : 0;
                } else {
                    $oldScheduleId = $classSession->class_schedule_id;
                    $journalCount = TeachingJournal::where('class_id', $classSession->class_id)
                        ->where('class_schedule_id', $oldScheduleId)
                        ->whereDate('session_date', '>=', $classSession->session_date->toDateString())
                        ->count();
                    $count = $this->rescheduleSvc->rescheduleFollowing($classSession, $reschedule);
                }
            });
        } catch (\Throwable $e) {
            if ($proofPath) {
                Storage::disk('public')->delete($proofPath); // jangan tinggalkan file yatim
            }
            throw $e;
        }

        $newDateLabel = Carbon::parse($data['session_date'])->locale('id')->translatedFormat('l, j M Y');
        if ($data['scope'] === 'one') {
            $message = "Jadwal dipindah ke {$newDateLabel}. Jadwal guru, kurikulum"
                . ($journalCount > 0 ? ", dan {$journalCount} jurnal" : '')
                . ' ikut diperbarui.';
        } else {
            $message = "Jadwal {$count} pertemuan (ini dan seterusnya) berhasil dipindah ke hari {$data['day']}. Jadwal guru, kurikulum"
                . ($journalCount > 0 ? ", dan {$journalCount} jurnal" : '')
                . ' ikut diperbarui.';
        }

        if ($newLocation) {
            $message .= " Lokasi pertemuan diubah ke {$newLocation}. Biaya home visit yang sudah dibayar tetap tercatat lunas dan tidak dikembalikan.";
        }

        if ($wantsHv) {
            $message .= ' Pertemuan dijadikan Home Visit, Rp'
                . number_format((float) ExtraFeeService::FEE_HOME_VISIT, 0, ',', '.')
                . ' tercatat lunas. Invoice ada di daftar pertemuan.';
        }

        // Dipanggil lewat fetch dari halaman Ubah Jadwal: balas JSON, pesan sukses tampil setelah halaman dimuat ulang
        if ($request->expectsJson()) {
            session()->flash('success', $message);

            return response()->json(['message' => $message]);
        }

        return back()->with('success', $message);
    }

    /** Tandai pertemuan selesai. */
    public function completeSession(ClassSession $classSession)
    {
        $this->sessionSvc->complete($classSession);

        return back()->with('success', 'Pertemuan ditandai selesai.');
    }

    /**
     * Jadikan pertemuan kelas ini Home Visit. Dibayar dulu: Rp50.000 per pertemuan,
     * satu baris pembayaran dan satu invoice per pertemuan. Pertemuan lain tidak kena biaya.
     */
    public function makeHomeVisit(Request $request, $id)
    {
        $kelas = ClassModel::findOrFail($id);

        if (! $kelas->private_package_id) {
            throw ValidationException::withMessages([
                'session_ids' => 'Home visit hanya dapat digunakan untuk program private.',
            ]);
        }

        $data = $request->validate([
            'session_ids'         => ['required', 'array', 'min:1'],
            'session_ids.*'       => ['integer', 'distinct'],
            'payer_enrollment_id' => ['required', 'integer', 'exists:class_enrollments,id'],
            'payment_date'        => ['required', 'date', 'before_or_equal:today'],
            'payment_method'      => ['required', Rule::in(self::PAYMENT_METHODS)],
            'amount'              => ['nullable', 'numeric', 'min:1'],
            'proof'               => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:4096'],
        ], [
            'session_ids.required' => 'Pilih minimal satu pertemuan.',
            'session_ids.min'      => 'Pilih minimal satu pertemuan.',
        ]);

        // Semua pertemuan harus milik kelas ini
        $sessionIds = ClassSession::where('class_id', $kelas->id)
            ->whereIn('id', $data['session_ids'])
            ->pluck('id')
            ->all();

        if (count($sessionIds) !== count($data['session_ids'])) {
            throw ValidationException::withMessages([
                'session_ids' => 'Ada pertemuan yang bukan milik kelas ini.',
            ]);
        }

        $payer     = ClassEnrollment::findOrFail($data['payer_enrollment_id']);
        $proofPath = $request->file('proof')->store('payment-proofs', 'public');

        try {
            $sessions = $this->sessionSvc->makeHomeVisitMany($sessionIds, $payer, [
                'payment_date'       => $data['payment_date'],
                'payment_method'     => $data['payment_method'],
                'payment_proof_path' => $proofPath,
                'amount'             => $data['amount'] ?? null,
            ]);
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($proofPath); // jangan tinggalkan file yatim
            throw $e;
        }

        $total = Payment::whereIn('class_session_id', $sessionIds)
            ->where('payment_type', Payment::TYPE_HOME_VISIT)
            ->sum('amount_paid');

        return back()->with('success', $sessions->count() . ' pertemuan dijadikan Home Visit. Pembayaran Rp'
            . number_format((float) $total, 0, ',', '.') . ' tercatat lunas (satu invoice per pertemuan).');
    }
}