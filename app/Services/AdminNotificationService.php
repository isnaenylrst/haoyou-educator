<?php

namespace App\Services;

use App\Models\CandidateStudent;
use App\Models\ClassEnrollment;
use App\Models\ClassModel;
use App\Models\ClassSession;
use App\Models\EnrollmentFollowUp;
use App\Models\Payment;
use App\Models\ProgressReport;
use App\Models\Student;
use App\Models\Submission;
use App\Models\TrainingMaterial;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * Notifikasi Admin (turunan, tanpa tabel).
 *
 * Semua notifikasi dihitung dari kondisi data saat ini, sama seperti
 * TeacherNotificationService. Notifikasi hilang sendiri begitu kondisinya
 * terpenuhi (jurnal terisi, pembayaran dilakukan, status follow up diisi, dst).
 *
 * ATURAN PRIORITAS
 *  3 Mendesak       : berhubungan langsung dengan siswa lanjut / uang masuk, atau sudah lewat batas waktu.
 *                     Kalau tidak ditindak, siswa atau pembayaran bisa hilang.
 *  2 Perlu tindakan : ada tenggat dekat yang harus dikerjakan admin hari ini / besok.
 *  1 Info           : tidak ada tindakan wajib (ucapan, pengumuman).
 */
class AdminNotificationService
{
    public const CACHE_KEY = 'admin_notif_summary';

    public const SECTIONS = [
        'calon'      => 'Calon Siswa',
        'siswa'      => 'Siswa',
        'kelas'      => 'Kelas',
        'jurnal'     => 'Jurnal Mengajar',
        'pembayaran' => 'Pembayaran',
        'progress'   => 'Progress Report',
        'pengajuan'  => 'Pengajuan Biaya',
        'sop'        => 'SOP',
    ];

    /** Tujuan klik default per section (halaman daftar). Notifikasi tertentu mengarah lebih spesifik, lihat to(). */
    public const ROUTES = [
        'calon'      => 'admin.calon-siswa.index',
        'siswa'      => 'admin.siswa',
        'kelas'      => 'admin.kelas',
        'jurnal'     => 'admin.jurnal-mengajar',
        'pembayaran' => 'admin.pembayaran',
        'progress'   => 'admin.progress-report',
        'pengajuan'  => 'admin.pengajuan.index',
        'sop'        => 'admin.training.index',
    ];

    public const ACTIVE_ENROLLMENT         = ['Active', 'Waiting Class'];
    public const JOURNAL_GRACE_MINUTES     = 30;   // jurnal dianggap telat setelah kelas selesai + 30 menit
    public const JOURNAL_LOOKBACK_DAYS     = 14;   // sesi lebih lama dari ini tidak ditampilkan
    public const FOLLOW_UP_ESCALATE_DAYS   = 7;    // follow up dianggap mendesak jika menggantung lebih dari ini
    public const FOLLOW_UP_UNDECIDED       = ['Sudah Dihubungi', 'Pikir-pikir'];   // siswa belum memutuskan (selain belum pernah dihubungi)
    public const FOLLOW_UP_CONTINUE        = ['Tertarik Lanjut', 'Akan Bayar'];    // siswa memilih lanjut
    public const SUBMISSION_ESCALATE_DAYS  = 3;    // pengajuan menunggu verifikasi lebih dari ini = mendesak
    public const PAYMENT_REMIND_DAYS_BEFORE = 2;   // penagihan mulai H-2 jatuh tempo
    public const LEAVE_END_REMIND_DAYS     = 7;     // masa cuti siswa berakhir: ingatkan mulai H-7
    public const CLASS_ENDED_FOLLOW_UP_DAYS = 7;   // follow up setelah kelas selesai tampil H+1 s/d H+7
    // Jadwal follow up calon siswa: ['d', n] = H+n hari, ['m', n] = H+n bulan.
    // Dihitung dari tanggal daftar (belum konsultasi) atau tanggal konsultasi (sudah konsultasi).
    public const CANDIDATE_BEFORE_CONSULT  = [['d', 1], ['d', 7], ['m', 1]];
    public const CANDIDATE_AFTER_CONSULT   = [['d', 1], ['d', 3], ['d', 7], ['m', 1]];
    public const CANDIDATE_HOT             = [['m', 1]];   // lead Hot: hanya H+1 bulan, ditambah notifikasi kelas buka
    public const CANDIDATE_LOOKBACK_DAYS   = 14;           // tahap yang terlewat lebih dari ini dianggap basi
    public const SOP_VISIBLE_DAYS          = 7;    // tanpa tabel tidak ada status "sudah dibaca", jadi SOP tampil N hari
    public const INCLUDE_MID_CYCLE_REPORTS = true; // false = hanya progress report di akhir kelas

    private const BUILDERS = [
        'candidateFollowUps',
        'hotClassOpening',
        'birthdays',
        'followUps',
        'needDirectClass',
        'classEndedFollowUps',
        'leaveEndingFollowUps',
        'classesEnding',
        'missingJournals',
        'payments',
        'missingProgressReports',
        'submissions',
        'newSops',
    ];

    /** Cache per-request untuk pendingClassEndFollowUps() (dipakai dua builder). */
    private ?Collection $classEndMemo = null;
    private ?Collection $leaveEndMemo = null;

    /** Semua notifikasi, urut: paling mendesak dulu, lalu terbaru. */
    public function all(): Collection
    {
        $this->classEndMemo = null;
        $this->leaveEndMemo = null;

        return collect(self::BUILDERS)
            // satu section error tidak boleh mematikan seluruh halaman/bell
            ->flatMap(fn ($method) => rescue(fn () => $this->{$method}(), collect()))
            ->sortBy([['priority', 'desc'], ['date', 'desc']])
            ->values();
    }

    /** Ringkasan untuk icon bell: total, jumlah per section, dan 5 notifikasi teratas. */
    public function summary(?Collection $all = null): array
    {
        $all ??= $this->all();

        return [
            'total'  => $all->count(),
            'counts' => $all->countBy('section')->all(),
            'urgent' => $all->where('priority', 3)->countBy('section')->all(),
            'action' => $all->where('priority', 2)->countBy('section')->all(),   // perlu tindakan
            'info'   => $all->where('priority', 1)->countBy('section')->all(),   // info
            // tanggal disimpan sebagai string: objek Carbon tidak aman untuk di-cache
            'top'    => $all->take(5)
                ->map(fn ($n) => ['date' => $n['date']->toIso8601String()] + $n)
                ->values()->all(),
        ];
    }

    /* ======================================================================
     |  CALON SISWA
     * ====================================================================== */

    /**
     * Follow up calon siswa (yang belum jadi siswa) mengikuti jadwal tahap:
     *  - belum konsultasi : H+1, H+7, H+1 bulan sejak daftar
     *  - sudah konsultasi : H+1, H+3, H+7, H+1 bulan sejak tanggal konsultasi
     *  - lead Hot         : H+1 bulan (+ notifikasi kelas buka, lihat hotClassOpening)
     * Yang tampil adalah tahap terakhir yang sudah tercapai. Hilang saat admin mencatat follow up
     * pada atau setelah tanggal tahap itu, dan otomatis hilang CANDIDATE_LOOKBACK_DAYS hari setelah tahap lewat.
     */
    protected function candidateFollowUps(): Collection
    {
        $cut = today()->subMonth()->subDays(self::CANDIDATE_LOOKBACK_DAYS + 1);

        return CandidateStudent::query()
            ->with('latestFollowUp')
            ->whereDoesntHave('student')
            ->where(fn ($q) => $q->where('created_at', '>=', $cut)->orWhere('consultation_date', '>=', $cut))
            ->get()
            ->map(function ($c) {
                $consulted = $c->consultation_status === 'Completed' && $c->consultation_date;
                $anchor    = ($consulted ? $c->consultation_date : $c->created_at)?->copy()->startOfDay();

                if (! $anchor) {
                    return null;
                }

                $steps = $c->lead_status === 'Hot'
                    ? self::CANDIDATE_HOT
                    : ($consulted ? self::CANDIDATE_AFTER_CONSULT : self::CANDIDATE_BEFORE_CONSULT);

                $reached = collect($steps)
                    ->map(fn ($m) => ['label' => $this->milestoneLabel($m), 'date' => $this->milestoneDate($anchor, $m)])
                    ->filter(fn ($x) => $x['date']->lte(today()))
                    ->last();

                if (! $reached || $reached['date']->lt(today()->subDays(self::CANDIDATE_LOOKBACK_DAYS))) {
                    return null;
                }

                $last = $c->latestFollowUp?->followup_date ? Carbon::parse($c->latestFollowUp->followup_date)->startOfDay() : null;

                if ($last && $last->gte($reached['date'])) {
                    return null;   // sudah di-follow up untuk tahap ini
                }

                return $this->item(
                    'calon',
                    "Follow up calon siswa ({$reached['label']})",
                    "{$c->name} — " . ($consulted ? 'sudah konsultasi' : 'belum konsultasi')
                        . ", lead {$c->lead_status}. Follow up terakhir: "
                        . ($last ? $last->translatedFormat('d M Y') : 'belum pernah') . '.',
                    $c->lead_status === 'Hot' ? 3 : 2,
                    $reached['date'],
                    $this->filtered('calon', ['search' => $c->name])
                );
            })
            ->filter()
            ->values();
    }

    /**
     * Ada kelas reguler berstatus Open (belum dibuka) yang programnya diminati calon siswa Hot:
     * admin perlu menawarkan. Satu notifikasi per kelas. Hilang saat kelas dibuka (status bukan Open lagi) atau penuh.
     */
    protected function hotClassOpening(): Collection
    {
        $hot = CandidateStudent::query()
            ->where('lead_status', 'Hot')
            ->whereNotNull('program_id')
            ->whereDoesntHave('student')
            ->get(['id', 'name', 'program_id']);

        if ($hot->isEmpty()) {
            return collect();
        }

        return ClassModel::query()
            ->with(['programPackage', 'level'])
            ->where('status', 'Open')   // Open = kelas sudah dibuat tapi belum dibuka/dimulai
            ->whereNull('private_package_id')
            ->whereHas('programPackage', fn ($q) => $q->whereIn('program_id', $hot->pluck('program_id')->unique()))
            ->get()
            ->reject(fn ($c) => $c->isFull())
            ->map(function ($c) use ($hot) {
                $names = $hot->where('program_id', $c->programPackage?->program_id)->pluck('name')->values();

                if ($names->isEmpty()) {
                    return null;
                }

                $shown = $names->take(3)->implode(', ') . ($names->count() > 3 ? ' dan ' . ($names->count() - 3) . ' lainnya' : '');

                return $this->item(
                    'calon',
                    'Kelas akan dibuka: tawarkan ke calon siswa Hot',
                    $this->className($c) . " (sisa {$c->seatsLeft()} kursi). Calon Hot yang berminat: {$shown}.",
                    3,
                    $c->start_date ?? $c->created_at ?? now(),
                    // ke Calon Siswa: lead Hot yang berminat di program kelas ini (yang perlu ditawari)
                    $this->filtered('calon', [
                        'lead_status' => 'Hot',
                        'program_id'  => $c->programPackage?->program_id,
                    ])
                );
            })
            ->filter()
            ->values();
    }

    /* ======================================================================
     |  SISWA
     * ====================================================================== */

    /** Reminder ulang tahun murid: H-1, Hari H, H+1. */
    protected function birthdays(): Collection
    {
        // offset: tanggal ulang tahun = hari ini + offset
        $offsets = collect([1, 0, -1])
            ->mapWithKeys(fn ($o) => [today()->addDays($o)->format('m-d') => $o]);

        $driver = \Illuminate\Support\Facades\DB::connection()->getDriverName();
        $dateFormattedSql = $driver === 'sqlite'
            ? "strftime('%m-%d', birth_date) IN (?, ?, ?)"
            : "DATE_FORMAT(birth_date, '%m-%d') IN (?, ?, ?)";

        return Student::query()
            ->with('candidateStudent')
            ->whereHas('activeEnrollment')
            ->whereHas('candidateStudent', fn ($q) => $q->whereRaw(
                $dateFormattedSql,
                $offsets->keys()->all()
            ))
            ->get()
            ->map(function ($s) use ($offsets) {
                $birth  = Carbon::parse($s->candidateStudent->birth_date);
                $offset = $offsets[$birth->format('m-d')];
                $target = today()->addDays($offset);

                $when  = [1 => 'besok', 0 => 'hari ini', -1 => 'kemarin'][$offset];
                $label = [1 => 'H-1', 0 => 'Hari H', -1 => 'H+1'][$offset];
                $age   = $target->year - $birth->year;

                return $this->item(
                    'siswa',
                    "Ulang tahun murid ({$label})",
                    "{$s->name} berulang tahun {$when} (menjadi {$age} tahun).",
                    $offset === 0 ? 2 : 1,
                    $target,
                    $this->filtered('siswa', ['search' => $s->name])
                );
            });
    }

    /**
     * Follow up siswa yang belum memutuskan lanjut.
     * Muncul sejak progress report terbit, selama belum ada follow up (di halaman Siswa) setelah tanggal terbit,
     * atau follow up terakhirnya masih Sudah Dihubungi / Pikir-pikir. Hilang saat status sudah memutuskan
     * (Tertarik Lanjut / Akan Bayar / Tidak Lanjut). Satu notifikasi per siswa (report terbaru).
     */
    protected function followUps(): Collection
    {
        $reports = ProgressReport::query()
            ->approved()
            ->with('student')
            ->whereNotNull('published_at')
            ->orderByDesc('published_at')
            ->get()
            ->unique('student_id');

        // siswa yang kelasnya baru selesai sudah punya notifikasi sendiri (lebih mendesak), jangan dobel
        $covered = rescue(
            fn () => $this->pendingClassEndFollowUps()->keys()->merge($this->pendingLeaveEnd()->keys()),
            collect()
        );
        $reports = $reports->reject(fn ($r) => $covered->contains($r->student_id))->values();

        $latest = $this->latestFollowUpByStudent($reports->pluck('student_id')->unique()->values());

        return $reports
            ->map(function ($r) use ($latest) {
                $fu = $latest[$r->student_id] ?? null;

                // follow up yang dicatat sebelum report terbit tidak dihitung
                if ($fu && $fu->followed_up_at->lt($r->published_at->copy()->startOfDay())) {
                    $fu = null;
                }

                if ($fu && ! in_array($fu->status, self::FOLLOW_UP_UNDECIDED, true)) {
                    return null;
                }

                $days = (int) $r->published_at->copy()->startOfDay()->diffInDays(today(), true);

                return $this->item(
                    'siswa',
                    'Follow up lanjut program',
                    "Tanyakan kelanjutan {$r->student?->name}. Status follow up: " . ($fu?->status ?? 'Belum')
                        . " (progress report terbit {$days} hari lalu).",
                    $days >= self::FOLLOW_UP_ESCALATE_DAYS ? 3 : 2,
                    $r->published_at,
                    $this->filtered('siswa', ['search' => $r->student?->name])
                );
            })
            ->filter()
            ->values();
    }

    /**
     * Siswa yang follow up terakhirnya Tertarik Lanjut / Akan Bayar tapi belum punya enrollment baru:
     * admin perlu direct kelas. Hilang begitu ada enrollment baru (Active / Waiting Class) setelah follow up itu,
     * atau saat follow up terbarunya berubah (mis. Tidak Lanjut).
     */
    protected function needDirectClass(): Collection
    {
        // follow up terbaru tiap siswa (lintas enrollment)
        $latest = EnrollmentFollowUp::query()
            ->with('enrollment.student')
            ->whereHas('enrollment')
            ->orderByDesc('id')
            ->get()
            ->unique(fn ($f) => $f->enrollment->student_id);

        $continuing = $latest
            ->filter(fn ($f) => in_array($f->status, self::FOLLOW_UP_CONTINUE, true))
            ->values();

        if ($continuing->isEmpty()) {
            return collect();
        }

        $latestEnrollment = ClassEnrollment::query()
            ->whereIn('student_id', $continuing->map(fn ($f) => $f->enrollment->student_id)->values())
            ->whereIn('status', self::ACTIVE_ENROLLMENT)
            ->selectRaw('student_id, MAX(id) as max_id')
            ->groupBy('student_id')
            ->pluck('max_id', 'student_id');

        return $continuing
            ->reject(fn ($f) => ($latestEnrollment[$f->enrollment->student_id] ?? 0) > (int) $f->enrollment_id)
            ->map(fn ($f) => $this->item(
                'siswa',
                'Siswa lanjut: direct kelas',
                "{$f->enrollment->student?->name} memilih lanjut. Segera tentukan kelas berikutnya.",
                3,
                $f->followed_up_at ?? $f->created_at ?? now(),
                $this->filtered('siswa', ['search' => $f->enrollment->student?->name])
            ))
            ->values();
    }

    /**
     * Kelas selesai H+1: follow up lanjut program tiap siswa (mendesak).
     * Tampil H+1 sampai H+7 sejak pertemuan terakhir. Hilang saat follow up terbaru siswa sudah memutuskan
     * (Tertarik Lanjut / Akan Bayar / Tidak Lanjut; dua yang pertama lanjut ke "direct kelas"),
     * atau saat siswa sudah punya enrollment baru. Sesudah H+7, notifikasi follow up dari progress report yang melanjutkan.
     */
    protected function classEndedFollowUps(): Collection
    {
        return $this->pendingClassEndFollowUps()
            ->map(function ($x) {
                $e    = $x['enrollment'];
                $end  = $x['end'];
                $days = abs($this->diffFromToday($end));
                $when = $days === 1 ? 'kemarin' : "{$days} hari lalu";

                return $this->item(
                    'siswa',
                    'Follow up lanjut program (kelas selesai)',
                    "{$e->student?->name} — " . $this->className($e->class) . " selesai {$when}. "
                        . 'Tanyakan kelanjutan program. Status follow up: ' . ($x['follow_up']?->status ?? 'Belum') . '.',
                    3,
                    $end->copy()->addDay(),
                    $this->filtered('siswa', ['search' => $e->student?->name])
                );
            })
            ->values();
    }

    /** @return Collection<int, array{enrollment: ClassEnrollment, end: Carbon, follow_up: ?EnrollmentFollowUp}> keyed by student_id */
    protected function pendingClassEndFollowUps(): Collection
    {
        return $this->classEndMemo ??= $this->buildPendingClassEndFollowUps();
    }

    protected function buildPendingClassEndFollowUps(): Collection
    {
        // Kelas yang pertemuan terakhirnya (bukan batal) jatuh H+1 s/d H+7. Kelas yang sudah Closed tetap dihitung.
        $ended = ClassSession::query()
            ->where('kind', 'Regular')
            ->where('status', '!=', 'Cancelled')
            ->selectRaw('class_id, MAX(session_date) as last_date')
            ->groupBy('class_id')
            ->havingRaw('DATE(MAX(session_date)) BETWEEN ? AND ?', [
                today()->subDays(self::CLASS_ENDED_FOLLOW_UP_DAYS)->toDateString(),
                today()->subDay()->toDateString(),
            ])
            ->pluck('last_date', 'class_id');

        if ($ended->isEmpty()) {
            return collect();
        }

        $enrollments = ClassEnrollment::query()
            ->with(['student', 'class.level', 'class.programPackage', 'class.privatePackage'])
            ->whereIn('class_id', $ended->keys())
            ->whereIn('status', ['Active', 'Completed'])
            ->get()
            ->sortByDesc('id')
            ->unique('student_id')
            ->values();

        if ($enrollments->isEmpty()) {
            return collect();
        }

        $studentIds = $enrollments->pluck('student_id')->unique()->values();
        $latestFu   = $this->latestFollowUpByStudent($studentIds);

        // enrollment aktif terbaru tiap siswa: kalau lebih baru dari yang ini, siswa sudah lanjut
        $newest = ClassEnrollment::query()
            ->whereIn('student_id', $studentIds)
            ->whereIn('status', self::ACTIVE_ENROLLMENT)
            ->selectRaw('student_id, MAX(id) as max_id')
            ->groupBy('student_id')
            ->pluck('max_id', 'student_id');

        return $enrollments
            ->filter(function ($e) use ($latestFu, $newest) {
                if (! $e->student || ! $e->class) {
                    return false;
                }
                if (($newest[$e->student_id] ?? 0) > $e->id) {
                    return false;
                }

                $fu = $latestFu[$e->student_id] ?? null;

                return ! $fu || in_array($fu->status, self::FOLLOW_UP_UNDECIDED, true);
            })
            ->mapWithKeys(fn ($e) => [$e->student_id => [
                'enrollment' => $e,
                'end'        => Carbon::parse($ended[$e->class_id])->startOfDay(),
                'follow_up'  => $latestFu[$e->student_id] ?? null,
            ]]);
    }

    /**
     * Masa cuti siswa segera berakhir (mendesak): H-7 sebelum siswa berubah jadi Lulus/expired.
     * Tanggalnya dari EnrollmentExpiryService::windows() (expired_start), sama dengan yang dipakai status siswa.
     * Tampil H-7 sampai hari terakhir lanjut program. Hilang saat siswa sudah punya kelas berjalan/menunggu kelas,
     * atau follow up terbarunya sudah memutuskan (Tertarik Lanjut / Akan Bayar masuk ke "direct kelas"; Tidak Lanjut selesai).
     */
    protected function leaveEndingFollowUps(): Collection
    {
        return $this->pendingLeaveEnd()
            ->map(function ($x) {
                $due = $x['expired_start'];
                $d   = $this->diffFromToday($due);

                return $this->item(
                    'siswa',
                    'Masa cuti segera berakhir',
                    "{$x['student']->name}: masa cuti berakhir " . ($d === 1 ? 'besok' : "{$d} hari lagi")
                        . ' (batas lanjut program ' . $due->copy()->subDay()->translatedFormat('d M Y') . '). '
                        . 'Status follow up: ' . ($x['follow_up']?->status ?? 'Belum') . '.',
                    3,
                    $due,
                    $this->filtered('siswa', ['search' => $x['student']->name])
                );
            })
            ->values();
    }

    /** @return Collection<int, array{student: Student, expired_start: Carbon, follow_up: ?EnrollmentFollowUp}> keyed by student_id */
    protected function pendingLeaveEnd(): Collection
    {
        return $this->leaveEndMemo ??= $this->buildPendingLeaveEnd();
    }

    protected function buildPendingLeaveEnd(): Collection
    {
        $expiry = app(EnrollmentExpiryService::class);

        // Saring kandidat siswa di SQL terlebih dahulu agar tidak memuat ribuan enrollment historis ke Eloquent.
        // Hanya siswa dengan akhir kelas / sesi private terbaru (dalam 2-3 bulan terakhir) yang mungkin
        // memiliki expired_start jatuh dalam jendela H-7 s/d hari ini.
        $todayStr    = today()->toDateString();
        $maxEndStr   = today()->addDays(self::LEAVE_END_REMIND_DAYS)->toDateString();
        $minRegStr   = today()->subMonthsNoOverflow(2)->subDays(2)->toDateString();
        $minPrivStr  = today()->subMonthsNoOverflow(3)->toDateString();

        $recentPrivateClassIds = \Illuminate\Support\Facades\DB::table('class_sessions')
            ->where('kind', 'Regular')
            ->where('session_date', '>=', $minPrivStr)
            ->distinct()
            ->pluck('class_id');

        $candidateStudentIds = \Illuminate\Support\Facades\DB::table('class_enrollments as e')
            ->leftJoin('classes as c', 'c.id', '=', 'e.class_id')
            ->whereNull('e.deleted_at')
            ->where('e.status', '!=', 'Cancelled')
            ->where(function ($q) use ($minRegStr, $maxEndStr, $recentPrivateClassIds) {
                $q->whereBetween('e.last_class_date', [$minRegStr, $maxEndStr])
                    ->orWhereBetween('c.end_date', [$minRegStr, $maxEndStr]);
                if ($recentPrivateClassIds->isNotEmpty()) {
                    $q->orWhere(function ($pq) use ($recentPrivateClassIds) {
                        $pq->whereNotNull('e.private_package_id')
                            ->whereIn('e.class_id', $recentPrivateClassIds);
                    });
                }
            })
            ->whereNotExists(function ($sub) use ($todayStr) {
                $sub->selectRaw('1')
                    ->from('class_enrollments as ae')
                    ->leftJoin('classes as ac', 'ac.id', '=', 'ae.class_id')
                    ->whereColumn('ae.student_id', 'e.student_id')
                    ->whereNull('ae.deleted_at')
                    ->where(function ($w) use ($todayStr) {
                        $w->where('ae.status', 'Waiting Class')
                            ->orWhere(function ($aw) use ($todayStr) {
                                $aw->where('ae.status', 'Active')
                                    ->where(function ($cw) use ($todayStr) {
                                        $cw->whereNull('ae.class_id')
                                            ->orWhere(function ($rw) use ($todayStr) {
                                                $rw->whereIn('ac.status', ['Open', 'Running'])
                                                    ->where(function ($dw) use ($todayStr) {
                                                        $dw->whereNull('ac.end_date')
                                                            ->orWhere('ac.end_date', '>=', $todayStr);
                                                    });
                                            });
                                    });
                            });
                    });
            })
            ->distinct()
            ->pluck('e.student_id');

        if ($candidateStudentIds->isEmpty()) {
            return collect();
        }

        $byStudent = ClassEnrollment::query()
            ->with(['student', 'class'])
            ->whereIn('student_id', $candidateStudentIds)
            ->where('status', '!=', 'Cancelled')
            ->whereHas('student')
            ->get()
            ->groupBy('student_id')
            // siswa yang masih punya kelas berjalan / menunggu kelas tidak sedang cuti (aturan sama dengan StudentStatusService)
            ->reject(fn ($list) => $list->contains(function ($e) {
                if ($e->status === 'Waiting Class') {
                    return true;
                }
                if ($e->status !== 'Active') {
                    return false;
                }

                $class = $e->class;

                return ! $class || (in_array($class->status, ['Open', 'Running'], true)
                    && (! $class->end_date || $class->end_date->gte(today())));
            }));

        $found = $byStudent
            ->map(function ($list) use ($expiry) {
                // enrollment dengan expired paling akhir yang menentukan (sama dengan StudentStatusService)
                $pick = $list
                    ->map(fn ($e) => ['e' => $e, 'w' => $expiry->windows($e)])
                    ->filter(fn ($x) => $x['w'])
                    ->sortByDesc(fn ($x) => $x['w']['expired_start']->timestamp)
                    ->first();

                if (! $pick) {
                    return null;
                }

                $due = $pick['w']['expired_start'];

                return today()->gte($due->copy()->subDays(self::LEAVE_END_REMIND_DAYS)) && today()->lt($due)
                    ? ['student' => $pick['e']->student, 'expired_start' => $due]
                    : null;
            })
            ->filter();

        if ($found->isEmpty()) {
            return collect();
        }

        $latestFu = $this->latestFollowUpByStudent($found->keys()->values());

        return $found
            ->map(fn ($x, $sid) => $x + ['follow_up' => $latestFu[$sid] ?? null])
            ->filter(fn ($x) => ! $x['follow_up'] || in_array($x['follow_up']->status, self::FOLLOW_UP_UNDECIDED, true));
    }

    /** Follow up terbaru per siswa (lintas enrollment), diambil sekali untuk banyak siswa. */
    protected function latestFollowUpByStudent(Collection $studentIds): Collection
    {
        if ($studentIds->isEmpty()) {
            return collect();
        }

        return EnrollmentFollowUp::query()
            ->with('enrollment:id,student_id')
            ->whereHas('enrollment', fn ($q) => $q->whereIn('student_id', $studentIds))
            ->orderByDesc('id')
            ->get()
            ->unique(fn ($f) => $f->enrollment->student_id)
            ->keyBy(fn ($f) => $f->enrollment->student_id);
    }

    /* ======================================================================
     |  KELAS
     * ====================================================================== */

    /** Kelas berakhir H-1, Hari H, H+1 (berdasarkan pertemuan terakhir, bukan hanya end_date). Selalu mendesak: admin harus follow up lanjut program. */
    protected function classesEnding(): Collection
    {
        $from = today()->subDay();
        $to   = today()->addDay();

        $classes = ClassModel::query()
            ->with(['teacher', 'level', 'programPackage', 'privatePackage'])
            ->where('status', '!=', 'Closed')
            ->get();

        if ($classes->isEmpty()) {
            return collect();
        }

        $lastSession = ClassSession::query()
            ->where('kind', 'Regular')
            ->where('status', '!=', 'Cancelled')
            ->whereIn('class_id', $classes->pluck('id'))
            ->selectRaw('class_id, MAX(session_date) as last_date')
            ->groupBy('class_id')
            ->pluck('last_date', 'class_id');

        return $classes
            ->map(function ($c) use ($lastSession) {
                $end = isset($lastSession[$c->id])
                    ? Carbon::parse($lastSession[$c->id])->startOfDay()
                    : ($c->end_date ? Carbon::parse($c->end_date)->startOfDay() : null);

                return $end ? [$c, $end] : null;
            })
            ->filter(fn ($x) => $x && $x[1]->between($from, $to))
            ->map(function ($x) {
                [$c, $end] = $x;

                return $this->item(
                    'kelas',
                    'Kelas akan berakhir (' . $this->dayLabel($end) . ')',
                    $this->className($c) . ($c->teacher ? " — {$c->teacher->name}" : '')
                        . ' ' . $this->endsText($end) . '. Siapkan follow up lanjut program ke siswa.',
                    3,
                    $end,
                    $this->filtered('kelas', ['search' => $this->className($c)])
                );
            });
    }

    /* ======================================================================
     |  JURNAL MENGAJAR
     * ====================================================================== */

    /** Jurnal belum diisi sejak kelas selesai + 30 menit. Hilang saat jurnal sudah diisi. */
    protected function missingJournals(): Collection
    {
        return app(MissingJournalFinder::class)
            ->find(today()->subDays(self::JOURNAL_LOOKBACK_DAYS), today(), null, true)
            ->filter(function ($i) {
                $end = Carbon::parse($i->date->format('Y-m-d') . ' ' . $i->schedule->end_time);

                return $end->addMinutes(self::JOURNAL_GRACE_MINUTES)->lte(now());
            })
            ->map(fn ($i) => $this->item(
                'jurnal',
                'Jurnal mengajar belum diisi',
                "{$i->teacher->name} belum mengisi jurnal " . $this->className($i->class)
                    . ' (' . $i->date->translatedFormat('d M Y') . ', selesai ' . substr($i->schedule->end_time, 0, 5) . ')'
                    . ($i->is_substitute
                        ? ' sebagai guru pengganti' . ($i->awaiting_curriculum ? ' (cuti menunggu ACC Kurikulum)' : '') . '.'
                        : '.'),
                $i->days_late >= 2 ? 3 : 2,
                Carbon::parse($i->date->format('Y-m-d') . ' ' . $i->schedule->end_time),
                // tab "Belum Diisi", guru + kelas + tanggal sesi yang tepat (rentang default halaman hanya 14 hari terakhir)
                $this->filtered('jurnal', [
                    'tab'        => 'belum',
                    'teacher_id' => $i->teacher->id,
                    'class_id'   => $i->class->id,
                    'from'       => $i->date->format('Y-m-d'),
                    'to'         => $i->date->format('Y-m-d'),
                ])
            ));
    }

    /* ======================================================================
     |  PEMBAYARAN
     * ====================================================================== */

    /**
     * Penagihan: mulai H-2 sebelum jatuh tempo sampai pembayaran dilakukan.
     * H-2 dan H-1 = perlu tindakan; mulai hari jatuh tempo dan seterusnya = mendesak.
     * Jatuh tempo = tanggal 5 bulan berikutnya dari tanggal bayar terakhir
     * (aturan yang sama dengan invoice). Cara B: tiap transaksi = row baru,
     * jadi hanya row TERAKHIR per enrollment yang dilihat.
     */
    protected function payments(): Collection
    {
        $latestIds = Payment::query()->selectRaw('MAX(id)')->groupBy('enrollment_id');

        $payments = Payment::query()
            ->whereIn('id', $latestIds)
            ->where('remaining_bill', '>', 0)
            ->get();

        if ($payments->isEmpty()) {
            return collect();
        }

        $enrollments = ClassEnrollment::query()
            ->with(['student', 'programPackage'])
            ->whereIn('id', $payments->pluck('enrollment_id'))
            ->whereIn('status', self::ACTIVE_ENROLLMENT)
            ->get()
            ->keyBy('id');

        return $payments
            ->map(function ($p) use ($enrollments) {
                $enrollment = $enrollments->get($p->enrollment_id);
                if (! $enrollment) {
                    return null;
                }

                // Tanggal 5 sejauh jarak termin paket (1 bulan, 3 bulan, dst.), sama dengan jatuh tempo di invoice
                $due = app(PaymentInstallmentService::class)->nextDueDate($enrollment, $p->payment_date);

                return today()->gte($due->copy()->subDays(self::PAYMENT_REMIND_DAYS_BEFORE)) ? [$p, $enrollment, $due] : null;
            })
            ->filter()
            ->map(function ($x) {
                [$p, $enrollment, $due] = $x;

                return $this->item(
                    'pembayaran',
                    'Penagihan pembayaran',
                    "{$enrollment->student?->name}: sisa tagihan Rp " . number_format($p->remaining_bill, 0, ',', '.')
                        . ', ' . $this->dueText($due) . '.',
                    today()->gte($due) ? 3 : 2,
                    $due,
                    $this->filtered('pembayaran', ['search' => $enrollment->student?->name])
                );
            });
    }

    /* ======================================================================
     |  PROGRESS REPORT
     * ====================================================================== */

    /** Progress report yang sudah jatuh tempo tapi belum Submitted. */
    protected function missingProgressReports(): Collection
    {
        $items = app(MissingProgressReportFinder::class)->find();

        if (! self::INCLUDE_MID_CYCLE_REPORTS) {
            $items = $items->where('is_final', true);
        }

        return $items->map(fn ($i) => $this->item(
            'progress',
            $i->state === 'Dikembalikan' ? 'Progress report dikembalikan' : 'Progress report belum diisi',
            "{$i->student?->name} — " . $this->className($i->class) . ". {$i->kind_label}; "
                . "status: {$i->state}; " . $this->dueText($i->due) . '.',
            $i->overdue ? 3 : 2,
            $i->due,
            $this->filtered('progress', ['tab' => 'belum', 'search' => $i->student?->name])
        ));
    }

    /* ======================================================================
     |  PENGAJUAN BIAYA
     * ====================================================================== */

    /** Pengajuan yang menunggu verifikasi Admin. */
    protected function submissions(): Collection
    {
        return Submission::query()
            ->with('teacher')
            ->where('status', 'Review Admin')
            ->get()
            ->map(function ($s) {
                $since = $s->curriculum_approved_at ?? $s->created_at ?? now();
                $days  = (int) $since->copy()->startOfDay()->diffInDays(today(), true);

                return $this->item(
                    'pengajuan',
                    'Pengajuan perlu diverifikasi',
                    ($s->teacher?->name ?? 'Guru') . " — {$s->type}: {$s->item_name} ({$s->formatted_amount}).",
                    $days >= self::SUBMISSION_ESCALATE_DAYS ? 3 : 2,
                    $since,
                    // halaman pengajuan default-nya hanya bulan ini, jadi 'periode=all' supaya pengajuan lama tetap muncul
                    $this->filtered('pengajuan', ['q' => $s->item_name, 'periode' => 'all'])
                );
            });
    }

    /* ======================================================================
     |  SOP
     * ====================================================================== */

    /**
     * SOP / materi pelatihan baru dari Owner untuk Admin.
     * Tampil SOP_VISIBLE_DAYS hari sejak diunggah (tanpa tabel tidak ada status "sudah dibaca").
     */
    protected function newSops(): Collection
    {
        return TrainingMaterial::query()
            ->forRole('Admin')
            ->where('created_at', '>=', now()->subDays(self::SOP_VISIBLE_DAYS))
            ->get()
            ->map(fn ($t) => $this->item(
                'sop',
                'SOP baru dari Owner',
                $t->title . ($t->category ? " ({$t->category})" : '') . ($t->version ? ", versi {$t->version}" : '') . '.',
                1,
                $t->created_at
            ));
    }

    /* ======================================================================
     |  HELPER
     * ====================================================================== */

    protected function item(string $section, string $title, string $message, int $priority, $date, ?string $url = null): array
    {
        return [
            'section'  => $section,
            'title'    => $title,
            'message'  => $message,
            'url'      => $url ?? $this->link($section),
            'priority' => $priority,                       // 3 = mendesak, 2 = perlu tindakan, 1 = info
            'date'     => $date instanceof Carbon ? $date : Carbon::parse($date),
        ];
    }

    /** URL ke route tertentu; kalau route-nya tidak ada, jatuh ke halaman daftar section. */
    protected function to(string $name, $params, string $section): string
    {
        return Route::has($name) ? route($name, $params) : $this->link($section);
    }

    protected function link(string $section): string
    {
        $name = self::ROUTES[$section] ?? null;

        return $name && Route::has($name) ? route($name) : '#';
    }

    /**
     * Halaman daftar section dengan filter terisi lewat query string.
     * Parameter kosong dibuang; kalau route tidak ada, jatuh ke '#'.
     */
    protected function filtered(string $section, array $params): string
    {
        $name   = self::ROUTES[$section] ?? null;
        $params = array_filter($params, fn ($v) => filled($v));

        return $name && Route::has($name) ? route($name, $params) : '#';
    }

    protected function milestoneDate(Carbon $anchor, array $m): Carbon
    {
        return $m[0] === 'm'
            ? $anchor->copy()->addMonthsNoOverflow($m[1])
            : $anchor->copy()->addDays($m[1]);
    }

    protected function milestoneLabel(array $m): string
    {
        return $m[0] === 'm' ? "H+{$m[1]} bulan" : "H+{$m[1]}";
    }

    protected function diffFromToday(Carbon $target): int
    {
        // positif = di masa depan
        return (int) today()->diffInDays($target->copy()->startOfDay(), false);
    }

    protected function dayLabel(Carbon $target): string
    {
        $d = $this->diffFromToday($target);

        return $d === 0 ? 'Hari H' : ($d > 0 ? "H-{$d}" : 'H+' . abs($d));
    }

    protected function endsText(Carbon $end): string
    {
        $d = $this->diffFromToday($end);

        return match (true) {
            $d > 0  => 'berakhir besok',
            $d === 0 => 'berakhir hari ini',
            default => 'sudah berakhir kemarin',
        };
    }

    protected function dueText(Carbon $due): string
    {
        $d = $this->diffFromToday($due);

        return match (true) {
            $d > 0   => $d === 1 ? 'jatuh tempo besok' : "jatuh tempo {$d} hari lagi",
            $d === 0 => 'jatuh tempo hari ini',
            default  => 'terlambat ' . abs($d) . ' hari',
        };
    }

    protected function className($class): string
    {
        $parts = array_filter([
            $class->programPackage?->package_name ?? $class->privatePackage?->package_name,
            $class->level?->level_name,
        ]);

        return $class->getAttribute('class_name')
            ?: ($parts ? implode(' ', $parts) : 'Kelas #' . $class->id);
    }
}