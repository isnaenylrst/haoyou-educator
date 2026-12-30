<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\ClassModel;
use App\Models\Material;
use App\Models\ProgressReport;
use App\Models\ProgressReportTemplate;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Services\ProgressReportDocument;
use App\Services\ProgressReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProgressReportController extends Controller
{
    private function teacher() { return Auth::user()->teacher; }

    /** Path TTD digital guru (profil) bila filenya ada; null bila belum membuat TTD. */
    private function teacherSignaturePath(): ?string
    {
        $path = Auth::user()->signature_path;

        return ($path && Storage::disk('public')->exists($path)) ? $path : null;
    }

    private const NEED_SIGNATURE_MSG = 'Anda belum memiliki tanda tangan digital. Buka menu Profil Saya, gambar atau unggah tanda tangan, lalu kirim ulang. Tanda tangan guru otomatis dibubuhkan saat report dikirim ke Kurikulum.';

    /** Ambil enrollment milik kelas guru ini, atau 404 */
    private function myEnrollment(int $id)
    {
        $e = DB::table('class_enrollments as ce')
            ->join('classes as c', 'c.id', '=', 'ce.class_id')
            ->join('students as s', 's.id', '=', 'ce.student_id')
            ->where('ce.id', $id)
            ->where('c.teacher_id', $this->teacher()->id)
            ->select('ce.*', 'c.class_name', 'c.level_id as class_level_id', 's.name as student_name')
            ->first();
        abort_if(!$e, 404);
        return $e;
    }

    private function attendanceStats(int $classId, int $studentId): array
    {
        $total = DB::table('teaching_journals')
            ->where('class_id', $classId)->where('class_status', 'Conducted')->count();

        $present = DB::table('attendances as a')
            ->join('teaching_journals as j', 'j.id', '=', 'a.teaching_journal_id')
            ->where('j.class_id', $classId)->where('j.class_status', 'Conducted')
            ->where('a.student_id', $studentId)->where('a.status', 'Present')->count();

        return [$present, $total];
    }

    /**
     * Hitung kelas pengganti secara otomatis dari data absensi.
     */
    private function replacementClassCount(int $classId, int $studentId): int
    {
        $absences = DB::table('attendances as a')
            ->join('teaching_journals as j', 'j.id', '=', 'a.teaching_journal_id')
            ->where('j.class_id', $classId)
            ->where('a.student_id', $studentId)
            ->whereIn('a.status', ['Absent', 'Sick', 'Permission'])
            ->count();

        $doubleAttendances = DB::table('attendances as a')
            ->join('teaching_journals as j', 'j.id', '=', 'a.teaching_journal_id')
            ->where('j.class_id', $classId)
            ->where('a.student_id', $studentId)
            ->where('a.status', 'Present')
            ->select('j.session_date', DB::raw('COUNT(*) as total_sesi'))
            ->groupBy('j.session_date')
            ->having('total_sesi', '>', 1)
            ->get();

        $extraSessions = $doubleAttendances->sum(fn ($d) => $d->total_sesi - 1);

        return min($absences, $extraSessions);
    }

    private function draftFor(int $enrollmentId): ?ProgressReport
    {
        return ProgressReport::where('enrollment_id', $enrollmentId)
            ->whereIn('status', ['Draft', 'Submitted'])->latest('id')->first();
    }

    private function deadlineMessage(int $classId, ?ProgressReport $report): string
    {
        $deadline = ProgressReportService::deadline($classId, $report);

        return 'Batas pengisian progress report (H+' . ProgressReportService::GRACE_DAYS
            . ' setelah pertemuan terakhir) sudah lewat pada '
            . optional($deadline)->translatedFormat('d M Y')
            . '. Hubungi Kurikulum untuk membuka kembali.';
    }

    /** Pesan peringatan lunak (tidak mengunci) saat sudah lewat batas H+3. */
    private function lateWarning(int $classId, ?ProgressReport $report): string
    {
        $deadline = ProgressReportService::deadline($classId, $report);

        return 'Progress report ini sudah melewati batas H+' . ProgressReportService::GRACE_DAYS
            . ' (' . optional($deadline)->translatedFormat('d M Y') . '). Tetap bisa diisi dan dikirim, '
            . 'tapi mohon segera selesaikan agar bisa di-ACC dan tampil di siswa.';
    }

    public function index(Request $request)
    {
        $teacher = $this->teacher();
        $classes = DB::table('classes')->where('teacher_id', $teacher->id)->orderBy('class_name')->get();
        $classId = (int) ($request->class_id ?: optional($classes->first())->id);

        $students = collect();
        if ($classId && $classes->contains('id', $classId)) {
            $students = DB::table('class_enrollments as ce')
                ->join('students as s', 's.id', '=', 'ce.student_id')
                ->where('ce.class_id', $classId)->where('ce.status', '!=', 'Cancelled')
                ->select('ce.id as enrollment_id', 'ce.status as enrollment_status', 's.id as student_id', 's.name')
                ->orderBy('s.name')->get()
                ->map(function ($row) use ($classId) {
                    $row->report = ProgressReport::where('enrollment_id', $row->enrollment_id)->latest('id')->first();
                    [$row->present, $row->total] = $this->attendanceStats($classId, $row->student_id);
                    $row->replacement_count = $this->replacementClassCount($classId, $row->student_id);

                    // Batas H+3 hanya relevan selama report belum dikirim
                    $row->deadline = ($row->report && in_array($row->report->status, ['Submitted', 'Published']))
                        ? null
                        : ProgressReportService::deadline($classId, $row->report);
                    $row->is_late = $row->deadline && now()->gt($row->deadline);
                    $row->is_locked = $row->is_late && ProgressReportService::LOCK_AFTER_DEADLINE;

                    $row->certificate_ready = ProgressReportService::certificateEligible((object) [
                        'id'       => $row->enrollment_id,
                        'status'   => $row->enrollment_status,
                        'class_id' => $classId,
                    ]);

                    return $row;
                });
        }

        $history = ProgressReport::where('teacher_id', $teacher->id)
            ->whereNotNull('file_path')->with('student')->latest('id')->take(15)->get();

        $template = $classId ? ProgressReportTemplate::forClass($classId) : null;
        $templateMissing = $classId && $classes->contains('id', $classId) && ProgressReportTemplate::isMissingFor($classId);
        $templateName = $template?->name;
        $templateMessage = $templateMissing ? $this->templateMissingMessage($classId) : null;

        return view('guru.progress-report', compact('classes', 'classId', 'students', 'history', 'templateMissing', 'templateName', 'templateMessage'));
    }

    /**
     * Ambil data absensi jurnal untuk siswa ini per nomor pertemuan,
     * sebagai prefill achievement_level & description (atau note bila description kosong).
     */
    private function journalAttendanceForStudent(int $classId, int $studentId): \Illuminate\Support\Collection
    {
        return DB::table('attendances as a')
            ->join('teaching_journals as j', 'j.id', '=', 'a.teaching_journal_id')
            ->where('j.class_id', $classId)
            ->where('a.student_id', $studentId)
            ->orderBy('j.meeting_number')
            ->select('j.meeting_number', 'a.achievement_level', 'a.description', 'a.note')
            ->get()
            ->keyBy(fn ($row) => (string) (int) $row->meeting_number);
    }

    /** Baris awal editor (hanya bila template tidak diwajibkan): report tersimpan, jurnal mengajar, lalu satu baris kosong. */
    private function initialRows(object $e, ?ProgressReport $report): array
    {
        $dates = ProgressReportDocument::meetingDatesForClass($e->class_id);
        $journalAtts = $this->journalAttendanceForStudent($e->class_id, $e->student_id);

        // Baris dari jurnal yang sudah diisi (terdeteksi otomatis)
        $journalRows = DB::table('teaching_journals as j')
            ->leftJoin('materials as m', 'm.id', '=', 'j.material_id')
            ->where('j.class_id', $e->class_id)->where('j.class_status', 'Conducted')
            ->orderBy('j.session_date')->orderBy('j.id')
            ->get(['j.meeting_number', 'j.session_date', 'j.material_taught', 'j.learning_activities', 'm.title as material_title'])
            ->map(function ($j, $i) use ($journalAtts) {
                $no   = (int) ($j->meeting_number ?: $i + 1);
                $jAtt = $journalAtts->get((string) $no);

                return [
                    'meeting'      => $no,
                    'meeting_date' => Carbon::parse($j->session_date)->locale('id')->isoFormat('ddd, D MMM Y'),
                    'material'     => trim((string) ($j->material_taught ?: ($j->material_title ?: $j->learning_activities))),
                    'level'        => $jAtt?->achievement_level ?? '',
                    'description'  => $jAtt?->description ?: ($jAtt?->note ?? ''),
                ];
            });

        $plain = fn ($html) => mb_strtolower(trim(html_entity_decode(strip_tags((string) $html))));

        // Draft tersimpan: isian guru dipertahankan, jurnal hanya melengkapi
        if ($report && !empty($report->content)) {
            $rows = collect($report->content)->values()->map(function ($r, $i) use ($dates, $journalRows) {
                $no    = $r['meeting'] ?? ($i + 1);
                $jRow  = $journalRows->firstWhere('meeting', (int) $no);
                $typed = $r['meeting_date'] ?? '';

                return [
                    'meeting'      => $no,
                    'meeting_date' => ($typed !== '' && $typed !== '-') ? $typed : ($dates->get((string) (int) $no) ?? '-'),
                    'material'     => !empty($r['material']) ? $r['material'] : ($jRow['material'] ?? ''),
                    'level'        => !empty($r['level']) ? $r['level'] : ($jRow['level'] ?? ''),
                    'description'  => !empty($r['description']) ? $r['description'] : ($jRow['description'] ?? ''),
                ];
            });

            // Jurnal baru yang belum ada di draft ikut ditambahkan
            $new = $journalRows->reject(fn ($j) => $rows->contains(fn ($r) => (int) $r['meeting'] === $j['meeting']
                || $r['meeting_date'] === $j['meeting_date']
                || ($j['material'] !== '' && $plain($r['material']) === $plain($j['material']))));

            return $rows->concat($new)->sortBy(fn ($r) => (int) $r['meeting'])->values()->all();
        }

        // Belum ada draft: mulai dari pertemuan 1, nomor tanpa jurnal dibuat kosong
        $last  = max(1, (int) $journalRows->max('meeting'));
        $blank = collect(range(1, $last))
            ->diff($journalRows->pluck('meeting'))
            ->map(fn ($no) => [
                'meeting' => $no, 'meeting_date' => $dates->get((string) $no) ?? '-',
                'material' => '', 'level' => '', 'description' => '',
            ]);

        return $journalRows->concat($blank)->sortBy('meeting')->values()->all();
    }

    /** Baris editor dari template Kurikulum; level & description diambil dari isian guru yang sudah tersimpan atau dari jurnal. */
    private function templateRows(ProgressReportTemplate $template, ?ProgressReport $report, ?int $classId = null, ?int $studentId = null): array
    {
        $saved = collect($report?->content ?? [])->keyBy(fn ($r) => (string) (int) ($r['meeting'] ?? 0));
        $dates = ProgressReportDocument::meetingDatesForClass($classId);
        $journalAtts = ($classId && $studentId) ? $this->journalAttendanceForStudent($classId, $studentId) : collect();

        return $template->meetings->map(function ($m) use ($saved, $dates, $journalAtts) {
            $mKey = (string) $m->meeting_number;
            $old = $saved->get($mKey, []);
            $jAtt = $journalAtts->get($mKey);
            $jDesc = $jAtt?->description ?: ($jAtt?->note ?? '');

            return [
                'meeting'      => $m->meeting_number,
                'meeting_date' => !empty($old['meeting_date']) && $old['meeting_date'] !== '-' ? $old['meeting_date'] : ($dates->get($mKey) ?? '-'),
                'material'     => $m->materials,   // dikunci: dari Kurikulum
                'level'        => !empty($old['level']) ? $old['level'] : ($jAtt?->achievement_level ?? ''),
                'description'  => !empty($old['description']) ? $old['description'] : $jDesc,
            ];
        })->values()->all();
    }

    private function templateMissingMessage(int $classId): string
    {
        return 'Kurikulum belum membuat template Learning Materials untuk program '
            . ProgressReportTemplate::programLabelForClass($classId)
            . '. Hubungi Kurikulum agar membuatnya di menu Template Progress Report.';
    }

    public function form(int $enrollment)
    {
        $e = $this->myEnrollment($enrollment);
        if (ProgressReportTemplate::isMissingFor($e->class_id)) {
            return redirect()->route('teacher.progress-report', ['class_id' => $e->class_id])
                ->with('error', $this->templateMissingMessage($e->class_id));
        }
        $teacher = $this->teacher();
        $report = $this->draftFor($e->id);
        [$present, $total] = $this->attendanceStats($e->class_id, $e->student_id);

        if ($report && $report->status === 'Submitted') {
            return redirect()->route('progress-report.document', $report)
                ->with('success', 'Report sudah diajukan dan menunggu review Kurikulum.');
        }

        $h = (array) ($report->header_data ?? []);
        $header = [
            'title'        => $h['title'] ?? config('progress_report.default_title'),
            'teacher'      => $h['teacher'] ?? $teacher->name,
            'student'      => $h['student'] ?? $e->student_name,
            'class'        => $h['class'] ?? $e->class_name,
            'present'      => $h['present'] ?? ($total ? "{$present}/{$total}" : ''),
            'teacher_sign' => $h['teacher_sign'] ?? (Auth::user()->name ?: $teacher->name),
        ];

        $assessments = !empty($report->assessment_data) ? $report->assessment_data : [
            ['assessment' => '', 'score' => '', 'grade' => '', 'note' => ''],
        ];

        $deadline = ProgressReportService::deadline($e->class_id, $report);
        $isLate = $deadline && now()->gt($deadline);
        $isLocked = $isLate && ProgressReportService::LOCK_AFTER_DEADLINE;

        $template = ProgressReportTemplate::forClass($e->class_id);
        $notice = $isLocked
            ? $this->deadlineMessage($e->class_id, $report)
            : ($isLate ? $this->lateWarning($e->class_id, $report) : ($report?->review_note ? 'Dikembalikan Kurikulum: ' . $report->review_note : null));
        if (!$template && !$notice) {
            $notice = ProgressReportTemplate::isPrivateClass($e->class_id)
                ? 'Kelas Private: Learning Materials, Achievement Level, dan Description diisi sendiri oleh guru.'
                : 'Kurikulum belum membuat template Learning Materials untuk program kelas ini, jadi kolom Learning Materials masih bisa Anda isi sendiri.';
        }

        return view('progress-report.editor', [
            'lockMaterials' => (bool) $template,
            'templateName'  => $template?->name,
            'layout'     => 'layouts.guru',
            'formAction' => route('teacher.progress-report.store', $e->id),
            'method'     => 'POST',
            'backUrl'    => route('teacher.progress-report', ['class_id' => $e->class_id]),
            'header'     => $header,
            'rows'       => $template ? $this->templateRows($template, $report, $e->class_id, $e->student_id) : $this->initialRows($e, $report),
            'assessments' => $assessments,
            'overall'    => $report->overall_achievement_level ?? 'Proficient',
            'suggestion' => $report->suggestion_box ?? '',
            'period'     => $report->report_period ?? '',
            'legend'     => ProgressReportDocument::legend(),
            'achievementHtml'        => array_key_exists('achievement_page', $h) ? (string) $h['achievement_page'] : ProgressReportDocument::defaultAchievementHtml(),
            'defaultAchievementHtml' => ProgressReportDocument::defaultAchievementHtml(),
            'report'     => $report,
            'canDraft'   => !$isLocked,
            'canSubmit'  => !$isLocked,
            'notice'     => $notice,
            'deleteUrl'  => ($report && $report->exists && $report->status === 'Draft') ? route('teacher.progress-report.destroy', $report) : null,
        ]);
    }

    public function store(Request $request, int $enrollment)
    {
        $e = $this->myEnrollment($enrollment);
        if (ProgressReportTemplate::isMissingFor($e->class_id)) {
            return back()->with('error', $this->templateMissingMessage($e->class_id));
        }
        $teacher = $this->teacher();

        $report = $this->draftFor($e->id) ?? new ProgressReport();

        if ($report->exists && $report->status === 'Submitted') {
            return back()->with('error', 'Report sudah diajukan; tunggu review Kurikulum.');
        }

        if (ProgressReportService::isLocked($e->class_id, $report->exists ? $report : null)) {
            return back()->withInput()->with('error', $this->deadlineMessage($e->class_id, $report->exists ? $report : null));
        }

        // bersihkan HTML dari editor (aman + "kosong" dikenali) sebelum disaring/divalidasi
        $request->merge(['materials' => ProgressReportDocument::cleanRows((array) $request->input('materials', []))]);

        // Learning Materials dikunci dari template Kurikulum: dipaksa dari server, abaikan teks kiriman form.
        $template = ProgressReportTemplate::forClass($e->class_id);
        if ($template) {
            $byNumber = $template->meetings->keyBy(fn ($m) => (string) $m->meeting_number);
            $rows = collect($request->input('materials', []))
                ->filter(fn ($m) => is_array($m)
                    && $byNumber->has((string) (int) ($m['meeting'] ?? 0))
                    && (filled($m['level'] ?? null) || filled($m['description'] ?? null)))
                ->map(function ($m) use ($byNumber) {
                    $n = (string) (int) $m['meeting'];
                    $m['meeting']  = $n;
                    $m['material'] = $byNumber[$n]->materials;

                    return $m;
                })
                ->unique('meeting')
                ->sortBy(fn ($m) => (int) $m['meeting'])
                ->values()->all();
            $request->merge(['materials' => $rows]);
        }

        $action = $request->input('action', 'draft') === 'submit' ? 'submit' : 'draft';

        // Guru wajib punya TTD digital: dibubuhkan otomatis saat report dikirim ke Kurikulum
        $signaturePath = null;
        if ($action === 'submit') {
            $signaturePath = $this->teacherSignaturePath();
            if (! $signaturePath) {
                return back()->withInput()->with('error', self::NEED_SIGNATURE_MSG);
            }
        }
        // Saat diajukan, baris pertemuan yang masih kosong total tidak ikut
        if ($action === 'submit') {
            $request->merge(['materials' => array_values(array_filter(
                (array) $request->input('materials', []),
                fn ($m) => ! ProgressReportDocument::isBlankRow((array) $m)
            ))]);
        }

        $data = $request->validate(ProgressReportDocument::rules($action === 'submit'), ProgressReportDocument::messages());

        [$present, $total] = $this->attendanceStats($e->class_id, $e->student_id);
        $replacementCount = $this->replacementClassCount($e->class_id, $e->student_id);

        DB::transaction(function () use (&$report, $e, $teacher, $data, $present, $total, $replacementCount, $action, $signaturePath) {
            ProgressReportDocument::fillFrom($report, $data);
            $report->fill([
                'student_id'              => $e->student_id,
                'teacher_id'              => $teacher->id,
                'enrollment_id'           => $e->id,
                'attendance_present'      => $present,
                'attendance_total'        => $total,
                'replacement_class_count' => $replacementCount,
                'uploaded_by'             => Auth::id(),
                'status'                  => 'Draft',
            ]);
            $report->save();

            if ($action === 'submit') {
                $report->update([
                    'status' => 'Submitted', 'submitted_at' => now(), 'returned_at' => null, 'review_note' => null,
                    'teacher_signature_path' => $signaturePath,
                    'teacher_signed_at'      => now(),
                ]);

                $curriculums = User::whereHas('level', fn ($q) => $q->whereIn('nama_level', ['Curriculum', 'Kurikulum']))->get();
                foreach ($curriculums as $curr) {
                    $curr->notify(new AppNotification(
                        title: 'Progress Report Diajukan',
                        message: "Guru {$teacher->name} telah mengajukan Progress Report untuk {$e->student_name} ({$e->class_name}).",
                        url: url('/kurikulum/review-pengajuan?tab=report'),
                        type: 'progress_report',
                        icon: 'fa-chart-column'
                    ));
                }
            }

            ProgressReportDocument::store($report);
        });

        if ($action === 'draft') {
            return redirect()->route('teacher.progress-report.form', $e->id)
                ->with('success', "Draft Progress Report untuk {$e->student_name} disimpan. Anda bisa melihat PDF-nya lewat tombol Pratinjau/PDF.");
        }

        return redirect()->route('teacher.progress-report', ['class_id' => $e->class_id])
            ->with('success', "Progress Report untuk {$e->student_name} berhasil diajukan ke Kurikulum untuk di-ACC.");
    }

    public function submitAll(Request $request)
    {
        $classId = (int) $request->class_id;
        $teacher = $this->teacher();

        $drafts = ProgressReport::where('teacher_id', $teacher->id)
            ->where('status', 'Draft')
            ->whereHas('enrollment', fn ($q) => $q->where('class_id', $classId))
            ->get();

        if ($drafts->isEmpty()) {
            return back()->with('error', 'Tidak ada draft progress report yang siap diajukan untuk kelas ini.');
        }

        $signaturePath = $this->teacherSignaturePath();
        if (! $signaturePath) {
            return back()->with('error', self::NEED_SIGNATURE_MSG);
        }

        foreach ($drafts as $report) {
            $report->update([
                'content'                => array_values(array_filter(
                    (array) $report->content,
                    fn ($m) => ! ProgressReportDocument::isBlankRow((array) $m)
                )),
                'status'                 => 'Submitted',
                'submitted_at'           => now(),
                'returned_at'            => null,
                'review_note'            => null,
                'teacher_signature_path' => $signaturePath,
                'teacher_signed_at'      => now(),
            ]);

            // PDF dibuat ulang supaya TTD guru ikut tercetak
            ProgressReportDocument::store($report->refresh());
        }

        $curriculums = User::whereHas('level', fn ($q) => $q->whereIn('nama_level', ['Curriculum', 'Kurikulum']))->get();
        foreach ($curriculums as $curr) {
            $curr->notify(new AppNotification(
                title: "Progress Report Diajukan Sekaligus",
                message: "Guru {$teacher->name} mengajukan {$drafts->count()} Progress Report sekaligus untuk kelas tersebut.",
                url: url('/kurikulum/review-pengajuan?tab=report'),
                type: 'progress_report',
                icon: 'fa-chart-column'
            ));
        }

        return redirect()->route('teacher.progress-report', ['class_id' => $classId])
            ->with('success', "{$drafts->count()} Progress Report berhasil diajukan ke Kurikulum.");
    }

    /** Guru boleh menghapus draft miliknya (report yang sudah diajukan tidak bisa dihapus). */
    public function destroy(ProgressReport $report)
    {
        abort_unless((int) $report->teacher_id === (int) $this->teacher()->id, 403, 'Bukan report Anda.');
        abort_unless($report->status === 'Draft', 403, 'Hanya draft yang bisa dihapus.');

        $classId = DB::table('class_enrollments')->where('id', $report->enrollment_id)->value('class_id');
        $name = $report->student?->name ?? 'siswa';

        if ($report->file_path) {
            foreach ([ProgressReportDocument::DISK, 'public'] as $disk) {
                \Illuminate\Support\Facades\Storage::disk($disk)->delete($report->file_path);
            }
        }
        $report->delete();

        return redirect()->route('teacher.progress-report', $classId ? ['class_id' => $classId] : [])
            ->with('success', "Draft Progress Report {$name} dihapus.");
    }

    public function download(ProgressReport $report)
    {
        abort_unless(ProgressReportDocument::canView(Auth::user(), $report), 403, 'Anda tidak berhak mengunduh report ini.');

        return redirect()->route('progress-report.document.pdf', $report);
    }
}