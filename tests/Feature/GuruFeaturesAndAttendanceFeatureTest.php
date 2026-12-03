<?php

namespace Tests\Feature;

use App\Models\ClassEnrollment;
use App\Models\ClassModel;
use App\Models\ClassSchedule;
use App\Models\ClassSession;
use App\Models\CurriculumConsultationSlot;
use App\Models\Level;
use App\Models\PrivatePackage;
use App\Models\Program;
use App\Models\ProgramLevel;
use App\Models\ProgramPackage;
use App\Models\ProgressReport;
use App\Models\ProgressReportTemplate;
use App\Models\ProgressReportTemplateMeeting;
use App\Models\Student;
use App\Models\Submission;
use App\Models\Teacher;
use App\Models\TeachingJournal;
use App\Models\User;
use App\Services\ProgressReportDocument;
use App\Services\TeacherAvailabilityUrgencyService;
use App\Services\TeacherNotificationService;
use App\Services\TerbilangService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GuruFeaturesAndAttendanceFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected User $guruUser;
    protected Teacher $teacher;
    protected User $kurikulumUser;
    protected User $ownerUser;
    protected User $adminUser;
    protected ClassModel $class;
    protected ClassSchedule $schedule;
    protected Student $student;
    protected ClassEnrollment $enrollment;

    protected function setUp(): void
    {
        parent::setUp();

        $guruLevel = Level::create(['nama_level' => 'Teacher']);
        $currLevel = Level::create(['nama_level' => 'Curriculum']);
        $ownerLevel = Level::create(['nama_level' => 'Owner']);
        $adminLevel = Level::create(['nama_level' => 'Admin']);

        $this->guruUser = User::create([
            'username' => 'guru_test',
            'name'     => 'Guru Test Pratama',
            'email'    => 'guru_test@example.com',
            'password' => bcrypt('password'),
            'level_id' => $guruLevel->id_level,
            'status'   => 'Active',
        ]);

        $this->teacher = Teacher::create([
            'user_id' => $this->guruUser->id,
            'name'    => 'Guru Test Pratama',
            'phone'   => '081234567890',
            'status'  => 'Active',
        ]);

        $this->kurikulumUser = User::create([
            'username' => 'kurikulum_test',
            'name'     => 'Kurikulum Officer',
            'email'    => 'kurikulum_test@example.com',
            'password' => bcrypt('password'),
            'level_id' => $currLevel->id_level,
            'status'   => 'Active',
        ]);

        $this->ownerUser = User::create([
            'username' => 'owner_test',
            'name'     => 'Owner Joy',
            'email'    => 'owner_test@example.com',
            'password' => bcrypt('password'),
            'level_id' => $ownerLevel->id_level,
            'status'   => 'Active',
        ]);

        $this->adminUser = User::create([
            'username' => 'admin_test',
            'name'     => 'Admin Staff',
            'email'    => 'admin_test@example.com',
            'password' => bcrypt('password'),
            'level_id' => $adminLevel->id_level,
            'status'   => 'Active',
        ]);

        $program = Program::create(['program_name' => 'Mandarin Kids']);
        $pl = ProgramLevel::create(['program_id' => $program->id, 'level_name' => 'Beginner']);
        $package = ProgramPackage::create([
            'program_id'       => $program->id,
            'level_id'         => $pl->id,
            'package_name'     => 'Paket Hemat 4 Pertemuan',
            'duration_minutes' => 60,
            'total_meetings'   => 4,
            'min_students'     => 1,
            'max_students'     => 10,
            'price'            => 400000,
        ]);

        $this->class = ClassModel::create([
            'program_package_id' => $package->id,
            'level_id'           => $pl->id,
            'teacher_id'         => $this->teacher->id,
            'class_name'         => 'Mandarin Kids A',
            'delivery_mode'      => 'Online',
            'capacity'           => 10,
            'start_date'         => '2026-11-20',
            'end_date'           => '2026-12-20',
            'status'             => 'Running',
            'teacher_response'   => 'Accepted',
        ]);

        $this->schedule = ClassSchedule::create([
            'class_id'       => $this->class->id,
            'day'            => 'Jumat',
            'start_time'     => '14:00:00',
            'end_time'       => '15:00:00',
            'room'           => 'Zoom Room 1',
            'effective_from' => '2026-11-20',
        ]);

        $studentLevel = Level::firstOrCreate(['nama_level' => 'Student']);
        $studentUser = User::create([
            'username' => 'budi_student',
            'name'     => 'Budi Santoso',
            'email'    => 'budi@example.com',
            'password' => bcrypt('password'),
            'level_id' => $studentLevel->id_level,
            'status'   => 'Active',
        ]);

        $this->student = Student::create([
            'user_id'   => $studentUser->id,
            'name'      => 'Budi Santoso',
            'gender'    => 'L',
            'join_date' => '2026-11-20',
            'status'    => 'Active',
        ]);

        $this->enrollment = ClassEnrollment::create([
            'student_id'         => $this->student->id,
            'class_id'           => $this->class->id,
            'program_package_id' => $package->id,
            'enrollment_date'    => '2026-11-20',
            'status'             => 'Active',
        ]);
    }

    /**
     * GURU 1: Template Progress Report - Tanggal Pertemuan Otomatis (termasuk hasil reschedule & tanpa error bila kosong)
     */
    public function test_progress_report_meeting_dates_automatic_and_fallback(): void
    {
        // 1. Buat class_session reschedule: Pertemuan 1 dipindah ke Jumat 20 Nov 2026
        ClassSession::create([
            'class_id'       => $this->class->id,
            'kind'           => 'Regular',
            'session_number' => 1,
            'session_date'   => '2026-11-20',
            'start_time'     => '14:00:00',
            'end_time'       => '15:00:00',
            'status'         => 'Scheduled',
        ]);

        // Buat Template Kurikulum agar form tidak me-redirect
        $tpl = ProgressReportTemplate::create([
            'program_level_id' => $this->class->level_id,
            'name'             => 'Template Mandarin Kids',
        ]);
        ProgressReportTemplateMeeting::create([
            'template_id'    => $tpl->id,
            'meeting_number' => 1,
            'materials'      => 'Salam Mandarin',
        ]);
        ProgressReportTemplateMeeting::create([
            'template_id'    => $tpl->id,
            'meeting_number' => 2,
            'materials'      => 'Angka Mandarin',
        ]);

        // Pertemuan 2 belum ada session/jurnal
        $dates = ProgressReportDocument::meetingDatesForClass($this->class->id);
        $this->assertTrue($dates->has('1'));
        $this->assertStringContainsString('20 Nov 2026', $dates->get('1'));

        $this->actingAs($this->guruUser);

        // Buka form editor progress report
        $response = $this->get(route('teacher.progress-report.form', ['enrollment' => $this->enrollment->id]));
        $response->assertStatus(200);
        $response->assertSee('20 Nov 2026');
        $response->assertSee('Tanggal');

        // Buka view dokumen progress report (komponen bersama)
        $report = ProgressReport::create([
            'student_id'          => $this->student->id,
            'enrollment_id'       => $this->enrollment->id,
            'teacher_id'          => $this->teacher->id,
            'status'              => 'Draft',
            'report_type'         => 'Trimester Academic Progress Report',
            'report_period'       => 'Nov 2026',
            'content'             => [
                ['meeting' => 1, 'material' => 'Salam Mandarin', 'level' => 'Proficient', 'description' => 'Bagus'],
                ['meeting' => 2, 'material' => 'Angka Mandarin', 'level' => '', 'description' => ''],
            ],
        ]);

        $docData = ProgressReportDocument::data($report);
        $this->assertEquals(1, $docData['rows'][0]['no']);
        $this->assertStringContainsString('20 Nov 2026', $docData['rows'][0]['meeting_date']);
        $this->assertEquals('-', $docData['rows'][1]['meeting_date']); // belum ada sesi -> '-' tanpa error
    }

    /**
     * GURU 2: Schedule - Urgensi kelas yang menunggu konfirmasi (Badge & Urutan)
     */
    public function test_schedule_urgency_badge_and_sorting(): void
    {
        // Kelas A: Sesi terdekat besok (Urgent)
        $classUrgent = ClassModel::create([
            'program_package_id' => $this->class->program_package_id,
            'teacher_id'         => $this->teacher->id,
            'class_name'         => 'Kelas A Mendesak',
            'delivery_mode'      => 'Online',
            'capacity'           => 5,
            'start_date'         => Carbon::tomorrow()->toDateString(),
            'status'             => 'Running',
            'teacher_response'   => 'Pending',
        ]);

        // Kelas B: Sesi terdekat 14 hari lagi (Tidak Urgent)
        $classNotUrgent = ClassModel::create([
            'program_package_id' => $this->class->program_package_id,
            'teacher_id'         => $this->teacher->id,
            'class_name'         => 'Kelas B Santai',
            'delivery_mode'      => 'Online',
            'capacity'           => 5,
            'start_date'         => Carbon::today()->addDays(14)->toDateString(),
            'status'             => 'Running',
            'teacher_response'   => 'Pending',
        ]);

        $evalUrgent = TeacherAvailabilityUrgencyService::evaluateClass($classUrgent);
        $evalNotUrgent = TeacherAvailabilityUrgencyService::evaluateClass($classNotUrgent);

        $this->assertEquals('urgent', $evalUrgent['level']);
        $this->assertStringContainsString('bg-danger', $evalUrgent['badge_class']);
        $this->assertNotEmpty($evalUrgent['datetime_str']);

        $this->assertEquals('neutral', $evalNotUrgent['level']);

        $this->actingAs($this->guruUser);
        $response = $this->get(route('teacher.schedule'));
        $response->assertStatus(200);
        $response->assertSee('Kelas A Mendesak');
        $response->assertSee('Urgent');
        $response->assertSee('Lapisan Slot Konsultasi Kurikulum & Owner');
    }

    /**
     * GURU 3: Pengajuan Pembelian Bahan Ajar (Total, Terbilang, Nama Otomatis, Rekening, TTD sesuai persetujuan)
     */
    public function test_pengajuan_pembelian_bahan_ajar_flow_and_recap(): void
    {
        // Test TerbilangService secara komprehensif
        $this->assertEquals('Nol rupiah', TerbilangService::make(0));
        $this->assertEquals('Sebelas rupiah', TerbilangService::make(11));
        $this->assertEquals('Dua belas rupiah', TerbilangService::make(12));
        $this->assertEquals('Seratus rupiah', TerbilangService::make(100));
        $this->assertEquals('Seratus sebelas rupiah', TerbilangService::make(111));
        $this->assertEquals('Seribu rupiah', TerbilangService::make(1000));
        $this->assertEquals('Satu juta dua ratus ribu rupiah', TerbilangService::make(1200000));
        $this->assertEquals('Dua juta lima ratus ribu rupiah', TerbilangService::make(2500000));
        $this->assertEquals('Satu miliar rupiah', TerbilangService::make(1000000000));

        $this->actingAs($this->guruUser);

        // Submit form pengajuan multi-item dengan norek, ongkir, dll
        $submitData = [
            'type'           => 'Pembelian Bahan Ajar',
            'item_name'      => 'Buku & Flashcard Mandarin',
            'date'           => now()->toDateString(),
            'account_number' => '1234567890',
            'account_name'   => 'Guru Test Pratama',
            'description'    => 'Bahan ajar untuk kelas pemula',
            'items'          => [
                [
                    'name'     => 'Flashcard Hanzi',
                    'qty'      => 2,
                    'price'    => 50000,
                    'shipping' => 10000,
                    'class'    => 'Mandarin Kids A',
                    'link'     => 'https://tokopedia.com/flashcard',
                ],
                [
                    'name'     => 'Buku Tulis Karakter',
                    'qty'      => 3,
                    'price'    => 20000,
                    'shipping' => 5000,
                    'class'    => 'Mandarin Kids A',
                ],
            ],
        ];

        $postRes = $this->from(route('teacher.pengajuan'))->post(route('teacher.pengajuan.store'), $submitData);
        $postRes->assertRedirect(route('teacher.pengajuan'));

        // Cek data tersimpan di DB
        $sub = Submission::where('account_number', '1234567890')->first();
        $this->assertNotNull($sub);
        // Total = (2*50000+10000) + (3*20000+5000) = 110000 + 65000 = 175000
        $this->assertEquals(175000, (int) $sub->amount);

        // Buka halaman cetak pengajuan
        $printRes = $this->get(route('kurikulum.review-pengajuan.print-submission', $sub));
        $printRes->assertStatus(200);
        $printRes->assertSee('FORM PENGAJUAN PEMBELIAN BAHAN AJAR');
        $printRes->assertSee($this->teacher->name);
        $printRes->assertSee('1234567890');
        $printRes->assertSee('Seratus tujuh puluh lima ribu rupiah');

        // Blok TTD: Belum di-approve Kurikulum/Owner/Admin -> tanda tangan belum muncul
        $printRes->assertDontSee('TERVERIFIKASI');

        // Simulasikan persetujuan Kurikulum & Owner
        $sub->update([
            'status'                 => 'Disetujui',
            'curriculum_approved_at' => now(),
            'curriculum_id'          => $this->kurikulumUser->id,
            'owner_approved_at'      => now(),
            'owner_id'               => $this->ownerUser->id,
            'admin_verified_at'      => now(),
            'admin_id'               => $this->adminUser->id,
        ]);

        $printResApproved = $this->get(route('kurikulum.review-pengajuan.print-submission', $sub));
        $printResApproved->assertStatus(200);
        $printResApproved->assertSee('DISETUJUI DIGITAL');
    }

    /**
     * GURU 4: Jadwal Konsultasi (Booking ke Kurikulum & Owner sekaligus, lock double booking, cegah slot lewat, dan Catatan Pertemuan)
     */
    public function test_jadwal_konsultasi_booking_both_and_rules(): void
    {
        $this->actingAs($this->guruUser);

        // Buat slot Kurikulum dan Owner
        $slotCurr = CurriculumConsultationSlot::create([
            'curriculum_user_id' => $this->kurikulumUser->id,
            'owner_role'         => 'Curriculum',
            'date'               => Carbon::tomorrow()->toDateString(),
            'start_time'         => '10:00:00',
            'end_time'           => '11:00:00',
            'status'             => 'Available',
        ]);

        $slotOwner = CurriculumConsultationSlot::create([
            'curriculum_user_id' => $this->ownerUser->id,
            'owner_role'         => 'Owner',
            'date'               => Carbon::tomorrow()->toDateString(),
            'start_time'         => '11:00:00',
            'end_time'           => '12:00:00',
            'status'             => 'Available',
        ]);

        // 1. Buka halaman jadwal konsultasi guru (cek tab catatan pertemuan ada)
        $resIndex = $this->get(route('teacher.jadwal-konsultasi.index'));
        $resIndex->assertStatus(200);
        $resIndex->assertSee('Catatan Pertemuan (Blok 4 Sesi)');

        // 2. Booking KEDUANYA (Kurikulum dan Owner) dalam satu transaksi
        $bookRes = $this->post(route('teacher.jadwal-konsultasi.book'), [
            'booking_type'       => 'both',
            'slot_curriculum_id' => $slotCurr->id,
            'slot_owner_id'      => $slotOwner->id,
            'topic'              => 'Konsultasi Materi & Evaluasi Pembelajaran',
            'class_id'           => $this->class->id,
            'booking_notes'      => 'Mohon review bab 1 sampai 4',
        ]);
        $bookRes->assertSessionHasNoErrors();

        $slotCurr->refresh();
        $slotOwner->refresh();

        $this->assertEquals('Booked', $slotCurr->status);
        $this->assertEquals('Pending', $slotCurr->teacher_booking_status);
        $this->assertEquals($this->teacher->id, $slotCurr->booked_by_teacher_id);

        $this->assertEquals('Booked', $slotOwner->status);
        $this->assertEquals('Pending', $slotOwner->teacher_booking_status);
        $this->assertEquals($this->teacher->id, $slotOwner->booked_by_teacher_id);

        // 3. Tes double booking ditolak jika guru lain mencoba memesan slot yang sudah Booked
        $otherGuruUser = User::create([
            'username' => 'guru_other',
            'name'     => 'Guru Other',
            'email'    => 'guru_other@example.com',
            'password' => bcrypt('password'),
            'level_id' => $this->guruUser->level_id,
            'status'   => 'Active',
        ]);
        $otherTeacher = Teacher::create([
            'user_id' => $otherGuruUser->id,
            'name'    => 'Guru Other',
            'phone'   => '081200000000',
            'status'  => 'Active',
        ]);

        $this->actingAs($otherGuruUser);
        $doubleRes = $this->post(route('teacher.jadwal-konsultasi.book'), [
            'booking_type' => 'single',
            'slot_id'      => $slotCurr->id,
            'topic'        => 'Mencoba Rebutan Slot',
        ]);
        $doubleRes->assertSessionHas('error');

        // 4. Batalkan pengajuan oleh guru pertama
        $this->actingAs($this->guruUser);
        $cancelRes = $this->post(route('teacher.jadwal-konsultasi.cancel', $slotOwner));
        $cancelRes->assertSessionHas('success');
        $slotOwner->refresh();
        $this->assertEquals('Available', $slotOwner->status);
        $this->assertNull($slotOwner->booked_by_teacher_id);
    }

    /**
     * GURU 5: SOP - Sembunyikan card Template Progress Report
     */
    public function test_sop_hides_progress_report_template_card(): void
    {
        $this->actingAs($this->guruUser);
        $res = $this->get(route('teacher.sop'));
        $res->assertStatus(200);
        $res->assertDontSee('Acuan format dari Kurikulum. Pengisian progress report dilakukan di menu Progress Report.');
    }

    /**
     * TAMBAHAN: Attendance & Teaching Log bisa dibuka dan digunakan
     */
    public function test_attendance_and_teaching_log_accessible_and_work(): void
    {
        // Jurnal terkunci 24 jam setelah sesi selesai. Waktu dikunci di hari sesi (Jumat 20 Nov 2026,
        // sesi 14:00-15:00) supaya tes tidak tergantung tanggal hari ini.
        $this->travelTo(Carbon::parse('2026-11-20 16:00:00'));

        $this->actingAs($this->guruUser);

        // Buka Attendance
        $attRes = $this->get(route('teacher.attendance'));
        $attRes->assertStatus(200);

        // Buka Teaching Log
        $logRes = $this->get(route('teacher.teaching-log'));
        $logRes->assertStatus(200);

        // Simpan Jurnal & Absensi (store)
        $storeData = [
            'teaching_teacher_id' => $this->teacher->id,
            'student_names'       => 'Siswa Test',
            'is_last_meeting'     => 'Tidak',
            'start_time'          => '10:00',
            'end_time'            => '11:30',
            'focus_materials'     => ['Listening', 'Speaking'],
            'session_date'        => '2026-11-20',
            'location'            => 'Di Haoyou',
            'class_running'       => 'Berjalan',
            'is_substitute'       => 'Tidak',
            'meeting_number'      => 1,
            'material_taught'     => 'Bab 1 Perkenalan',
            'learning_activities' => 'Mendengarkan audio dan pengulangan',
            'problems'            => 'Siswa agak pemalu di awal sesi',
            'solutions'           => 'Diajak bernyanyi lagu Mandarin',
            'results'             => 'Siswa mulai aktif berbicara',
            'session_score'       => '10',
            'attendance'          => [
                $this->student->id => 'Present',
            ],
        ];

        $saveRes = $this->post(route('teacher.attendance.store', $this->schedule), $storeData);
        $saveRes->assertSessionHasNoErrors();
        $saveRes->assertSessionMissing('error');   // bila ditolak (mis. form terkunci), pesannya tampil di sini

        $journal = TeachingJournal::where('class_id', $this->class->id)->first();
        $this->assertNotNull($journal);
        $this->assertEquals('Bab 1 Perkenalan', $journal->material_taught);
    }

    // ------------------------------------------------------------------
    // Progress Report: 3 tanda tangan berurutan (Guru -> Kurikulum -> Owner)
    // ------------------------------------------------------------------

    private function draftReportForSigning(): ProgressReport
    {
        return ProgressReport::create([
            'student_id'    => $this->student->id,
            'teacher_id'    => $this->teacher->id,
            'enrollment_id' => $this->enrollment->id,
            'status'        => 'Draft',
            'report_type'   => 'Trimester Academic Progress Report',
            'report_period' => 'Nov 2026',
            'content'       => [['meeting' => 1, 'material' => 'Salam Mandarin', 'level' => 'Proficient', 'description' => 'Bagus']],
        ]);
    }

    private function giveSignature(User $user, string $name): void
    {
        Storage::disk('public')->put("signatures/{$name}.png", base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='
        ));
        $user->update(['signature_path' => "signatures/{$name}.png"]);
    }

    public function test_progress_report_submit_requires_teacher_signature(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $report = $this->draftReportForSigning();

        $this->actingAs($this->guruUser)
            ->post(route('teacher.progress-report.submit-all'), ['class_id' => $this->class->id])
            ->assertSessionHas('error');

        $report->refresh();
        $this->assertEquals('Draft', $report->status);
        $this->assertNull($report->teacher_signed_at);
    }

    public function test_progress_report_three_signatures_flow(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $this->giveSignature($this->guruUser, 'guru');
        $this->giveSignature($this->kurikulumUser, 'kurikulum');
        $this->giveSignature($this->ownerUser, 'owner');
        $report = $this->draftReportForSigning();

        // 1. Guru mengirim -> TTD guru otomatis terbubuhkan
        $this->actingAs($this->guruUser)
            ->post(route('teacher.progress-report.submit-all'), ['class_id' => $this->class->id]);
        $report->refresh();
        $this->assertEquals('Submitted', $report->status);
        $this->assertNotNull($report->teacher_signed_at);
        $this->assertEquals('signatures/guru.png', $report->teacher_signature_path);

        $doc = ProgressReportDocument::data($report);
        $this->assertNotNull($doc['teacher_signature']);
        $this->assertNull($doc['curriculum_signature']);
        $this->assertNull($doc['owner_signature']);

        // 2. Kurikulum ACC -> TTD kurikulum terbubuhkan
        $this->actingAs($this->kurikulumUser)
            ->patch(route('kurikulum.review-pengajuan.report', $report), ['decision' => 'Approved']);
        $report->refresh();
        $this->assertNotNull($report->reviewed_at);
        $this->assertEquals('signatures/kurikulum.png', $report->curriculum_signature_path);

        $doc = ProgressReportDocument::data($report);
        $this->assertNotNull($doc['teacher_signature']);
        $this->assertNotNull($doc['curriculum_signature']);
        $this->assertNull($doc['owner_signature']);

        // 3. Owner TTD -> lengkap 3 tanda tangan
        $this->actingAs($this->ownerUser)
            ->post(route('owner.ttd.report', $report));
        $report->refresh();
        $this->assertNotNull($report->owner_signed_at);

        $doc = ProgressReportDocument::data($report);
        $this->assertNotNull($doc['teacher_signature']);
        $this->assertNotNull($doc['curriculum_signature']);
        $this->assertNotNull($doc['owner_signature']);
        $this->assertTrue($doc['is_signed']);
    }

    public function test_progress_report_returned_by_kurikulum_clears_teacher_signature(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $this->giveSignature($this->guruUser, 'guru');
        $report = $this->draftReportForSigning();

        $this->actingAs($this->guruUser)
            ->post(route('teacher.progress-report.submit-all'), ['class_id' => $this->class->id]);

        $this->actingAs($this->kurikulumUser)
            ->patch(route('kurikulum.review-pengajuan.report', $report->refresh()), [
                'decision' => 'Rejected',
                'note'     => 'Perbaiki deskripsi',
            ]);

        $report->refresh();
        $this->assertEquals('Draft', $report->status);
        $this->assertNull($report->teacher_signed_at);
        $this->assertNull($report->teacher_signature_path);
    }

    // ------------------------------------------------------------------
    // Review Pengajuan Kurikulum: filter guru + bulan / tanggal di semua tab
    // ------------------------------------------------------------------

    public function test_review_pengajuan_filters_by_teacher_and_period_without_error(): void
    {
        $this->actingAs($this->kurikulumUser);

        $queries = [
            ['tab' => 'material', 'guru' => $this->teacher->id, 'bulan' => '2026-11'],
            ['tab' => 'jurnal', 'guru' => $this->teacher->id, 'dari' => '2026-11-01', 'sampai' => '2026-11-30', 'jurnal_late' => '1'],
            ['tab' => 'report', 'dari' => '2026-11-30', 'sampai' => '2026-11-01'],   // terbalik -> ditukar otomatis
            ['tab' => 'cuti', 'bulan' => 'bukan-bulan'],                               // tidak valid -> diabaikan
            ['tab' => 'sertifikat', 'guru' => 999999],
            ['tab' => 'pengajuan', 'bulan' => '2026-12', 'jurnal_late' => '0'],
        ];

        foreach ($queries as $query) {
            $this->get(route('kurikulum.review-pengajuan', $query))
                ->assertOk()
                ->assertSee('Semua Guru');
        }
    }

    // ------------------------------------------------------------------
    // Riwayat pengajuan: tetap ada walaupun sudah selesai / TTD lengkap
    // ------------------------------------------------------------------

    public function test_riwayat_pengajuan_keeps_completed_submissions_for_kurikulum_and_guru(): void
    {
        // Kunci tanggal di pertengahan bulan supaya now()->subDays(3) selalu berada di bulan yang sama dengan now()
        $this->travelTo(Carbon::parse('2026-11-20 10:00:00'));

        $report = ProgressReport::create([
            'student_id'      => $this->student->id,
            'teacher_id'      => $this->teacher->id,
            'enrollment_id'   => $this->enrollment->id,
            'status'          => 'Published',
            'report_type'     => 'Trimester Academic Progress Report',
            'report_period'   => 'Nov 2026',
            'content'         => [],
            'submitted_at'    => now()->subDays(3),
            'teacher_signed_at' => now()->subDays(3),
            'reviewed_at'     => now()->subDays(2),
            'owner_signed_at' => now()->subDay(),
        ]);

        // Kurikulum melihat laporan yang sudah TTD lengkap di riwayat (bukan di antrean review)
        $this->actingAs($this->kurikulumUser)
            ->get(route('kurikulum.riwayat-pengajuan'))
            ->assertOk()
            ->assertSee('Progress Report')
            ->assertSee('Selesai')
            ->assertSee('3 TTD lengkap');

        // Filter status & jenis & bulan tidak error
        $this->get(route('kurikulum.riwayat-pengajuan', ['jenis' => 'report', 'status' => 'selesai', 'bulan' => now()->format('Y-m'), 'guru' => $this->teacher->id]))
            ->assertOk()
            ->assertSee('3 TTD lengkap');

        // Guru yang bersangkutan juga melihat riwayatnya sendiri
        $this->actingAs($this->guruUser)
            ->get(route('teacher.riwayat-pengajuan'))
            ->assertOk()
            ->assertSee('3 TTD lengkap');
    }

    // ------------------------------------------------------------------
    // Template Progress Report untuk program PRIVATE (per Paket Private)
    // ------------------------------------------------------------------

    public function test_progress_report_template_supports_private_packages(): void
    {
        $pkg = PrivatePackage::create([
            'package_name'     => 'VIP Test',
            'duration_minutes' => 60,
            'duration_months'  => 3,
            'total_meetings'   => 8,
            'min_students'     => 1,
            'max_students'     => 1,
            'price'            => 1000000,
            'is_active'        => true,
        ]);

        // Jadikan kelas fixture sebagai kelas private (kelas private tidak punya level_id)
        DB::table('classes')->where('id', $this->class->id)->update(['private_package_id' => $pkg->id, 'level_id' => null]);

        // Belum ada template private: tidak ditemukan, pesan guru menyebut paketnya
        $this->assertNull(ProgressReportTemplate::forClass($this->class->id));
        $this->assertStringContainsString('VIP Test', ProgressReportTemplate::programLabelForClass($this->class->id));

        // Kurikulum melihat paket private di halaman template dan membuat templatenya
        $this->actingAs($this->kurikulumUser)
            ->get(route('kurikulum.report-template.index'))
            ->assertOk()
            ->assertSee('Program Private')
            ->assertSee('Private VIP Test');

        $this->post(route('kurikulum.report-template.store'), [
            'name'               => 'Private VIP Test',
            'private_package_id' => $pkg->id,
        ])->assertSessionHasNoErrors();

        $tpl = ProgressReportTemplate::where('private_package_id', $pkg->id)->first();
        $this->assertNotNull($tpl);
        $this->assertNull($tpl->program_category_id);
        $this->assertNull($tpl->program_level_id);

        // Template masih kosong -> belum dipakai guru
        $this->assertNull(ProgressReportTemplate::forClass($this->class->id));

        ProgressReportTemplateMeeting::create(['template_id' => $tpl->id, 'meeting_number' => 1, 'materials' => 'Perkenalan diri']);

        $found = ProgressReportTemplate::forClass($this->class->id);
        $this->assertNotNull($found);
        $this->assertEquals($tpl->id, $found->id);

        // Template untuk paket yang sama tidak boleh ganda
        $this->post(route('kurikulum.report-template.store'), [
            'name'               => 'Private VIP Test (lagi)',
            'private_package_id' => $pkg->id,
        ])->assertSessionHasErrors('name');
    }

    // ------------------------------------------------------------------
    // Notifikasi progress report di PERTEMUAN TERAKHIR: harus sudah tampil di siswa paling lambat H+2
    // (hanya pengingat, tidak ada penguncian). Kelas fixture berakhir 2026-12-20.
    // ------------------------------------------------------------------

    public function test_progress_report_last_meeting_notification_h_plus_2(): void
    {
        $feed = function (string $now) {
            $this->travelTo(Carbon::parse($now));
            Cache::flush();   // bell dicache 60 detik per guru

            return TeacherNotificationService::for($this->teacher->fresh())->all()->where('type', 'progress_last_meeting')->values();
        };

        // Sebelum H-1: belum ada notifikasi
        $this->assertCount(0, $feed('2026-12-18 09:00:00'));

        // H-1: pengingat dini "pertemuan terakhir besok"
        $n = $feed('2026-12-19 09:00:00');
        $this->assertCount(1, $n);
        $this->assertStringContainsString('besok', $n->first()['title']);
        $this->assertStringContainsString('tampil di siswa', $n->first()['note']);
        $this->assertStringContainsString('H+2', $n->first()['note']);
        $this->assertTrue($n->first()['actionable']);

        // H: hari pertemuan terakhir
        $n = $feed('2026-12-20 09:00:00');
        $this->assertCount(1, $n);
        $this->assertStringContainsString('Hari ini pertemuan terakhir', $n->first()['title']);

        // H+1: sisa 1 hari menuju H+2
        $n = $feed('2026-12-21 09:00:00');
        $this->assertCount(1, $n);
        $this->assertStringContainsString('selesaikan progress report', $n->first()['title']);
        $this->assertStringContainsString('sisa 1 hari', $n->first()['note']);

        // H+2: hari target
        $n = $feed('2026-12-22 09:00:00');
        $this->assertCount(1, $n);
        $this->assertStringContainsString('hari ini', $n->first()['note']);

        // Lewat H+2: tetap hanya pengingat (tidak ada kunci), kata-katanya "terlambat"
        $n = $feed('2026-12-24 09:00:00');
        $this->assertCount(1, $n);
        $this->assertStringContainsString('Terlambat dari target H+2', $n->first()['title']);
        $this->assertStringContainsString('terlambat 2 hari', $n->first()['note']);
        $this->assertStringNotContainsString('TERKUNCI', $n->first()['title']);

        // Setelah report dikirim ke Kurikulum, notifikasi hilang sendiri
        ProgressReport::create([
            'student_id'    => $this->student->id,
            'teacher_id'    => $this->teacher->id,
            'enrollment_id' => $this->enrollment->id,
            'status'        => 'Submitted',
            'report_type'   => 'Trimester Academic Progress Report',
            'report_period' => 'Des 2026',
            'content'       => [],
            'submitted_at'  => '2026-12-21 10:00:00',
        ]);
        $this->assertCount(0, $feed('2026-12-24 09:00:00'));
    }
}
