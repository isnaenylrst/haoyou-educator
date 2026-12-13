<?php

namespace App\Http\Controllers\Admin\CalonSiswa;

use App\Http\Controllers\Controller;
use App\Models\CandidateStudent;
use App\Models\ClassEnrollment;
use App\Models\ClassModel;
use App\Models\ClassSchedule;
use App\Models\ConvertDraft;
use App\Models\Level;
use App\Models\PrivatePackage;
use App\Models\ProgramLevel;
use App\Models\ProgramPackage;
use App\Models\Setting;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeachingJournal;
use App\Models\User;
use App\Services\ClassCapacityService;
use App\Services\ClassOfferService;
use App\Services\ClassScheduleService;
use App\Services\ClassSessionService;
use App\Services\ExtraFeeService;
use App\Services\InvoiceService;
use App\Services\PaymentInstallmentService;
use App\Services\RegistrationFormService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ConvertController extends Controller
{
    /** Kunci session untuk menyimpan pilihan step 1 (ditambah id calon siswa). */
    private const SESSION_KEY = 'convert_draft.';

    public function __construct(
        private PaymentInstallmentService $payments,
        private ClassScheduleService $classes,
        private ClassSessionService $sessions,
        private ClassCapacityService $capacity,
        private ClassOfferService $offers,
        private InvoiceService $invoices,
    ) {
    }

    /* =====================================================================
     |  STEP 1: Data diri & program (tampilan)
     * ===================================================================== */
    public function create(CandidateStudent $candidateStudent)
    {
        abort_if($candidateStudent->student()->exists(), 404, 'Calon siswa ini sudah menjadi siswa.');

        $candidateStudent->load(['program', 'privatePackage', 'availableSchedules']);
        $packages = collect();
        $levels = collect();
        $classes = collect();

        if ($candidateStudent->program_id) {
            $packages = ProgramPackage::where('program_packages.program_id', $candidateStudent->program_id)
                ->leftJoin('program_categories', 'program_categories.id', '=', 'program_packages.category_id')
                ->leftJoin('program_levels', 'program_levels.id', '=', 'program_packages.level_id')
                ->select(
                    'program_packages.*',
                    'program_categories.category_name',
                    'program_levels.level_name'
                )
                ->get();

            $packages = $this->sortPackagesByCategoryAndLevel($packages);

            $levels = ProgramLevel::where('program_levels.program_id', $candidateStudent->program_id)
                ->leftJoin('program_categories', 'program_categories.id', '=', 'program_levels.category_id')
                ->select('program_levels.*', 'program_categories.category_name')
                ->orderBy('program_levels.category_id')
                ->orderBy('program_levels.sort_order')
                ->get();

            $classes = ClassModel::whereIn('program_package_id', $packages->pluck('id'))
                ->whereIn('status', ['Open', 'Running'])
                ->orderBy('class_name')
                ->get(['id', 'class_name', 'program_package_id', 'level_id', 'delivery_mode', 'status', 'capacity'])
                // Kelas reguler yang sudah penuh tidak ditawarkan (batas max siswa)
                ->map(function ($c) {
                    $c->slots_left = $this->capacity->remainingSlots($c);

                    return $c;
                })
                ->filter(fn ($c) => $c->slots_left > 0)
                ->values();
        }

        $privatePackages = PrivatePackage::where('is_active', true)
            ->orderBy('package_name')
            ->get();

        // --- Data untuk form kelas private (ruangan) ---
        // Guru tidak dipilih lagi di sini: kelas diajukan ke guru setelah convert.
        $teachers = Teacher::where('status', 'Active')->orderBy('name')->get(['id', 'name']);

        $roomSuggestions = ClassSchedule::whereNotNull('room')
            ->where('room', '!=', '')
            ->where('room', '!=', 'Online')
            ->distinct()
            ->orderBy('room')
            ->pluck('room');

        $teacherSlots = $this->classes->teacherSlotsMap();

        // --- Kelas private yang masih punya slot kosong (difilter per paket di blade) ---
        $joinableClasses = ClassModel::with(['teacher:id,name', 'schedules'])
            ->whereNotNull('private_package_id')
            ->whereIn('status', ['Open', 'Running'])
            ->get()
            ->map(function ($c) {
                $c->slots_left = $this->capacity->remainingSlots($c);

                return $c;
            })
            ->filter(fn ($c) => $c->slots_left > 0)
            ->values();

        // --- Progres pertemuan kelas yang bisa dipilih (reguler & private) ---
        $classProgress = $this->meetingProgressMap($classes->concat($joinableClasses));

        // --- Rekomendasi kategori berdasarkan umur (khusus Daily Activity) ---
        $candidateAge = null;
        $recommendedCategory = null;

        if ($candidateStudent->birth_date) {
            $candidateAge = Carbon::parse($candidateStudent->birth_date)->age;

            if ($candidateStudent->program?->program_name === 'Daily Activity') {
                $recommendedCategory = $this->recommendCategoryByAge($candidateAge);
            }
        }

        $defaultPackageType = $candidateStudent->private_package_id ? 'private' : 'program';

        // Pilihan step 1 sebelumnya (kalau admin kembali dari step 2)
        $draft = $this->selectionDraft($candidateStudent) ?? [];

        return view('admin.calon-siswa.convert', compact(
            'candidateStudent',
            'packages',
            'levels',
            'classes',
            'privatePackages',
            'teachers',
            'roomSuggestions',
            'teacherSlots',
            'joinableClasses',
            'classProgress',
            'candidateAge',
            'recommendedCategory',
            'defaultPackageType',
            'draft'
        ))->with('step', 1);
    }

    /* =====================================================================
     |  STEP 1: submit, simpan pilihan ke session, lanjut ke pembayaran
     * ===================================================================== */
    public function storeStep1(Request $request, CandidateStudent $candidateStudent)
    {
        abort_if($candidateStudent->student()->exists(), 404, 'Calon siswa ini sudah menjadi siswa.');

        $isPrivate     = $request->input('package_type') === 'private';
        $joining       = $isPrivate && $request->filled('join_class_id');
        $needsNewClass = $isPrivate && ! $joining;

        $validated = $request->validate([
            'package_type'       => 'required|in:program,private',
            'program_package_id' => 'required_if:package_type,program|nullable|exists:program_packages,id',
            'private_package_id' => 'required_if:package_type,private|nullable|exists:private_packages,id',
            'level_id'           => 'required_if:package_type,program|nullable|exists:program_levels,id',
            'class_id'           => 'nullable|exists:classes,id',
            // Program kedua (opsional, hanya reguler)
            'program_package_id_2' => 'nullable|exists:program_packages,id',
            'class_id_2'           => 'nullable|exists:classes,id',
            'join_class_id'      => 'nullable|exists:classes,id',

            // Materi yang diminta siswa private (wajib diisi admin, ikut tercetak di formulir)
            'requested_material' => [Rule::requiredIf($isPrivate), 'nullable', 'string', 'max:2000'],

            // kelas private BARU: tanpa guru, guru diajukan setelah convert
            'delivery_mode'          => [Rule::requiredIf($needsNewClass), 'nullable', Rule::in(['Offline', 'Online', 'Home Visit'])],
            // Alamat tujuan guru: wajib kalau kelas private baru berlokasi Home Visit
            'home_visit_address'     => [
                Rule::requiredIf($needsNewClass && $request->input('delivery_mode') === 'Home Visit'),
                'nullable', 'string', 'max:500',
            ],
            'start_date'             => [Rule::requiredIf($needsNewClass), 'nullable', 'date'],
            'end_date'               => ['nullable', 'date', 'after_or_equal:start_date'],
            'schedules'              => [Rule::requiredIf($needsNewClass), 'nullable', 'array', 'min:1'],
            'schedules.*.day'        => ['required', Rule::in(ClassScheduleService::DAYS)],
            'schedules.*.start_time' => ['required', 'date_format:H:i'],
            'schedules.*.end_time'   => ['required', 'date_format:H:i', 'after:schedules.*.start_time'],
            'schedules.*.room'       => ['nullable', 'string', 'max:255'],

            // pengajuan kelas private baru ke guru: selected | matching | all | none (jangan ajukan dulu)
            'offer_mode'             => [Rule::requiredIf($needsNewClass), 'nullable', Rule::in(['selected', 'matching', 'all', 'none'])],
            'offer_teacher_ids'      => ['required_if:offer_mode,selected', 'nullable', 'array'],
            'offer_teacher_ids.*'    => ['integer', 'exists:teachers,id'],
        ], [
            'level_id.required_if'       => 'Level wajib dipilih.',
            'offer_teacher_ids.required_if' => 'Centang minimal satu guru, atau pilih opsi pengajuan lain.',
            'requested_material.required' => 'Materi yang diminta siswa private wajib diisi.',
            'delivery_mode.required'     => 'Mode kelas wajib dipilih.',
            'home_visit_address.required' => 'Alamat Home Visit wajib diisi.',
            'start_date.required'        => 'Tanggal mulai wajib diisi.',
            'schedules.required'         => 'Tambahkan minimal satu jadwal mingguan.',
            'schedules.min'              => 'Tambahkan minimal satu jadwal mingguan.',
            'schedules.*.end_time.after' => 'Jam selesai harus setelah jam mulai.',
            'end_date.after_or_equal'    => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ]);

        // Validasi kecocokan paket / level / kelas
        [, $package, , $levelId] = $this->resolveSelection($validated, $candidateStudent);

        $this->validateSecondProgram($validated, $package, $levelId, $isPrivate);

        if ($joining) {
            // Gabung ke kelas private yang sudah ada: jadwal, guru, dan mode mengikuti kelas itu
            $this->assertJoinable(
                ClassModel::findOrFail($validated['join_class_id']),
                (int) $validated['private_package_id']
            );

            unset(
                $validated['delivery_mode'],
                $validated['home_visit'],
                $validated['home_visit_address'],
                $validated['start_date'],
                $validated['end_date'],
                $validated['schedules'],
                $validated['offer_mode'],
                $validated['offer_teacher_ids']
            );
        } elseif ($needsNewClass) {
            // Mode "Home Visit" disimpan apa adanya di classes.delivery_mode. Pertemuan awal dibuat sebagai
            // Home Visit (tanpa ruangan, dibayar di step 2); pertemuan yang ditambahkan belakangan tetap
            // berlokasi Studio, jadi tidak ada home visit gratis.
            $homeVisit = $validated['delivery_mode'] === 'Home Visit';
            $validated['home_visit'] = $homeVisit;

            // Cek jadwal bertabrakan di form yang sama. Ruangan TIDAK wajib untuk kelas private:
            // dikosongkan di sini, diisi nanti lewat Ubah Jadwal (kelas diberi peringatan "ruangan belum diisi").
            $validated['schedules'] = $this->classes->normalizeSchedules(
                $validated['schedules'],
                $validated['delivery_mode'],
                true
            );

            if ($homeVisit) {
                $validated['home_visit_address'] = trim((string) $validated['home_visit_address']);
            } else {
                unset($validated['home_visit_address']);
            }

            // Tanggal selesai otomatis kalau dikosongkan
            if (empty($validated['end_date'])) {
                $validated['end_date'] = $this->classes->resolveEndDate(
                    $package,
                    $validated['start_date'],
                    $validated['schedules']
                );
            }

            // Cek bentrok jadwal/ruangan SEKARANG (step 1), bukan baru saat submit pembayaran di step 2.
            // Kelas dibuat percobaan lalu dibatalkan, memakai logika yang sama persis dengan saat disimpan.
            $this->assertPrivateClassBuildable($validated, $package, $candidateStudent);
        } else {
            // Siswa reguler tidak membuat kelas baru; buang field khusus private
            unset(
                $validated['join_class_id'],
                $validated['requested_material'],
                $validated['delivery_mode'],
                $validated['home_visit'],
                $validated['home_visit_address'],
                $validated['start_date'],
                $validated['end_date'],
                $validated['schedules'],
                $validated['offer_mode'],
                $validated['offer_teacher_ids']
            );
        }

        session([self::SESSION_KEY . $candidateStudent->id => $validated]);

        // Simpan juga ke database supaya tagihan di step 2 tetap ada walau admin keluar atau sesi habis.
        // Skema, diskon, jatuh tempo, dan nomor invoice yang sudah tersimpan tidak ikut terhapus.
        ConvertDraft::updateOrCreate(
            ['candidate_student_id' => $candidateStudent->id],
            ['selection' => $validated]
        );

        return redirect()->route('admin.calon-siswa.convert.step2', $candidateStudent);
    }

    /* =====================================================================
     |  STEP 2: Pembayaran & upload bukti (tampilan)
     * ===================================================================== */
    public function step2(CandidateStudent $candidateStudent)
    {
        abort_if($candidateStudent->student()->exists(), 404, 'Calon siswa ini sudah menjadi siswa.');

        $draft = $this->selectionDraft($candidateStudent);

        if (! $draft) {
            return redirect()
                ->route('admin.calon-siswa.convert', $candidateStudent)
                ->with('error', 'Lengkapi data diri dan program dulu.');
        }

        [$isPrivate, $package, $level] = $this->resolveSelection($draft, $candidateStudent);

        // Aturan cicilan mengikuti PaymentInstallmentService (private = wajib lunas)
        $canInstallment = $this->payments->allowsInstallment($isPrivate, $package);

        // Program kedua (opsional, paket satu kelompok): harganya ditambahkan ke total les
        $secondPackage = $this->secondPackage($draft);

        // tagihan sebelum diskon = harga paket + biaya pendaftaran + biaya aktivitas
        $registrationFee = (float) Setting::get('registration_fee', 0);
        $activityFee     = (float) Setting::get('activity_fee', 0);
        $months          = $this->payments->monthsForPackage($package, $isPrivate);

        // Home Visit (kelas private baru) ikut total tagihan: jumlah pertemuan x tarif per pertemuan
        $homeVisitTotal  = $this->homeVisitFee($draft, $isPrivate, $package);
        $homeVisit       = $homeVisitTotal > 0;

        // Harga lunas (skema "Lunas")
        $lesTotal        = (float) $this->payments->packageTotalFor($package, $isPrivate)
            + ($secondPackage ? (float) $this->payments->packageTotalFor($secondPackage, false) : 0);
        $totalBill       = $lesTotal + $registrationFee + $activityFee + $homeVisitTotal;

        // Harga termin (installment_price x jumlah termin; paket tanpa harga termin memakai harga lunas).
        // null = paket ini tidak bisa termin
        $lesTotalTermin  = (! $isPrivate && $package->supportsInstallment()
                && (! $secondPackage || $secondPackage->supportsInstallment()))
            ? $package->totalFor('Termin') + ($secondPackage ? $secondPackage->totalFor('Termin') : 0)
            : null;
        $totalBillTermin = $lesTotalTermin !== null
            ? $lesTotalTermin + $registrationFee + $activityFee + $homeVisitTotal
            : null;

        // Kelas yang dipilih di step 1 (reguler atau private yang digabung): tampilkan progres
        // dan isi catatan otomatis kalau kelas sudah berjalan. Catatan tetap bisa diedit admin.
        $chosenClassId  = $draft['join_class_id'] ?? $draft['class_id'] ?? null;
        $chosenClass    = $chosenClassId ? ClassModel::find($chosenClassId) : null;
        $chosenProgress = $chosenClass ? $this->meetingProgress($chosenClass) : null;
        $midClassNote   = $this->midClassNote($chosenClass, $chosenProgress);

        $draftPlan = $this->draftRow($candidateStudent);

        return view('admin.calon-siswa.convert', compact(
            'candidateStudent',
            'package',
            'isPrivate',
            'canInstallment',
            'draftPlan',
            'registrationFee',
            'activityFee',
            'months',
            'lesTotal',
            'lesTotalTermin',
            'totalBill',
            'totalBillTermin',
            'midClassNote',
            'secondPackage',
            'chosenClass',
            'chosenProgress'
        ))->with('step', 2)
            ->with('invoiceFlow', true)
            ->with('homeVisit', $homeVisit)
            ->with('homeVisitTotal', $homeVisitTotal);
    }

    /* =====================================================================
     |  STEP 2: submit, buat user, siswa, kelas private (jika private baru),
     |          enrollment, pembayaran + bukti, lalu ajukan kelas ke guru
     * ===================================================================== */
    public function store(Request $request, CandidateStudent $candidateStudent)
    {
        // Dua program sekaligus: satu pembayaran gabungan, dicatat ke dua pendaftaran
        if (! empty($this->selectionDraft($candidateStudent)['program_package_id_2'] ?? null)) {
            return $this->storeBundle($request, $candidateStudent, $this->selectionDraft($candidateStudent));
        }

        abort_if($candidateStudent->student()->exists(), 404, 'Calon siswa ini sudah menjadi siswa.');

        $draft = $this->selectionDraft($candidateStudent);

        if (! $draft) {
            return redirect()
                ->route('admin.calon-siswa.convert', $candidateStudent)
                ->with('error', 'Sesi habis, lengkapi data diri dan program lagi.');
        }

        $validated = $request->validate([
            'payment_scheme' => 'nullable|in:Lunas,Termin',
            'discount'       => 'nullable|numeric|min:0',
            'notes'          => 'nullable|string|max:1000',
            'payment_date'   => 'required|date|before_or_equal:today',
        ] + RegistrationFormService::manualRules('form_manual'), [
            'payment_date.before_or_equal' => 'Tanggal pembayaran tidak boleh di masa depan.',
        ]);

        [$isPrivate, $package, $level, $levelId] = $this->resolveSelection($draft, $candidateStudent);

        $canInstallment = $this->payments->allowsInstallment($isPrivate, $package);

        // Skema, diskon, total tagihan, jumlah termin, dan tanggal jatuh tempo (aturan sama dengan simpan tagihan)
        $plan = $this->resolvePlan($validated, $isPrivate, $package, $this->homeVisitFee($draft, $isPrivate, $package));

        // Program gratis (total Rp 0): tidak ada DP, metode, maupun bukti. Dicatat langsung sebagai Lunas.
        $free = $plan['totalBill'] <= 0;

        $validated += $request->validate([
            'amount_paid'    => $free ? 'nullable|numeric|min:0' : 'required|numeric|min:1',
            'payment_method' => $free ? 'nullable|string|max:100' : 'required|string|max:100',
            'proof'          => ($free ? 'nullable' : 'required') . '|file|mimes:jpg,jpeg,png,pdf|max:4096',
        ], [
            'proof.required' => 'Bukti pembayaran wajib diupload.',
        ]);

        $validated['amount_paid']    = $free ? 0 : $validated['amount_paid'];
        $validated['payment_method'] = $validated['payment_method'] ?? 'Cash';

        $scheme          = $plan['scheme'];
        $registrationFee = $plan['registrationFee'];
        $activityFee     = $plan['activityFee'];
        $discount        = $plan['discount'];
        $totalBill       = $plan['totalBill'];
        $terminCount     = $plan['terminCount'];
        $formManual      = $plan['formManual'];

        // Aturan DP: pembayaran pertama minimal sebesar biaya pendaftaran dan tidak boleh melebihi total tagihan.
        // Berlaku untuk skema Lunas maupun Termin (PaymentInstallmentService mengecek ulang saat dicatat).
        $minDp = $this->payments->minimumDownPayment($registrationFee, $activityFee, $totalBill);
        $paidNow = round((float) $validated['amount_paid'], 2);

        if (! $free && $paidNow + 0.005 < $minDp) {
            throw ValidationException::withMessages([
                'amount_paid' => 'Minimal DP Rp' . number_format($minDp, 0, ',', '.') . ' (biaya pendaftaran).',
            ]);
        }

        if (! $free && $paidNow > round($totalBill, 2) + 0.005) {
            throw ValidationException::withMessages([
                'amount_paid' => 'Nominal melebihi total tagihan (Rp' . number_format($totalBill, 0, ',', '.') . ').',
            ]);
        }

        // Nomor invoice tagihan yang sudah diterbitkan sebelum bayar dipakai lagi oleh pembayaran pertama
        $draftRow = $this->draftRow($candidateStudent);

        // Home visit dipilih di step 1 (kelas private baru): semua pertemuan sudah dibuat sebagai Home Visit.
        // Biayanya (jumlah pertemuan x tarif) sudah masuk total tagihan, jadi dibayar lewat nominal pembayaran
        // yang sama dan dialokasikan PaymentInstallmentService: pendaftaran, aktivitas, Home Visit, lalu les.
        $homeVisit = $isPrivate && ! empty($draft['home_visit']) && empty($draft['join_class_id']);

        $proofPath = $request->hasFile('proof') ? $request->file('proof')->store('bukti-pembayaran', 'public') : null;

        try {
            $enrollment = DB::transaction(function () use ($validated, $draft, $candidateStudent, $isPrivate, $levelId, $proofPath, $registrationFee, $activityFee, $discount, $totalBill, $scheme, $terminCount, $formManual, $homeVisit, $draftRow) {

                $studentLevel = Level::where('nama_level', 'Student')->firstOrFail();

                $user = User::create([
                    'level_id' => $studentLevel->id_level,
                    'username' => $this->generateUsername($candidateStudent->phone),
                    'password' => Hash::make('haoyou123'),
                    'status'   => 'Active',
                ]);

                $student = Student::create([
                    'candidate_student_id' => $candidateStudent->id,
                    'user_id'              => $user->id,
                    'current_level_id'     => $levelId,
                    'name'                 => $candidateStudent->name,
                    'points'               => 0,
                    'join_date'            => now(),
                    'status'               => 'Active',
                ]);

                // Biaya aktivitas dibayar sekali seumur hidup: tandai siswa baru yang sudah ditagih
                if ($activityFee > 0) {
                    $student->forceFill(['activity_fee_paid_at' => now()->toDateString()])->save();
                }

                $classId = $draft['class_id'] ?? null;

                if ($isPrivate && ! empty($draft['join_class_id'])) {
                    // ---- Gabung kelas private yang sudah ada ----
                    $kelas = ClassModel::lockForUpdate()->findOrFail($draft['join_class_id']);
                    $this->assertJoinable($kelas, (int) $draft['private_package_id']);

                    $classId = $kelas->id;
                } elseif ($isPrivate) {
                    // ---- Kelas private baru: tanpa guru, sesi langsung dibuat
                    //      (sama seperti kelas reguler), guru diajukan setelah transaksi ----
                    $kelas = $this->createPrivateClass(
                        $draft,
                        PrivatePackage::findOrFail($draft['private_package_id']),
                        $candidateStudent
                    );

                    $classId = $kelas->id;
                } elseif ($classId) {
                    // ---- Reguler: kelas dipilih langsung, cek batas max siswa ----
                    $kelas = ClassModel::lockForUpdate()->findOrFail($classId);
                    $this->capacity->assertHasAvailableSlot($kelas);
                }

                $enrollment = ClassEnrollment::create([
                    'student_id'         => $student->id,
                    'class_id'           => $classId,
                    'program_package_id' => $isPrivate ? null : $draft['program_package_id'],
                    'private_package_id' => $isPrivate ? $draft['private_package_id'] : null,
                    'enrollment_date'    => Carbon::parse($validated['payment_date'])->toDateString(),
                    // Private selalu punya kelas -> Active. Reguler tanpa kelas -> Waiting Class.
                    'status'             => (! $isPrivate && ! $classId) ? 'Waiting Class' : 'Active',
                    // registration_fee dipakai service untuk total tagihan, activity_fee untuk formulir
                    'registration_fee' => $registrationFee,
                    'activity_fee'     => $activityFee,
                    'discount'         => $discount,
                    'notes'            => filled($validated['notes'] ?? null) ? trim($validated['notes']) : null,
                    'requested_material' => $isPrivate && filled($draft['requested_material'] ?? null)
                        ? trim($draft['requested_material'])
                        : null,
                    // Skema bayar menentukan total tagihan (Lunas = price, Termin = installment_price x lama paket)
                    'payment_scheme'   => $scheme,
                    // Jumlah termin (dipakai PaymentInstallmentService) dan tanggal manual untuk formulir
                    'termin_count'     => $terminCount,
                    'form_manual'      => $formManual ?: null,
                ]);

                // Alamat Home Visit (kolom class_enrollments.home_visit_address, lihat migrasi); tampil di invoice
                if ($homeVisit && filled($draft['home_visit_address'] ?? null)) {
                    $enrollment->forceFill(['home_visit_address' => trim($draft['home_visit_address'])])->save();
                }

                // Sinkronkan ke student_learning_requests jika siswa private mengisi requested_material
                if ($isPrivate && filled($enrollment->requested_material)) {
                    \App\Models\StudentLearningRequest::create([
                        'student_id'         => $student->id,
                        'class_id'           => $classId,
                        'topic'              => 'Request Program Private: ' . ($privatePackage->package_name ?? 'Private'),
                        'consultation_notes' => $enrollment->requested_material,
                        'created_by'         => \Illuminate\Support\Facades\Auth::id() ?? $student->user_id,
                    ]);

                    // Kirim notifikasi ke Kurikulum dan Guru Pengajar
                    $notifTitle   = "Request Belajar Siswa Private: {$student->name}";
                    $notifMessage = "Siswa {$student->name} (Kelas Private) meminta request belajar: " . \Illuminate\Support\Str::limit($enrollment->requested_material, 120);

                    // 1. Notifikasi ke Kurikulum
                    $curriculums = User::whereHas('level', fn ($q) => $q->whereIn('nama_level', ['Curriculum', 'Kurikulum']))->get();
                    foreach ($curriculums as $curr) {
                        $curr->notify(new \App\Notifications\AppNotification(
                            title: $notifTitle,
                            message: $notifMessage,
                            url: url('/kurikulum/request-belajar'),
                            type: 'request_belajar',
                            icon: 'fa-book-open-reader'
                        ));
                    }

                    // 2. Notifikasi ke Guru pengajar jika kelas ditentukan
                    if (!empty($draft['teacher_id'])) {
                        $guruUser = User::where('id', function ($q) use ($draft) {
                            $q->select('user_id')->from('teachers')->where('id', $draft['teacher_id']);
                        })->first();

                        if ($guruUser) {
                            $guruUser->notify(new \App\Notifications\AppNotification(
                                title: $notifTitle,
                                message: $notifMessage,
                                url: url('/guru/request-belajar'),
                                type: 'request_belajar',
                                icon: 'fa-book-open-reader'
                            ));
                        }
                    }
                }

                $amountPaid = (float) $validated['amount_paid'];

                // Service menghitung remaining_bill, status Paid/Partial, dan nomor invoice
                $dpPayment = $this->payments->recordPayment(
                    $enrollment->load(['programPackage.program', 'privatePackage']),
                    round($amountPaid, 2) >= round($totalBill, 2) ? 'Lunas' : 'DP',
                    $amountPaid,
                    $validated['payment_method'],
                    $validated['payment_date'],
                    $proofPath, // disimpan ke kolom payment_proof_path
                    $draftRow?->invoice_number, // nomor invoice tagihan yang sudah terbit (kalau ada)
                );

                // Home Visit TIDAK lagi dicatat sebagai transaksi terpisah. Pertemuan yang sudah tertutup
                // pembayaran dihitung dari total uang masuk (PaymentInstallmentService::homeVisitStatus).

                return $enrollment;
            });
        } catch (\Throwable $e) {
            if ($proofPath) {
                Storage::disk('public')->delete($proofPath); // jangan tinggalkan file yatim
            }
            throw $e;
        }

        $message = 'Siswa berhasil didaftarkan.';

        // Kelas private baru yang belum punya guru: ajukan ke guru. Dilakukan di luar transaksi
        // supaya kegagalan pengajuan tidak membatalkan siswa dan pembayaran.
        $kelas = $enrollment->class;

        if ($isPrivate && $kelas && ! $kelas->teacher_id && empty($draft['join_class_id'])) {
            $message .= ' ' . $this->offerPrivateClass($kelas, $draft);
        }

        session()->forget(self::SESSION_KEY . $candidateStudent->id);
        $draftRow?->delete();

        return redirect()
            ->route('admin.calon-siswa.convert.step3', $enrollment)
            ->with('success', $message);
    }

    /**
     * Daftar 2 program reguler sekaligus dengan satu pembayaran gabungan.
     * Biaya pendaftaran/aktivitas di program pertama, diskon di program kedua (sisanya ke pertama).
     * Uang masuk: pendaftaran + aktivitas dulu, sisanya dibagi sebanding dengan biaya les tiap program.
     */
    private function storeBundle(Request $request, CandidateStudent $candidateStudent, array $draft)
    {
        abort_if($candidateStudent->student()->exists(), 404, 'Calon siswa ini sudah menjadi siswa.');

        $validated = $request->validate([
            'payment_scheme' => 'nullable|in:Lunas,Termin',
            'discount'       => 'nullable|numeric|min:0',
            'notes'          => 'nullable|string|max:1000',
            'payment_date'   => 'required|date|before_or_equal:today',
            'amount_paid'    => 'required|numeric|min:1',
            'payment_method' => 'required|string|max:100',
            'proof'          => 'required|file|mimes:jpg,jpeg,png,pdf|max:4096',
        ] + RegistrationFormService::manualRules('form_manual'), [
            'payment_date.before_or_equal' => 'Tanggal pembayaran tidak boleh di masa depan.',
            'proof.required'               => 'Bukti pembayaran wajib diupload.',
        ]);

        [, $package, , $levelId] = $this->resolveSelection($draft, $candidateStudent);
        $second = $this->secondPackage($draft) ?? abort(422, 'Program kedua tidak ditemukan.');

        $plan   = $this->resolvePlan($validated, false, $package, 0.0, $second);
        $scheme = $plan['scheme'];
        $reg    = $plan['registrationFee'];
        $act    = $plan['activityFee'];

        $les1 = $scheme === 'Termin' ? (float) $package->totalFor('Termin') : (float) $this->payments->packageTotalFor($package, false);
        $les2 = $scheme === 'Termin' ? (float) $second->totalFor('Termin') : (float) $this->payments->packageTotalFor($second, false);

        // Diskon: program kedua dulu, kelebihannya ke program pertama
        $d2 = min($plan['discount'], $les2);
        $d1 = round($plan['discount'] - $d2, 2);

        $fees  = $reg + $act;
        $t1    = $les1 + $fees - $d1;
        $t2    = $les2 - $d2;
        $total = round($t1 + $t2, 2);
        $paid  = round((float) $validated['amount_paid'], 2);

        if ($paid > $total + 0.005) {
            throw ValidationException::withMessages([
                'amount_paid' => 'Nominal melebihi total tagihan (Rp' . number_format($total, 0, ',', '.') . ').',
            ]);
        }

        // DP minimal = biaya pendaftaran, sama seperti pendaftaran 1 program
        if ($paid < $total - 0.005 && $paid < $reg - 0.005) {
            throw ValidationException::withMessages([
                'amount_paid' => 'DP minimal biaya pendaftaran (Rp' . number_format($reg, 0, ',', '.') . ').',
            ]);
        }

        // Bagi uang masuk: biaya tetap ke program pertama, sisanya sebanding biaya les bersih
        if ($paid >= $total - 0.005) {
            [$a1, $a2] = [$t1, $t2];
        } elseif ($paid <= $fees + 0.005) {
            // DP hanya menutup biaya pendaftaran/aktivitas: belum ada uang untuk les, program kedua belum punya pembayaran
            [$a1, $a2] = [$paid, 0.0];
        } else {
            $rest = $paid - $fees;
            $n1   = $les1 - $d1;
            $r1   = round($rest * $n1 / max(0.01, $n1 + $les2 - $d2), 2);
            [$a1, $a2] = [round($fees + $r1, 2), round($rest - $r1, 2)];
        }

        $draftRow  = $this->draftRow($candidateStudent);
        $proofPath = $request->file('proof')->store('bukti-pembayaran', 'public');

        try {
            $enrollment = DB::transaction(function () use (
                $validated, $draft, $candidateStudent, $levelId, $proofPath, $package, $second, $plan,
                $reg, $act, $d1, $d2, $t1, $t2, $a1, $a2, $draftRow
            ) {
                $user = User::create([
                    'level_id' => Level::where('nama_level', 'Student')->firstOrFail()->id_level,
                    'username' => $this->generateUsername($candidateStudent->phone),
                    'password' => Hash::make('haoyou123'),
                    'status'   => 'Active',
                ]);

                $student = Student::create([
                    'candidate_student_id' => $candidateStudent->id,
                    'user_id'              => $user->id,
                    'current_level_id'     => $levelId,
                    'name'                 => $candidateStudent->name,
                    'points'               => 0,
                    'join_date'            => now(),
                    'status'               => 'Active',
                ]);

                if ($act > 0) {
                    $student->forceFill(['activity_fee_paid_at' => now()->toDateString()])->save();
                }

                $rows = [
                    [$package, $draft['class_id'] ?? null,   $reg, $act, $d1, $a1, $t1, $draftRow?->invoice_number],
                    [$second,  $draft['class_id_2'] ?? null, 0,    0,    $d2, $a2, $t2, null],
                ];

                $created = [];

                foreach ($rows as [$pkg, $classId, $regFee, $actFee, $disc, $amount, $totalBill, $invoiceNo]) {
                    if ($classId) {
                        $this->capacity->assertHasAvailableSlot(ClassModel::lockForUpdate()->findOrFail($classId));
                    }

                    $enrollment = ClassEnrollment::create([
                        'student_id'         => $student->id,
                        'class_id'           => $classId,
                        'program_package_id' => $pkg->id,
                        'private_package_id' => null,
                        'enrollment_date'    => Carbon::parse($validated['payment_date'])->toDateString(),
                        'status'             => $classId ? 'Active' : 'Waiting Class',
                        'registration_fee'   => $regFee,
                        'activity_fee'       => $actFee,
                        'discount'           => $disc,
                        'notes'              => $created ? null : (filled($validated['notes'] ?? null) ? trim($validated['notes']) : null),
                        'payment_scheme'     => $plan['scheme'],
                        'termin_count'       => $plan['terminCount'],
                        'form_manual'        => $plan['formManual'] ?: null,
                    ]);

                    $created[] = [$enrollment, $amount, $totalBill, $invoiceNo];
                }

                // Program kedua dicatat lebih dulu (boleh DP); program pertama sesudahnya
                foreach (array_reverse($created) as [$enrollment, $amount, $totalBill, $invoiceNo]) {
                    // Program kedua belum kebagian uang: pembayarannya menyusul
                    if ($amount <= 0.005) {
                        continue;
                    }

                    $this->payments->recordPayment(
                        $enrollment->load(['programPackage.program', 'privatePackage']),
                        round($amount, 2) >= round($totalBill, 2) ? 'Lunas' : 'DP',
                        $amount,
                        $validated['payment_method'],
                        $validated['payment_date'],
                        $proofPath,
                        $invoiceNo,
                    );
                }

                $first = $created[0][0];

                return $first;
            });
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($proofPath);
            throw $e;
        }

        session()->forget(self::SESSION_KEY . $candidateStudent->id);
        $draftRow?->delete();

        return redirect()
            ->route('admin.calon-siswa.convert.step3', $enrollment)
            ->with('success', 'Siswa berhasil didaftarkan di 2 program dengan satu pembayaran.');
    }

    /* =====================================================================
     |  STEP 2: simpan tagihan (skema, diskon, jatuh tempo) dan terbitkan invoice tagihan.
     |  Belum ada siswa/enrollment/pembayaran: semuanya disimpan di draf (tabel convert_drafts).
     * ===================================================================== */
    public function savePlan(Request $request, CandidateStudent $candidateStudent)
    {
        abort_if($candidateStudent->student()->exists(), 404, 'Calon siswa ini sudah menjadi siswa.');

        $selection = $this->selectionDraft($candidateStudent);

        if (! $selection) {
            return redirect()
                ->route('admin.calon-siswa.convert', $candidateStudent)
                ->with('error', 'Lengkapi data diri dan program dulu.');
        }

        $validated = $request->validate([
            'payment_scheme' => 'nullable|in:Lunas,Termin',
            'discount'       => 'nullable|numeric|min:0',
            'notes'          => 'nullable|string|max:1000',
        ] + RegistrationFormService::manualRules('form_manual'));

        [$isPrivate, $package] = $this->resolveSelection($selection, $candidateStudent);

        $plan  = $this->resolvePlan($validated, $isPrivate, $package, $this->homeVisitFee($selection, $isPrivate, $package), $this->secondPackage($selection));
        $issue = $request->boolean('issue');

        // Invoice tagihan wajib punya jatuh tempo di setiap baris supaya bisa ditagihkan
        if ($issue) {
            $required = [];

            if ($plan['registrationFee'] > 0) {
                $required[] = 'dp_pendaftaran_tanggal';
            }

            if ($plan['activityFee'] > 0) {
                $required[] = 'dp_aktivitas_tanggal';
            }

            // Home Visit (kelas private baru) ikut ditagihkan bersama pendaftaran dan aktivitas
            if ($isPrivate && ! empty($selection['home_visit']) && empty($selection['join_class_id'])) {
                $required[] = 'dp_home_visit_tanggal';
            }

            $required[] = 'termin1_lunas_tanggal';

            if ($plan['scheme'] === 'Termin') {
                for ($n = 2; $n <= $plan['terminCount']; $n++) {
                    $required[] = "termin{$n}_tanggal";
                }
            }

            $missing = array_filter($required, fn ($key) => empty($plan['formManual'][$key]));

            if ($missing !== []) {
                throw ValidationException::withMessages([
                    'form_manual' => 'Isi semua tanggal jatuh tempo dulu sebelum menerbitkan invoice.',
                ]);
            }
        }

        $row = ConvertDraft::firstOrNew(['candidate_student_id' => $candidateStudent->id]);

        $row->selection      = $selection;
        $row->payment_scheme = $plan['scheme'];
        $row->discount       = $plan['discount'];
        $row->notes          = filled($validated['notes'] ?? null) ? trim($validated['notes']) : null;
        $row->form_manual    = $plan['formManual'] ?: null;

        if ($issue) {
            $row->invoice_number    = $row->invoice_number ?: $this->newDraftInvoiceNumber();
            $row->invoice_issued_at = $row->invoice_issued_at ?: now();
        }

        $row->save();

        return redirect()
            ->route('admin.calon-siswa.convert.step2', $candidateStudent)
            ->with('success', $issue
                ? 'Invoice tagihan ' . $row->invoice_number . ' sudah diterbitkan. Klik "Lihat Invoice" untuk membuka file-nya.'
                : 'Tagihan tersimpan. Admin bisa melanjutkan nanti dan tetap bisa mengeditnya.');
    }

    /** PDF invoice tagihan (sebelum ada pembayaran), selalu mengikuti isi draf terbaru. */
    public function invoice(CandidateStudent $candidateStudent)
    {
        abort_if($candidateStudent->student()->exists(), 404, 'Calon siswa ini sudah menjadi siswa, gunakan invoice dari pembayaran.');

        $row = $this->draftRow($candidateStudent);

        abort_unless($row && $row->invoice_issued_at, 404, 'Invoice tagihan belum diterbitkan.');

        return response($this->invoices->generateForDraft($row, $candidateStudent), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $row->invoice_number . '.pdf"',
        ]);
    }

    /* =====================================================================
     |  STEP 3: Download invoice & formulir perjanjian
     * ===================================================================== */
    public function step3(ClassEnrollment $enrollment)
    {
        $enrollment->load(['student.candidateStudent', 'class', 'privatePackage']);
        $student = $enrollment->student;

        return view('admin.calon-siswa.convert', compact('enrollment', 'student'))->with('step', 3);
    }

    /* =====================================================================
     |  Masukkan siswa "Waiting Class" ke kelas (tidak berubah)
     * ===================================================================== */
    public function assignClass(Request $request, ClassEnrollment $enrollment)
    {
        abort_if($enrollment->status !== 'Waiting Class', 404, 'Enrollment ini tidak sedang menunggu kelas.');

        $validated = $request->validate([
            'class_id' => 'required|exists:classes,id',
        ]);

        // pastikan kelas yang dipilih sesuai program_package & level enrollment ini
        $classBelongsToPackage = ClassModel::where('id', $validated['class_id'])
            ->where('program_package_id', $enrollment->program_package_id)
            ->when($enrollment->student?->current_level_id, fn ($q, $levelId) => $q->where('level_id', $levelId))
            ->exists();

        abort_unless($classBelongsToPackage, 422, 'Kelas tidak sesuai dengan paket program siswa ini.');

        DB::transaction(function () use ($validated, $enrollment) {
            $kelas = ClassModel::lockForUpdate()->findOrFail($validated['class_id']);
            $this->capacity->assertHasAvailableSlot($kelas);

            $enrollment->update([
                'class_id' => $validated['class_id'],
                'status'   => 'Active',
            ]);
        });

        return redirect()
            ->back()
            ->with('success', 'Siswa berhasil dimasukkan ke kelas.');
    }

    /* =====================================================================
     |  Helper
     * ===================================================================== */

    private function draftRow(CandidateStudent $candidateStudent): ?ConvertDraft
    {
        return ConvertDraft::where('candidate_student_id', $candidateStudent->id)->first();
    }

    /**
     * Pilihan step 1: dari session, atau dari database kalau sesi sudah habis
     * (admin keluar lalu kembali ke step 2 di lain waktu).
     */
    private function selectionDraft(CandidateStudent $candidateStudent): ?array
    {
        $key = self::SESSION_KEY . $candidateStudent->id;

        $selection = session($key);

        if ($selection) {
            return $selection;
        }

        $selection = $this->draftRow($candidateStudent)?->selection;

        if ($selection) {
            session([$key => $selection]);

            return $selection;
        }

        return null;
    }

    private function newDraftInvoiceNumber(): string
    {
        do {
            $number = $this->payments->generateInvoiceNumber();
        } while (ConvertDraft::where('invoice_number', $number)->exists());

        return $number;
    }

    /**
     * Skema, diskon, total tagihan, jumlah termin, dan tanggal jatuh tempo untuk satu draf.
     * Dipakai simpan tagihan dan submit DP supaya aturannya selalu sama.
     *
     * @return array{scheme:string, registrationFee:float, activityFee:float, discount:float, totalBill:float, terminCount:int, formManual:array}
     */
    private function secondPackage(?array $selection): ?ProgramPackage
    {
        return ! empty($selection['program_package_id_2'])
            ? ProgramPackage::find($selection['program_package_id_2'])
            : null;
    }

    private function resolvePlan(array $validated, bool $isPrivate, $package, float $homeVisitFee = 0.0, $second = null): array
    {
        $canInstallment = $this->payments->allowsInstallment($isPrivate, $package);

        // Termin hanya berlaku kalau paket boleh dicicil DAN punya jumlah termin.
        // Selain itu otomatis Lunas (private, HSK 4 ke atas, dll).
        $scheme = ($canInstallment
            && ! $isPrivate
            && $package->supportsInstallment()
            && (! $second || $second->supportsInstallment())
            && ($validated['payment_scheme'] ?? 'Lunas') === 'Termin')
            ? 'Termin'
            : 'Lunas';

        $registrationFee = (float) Setting::get('registration_fee', 0);
        $activityFee     = (float) Setting::get('activity_fee', 0);
        $discount        = round((float) ($validated['discount'] ?? 0), 2);
        $lesTotal        = $scheme === 'Termin'
            ? $package->totalFor('Termin')
            : (float) $this->payments->packageTotalFor($package, $isPrivate);

        if ($second) {
            $lesTotal += $scheme === 'Termin'
                ? $second->totalFor('Termin')
                : (float) $this->payments->packageTotalFor($second, false);
        }

        $baseTotal       = $lesTotal + $registrationFee + $activityFee + $homeVisitFee;

        // Program gratis (total Rp 0): diskon kosong/0 boleh, diskon > 0 tidak masuk akal
        if ($discount > 0 && $discount >= $baseTotal) {
            throw ValidationException::withMessages([
                'discount' => $baseTotal <= 0
                    ? 'Program ini gratis (total tagihan Rp0), tidak perlu diskon.'
                    : 'Diskon harus lebih kecil dari total tagihan (Rp' . number_format($baseTotal, 0, ',', '.') . ').',
            ]);
        }

        // Jumlah termin dikunci mengikuti paket (diatur di halaman Program & Level), bukan input admin.
        $terminCount = $scheme === 'Termin'
            ? min(
                max((int) ($package->installmentTermCount() ?? 3), PaymentInstallmentService::TERMIN_MIN),
                PaymentInstallmentService::TERMIN_MAX
            )
            : 3;

        // Tanggal jatuh tempo; kosong = otomatis. Tanggal termin di atas jumlah termin dibuang
        // (skema Lunas hanya menyisakan kolom pertama).
        $formManual = RegistrationFormService::cleanManual(
            $validated['form_manual'] ?? [],
            $scheme === 'Termin' ? $terminCount : 1,
        );

        return [
            'scheme'          => $scheme,
            'registrationFee' => $registrationFee,
            'activityFee'     => $activityFee,
            'discount'        => $discount,
            'totalBill'       => $baseTotal - $discount,
            'terminCount'     => $terminCount,
            'formManual'      => $formManual,
        ];
    }

    /**
     * Biaya Home Visit kelas private baru: jumlah pertemuan paket x tarif per pertemuan (0 kalau bukan Home Visit
     * atau siswa hanya bergabung ke kelas private yang sudah ada).
     */
    private function homeVisitFee(array $selection, bool $isPrivate, $package): float
    {
        if (! $isPrivate || empty($selection['home_visit']) || ! empty($selection['join_class_id'])) {
            return 0.0;
        }

        return (float) ((int) ($package->total_meetings ?? 0) * ExtraFeeService::FEE_HOME_VISIT);
    }

    /**
     * Validasi pilihan paket/level/kelas. Dipakai di step 1 dan step 2.
     *
     * @return array [$isPrivate, $package, $level, $levelId]
     */
    /** Program kedua: satu kelompok gabungan dengan program pertama, kelas berbeda dan sesuai paketnya. */
    private function validateSecondProgram(array &$validated, $package, $levelId, bool $isPrivate): void
    {
        if ($isPrivate || empty($validated['program_package_id_2'])) {
            unset($validated['program_package_id_2'], $validated['class_id_2']);

            return;
        }

        $second = ProgramPackage::findOrFail($validated['program_package_id_2']);

        if (blank($package->gabungan_kelompok) || $package->gabungan_kelompok !== $second->gabungan_kelompok) {
            throw ValidationException::withMessages([
                'program_package_id_2' => 'Program kedua harus satu kelompok gabungan dengan program pertama.',
            ]);
        }

        if (! empty($validated['class_id_2'])) {
            if (! empty($validated['class_id']) && (int) $validated['class_id'] === (int) $validated['class_id_2']) {
                throw ValidationException::withMessages(['class_id_2' => 'Kelas kedua harus berbeda dari kelas pertama.']);
            }

            $matches = ClassModel::where('id', $validated['class_id_2'])
                ->where('program_package_id', $second->id)
                ->when($second->level_id ?: $levelId, fn ($q, $id) => $q->where('level_id', $id))
                ->exists();

            if (! $matches) {
                throw ValidationException::withMessages(['class_id_2' => 'Kelas kedua tidak sesuai dengan paket program kedua.']);
            }
        }
    }

    private function resolveSelection(array $data, CandidateStudent $candidateStudent): array
    {
        $isPrivate = $data['package_type'] === 'private';

        $package = $isPrivate
            ? PrivatePackage::findOrFail($data['private_package_id'])
            : ProgramPackage::findOrFail($data['program_package_id']);

        $level = null;
        $levelId = null;

        if (! $isPrivate) {
            $level = ProgramLevel::findOrFail($data['level_id']);

            if ((int) $level->program_id !== (int) $candidateStudent->program_id) {
                throw ValidationException::withMessages([
                    'level_id' => 'Level tidak sesuai dengan program calon siswa ini.',
                ]);
            }

            $levelId = $package->level_id ?: $level->id;

            if (! empty($data['class_id'])) {
                $classMatches = ClassModel::where('id', $data['class_id'])
                    ->where('program_package_id', $data['program_package_id'])
                    ->where('level_id', $levelId)
                    ->exists();

                if (! $classMatches) {
                    throw ValidationException::withMessages([
                        'class_id' => 'Kelas yang dipilih tidak sesuai dengan paket/level yang dipilih.',
                    ]);
                }
            }
        }

        return [$isPrivate, $package, $level, $levelId];
    }

    /**
     * Buat kelas private baru (tanpa guru) lengkap dengan jadwal mingguan dan pertemuan bertanggal.
     * Melempar ValidationException kalau jadwal/ruangan bentrok. Panggil di dalam transaksi.
     */
    private function createPrivateClass(array $data, PrivatePackage $privatePackage, CandidateStudent $candidateStudent): ClassModel
    {
        $shared = ($privatePackage->max_students ?? 1) > 1;

        $kelas = new ClassModel();
        $kelas->forceFill([
            'program_package_id' => null,
            'private_package_id' => $privatePackage->id,
            'level_id'           => null,
            'teacher_id'         => null,
            'class_name'         => $shared
                ? $privatePackage->package_name . ' - ' . Carbon::parse($data['start_date'])->format('d M Y')
                : 'Private - ' . $candidateStudent->name,
            'delivery_mode'      => $data['delivery_mode'],
            'start_date'         => $data['start_date'],
            'end_date'           => $data['end_date'] ?? null,
            'capacity'           => $privatePackage->max_students ?? 1,
            'status'             => 'Open',
        ])->save();

        $this->classes->createSchedules($kelas, $data['schedules'], $data['start_date']);
        $this->sessions->generateForNewClass(
            $kelas->refresh(),
            (int) $privatePackage->total_meetings,
            ! empty($data['home_visit'])
        );

        return $kelas;
    }

    /** Uji coba pembuatan kelas private: semua perubahan database dibatalkan, hanya error bentrok yang tersisa. */
    private function assertPrivateClassBuildable(array $data, PrivatePackage $privatePackage, CandidateStudent $candidateStudent): void
    {
        DB::beginTransaction();

        try {
            $this->createPrivateClass($data, $privatePackage, $candidateStudent);
        } finally {
            DB::rollBack();
        }
    }

    /**
     * Ajukan kelas private baru ke guru sesuai pilihan admin di step 1:
     * selected (guru yang dicentang), matching (semua guru yang cocok), all (semua guru aktif),
     * atau none (jangan ajukan dulu). Tanpa pilihan, dipakai "matching".
     */
    private function offerPrivateClass(ClassModel $kelas, array $draft = []): string
    {
        $mode = $draft['offer_mode'] ?? 'matching';

        if ($mode === 'none') {
            return 'Kelas belum diajukan ke guru. Ajukan lewat halaman Edit kelas.';
        }

        try {
            $names = $this->offers->offer($kelas, $mode, $draft['offer_teacher_ids'] ?? []);
        } catch (ValidationException $e) {
            // mis. belum ada guru yang cocok / semua sudah diajukan
            return 'Kelas dibuat, tapi belum diajukan ke guru: '
                . collect($e->errors())->flatten()->first()
                . ' Ajukan lewat halaman Edit kelas.';
        } catch (\Throwable $e) {
            report($e);

            return 'Kelas dibuat, tapi belum bisa diajukan ke guru. Ajukan lewat halaman Edit kelas.';
        }

        $list = $names->take(5)->implode(', ') . ($names->count() > 5 ? ', ...' : '');

        return "Kelas diajukan ke {$names->count()} guru: {$list}.";
    }

    /** Kelas private yang dipilih harus sesuai paket, masih menerima murid, dan masih ada slot. */
    private function assertJoinable(ClassModel $kelas, int $privatePackageId): void
    {
        if ((int) $kelas->private_package_id !== $privatePackageId) {
            throw ValidationException::withMessages([
                'join_class_id' => 'Kelas yang dipilih bukan untuk paket private ini.',
            ]);
        }

        if (! in_array($kelas->status, ['Open', 'Running'], true)) {
            throw ValidationException::withMessages([
                'join_class_id' => 'Kelas ini sudah tidak menerima murid baru.',
            ]);
        }

        $this->capacity->assertHasAvailableSlot($kelas);
    }

    /**
     * Progres pertemuan kelas: jumlah pertemuan yang benar-benar terlaksana (jurnal berstatus Conducted,
     * dihitung sama dengan halaman Kelas), total pertemuan paket, dan tanggal pertemuan terakhir.
     *
     * @param  iterable<ClassModel>  $classes
     * @return array<int, array{done:int,total:int,next:int,last_date:?string}>
     */
    private function meetingProgressMap(iterable $classes): array
    {
        $ids = collect($classes)->pluck('id')->unique()->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $journals = TeachingJournal::query()
            ->whereIn('class_id', $ids)
            ->where('class_status', 'Conducted')
            ->selectRaw('class_id, COUNT(DISTINCT COALESCE(class_session_id, id)) AS done, MAX(session_date) AS last_date')
            ->groupBy('class_id')
            ->get()
            ->keyBy('class_id');

        $models = ClassModel::with(['programPackage:id,total_meetings', 'privatePackage:id,total_meetings'])
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $result = [];

        foreach ($ids as $id) {
            $done = (int) ($journals[$id]->done ?? 0);
            $kelas = $models[$id] ?? null;

            $result[$id] = [
                'done'      => $done,
                'total'     => (int) ($kelas?->privatePackage?->total_meetings ?? $kelas?->programPackage?->total_meetings ?? 0),
                'next'      => $done + 1,
                'last_date' => isset($journals[$id]) && $journals[$id]->last_date
                    ? Carbon::parse($journals[$id]->last_date)->format('d/m/Y')
                    : null,
            ];
        }

        return $result;
    }

    private function meetingProgress(ClassModel $kelas): array
    {
        return $this->meetingProgressMap([$kelas])[$kelas->id];
    }

    /** Catatan otomatis untuk siswa yang masuk ke kelas yang sudah berjalan (null kalau belum ada pertemuan). */
    private function midClassNote(?ClassModel $kelas, ?array $progress): ?string
    {
        if (! $kelas || ! $progress || $progress['done'] < 1) {
            return null;
        }

        $dari = $progress['total'] > 0 ? " dari {$progress['total']}" : '';

        return "Daftar di tengah kelas: kelas sudah berjalan {$progress['done']}{$dari} pertemuan, "
            . "siswa mulai dari pertemuan ke-{$progress['next']}.";
    }

    private function sortPackagesByCategoryAndLevel($packages)
    {
        $categoryOrder = [
            // Daily Activity
            'Maochong' => 1,
            'Jianer'   => 2,
            'Hudie'    => 3,
            'Feixiang' => 4,
            // HSK
            'HSK Class'       => 1,
            'HSK Preparation' => 2,
        ];

        return $packages->sort(function ($a, $b) use ($categoryOrder) {
            $rankA = $categoryOrder[$a->category_name] ?? 99;
            $rankB = $categoryOrder[$b->category_name] ?? 99;

            if ($rankA !== $rankB) {
                return $rankA <=> $rankB;
            }

            return strnatcmp($a->level_name ?? '', $b->level_name ?? '')
                ?: strcmp($a->package_name, $b->package_name);
        })->values();
    }

    private function programAllowsInstallment(ProgramLevel $level): bool
    {
        if (! str_starts_with($level->level_name, 'HSK ')) {
            return true;
        }

        $levelNumber = (int) trim(substr($level->level_name, 4));

        return $levelNumber >= 3;
    }

    private function recommendCategoryByAge(int $age): ?string
    {
        return match (true) {
            $age >= 3 && $age <= 6   => 'Maochong',
            $age >= 7 && $age <= 9   => 'Jianer',
            $age >= 10 && $age <= 14 => 'Hudie',
            $age >= 15               => 'Feixiang',
            default                  => null,
        };
    }

    private function generateUsername(string $phone): string
    {
        $base = preg_replace('/\D/', '', $phone);
        $username = $base;
        $suffix = 1;

        while (User::where('username', $username)->exists()) {
            $username = $base . $suffix;
            $suffix++;
        }

        return $username;
    }
}