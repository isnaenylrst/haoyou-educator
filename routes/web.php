<?php

use Illuminate\Support\Facades\Route;


// ===== siswa =====
use App\Http\Controllers\AuthController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\CalonSiswa\PendaftaranController;
use App\Http\Controllers\Siswa\SiswaDashboardController;
use App\Http\Controllers\Siswa\SiswaLearningController;
use App\Http\Controllers\Siswa\SelfLearningVideoStreamController;
use App\Http\Controllers\Siswa\BookingController;
use App\Http\Controllers\Siswa\StudentCertificateController;
use App\Http\Controllers\Siswa\VocabController;
use App\Http\Controllers\ProfilController;
use App\Http\Controllers\Siswa\VocabGuideVideoController;
use App\Http\Controllers\Siswa\GrammarController;
use App\Http\Controllers\Siswa\BelajarMandiriController;
use App\Http\Controllers\Siswa\SelfStudyCertificateController;
use App\Http\Controllers\NotificationController;

// ===== KURIKULUM =====
use App\Http\Controllers\Kurikulum\DashboardController;
use App\Http\Controllers\Kurikulum\SopController;
use App\Http\Controllers\Kurikulum\DocumentTemplateController;
use App\Http\Controllers\Kurikulum\MaterialController;
use App\Http\Controllers\Kurikulum\LetterController;
use App\Http\Controllers\Kurikulum\MonitoringController;
use App\Http\Controllers\Kurikulum\SelfStudyMonitoringController;
use App\Http\Controllers\Kurikulum\JadwalKonsultasiController;
use App\Http\Controllers\Kurikulum\ReviewPengajuanController;
use App\Http\Controllers\Kurikulum\TugasKelasController as KurikulumTugasKelasController;
use App\Http\Controllers\Kurikulum\ReportTemplateController;
use App\Http\Controllers\Kurikulum\KetersediaanGuruController;
use App\Http\Controllers\Kurikulum\VideoController as KurikulumVideoController;
use App\Http\Controllers\Kurikulum\TeacherObservationController;
use App\Http\Controllers\Kurikulum\StudentLearningRequestController as KurikulumStudentLearningRequestController;
use App\Http\Controllers\Kurikulum\TrainingMaterialController as KurikulumTrainingMaterialController;
use App\Http\Controllers\Kurikulum\ConsultationResultController as KurikulumConsultationResultController;
use App\Http\Controllers\Kurikulum\RiwayatPengajuanController;
use App\Http\Controllers\Owner\SelfLearningVideoController as KurikulumSelfLearningVideoController;
use App\Http\Controllers\Owner\SelfStudySettingController as KurikulumSelfStudySettingController;

// ===== ADMIN =====
// Dashboard pakai alias supaya tidak bentrok dengan Kurikulum\DashboardController
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\CalonSiswa\CalonSiswaController;
use App\Http\Controllers\Admin\CalonSiswa\ConvertController;
use App\Http\Controllers\Admin\SiswaController;
use App\Http\Controllers\Admin\KelasController;
use App\Http\Controllers\Admin\JadwalController;
use App\Http\Controllers\Admin\JurnalMengajarController;
use App\Http\Controllers\Admin\ProgressReportController;
use App\Http\Controllers\Admin\KurikulumMateriController;
use App\Http\Controllers\Admin\DokumenController;
use App\Http\Controllers\Admin\KurikulumController;
use App\Http\Controllers\Admin\GuruController;
use App\Http\Controllers\Admin\PembayaranController;
use App\Http\Controllers\Admin\ProgramLevelController;
use App\Http\Controllers\Admin\Pengaturan\PengaturanController;
use App\Http\Controllers\Admin\Pengaturan\TemplatePrintController;
use App\Http\Controllers\Admin\PaymentInvoiceController;
use App\Http\Controllers\Admin\SubmissionRekapController;
use App\Http\Controllers\Admin\OperationalExpenseController;
use App\Http\Controllers\Admin\RetentionController;
use App\Http\Controllers\Admin\StudentLearningRequestController as AdminStudentLearningRequestController;
use App\Http\Controllers\Admin\TrainingMaterialController as AdminTrainingMaterialController;
use App\Http\Controllers\Admin\AdminNotificationController;
use App\Http\Controllers\Admin\FollowUpTemplateController;
use App\Http\Controllers\Admin\LandingPageController;
use App\Http\Controllers\Admin\FollowUpStatusController;
use App\Http\Controllers\Admin\PoinSiswaController;
use App\Http\Controllers\Admin\LetterController as AdminLetterController;


// ===== GURU =====
use App\Http\Controllers\Guru\NotifikasiController as GuruNotifikasiController;
use App\Http\Controllers\Guru\SopController as GuruSopController;
use App\Http\Controllers\Guru\MaterialController as GuruMaterialController;
use App\Http\Controllers\Guru\KelasController as GuruKelasController;
use App\Http\Controllers\Guru\AttendanceController as GuruAttendanceController;
use App\Http\Controllers\Guru\ProgressReportController as GuruProgressReportController;
use App\Http\Controllers\Guru\ScheduleController as GuruScheduleController;
use App\Http\Controllers\Guru\TeachingLogController as GuruTeachingLogController;
use App\Http\Controllers\Guru\CutiController as GuruCutiController;
use App\Http\Controllers\Guru\DashboardController as GuruDashboardController;
use App\Http\Controllers\Guru\TugasKelasController as GuruTugasKelasController;
use App\Http\Controllers\Guru\AvailabilityController as GuruAvailabilityController;
use App\Http\Controllers\Guru\CertificateController as GuruCertificateController;
use App\Http\Controllers\Guru\SuratController as GuruSuratController;
use App\Http\Controllers\Guru\SubmissionController as GuruSubmissionController;
use App\Http\Controllers\Guru\VideoController as GuruVideoController;
use App\Http\Controllers\Guru\ObservationController as GuruObservationController;
use App\Http\Controllers\Guru\TrainingMaterialController as GuruTrainingMaterialController;
use App\Http\Controllers\Guru\ConsultationResultController as GuruConsultationResultController;
use App\Http\Controllers\Guru\RequestBelajarController as GuruRequestBelajarController;
use App\Http\Controllers\Guru\ReplacementOfferController;
use App\Http\Controllers\Guru\CertificateCategoryController;
use App\Http\Controllers\Guru\RiwayatPengajuanController as GuruRiwayatPengajuanController;

// ===== OWNER =====
use App\Http\Controllers\Owner\DashboardController as OwnerDashboardController;
use App\Http\Controllers\Owner\AccessController as OwnerAccessController;
use App\Http\Controllers\Owner\TrainingMaterialController as OwnerTrainingMaterialController;
use App\Http\Controllers\Owner\ConsultationController as OwnerConsultationController;
use App\Http\Controllers\Owner\SignatureQueueController as OwnerSignatureQueueController;
use App\Http\Controllers\Owner\SubmissionRecapController as OwnerSubmissionRecapController;
use App\Http\Controllers\Owner\SelfLearningVideoController as OwnerSelfLearningVideoController;
use App\Http\Controllers\Owner\SelfStudySettingController as OwnerSelfStudySettingController;

use App\Http\Controllers\SuratMasukController;
/*
|--------------------------------------------------------------------------
| LANDING PAGE
|--------------------------------------------------------------------------
*/

Route::get('/', [LandingController::class, 'index'])
    ->name('landing');

Route::get('/konsultasi-gratis', [LandingController::class, 'konsultasiGratis'])
    ->name('konsultasi.gratis');

Route::post('/trial-gratis', [LandingController::class, 'trialGratis'])->name('trial.gratis');

/*
|--------------------------------------------------------------------------
| LOGIN
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {

    Route::get('/login', [AuthController::class, 'index'])
        ->name('login');

    Route::post('/login', [AuthController::class, 'login'])
        ->name('login.process');
});

/*
|--------------------------------------------------------------------------
| LOGOUT
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {

    // DOKUMEN PROGRESS REPORT (pratinjau, PDF, edit sebelum final) - hak akses dicek di controller
    Route::get('/progress-report-dokumen/{report}', [\App\Http\Controllers\ProgressReportDocumentController::class, 'show'])
        ->name('progress-report.document');
    Route::get('/progress-report-dokumen/{report}/pdf', [\App\Http\Controllers\ProgressReportDocumentController::class, 'pdf'])
        ->name('progress-report.document.pdf');
    Route::get('/progress-report-dokumen/{report}/edit', [\App\Http\Controllers\ProgressReportDocumentController::class, 'edit'])
        ->name('progress-report.document.edit');
    Route::put('/progress-report-dokumen/{report}', [\App\Http\Controllers\ProgressReportDocumentController::class, 'update'])
        ->name('progress-report.document.update');

    Route::post('/logout', [AuthController::class, 'logout'])
        ->name('logout');

    // Notifikasi Global (Guru, Kurikulum, Owner, Admin, Siswa)
    Route::get('/notifications/{id}/read', [NotificationController::class, 'read'])
        ->name('notifications.read');
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllRead'])
        ->name('notifications.mark-all-read');

    // PROFIL (Bisa diakses semua role: Guru, Kurikulum, Owner, Admin, Siswa)
    Route::get('/profil', [ProfilController::class, 'index'])
        ->name('profil.index');
    Route::put('/profil', [ProfilController::class, 'update'])
        ->name('profil.update');
    Route::put('/profil/password', [ProfilController::class, 'updatePassword'])
        ->name('profil.password');
    Route::delete('/profil/foto', [ProfilController::class, 'destroyFoto'])
        ->name('profil.foto.destroy');
    Route::match(['post', 'put'], '/profil/signature', [ProfilController::class, 'updateSignature'])
        ->name('profil.signature');
    Route::delete('/profil/signature', [ProfilController::class, 'destroySignature'])
        ->name('profil.signature.destroy');
});

/*
|--------------------------------------------------------------------------
| PENDAFTARAN CALON SISWA
|--------------------------------------------------------------------------
*/

Route::get('/daftar', [PendaftaranController::class, 'create'])
    ->name('pendaftaran.create');

Route::post('/daftar', [PendaftaranController::class, 'store'])
    ->name('pendaftaran.store');

Route::get('/daftar/sukses', [PendaftaranController::class, 'sukses'])
    ->name('pendaftaran.sukses');

/*
|--------------------------------------------------------------------------
| VERIFIKASI SERTIFIKAT (publik, tujuan QR code di sertifikat)
|--------------------------------------------------------------------------
*/

Route::get('/verifikasi-sertifikat/{code}', [StudentCertificateController::class, 'verify'])
    ->name('certificates.verify');

/*
|--------------------------------------------------------------------------
| AREA SISWA
|--------------------------------------------------------------------------
| Wajib login + role Student.
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:Student'])->group(function () {

    Route::get('/dashboard', [SiswaDashboardController::class, 'dashboard'])
        ->name('dashboard');

    Route::get('/program-belajar', [SiswaDashboardController::class, 'program'])
        ->name('program.index');

    Route::get('/program-belajar/materi/{material}/lihat', [SiswaDashboardController::class, 'materiLihat'])
        ->name('program.materi.lihat');

    Route::get('/program-belajar/materi/{material}/unduh', [SiswaDashboardController::class, 'materiUnduh'])
        ->name('program.materi.unduh');

    Route::get('/kelas-saya', [SiswaDashboardController::class, 'kelasSaya'])
        ->name('kelassaya.index');

    // NOTIFIKASI
    Route::get('/notifikasi', [SiswaDashboardController::class, 'notifikasi'])
        ->name('notifikasi.index');

    Route::post('/notifikasi/tandai-dibaca', [SiswaDashboardController::class, 'notifikasiTandaiDibaca'])
        ->name('notifikasi.read-all');

    // PROGRESS REPORT (disetujui Kurikulum)
    Route::get('/progress-report', [SiswaLearningController::class, 'progresReport'])
        ->name('progresreport.index');

    Route::get('/progress-report/view', [SiswaLearningController::class, 'progresReport'])
        ->name('progress-report.index');

    Route::get('/progress-report/{report}/download', [SiswaLearningController::class, 'downloadProgressReport'])
        ->name('progresreport.download');

    // SERTIFIKAT (disetujui Kurikulum)
    Route::get('/sertifikat', [SiswaLearningController::class, 'sertifikat'])
        ->name('sertifikat.index');

    Route::get('/sertifikat/{certificate}/download', [SiswaLearningController::class, 'downloadSertifikat'])
        ->name('sertifikat.download');

    

     // SERTIFIKAT OTOMATIS (HSK)
    Route::prefix('student/certificates')->name('student.certificates.')->group(function () {
        Route::get('/', [StudentCertificateController::class, 'index'])->name('index');
        Route::post('/', [StudentCertificateController::class, 'store'])->name('store');
        Route::get('/{certificate}/download', [StudentCertificateController::class, 'download'])->name('download');
    }); 

    // SERTIFIKAT BELAJAR MANDIRI
    Route::prefix('student/belajar-mandiri/sertifikat')->name('student.mandiri-certificates.')
    ->middleware('selfstudy')->group(function () {
        Route::post('/', [SelfStudyCertificateController::class, 'store'])->name('store');
        Route::get('/{certificate}/download', [SelfStudyCertificateController::class, 'download'])->name('download');
    });

    // STREAM VIDEO 
    Route::get('/video/{video}/stream', [SiswaLearningController::class, 'streamVideo'])
        ->name('video.stream');

    // BELAJAR MANDIRI (hub)
    Route::get('/belajar-mandiri', [BelajarMandiriController::class, 'index'])
       ->middleware('selfstudy') 
       ->name('student.mandiri.index');

     // Stream video tutorial Self Learning (hanya video aktif)
    Route::get('/student/self-learning/video/{video}/stream', [SelfLearningVideoStreamController::class, 'stream'])
        ->name('student.self-video.stream');

    // BELAJAR VOCAB
    Route::prefix('student/belajar-vocab')->name('student.vocab.')
        ->middleware('selfstudy')->group(function () {

        Route::get('panduan', [VocabController::class, 'guide'])->name('guide');

        Route::get('study-plan', [VocabController::class, 'plan'])->name('plan');
        Route::post('study-plan', [VocabController::class, 'planSave'])->name('plan.save');

        Route::get('vocab-list', [VocabController::class, 'list'])->name('list');

        Route::get('test/{type?}', [VocabController::class, 'test'])->name('test')
        ->where('type', 'reading|listening|writing');
        Route::post('test/{type}/answer', [VocabController::class, 'answer'])->name('test.answer');
        Route::get('test/{type}/pending', [VocabController::class, 'pending'])->name('test.pending');
        Route::post('test/{type}/reset', [VocabController::class, 'reset'])->name('test.reset');

        Route::get('vocab-traps', [VocabController::class, 'traps'])->name('traps');
        Route::post('vocab-traps/{word}/paham', [VocabController::class, 'understood'])->name('traps.understood');

        Route::get('materi', [VocabController::class, 'materi'])->name('materi');
        Route::get('materi/{material}/lihat', [VocabController::class, 'materiLihat'])->name('materi.lihat');
        Route::get('materi/{material}/unduh', [VocabController::class, 'materiUnduh'])->name('materi.unduh');
    });

    // Tempel di dalam grup SISWA (role:Student)
    Route::prefix('surat-masuk')->name('surat-masuk.')->controller(SuratMasukController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::patch('/baca-semua', 'readAll')->name('read-all');
        Route::get('/{document}', 'show')->name('show');
        Route::get('/{document}/download', 'download')->name('download');
        Route::patch('/{document}/baca', 'read')->name('read');
    });

    //BELAJAR GRAMMAR
    Route::prefix('student/grammar')->name('student.grammar.')
        ->middleware('selfstudy')->group(function () {
    Route::get('/guide', [GrammarController::class, 'guide'])->name('guide');
    Route::get('/list',  [GrammarController::class, 'list'])->name('list');
    Route::post('/list/{no}/toggle', [GrammarController::class, 'toggle'])->name('toggle');

    Route::get('/traps', [GrammarController::class, 'traps'])->name('traps');

    Route::get('/test',  [GrammarController::class, 'test'])->name('test');
    Route::post('/test/{no}/answer', [GrammarController::class, 'answer'])->name('test.answer');
});
});

//     // BOOKING KELAS
//     Route::get('/booking', [BookingController::class, 'index'])
//         ->name('booking.index');

//     Route::post('/booking/privat', [BookingController::class, 'storePrivate'])
//         ->name('booking.privat.store');

//     Route::patch('/booking/privat/{booking}/reschedule', [BookingController::class, 'reschedulePrivate'])
//         ->name('booking.privat.reschedule');

//     Route::post('/booking/reguler/{class}', [BookingController::class, 'daftarReguler'])
//         ->name('booking.reguler.daftar');

//     Route::post('/booking/request-privat', [BookingController::class, 'requestPrivate'])
//         ->name('booking.request.privat');

//     Route::post('/booking/request-reguler', [BookingController::class, 'requestReguler'])
//         ->name('booking.request.reguler');
// });

/*
|--------------------------------------------------------------------------
| KURIKULUM
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:Curriculum'])
    ->prefix('kurikulum')
    ->name('kurikulum.')
    ->group(function () {

        /*
        |--------------------------------------------------------------------------
        | Dashboard
        |--------------------------------------------------------------------------
        */

        Route::get('/dashboard', [DashboardController::class, 'index'])
            ->name('dashboard');

        /*
        |--------------------------------------------------------------------------
        | SOP
        |--------------------------------------------------------------------------
        */

        // Halaman SOP
        Route::get('/sop', [SopController::class, 'index'])
            ->name('sop');

        // Upload SOP Baru
        Route::post('/sop', [SopController::class, 'store'])
            ->name('sop.store');

        // Lihat SOP di Browser
        Route::get('/sop/{document}', [SopController::class, 'show'])
            ->name('sop.show');

        // Upload Ulang SOP
        Route::put('/sop/{document}', [SopController::class, 'update'])
            ->name('sop.update');

        // Download SOP
        Route::get('/sop/{document}/download', [SopController::class, 'download'])
            ->name('sop.download');

        // Hapus SOP
        Route::delete('/sop/{document}', [SopController::class, 'destroy'])
            ->name('sop.destroy');

        /*
        |--------------------------------------------------------------------------
        | TEMPLATE PROGRESS REPORT
        |--------------------------------------------------------------------------
        */

        Route::post(
            '/template/upload',
            [DocumentTemplateController::class, 'store']
        )->name('template.upload');

        Route::put(
            '/template/{documentTemplate}',
            [DocumentTemplateController::class, 'update']
        )->name('template.update');

        Route::get(
            '/template/{documentTemplate}/download',
            [DocumentTemplateController::class, 'download']
        )->name('template.download');

        Route::delete(
            '/template/{documentTemplate}',
            [DocumentTemplateController::class, 'destroy']
        )->name('template.destroy');

        /*
        |--------------------------------------------------------------------------
        | MATERIAL
        |--------------------------------------------------------------------------
        */

        Route::get('/materi', [MaterialController::class, 'index'])
            ->name('materi');

        Route::post('/materi', [MaterialController::class, 'store'])
            ->name('materi.store');

        Route::put('/materi/{material}', [MaterialController::class, 'update'])
            ->name('materi.update');

        Route::delete('/materi/{material}', [MaterialController::class, 'destroy'])
            ->name('materi.destroy');

        Route::get('/materi/{material}/download', [MaterialController::class, 'download'])
            ->name('materi.download');

        Route::get('/materi/{material}/download/{type}', [MaterialController::class, 'downloadAttachment'])
            ->name('materi.download-attachment');

        Route::get('/materi/{material}/preview', [MaterialController::class, 'preview'])
            ->name('materi.preview');

        // Pemberitahuan Surat
        Route::get('/surat', [LetterController::class, 'index'])->name('surat');
        Route::post('/surat', [LetterController::class, 'store'])->name('surat.store');
        Route::put('/surat/{document}', [LetterController::class, 'update'])->name('surat.update');
        Route::get('/surat/{document}/berkas', [LetterController::class, 'file'])->name('surat.file');
        Route::get('/surat/{document}/download', [LetterController::class, 'download'])->name('surat.download');
        Route::delete('/surat/{document}', [LetterController::class, 'destroy'])->name('surat.destroy');

        // Monitoring Guru
        Route::get('/monitoring', [MonitoringController::class, 'index'])
            ->name('monitoring');

        // Monitoring Belajar Mandiri (Vocab + Grammar, hanya baca)
        Route::get('/belajar-mandiri', [SelfStudyMonitoringController::class, 'index'])
            ->name('belajar-mandiri.index');
        Route::get('/belajar-mandiri/analisis', [SelfStudyMonitoringController::class, 'analysis'])
            ->name('belajar-mandiri.analisis');
        Route::get('/belajar-mandiri/siswa/{student}', [SelfStudyMonitoringController::class, 'show'])
            ->name('belajar-mandiri.show');
        
         // Video Self Learning (tampil di Panduan Belajar Mandiri siswa)
        Route::get('/self-learning', [KurikulumSelfLearningVideoController::class, 'index'])->name('self-learning.index');
        Route::post('/self-learning', [KurikulumSelfLearningVideoController::class, 'store'])->name('self-learning.store');
        Route::put('/self-learning/{video}', [KurikulumSelfLearningVideoController::class, 'update'])->name('self-learning.update');
        Route::patch('/self-learning/{video}/aktif', [KurikulumSelfLearningVideoController::class, 'toggle'])->name('self-learning.toggle');
        Route::delete('/self-learning/{video}', [KurikulumSelfLearningVideoController::class, 'destroy'])->name('self-learning.destroy');
        Route::get('/self-learning/{video}/stream', [KurikulumSelfLearningVideoController::class, 'stream'])->name('self-learning.stream');

        // Pengaturan nilai Sertifikat Belajar Mandiri (batas lulus & bobot)
        Route::get('/pengaturan-nilai-mandiri', [KurikulumSelfStudySettingController::class, 'edit'])
            ->name('self-study.settings');
        Route::put('/pengaturan-nilai-mandiri', [KurikulumSelfStudySettingController::class, 'update'])
            ->name('self-study.settings.update');

        // JADWAL KONSULTASI
        Route::get('/jadwal-konsultasi', [JadwalKonsultasiController::class, 'index'])
            ->name('jadwal-konsultasi');

        Route::post('/jadwal-konsultasi', [JadwalKonsultasiController::class, 'store'])
            ->name('jadwal-konsultasi.store');

        Route::patch('/jadwal-konsultasi/{consultation}', [JadwalKonsultasiController::class, 'update'])
            ->name('jadwal-konsultasi.update');

        Route::patch('/jadwal-konsultasi/{consultation}/complete', [JadwalKonsultasiController::class, 'complete'])
            ->name('jadwal-konsultasi.complete');

        Route::patch('/jadwal-konsultasi/{consultation}/cancel', [JadwalKonsultasiController::class, 'cancel'])
            ->name('jadwal-konsultasi.cancel');

        Route::delete('/jadwal-konsultasi/{consultation}', [JadwalKonsultasiController::class, 'destroy'])
            ->name('jadwal-konsultasi.destroy');

        // Slot Available Konsultasi Kurikulum
        Route::post('/jadwal-konsultasi/slots', [JadwalKonsultasiController::class, 'storeSlot'])
            ->name('jadwal-konsultasi.slots.store');
        Route::put('/jadwal-konsultasi/slots/{slot}', [JadwalKonsultasiController::class, 'updateSlot'])
            ->name('jadwal-konsultasi.slots.update');
        Route::delete('/jadwal-konsultasi/slots/{slot}', [JadwalKonsultasiController::class, 'destroySlot'])
            ->name('jadwal-konsultasi.slots.destroy');
        Route::post('/jadwal-konsultasi/slots/{slot}/confirm', [JadwalKonsultasiController::class, 'confirmBooking'])
            ->name('jadwal-konsultasi.slots.confirm');

        /*
        | REVIEW PENGAJUAN
        */

        Route::get('/review-pengajuan', [ReviewPengajuanController::class, 'index'])
            ->name('review-pengajuan');

        Route::patch('/review-pengajuan/sesi/{teachingJournal}/ack', [ReviewPengajuanController::class, 'ackSession'])
            ->name('review-pengajuan.ack-session');

        //Route::post('/review-pengajuan/sesi/{classSchedule}/reminder', [ReviewPengajuanController::class, 'sendReminder'])
            //->name('review-pengajuan.reminder');

        Route::patch('/review-pengajuan/material/{teacherMaterial}', [ReviewPengajuanController::class, 'reviewMaterial'])
            ->name('review-pengajuan.material');

        Route::patch('/review-pengajuan/jurnal/{teachingJournal}', [ReviewPengajuanController::class, 'reviewJournal'])
            ->name('review-pengajuan.journal');

        Route::patch('/review-pengajuan/progress-report/{progressReport}', [ReviewPengajuanController::class, 'reviewReport'])
            ->name('review-pengajuan.report');

        Route::patch('/review-pengajuan/cuti/{teacherLeave}', [ReviewPengajuanController::class, 'reviewLeave'])
            ->name('review-pengajuan.leave');

          Route::get('/review-pengajuan/berkas/{type}/{id}', [ReviewPengajuanController::class, 'file'])
            ->whereIn('type', ['lp', 'ppt', 'report', 'cert', 'cuti', 'receipt'])
            ->whereNumber('id')
            ->name('review-pengajuan.file');

        // Review sertifikat buatan guru (ACC / tolak)
        Route::patch('/review-pengajuan/sertifikat/{certificate}', [ReviewPengajuanController::class, 'reviewCertificate'])
            ->name('review-pengajuan.certificate');

        // Buka kembali progress report yang lewat batas H+3
        Route::post('/review-pengajuan/enrollment/{enrollment}/reopen-report', [ReviewPengajuanController::class, 'reopenReport'])
            ->name('review-pengajuan.reopen-report');

        // Buka kunci jurnal yang lewat batas 24 jam
        Route::post('/review-pengajuan/unlock-journal', [ReviewPengajuanController::class, 'unlockJournal'])
            ->name('review-pengajuan.unlock-journal');

        // Tolak permohonan buka kunci jurnal
        Route::post('/review-pengajuan/reject-unlock-journal', [ReviewPengajuanController::class, 'rejectUnlockJournal'])
            ->name('review-pengajuan.reject-unlock-journal');

        // Review Reimburse & Pembelian Bahan Ajar (Poin 5)
        Route::patch('/review-pengajuan/submission/{submission}', [ReviewPengajuanController::class, 'reviewSubmission'])
            ->name('review-pengajuan.submission');

        Route::get('/riwayat-pengajuan', [RiwayatPengajuanController::class, 'index'])
            ->name('riwayat-pengajuan');

        /*
        |--------------------------------------------------------------------------
        | TUGAS PERBAIKAN KELAS (masuk ke notifikasi guru)
        |--------------------------------------------------------------------------
        */

        Route::get('/tugas-kelas', [KurikulumTugasKelasController::class, 'index'])
            ->name('tugas-kelas');

        Route::post('/tugas-kelas', [KurikulumTugasKelasController::class, 'store'])
            ->name('tugas-kelas.store');

        Route::delete('/tugas-kelas/{classTask}', [KurikulumTugasKelasController::class, 'destroy'])
            ->name('tugas-kelas.destroy');

        Route::put('/tugas-kelas/{classTask}', [KurikulumTugasKelasController::class, 'update'])
            ->name('tugas-kelas.update');

        Route::patch('/tugas-kelas/{classTask}/buka-kembali', [KurikulumTugasKelasController::class, 'reopen'])
            ->name('tugas-kelas.reopen');

        /*
        |--------------------------------------------------------------------------
        | TEMPLATE PROGRESS REPORT (Learning Materials per program)
        |--------------------------------------------------------------------------
        */

                // TEMPLATE LEARNING MATERIALS PROGRESS REPORT (per program: Feixiang, Maochong, HSK, ...)
        Route::get('/template-progress-report', [ReportTemplateController::class, 'index'])->name('report-template.index');
        Route::post('/template-progress-report', [ReportTemplateController::class, 'store'])->name('report-template.store');
        Route::get('/template-progress-report/{template}', [ReportTemplateController::class, 'edit'])->name('report-template.edit');
        Route::put('/template-progress-report/{template}', [ReportTemplateController::class, 'update'])->name('report-template.update');
        Route::delete('/template-progress-report/{template}', [ReportTemplateController::class, 'destroy'])->name('report-template.destroy');


        /*
        |--------------------------------------------------------------------------
        | KETERSEDIAAN GURU
        |--------------------------------------------------------------------------
        */

        Route::get('/ketersediaan-guru', [KetersediaanGuruController::class, 'index'])
            ->name('ketersediaan');

        Route::post('/ketersediaan-guru', [KetersediaanGuruController::class, 'store'])
            ->name('ketersediaan.store');

        Route::patch('/ketersediaan-guru/kelas/{class}/assign', [KetersediaanGuruController::class, 'assign'])
            ->name('ketersediaan.assign');

        Route::patch('/ketersediaan-guru/kelas/{class}/batalkan', [KetersediaanGuruController::class, 'unassign'])
            ->name('ketersediaan.unassign');

        Route::put('/ketersediaan-guru/{availability}', [KetersediaanGuruController::class, 'update'])
            ->name('ketersediaan.update');

        Route::delete('/ketersediaan-guru/{availability}', [KetersediaanGuruController::class, 'destroy'])
            ->name('ketersediaan.destroy');

        // Ajukan kelas pengganti yang menunggu guru
        Route::post('/ketersediaan-guru/pengganti/{classSession}/ajukan', [KetersediaanGuruController::class, 'offerReplacement'])
            ->name('ketersediaan.pengganti.ajukan');

        /*
        |--------------------------------------------------------------------------
        | VIDEO PEMBELAJARAN (upload -> siswa bisa menonton)
        |--------------------------------------------------------------------------
        */

        Route::get('/video', [KurikulumVideoController::class, 'index'])
            ->name('video');

        Route::post('/video', [KurikulumVideoController::class, 'store'])
            ->name('video.store');

        Route::put('/video/{video}', [KurikulumVideoController::class, 'update'])
            ->name('video.update');

        Route::delete('/video/{video}', [KurikulumVideoController::class, 'destroy'])
            ->name('video.destroy');

         Route::get('/video/{video}/stream', [KurikulumVideoController::class, 'stream'])
            ->name('video.stream');

        Route::get('/video-panduan', [VocabGuideVideoController::class, 'edit'])->name('video-panduan');
        Route::post('/video-panduan', [VocabGuideVideoController::class, 'save'])->name('video-panduan.save');

        Route::post('/video/kategori', [KurikulumVideoController::class, 'storeCategory'])
            ->name('video.category.store');
        /*
        |--------------------------------------------------------------------------
        | OBSERVASI GURU & KELAS (Poin 9)
        |--------------------------------------------------------------------------
        */
        Route::get('/observasi', [TeacherObservationController::class, 'index'])
            ->name('observasi');
        Route::post('/observasi', [TeacherObservationController::class, 'store'])
            ->name('observasi.store');
        Route::put('/observasi/{observation}', [TeacherObservationController::class, 'update'])
            ->name('observasi.update');
        Route::delete('/observasi/{observation}', [TeacherObservationController::class, 'destroy'])
            ->name('observasi.destroy');
        Route::get('/observasi/teacher/{teacher}/classes', [TeacherObservationController::class, 'getTeacherClasses'])
            ->name('observasi.teacher-classes');

        // Request Belajar Siswa (Poin 10)
        Route::get('/request-belajar', [KurikulumStudentLearningRequestController::class, 'index'])
            ->name('request-belajar');

        // Materi Training (Poin 12 - Read Only)
        Route::get('/training', [KurikulumTrainingMaterialController::class, 'index'])
            ->name('training');
        Route::get('/training/{id}/download', [KurikulumTrainingMaterialController::class, 'download'])
            ->name('training.download');
        Route::get('/training/{id}/stream', [KurikulumTrainingMaterialController::class, 'streamVideo'])
            ->name('training.stream');

        // Hasil Konsultasi Kurikulum (Poin 13)
        Route::get('/hasil-konsultasi', [KurikulumConsultationResultController::class, 'index'])
            ->name('hasil-konsultasi.index');
        Route::get('/hasil-konsultasi/redirect', fn () => redirect()->route('kurikulum.hasil-konsultasi.index'))
            ->name('hasil-konsultasi');
        Route::post('/hasil-konsultasi', [KurikulumConsultationResultController::class, 'store'])
            ->name('hasil-konsultasi.store');
        Route::put('/hasil-konsultasi/{id}', [KurikulumConsultationResultController::class, 'update'])
            ->name('hasil-konsultasi.update');
        Route::delete('/hasil-konsultasi/{id}', [KurikulumConsultationResultController::class, 'destroy'])
            ->name('hasil-konsultasi.destroy');
        Route::get('/hasil-konsultasi/{id}/download', [KurikulumConsultationResultController::class, 'download'])
            ->name('hasil-konsultasi.download');
        Route::get('/hasil-konsultasi/teacher/{teacher}/observations', [KurikulumConsultationResultController::class, 'getTeacherObservations'])
            ->name('hasil-konsultasi.teacher-observations');

        // Konsultasi Revisi dari Guru (Poin 2)
        Route::patch('/hasil-konsultasi/revisi/{revisionConsultation}/accept', [KurikulumConsultationResultController::class, 'acceptRevision'])
            ->name('hasil-konsultasi.revisi.accept');
        Route::patch('/hasil-konsultasi/revisi/{revisionConsultation}/complete', [KurikulumConsultationResultController::class, 'completeRevision'])
            ->name('hasil-konsultasi.revisi.complete');
        Route::patch('/hasil-konsultasi/revisi/{revisionConsultation}/decide', [KurikulumConsultationResultController::class, 'decideRevision'])
            ->name('hasil-konsultasi.revisi.decide');
        Route::get('/hasil-konsultasi/revisi/{revisionConsultation}/download', [KurikulumConsultationResultController::class, 'downloadRevision'])
            ->name('hasil-konsultasi.revisi.download');
        Route::get('/hasil-konsultasi/revisi/message/{message}/download', [KurikulumConsultationResultController::class, 'downloadMessageAttachment'])
            ->name('hasil-konsultasi.revisi.message-download');

        // Tempel di dalam grup KURIKULUM
        Route::prefix('surat-masuk')->name('surat-masuk.')->controller(SuratMasukController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::patch('/baca-semua', 'readAll')->name('read-all');
            Route::get('/{document}', 'show')->name('show');
            Route::get('/{document}/download', 'download')->name('download');
            Route::patch('/{document}/baca', 'read')->name('read');
        });
    });

    // Cetak Lembar Pengajuan (Dapat diakses Kurikulum, Admin, Owner, dan Guru Pengaju)
    Route::middleware(['auth', 'role:Curriculum,Admin,Owner,Teacher'])
        ->get('/kurikulum/review-pengajuan/submission/{submission}/cetak', [ReviewPengajuanController::class, 'printSubmission'])
        ->name('kurikulum.review-pengajuan.print-submission');

/*
|--------------------------------------------------------------------------
| GURU
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:Teacher', 'teacher.profile'])
    ->prefix('guru')
    ->name('teacher.')
    ->group(function () {

        // Notifikasi
        Route::get('/notifikasi', [GuruNotifikasiController::class, 'index'])
            ->name('notifikasi');

        //Route::get('/notifikasi/{document}/download', [GuruNotifikasiController::class, 'download'])
        //    ->name('notifikasi.download');

        Route::get('/riwayat-pengajuan', [GuruRiwayatPengajuanController::class, 'index'])
            ->name('riwayat-pengajuan');

        // SOP
        Route::get('/sop', [GuruSopController::class, 'index'])
            ->name('sop');

        Route::get('/sop/template/{documentTemplate}', [GuruSopController::class, 'template'])
            ->name('sop.template');

        Route::get('/sop/{document}', [GuruSopController::class, 'show'])
            ->name('sop.show');

        Route::get('/sop/{document}/download', [GuruSopController::class, 'download'])
            ->name('sop.download');

        // Materi
        Route::get('/materi', [GuruMaterialController::class, 'index'])
            ->name('materi');
        Route::get('/materi/{material}', [GuruMaterialController::class, 'show'])
            ->name('materi.show');
        Route::get('/materi/{material}/download', [GuruMaterialController::class, 'download'])
            ->name('materi.download');

        // Kelas
        Route::get('/kelas', [GuruKelasController::class, 'index'])
            ->name('kelas');

        Route::post('/kelas', [GuruKelasController::class, 'store'])
            ->name('kelas.store');

        Route::post('/kelas/{teacherMaterial}/reupload', [GuruKelasController::class, 'reupload'])
            ->name('kelas.reupload');
        Route::post('/kelas/{teacherMaterial}/request-consultation', [GuruKelasController::class, 'requestConsultation'])
            ->name('kelas.request-consultation');

        // Attendance
        Route::get('/attendance', [GuruAttendanceController::class, 'index'])
            ->name('attendance');

        Route::post('/attendance/request-unlock', [GuruAttendanceController::class, 'requestUnlock'])
            ->name('attendance.request-unlock');

        Route::post('/attendance/{classSchedule}', [GuruAttendanceController::class, 'store'])
            ->name('attendance.store');

        Route::get('/attendance/{journal}/pdf', [GuruAttendanceController::class, 'pdf'])
            ->name('attendance.pdf');

        Route::put('/attendance/{journal}', [GuruAttendanceController::class, 'update'])
            ->name('attendance.update');

        // Progress Report
        Route::get('/progress-report', [GuruProgressReportController::class, 'index'])->name('progress-report');
        Route::get('/progress-report/enrollment/{enrollment}', [GuruProgressReportController::class, 'form'])->name('progress-report.form');
        Route::post('/progress-report/enrollment/{enrollment}', [GuruProgressReportController::class, 'store'])->name('progress-report.store');
                Route::get('/progress-report/{report}/download', [GuruProgressReportController::class, 'download'])->name('progress-report.download');
        Route::delete('/progress-report/{report}', [GuruProgressReportController::class, 'destroy'])->name('progress-report.destroy');
        Route::post('/progress-report/submit-all', [GuruProgressReportController::class, 'submitAll'])->name('progress-report.submit-all');

        // Sertifikat: guru membuat -> Kurikulum ACC -> tampil di siswa
        Route::post('/progress-report/enrollment/{enrollment}/certificate', [GuruCertificateController::class, 'quickStore'])->name('progress-report.certificate.store');
        Route::get('/sertifikat', [GuruCertificateController::class, 'index'])->name('sertifikat');
        Route::post('/sertifikat', [GuruCertificateController::class, 'store'])->name('sertifikat.store');
        Route::put('/sertifikat/{certificate}', [GuruCertificateController::class, 'update'])->name('sertifikat.update');
        Route::delete('/sertifikat/{certificate}', [GuruCertificateController::class, 'destroy'])->name('sertifikat.destroy');
        Route::get('/sertifikat/{certificate}/download', [GuruCertificateController::class, 'download'])->name('sertifikat.download');

        // Kategori penilaian sertifikat (dikelola guru)
        Route::get('/kategori-sertifikat', [CertificateCategoryController::class, 'index'])->name('sertifikat-kategori.index');
        Route::post('/kategori-sertifikat', [CertificateCategoryController::class, 'store'])->name('sertifikat-kategori.store');
        Route::put('/kategori-sertifikat/{category}', [CertificateCategoryController::class, 'update'])->name('sertifikat-kategori.update');
        Route::delete('/kategori-sertifikat/{category}', [CertificateCategoryController::class, 'destroy'])->name('sertifikat-kategori.destroy');

        // Schedule
        Route::get('/schedule', [GuruScheduleController::class, 'index'])->name('schedule');

        // Teaching Log
        Route::get('/teaching-log', [GuruTeachingLogController::class, 'index'])->name('teaching-log');

        // Cuti
        Route::get('/cuti', [GuruCutiController::class, 'index'])->name('cuti');
        Route::post('/cuti', [GuruCutiController::class, 'store'])->name('cuti.store');

        // Request Belajar Siswa (Poin 9)
        Route::get('/request-belajar', [GuruRequestBelajarController::class, 'index'])->name('request-belajar');

        // Dashboard
        Route::get('/dashboard', [GuruDashboardController::class, 'index'])->name('dashboard');

        // Tugas perbaikan kelas dari Kurikulum (ditandai selesai dari Notifikasi)
        Route::post('/tugas/{classTask}/selesai', [GuruTugasKelasController::class, 'complete'])->name('tugas.complete');

        // Guru pengganti menerima / menolak permintaan menggantikan kelas
        Route::post('/permintaan-pengganti/{leave}/respond', [GuruAvailabilityController::class, 'respondReplacement'])->name('replacement.respond');

        // Ketersediaan guru (diisi & diedit guru di halaman Schedule)
        Route::post('/availability', [GuruAvailabilityController::class, 'store'])->name('availability.store');
        Route::put('/availability/{availability}', [GuruAvailabilityController::class, 'update'])->name('availability.update');
        Route::delete('/availability/{availability}', [GuruAvailabilityController::class, 'destroy'])->name('availability.destroy');

        // Terima / tolak kelas yang diberikan Kurikulum
        Route::post('/kelas-diberikan/{class}/respond', [GuruAvailabilityController::class, 'respondClass'])->name('class.respond');

        // Guru kelas pengganti
        Route::post('/kelas-pengganti/{classSession}/respond', [ReplacementOfferController::class, 'respond'])->name('pengganti.respond');

        // Surat dari Kurikulum
        Route::get('/surat', [GuruSuratController::class, 'index'])->name('surat');
        Route::patch('/surat/baca-semua', [GuruSuratController::class, 'readAll'])->name('surat.read-all');
        Route::get('/surat/{document}', [GuruSuratController::class, 'show'])->name('surat.show');
        Route::get('/surat/{document}/download', [GuruSuratController::class, 'download'])->name('surat.download');
        Route::patch('/surat/{document}/baca', [GuruSuratController::class, 'read'])->name('surat.read');

        // Video Pembelajaran (Poin 4)
        Route::get('/video', [GuruVideoController::class, 'index'])->name('video');
        Route::get('/video/{video}/stream', [GuruVideoController::class, 'stream'])->name('video.stream');

        // Pengajuan Reimburse & Pembelian Bahan Ajar (Poin 5)
        Route::get('/pengajuan', [GuruSubmissionController::class, 'index'])->name('pengajuan');
        Route::post('/pengajuan', [GuruSubmissionController::class, 'store'])->name('pengajuan.store');

        // Observasi Mengajar (Poin 9)
        Route::get('/observasi', [GuruObservationController::class, 'index'])->name('observasi');

        // Materi Training (Poin 12 - Read Only)
        Route::get('/training', [GuruTrainingMaterialController::class, 'index'])->name('training');
        Route::get('/training/{id}/download', [GuruTrainingMaterialController::class, 'download'])->name('training.download');
        Route::get('/training/{id}/stream', [GuruTrainingMaterialController::class, 'streamVideo'])->name('training.stream');

        // Hasil Konsultasi & Konsultasi Revisi (Poin 2 & 13)
        Route::get('/hasil-konsultasi', [GuruConsultationResultController::class, 'index'])->name('hasil-konsultasi');
        Route::post('/hasil-konsultasi/revisi', [GuruConsultationResultController::class, 'storeRevision'])->name('hasil-konsultasi.revisi.store');
        Route::post('/hasil-konsultasi/revisi/{revisionConsultation}/reupload', [GuruConsultationResultController::class, 'reuploadRevision'])->name('hasil-konsultasi.revisi.reupload');
        Route::get('/hasil-konsultasi/{id}/download', [GuruConsultationResultController::class, 'download'])->name('hasil-konsultasi.download');
        Route::get('/hasil-konsultasi/revisi/{id}/download', [GuruConsultationResultController::class, 'downloadRevisionAttachment'])->name('hasil-konsultasi.revisi.download');
        Route::get('/hasil-konsultasi/revisi/message/{message}/download', [GuruConsultationResultController::class, 'downloadMessageAttachment'])->name('hasil-konsultasi.revisi.message-download');

        // Jadwal Konsultasi Guru (Slot Available Kurikulum & Owner, Booking, Reschedule Ganti Hari/Jam)
        Route::get('/jadwal-konsultasi', [\App\Http\Controllers\Guru\ConsultationScheduleController::class, 'index'])->name('jadwal-konsultasi.index');
        Route::post('/jadwal-konsultasi/book', [\App\Http\Controllers\Guru\ConsultationScheduleController::class, 'book'])->name('jadwal-konsultasi.book');
        Route::post('/jadwal-konsultasi/{slot}/reschedule', [\App\Http\Controllers\Guru\ConsultationScheduleController::class, 'reschedule'])->name('jadwal-konsultasi.reschedule');
        Route::post('/jadwal-konsultasi/{slot}/cancel', [\App\Http\Controllers\Guru\ConsultationScheduleController::class, 'cancel'])->name('jadwal-konsultasi.cancel');
    });

/*
|--------------------------------------------------------------------------
| OWNER
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:Owner'])
    ->prefix('owner')
    ->name('owner.')
    ->group(function () {

        Route::get('/dashboard', [OwnerDashboardController::class, 'index'])
            ->name('dashboard');

        // Akses area Guru (Owner memilih guru yang dibuka)
        Route::get('/guru', [OwnerAccessController::class, 'teachers'])
            ->name('guru');

        Route::post('/guru/ganti', [OwnerAccessController::class, 'switch'])
            ->name('guru.switch');

        Route::post('/guru/keluar', [OwnerAccessController::class, 'clear'])
            ->name('guru.clear');

        Route::post('/guru/{teacher}/lihat', [OwnerAccessController::class, 'view'])
            ->name('guru.view');
       
        Route::get('/video-panduan', [VocabGuideVideoController::class, 'edit'])->name('video-panduan');
        Route::post('/video-panduan', [VocabGuideVideoController::class, 'save'])->name('video-panduan.save');

        // Video Self Learning (tampil di Panduan Belajar Mandiri siswa)
        Route::get('/self-learning', [OwnerSelfLearningVideoController::class, 'index'])->name('self-learning.index');
        Route::post('/self-learning', [OwnerSelfLearningVideoController::class, 'store'])->name('self-learning.store');
        Route::put('/self-learning/{video}', [OwnerSelfLearningVideoController::class, 'update'])->name('self-learning.update');
        Route::patch('/self-learning/{video}/aktif', [OwnerSelfLearningVideoController::class, 'toggle'])->name('self-learning.toggle');
        Route::delete('/self-learning/{video}', [OwnerSelfLearningVideoController::class, 'destroy'])->name('self-learning.destroy');
        Route::get('/self-learning/{video}/stream', [OwnerSelfLearningVideoController::class, 'stream'])->name('self-learning.stream');
          // Pengaturan nilai Sertifikat Belajar Mandiri (batas lulus & bobot)
        Route::get('/pengaturan-nilai-mandiri', [OwnerSelfStudySettingController::class, 'edit'])
            ->name('self-study.settings');
        Route::put('/pengaturan-nilai-mandiri', [OwnerSelfStudySettingController::class, 'update'])
            ->name('self-study.settings.update');

        // Konsultasi Owner (Hasil, Jadwal, Revisi, Slot Available & Konfirmasi Pengajuan)
        Route::get('/konsultasi', [OwnerConsultationController::class, 'index'])
            ->name('konsultasi.index');
        Route::post('/konsultasi', [OwnerConsultationController::class, 'store'])
            ->name('konsultasi.store');
        Route::put('/konsultasi/{id}', [OwnerConsultationController::class, 'update'])
            ->name('konsultasi.update');
        Route::delete('/konsultasi/{id}', [OwnerConsultationController::class, 'destroy'])
            ->name('konsultasi.destroy');
        Route::get('/konsultasi/{id}/download', [OwnerConsultationController::class, 'download'])
            ->name('konsultasi.download');
        Route::patch('/konsultasi/revisi/{revisionConsultation}/accept', [OwnerConsultationController::class, 'acceptRevision'])
            ->name('konsultasi.revisi.accept');
        Route::patch('/konsultasi/revisi/{revisionConsultation}/complete', [OwnerConsultationController::class, 'completeRevision'])
            ->name('konsultasi.revisi.complete');
        Route::get('/konsultasi/revisi/{revisionConsultation}/download', [OwnerConsultationController::class, 'downloadRevision'])
            ->name('konsultasi.revisi.download');
        Route::post('/konsultasi/slots', [OwnerConsultationController::class, 'storeSlot'])
            ->name('konsultasi.slots.store');
        Route::put('/konsultasi/slots/{slot}', [OwnerConsultationController::class, 'updateSlot'])
            ->name('konsultasi.slots.update');
        Route::delete('/konsultasi/slots/{slot}', [OwnerConsultationController::class, 'destroySlot'])
            ->name('konsultasi.slots.destroy');
        Route::post('/konsultasi/slots/{slot}/confirm', [OwnerConsultationController::class, 'confirmBooking'])
            ->name('konsultasi.slots.confirm');

        // Antrean TTD Owner (Progress Report, Sertifikat & Pengajuan)
        Route::get('/ttd', [OwnerSignatureQueueController::class, 'index'])
            ->name('ttd.index');
        Route::post('/ttd/report/{report}', [OwnerSignatureQueueController::class, 'signReport'])
            ->name('ttd.report');
        Route::post('/ttd/report-bulk', [OwnerSignatureQueueController::class, 'signReportBulk'])
            ->name('ttd.report.bulk');
        Route::post('/ttd/certificate/{certificate}', [OwnerSignatureQueueController::class, 'signCertificate'])
            ->name('ttd.certificate');
        Route::post('/ttd/certificate-bulk', [OwnerSignatureQueueController::class, 'signCertificateBulk'])
            ->name('ttd.certificate.bulk');
        Route::post('/ttd/submission/{submission}', [OwnerSignatureQueueController::class, 'signSubmission'])
            ->name('ttd.submission');
        Route::post('/ttd/expense/{expense}', [OwnerSignatureQueueController::class, 'signExpense'])
            ->name('ttd.expense');

        // Rekap & Approval Pengajuan Bahan Ajar / Reimburse (Poin 5)
        Route::get('/pengajuan', [OwnerSubmissionRecapController::class, 'index'])
            ->name('pengajuan.index');
        Route::post('/pengajuan/{submission}/approve', [OwnerSubmissionRecapController::class, 'approve'])
            ->name('pengajuan.approve');
        Route::post('/pengajuan/{submission}/mark-paid', [OwnerSubmissionRecapController::class, 'markPaid'])
            ->name('pengajuan.mark-paid');
        Route::get('/pengajuan/{submission}/cetak', [OwnerSubmissionRecapController::class, 'print'])
            ->name('pengajuan.print');
        Route::post('/pengajuan/kas/{expense}/sign', [OwnerSubmissionRecapController::class, 'signExpense'])
            ->name('pengajuan.kas.sign');

        // Materi Training Pengajar (Poin 12)
        Route::get('/training', [OwnerTrainingMaterialController::class, 'index'])
            ->name('training.index');
        Route::get('/training/manage', [OwnerTrainingMaterialController::class, 'index'])
            ->name('training');
        Route::post('/training', [OwnerTrainingMaterialController::class, 'store'])
            ->name('training.store');
        Route::put('/training/{id}', [OwnerTrainingMaterialController::class, 'update'])
            ->name('training.update');
        Route::delete('/training/{id}', [OwnerTrainingMaterialController::class, 'destroy'])
            ->name('training.destroy');
        Route::get('/training/{id}/download', [OwnerTrainingMaterialController::class, 'download'])
            ->name('training.download');
        Route::get('/training/{id}/preview', [OwnerTrainingMaterialController::class, 'preview'])
            ->name('training.preview');
       
        Route::get('/training/{id}/stream', [OwnerTrainingMaterialController::class, 'streamVideo'])
            ->name('training.stream');
    
        // PENGATURAN LANDING PAGE
        Route::get('/landing-page/{section?}', [LandingPageController::class, 'edit'])->name('landing.edit');
        Route::put('/landing-page/{section}', [LandingPageController::class, 'update'])->name('landing.update');
        Route::delete('/landing-page/{section}', [LandingPageController::class, 'reset'])->name('landing.reset');  
        
        Route::prefix('surat-masuk')->name('surat-masuk.')->controller(SuratMasukController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::patch('/baca-semua', 'readAll')->name('read-all');
            Route::get('/{document}', 'show')->name('show');
            Route::get('/{document}/download', 'download')->name('download');
            Route::patch('/{document}/baca', 'read')->name('read');
        });
        });

/*
|--------------------------------------------------------------------------
| ADMIN
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:Admin'])->prefix('admin')->name('admin.')->group(function () {

    // DASHBOARD (pakai alias AdminDashboardController)
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])
        ->name('dashboard');
    
    // Notifikasi
    Route::get('notifikasi', [AdminNotificationController::class, 'index'])
        ->name('notifikasi.index');

    // CALON SISWA
    Route::prefix('calon-siswa')->name('calon-siswa.')->group(function () {
        // CRUD
        Route::get('/', [CalonSiswaController::class, 'index'])->name('index');
        Route::post('/', [CalonSiswaController::class, 'store'])->name('store');
        Route::get('/{candidateStudent}/edit', [CalonSiswaController::class, 'edit'])->name('edit');
        Route::put('/{candidateStudent}', [CalonSiswaController::class, 'update'])->name('update');
        Route::delete('/{candidateStudent}', [CalonSiswaController::class, 'destroy'])->name('destroy');

        // KONVERSI CALON SISWA (wizard 3 step)
        Route::get('/{candidateStudent}/convert', [ConvertController::class, 'create'])
            ->name('convert');                      // step 1 (tampilan)
        Route::post('/{candidateStudent}/convert/step-1', [ConvertController::class, 'storeStep1'])
            ->name('convert.step1.store');          // step 1 (submit)
        Route::get('/{candidateStudent}/convert/pembayaran', [ConvertController::class, 'step2'])
            ->name('convert.step2');                // step 2 (tampilan)
        Route::post('/{candidateStudent}/convert/pembayaran', [ConvertController::class, 'store'])
            ->name('convert.store');                // step 2 (submit)
        Route::get('/enrollment/{enrollment}/dokumen', [ConvertController::class, 'step3'])
            ->name('convert.step3');                // step 3

        Route::post('/{candidateStudent}/convert/plan', [ConvertController::class, 'savePlan'])
            ->name('convert.plan');
        Route::get('/{candidateStudent}/convert/invoice', [ConvertController::class, 'invoice'])
            ->name('convert.invoice');
        Route::post('/{candidateStudent}/followup', [CalonSiswaController::class, 'storeFollowUp'])
            ->name('followup');
 });
    
    // SISWA
    Route::prefix('siswa')->group(function () {
        Route::get('/', [SiswaController::class, 'index'])
            ->name('siswa');

        // Import / Export siswa (harus di atas route /{siswa} agar tidak tertangkap sebagai ID siswa)
        Route::get('/import/template', [SiswaController::class, 'importTemplate'])
            ->name('siswa.import.template');
        Route::get('/export', [SiswaController::class, 'exportSiswa'])
            ->name('siswa.export');
        Route::post('/import', [SiswaController::class, 'importSiswa'])
            ->name('siswa.import');

        Route::get('/{siswa}/edit', [SiswaController::class, 'edit'])
            ->name('siswa.edit');
        Route::put('/{siswa}', [SiswaController::class, 'update'])
            ->name('siswa.update');
        Route::get('/{siswa}', [SiswaController::class, 'show'])
            ->name('siswa.show');
        Route::get('/{siswa}/detail', [SiswaController::class, 'detail'])
        ->name('siswa.detail');

        // DETAIL SISWA
        Route::get('/{siswa}/detail', [SiswaController::class, 'detail'])
            ->name('siswa.detail');

        // TAMBAH POIN SISWA
        Route::post('/{siswa}/poin', [SiswaController::class, 'storePoint'])
            ->name('siswa.point.store');

        // HAPUS POIN SISWA (salah input)
        Route::delete('/{siswa}/poin/{pointLog}', [SiswaController::class, 'destroyPoint'])
            ->name('siswa.point.destroy');
        
        // CATATAN ADMIN SISWA
        Route::patch('/{siswa}/catatan', [SiswaController::class, 'updateNote'])
        ->name('siswa.note');

        // SISWA: LANJUT PROGRAM
        Route::get('/{siswa}/continue', fn (\App\Models\Student $siswa) => redirect()->route('admin.siswa.continue.program', $siswa))
            ->name('siswa.continue.form');

        // Jalur 1 (belum lunas): pelunasan
        Route::get('/{siswa}/pelunasan', [SiswaController::class, 'settlementForm'])
            ->name('siswa.settle');

        Route::post('/{siswa}/pelunasan', [SiswaController::class, 'settlementStore'])
            ->name('siswa.settle.store');
            
        // Jalur 2 (sudah lunas): pilih program
        Route::get('/{siswa}/continue/program', [SiswaController::class, 'continueProgramPage'])
            ->name('siswa.continue.program');
        Route::post('/{siswa}/continue', [SiswaController::class, 'continueProgram'])
            ->name('siswa.continue');
        Route::get('/{siswa}/continue/pembayaran', [SiswaController::class, 'continuePayment'])
            ->name('siswa.continue.payment');
        Route::post('/{siswa}/continue/pembayaran/tagihan', [SiswaController::class, 'continuePlanStore'])
            ->name('siswa.continue.plan');  
        Route::get('/{siswa}/continue/pembayaran/invoice', [SiswaController::class, 'continueInvoice'])
            ->name('siswa.continue.invoice');          
        Route::post('/{siswa}/continue/pembayaran', [SiswaController::class, 'continueStore'])
            ->name('siswa.continue.store');

        // Halaman akhir (invoice & formulir), dipakai kedua jalur
        Route::get('/{siswa}/continue/selesai/{enrollment}', [SiswaController::class, 'continueDone'])
            ->name('siswa.continue.done');

        // Formulir pendaftaran
        Route::get('/{siswa}/formulir/{enrollment?}', [
            \App\Http\Controllers\Admin\CalonSiswa\RegistrationFormController::class,
            'download'
        ])->name('siswa.formulir');

        // SISWA: KELAS PENGGANTI
        Route::get('/kelas-pengganti/guru', [SiswaController::class, 'replacementTeachers'])
            ->name('siswa.replacement.teachers');
        Route::get('/{siswa}/kelas-pengganti', [SiswaController::class, 'replacementPage'])
            ->name('siswa.replacement');
        Route::post('/{siswa}/kelas-pengganti', [SiswaController::class, 'storeReplacement'])
            ->name('siswa.replacement.store');
        Route::post('/{siswa}/kelas-pengganti/{classSession}/ajukan-ulang', [SiswaController::class, 'reofferReplacement'])
            ->name('siswa.replacement.reoffer');
        Route::post('/{siswa}/kelas-pengganti/{classSession}/batal', [SiswaController::class, 'cancelReplacement'])
            ->name('siswa.replacement.cancel');
        Route::post('/{siswa}/kelas-pengganti/tagihan', [SiswaController::class, 'storeReplacementBill'])
            ->name('siswa.replacement.bill');
        Route::get('/{siswa}/kelas-pengganti/tagihan/{bill}/invoice', [SiswaController::class, 'replacementBillInvoice'])
            ->name('siswa.replacement.bill.invoice');
        Route::put('/siswa/{siswa}/akun', [SiswaController::class, 'updateAccount'])
            ->name('siswa.account');

        // Hapus Siswa
        Route::delete('/siswa/{siswa}', [SiswaController::class, 'destroy'])
            ->name('siswa.destroy');
    });

    // ENROLLMENTS
    Route::prefix('enrollments')->group(function () {
        Route::get('/{enrollment}/waiting-class-options', [SiswaController::class, 'waitingClassOptions'])
            ->name('enrollments.waiting-class-options');
        Route::patch('/{enrollment}/assign-class', [SiswaController::class, 'assignClass'])
            ->name('enrollments.assign-class');
        Route::post('/siswa/{siswa}/follow-up', [SiswaController::class, 'storeFollowUp'])
            ->name('siswa.followup');
    });

    // POIN SISWA (input manual & impor Excel)
    Route::prefix('poin-siswa')->name('poin.')->group(function () {
    Route::get('/', [PoinSiswaController::class, 'index'])->name('index');
    Route::post('/', [PoinSiswaController::class, 'store'])->name('store');
    Route::post('/impor', [PoinSiswaController::class, 'import'])->name('import');
    Route::get('/template', [PoinSiswaController::class, 'template'])->name('template');
    Route::delete('/{pointLog}', [PoinSiswaController::class, 'destroy'])->name('destroy');
    });

   // =========================================================
    // JADWAL
    // =========================================================
    Route::prefix('jadwal')->name('jadwal.')->group(function () {

        Route::get('/', [JadwalController::class, 'index'])
            ->name('index');
    });

    // PENGATURAN
    Route::get('/pengaturan', [PengaturanController::class, 'index'])->name('pengaturan.index');

    // PENGATURAN — TEMPLATE PRINT DOKUMEN (FORM & INVOICE)
    Route::prefix('print-dokumen')->name('template-dokumen.')->group(function () {
        Route::get('/', [TemplatePrintController::class, 'index'])
            ->name('index');
        Route::get('/{template}/edit', [TemplatePrintController::class, 'edit'])
            ->name('edit');
        Route::put('/{template}', [TemplatePrintController::class, 'update'])
            ->name('update');
        Route::post('/{template}/reset', [TemplatePrintController::class, 'reset'])
            ->name('reset');
        Route::post('/{template}/preview', [TemplatePrintController::class, 'preview'])
            ->name('preview');
    });

    // KELAS
    Route::prefix('kelas')->group(function () {
        Route::get('/', [KelasController::class, 'index'])
            ->name('kelas');
        Route::get('/create', [KelasController::class, 'create'])
            ->name('kelas.create');
        Route::post('/', [KelasController::class, 'store'])
            ->name('kelas.store');
        Route::delete('/kelas/{id}', [KelasController::class, 'destroy'])
            ->name('kelas.destroy');
        Route::delete('/kelas/{id}/students/{enrollment}', [KelasController::class, 'removeStudent'])
            ->name('kelas.students.destroy');

        // BARU: halaman penuh Edit Kelas (+ kelola siswa) dan Ubah Jadwal
        Route::get('/{id}/edit', [KelasController::class, 'edit'])
            ->name('kelas.edit');
        Route::get('/{id}/ubah-jadwal', [KelasController::class, 'ubahJadwal'])
            ->name('kelas.ubah-jadwal');

        Route::put('/{id}', [KelasController::class, 'update'])
            ->name('kelas.update');

        // Siswa kelas
        Route::get('/{id}/siswa', [KelasController::class, 'students'])
            ->name('kelas.students');
        Route::get('/{id}/siswa/cari', [KelasController::class, 'searchStudents'])
            ->name('kelas.students.search');
        Route::post('/{id}/siswa', [KelasController::class, 'enrollStudent'])
            ->name('kelas.students.store');

        // Pertemuan kelas (class_sessions)
        Route::get('/{id}/pertemuan', [KelasController::class, 'sessions'])
            ->name('kelas.sessions');
        Route::put('/pertemuan/{classSession}/jadwal', [KelasController::class, 'rescheduleSession'])
            ->name('kelas.sessions.reschedule');
        Route::post('/pertemuan/{classSession}/selesai', [KelasController::class, 'completeSession'])
            ->name('kelas.sessions.complete');
        Route::post('/{id}/home-visit', [KelasController::class, 'makeHomeVisit'])
            ->name('kelas.home-visit');
        
        // Ajukan kelas
        Route::post('/{id}/ajukan', [KelasController::class, 'storeOffer'])
            ->name('kelas.offer.store');

        Route::post('/pertemuan/{classSession}/libur', [KelasController::class, 'postponeForHoliday'])
            ->name('kelas.sessions.holiday');
    });

    // PROGRAM & LEVEL
    Route::prefix('program-level')->group(function () {
        Route::get('/', [ProgramLevelController::class, 'index'])
            ->name('program-level');
        Route::get('/struktur', [ProgramLevelController::class, 'struktur'])
            ->name('program-level.struktur');

        // PROGRAM
        Route::prefix('program')->group(function () {
            Route::post('/', [ProgramLevelController::class, 'storeProgram'])
                ->name('program-level.program.store');
            Route::get('/{program}/edit', [ProgramLevelController::class, 'editProgram'])
                ->name('program-level.program.edit');
            Route::put('/{program}', [ProgramLevelController::class, 'updateProgram'])
                ->name('program-level.program.update');
            Route::delete('/{program}', [ProgramLevelController::class, 'destroyProgram'])
                ->name('program-level.program.destroy');
            Route::put('/program-level/biaya', [ProgramLevelController::class, 'updateFees'])
                ->name('program-level.biaya.update');
        });

        // CATEGORY
        Route::prefix('category')->group(function () {
            Route::post('/', [ProgramLevelController::class, 'storeCategory'])
                ->name('program-level.category.store');
            Route::get('/{category}/edit', [ProgramLevelController::class, 'editCategory'])
                ->name('program-level.category.edit');
            Route::put('/{category}', [ProgramLevelController::class, 'updateCategory'])
                ->name('program-level.category.update');
            Route::delete('/{category}', [ProgramLevelController::class, 'destroyCategory'])
                ->name('program-level.category.destroy');
        });

        // LEVEL
        Route::prefix('level')->group(function () {
            Route::post('/', [ProgramLevelController::class, 'storeLevel'])
                ->name('program-level.level.store');
            Route::get('/{level}/edit', [ProgramLevelController::class, 'editLevel'])
                ->name('program-level.level.edit');
            Route::put('/{level}', [ProgramLevelController::class, 'updateLevel'])
                ->name('program-level.level.update');
            Route::delete('/{level}', [ProgramLevelController::class, 'destroyLevel'])
                ->name('program-level.level.destroy');
        });

        // PAKET REGULER
        Route::prefix('paket')->group(function () {
            Route::post('/', [ProgramLevelController::class, 'storePackage'])
                ->name('program-level.paket.store');
            Route::get('/{package}/edit', [ProgramLevelController::class, 'editPackage'])
                ->name('program-level.paket.edit');
            Route::put('/{package}', [ProgramLevelController::class, 'updatePackage'])
                ->name('program-level.paket.update');
            Route::delete('/{package}', [ProgramLevelController::class, 'destroyPackage'])
                ->name('program-level.paket.destroy');
        });

        // PAKET PRIVATE
        Route::prefix('private')->group(function () {
            Route::post('/', [ProgramLevelController::class, 'storePrivate'])
                ->name('program-level.private.store');
            Route::get('/{privatePackage}/edit', [ProgramLevelController::class, 'editPrivate'])
                ->name('program-level.private.edit');
            Route::put('/{privatePackage}', [ProgramLevelController::class, 'updatePrivate'])
                ->name('program-level.private.update');
            Route::delete('/{privatePackage}', [ProgramLevelController::class, 'destroyPrivate'])
                ->name('program-level.private.destroy');
        });
    });

    // KURIKULUM (tabelnya tampil di halaman Guru, tanpa halaman detail)
    Route::prefix('kurikulum-staf')->name('kurikulum-staf.')->controller(KurikulumController::class)->group(function () {
        Route::post('/', 'store')
            ->name('store');
        Route::get('/{curriculum}/edit', 'edit')
            ->name('edit');
        Route::put('/{curriculum}', 'update')
            ->name('update');
        Route::delete('/{curriculum}', 'destroy')
            ->name('destroy');
    });

    // GURU
    Route::prefix('guru')->name('guru.')->controller(GuruController::class)->group(function () {
        Route::get('/', 'index')
            ->name('index');
        Route::post('/', 'store')
            ->name('store');

        // Dokumen: taruh sebelum route {teacher} supaya "documents" tidak ditangkap sebagai ID guru
        Route::delete('/documents/{document}', 'destroyDocument')
            ->name('documents.destroy');
        Route::get('/{teacher}/detail', 'show')
            ->name('show');
        Route::post('/{teacher}/documents', 'storeDocument')
            ->name('documents.store');
        Route::get('/{teacher}/edit', 'edit')
            ->name('edit');
        Route::put('/{teacher}', 'update')
            ->name('update');
        Route::delete('/{teacher}', 'destroy')
            ->name('destroy');
    });

    // PEMBAYARAN
    Route::prefix('pembayaran')->group(function () {
        Route::get('/', [PembayaranController::class, 'index'])
            ->name('pembayaran');
        Route::get('/{enrollment}', [PembayaranController::class, 'show'])
            ->name('pembayaran.show');
        Route::post('/{enrollment}', [PembayaranController::class, 'store'])
            ->name('pembayaran.store');
        Route::get('/pembayaran/{enrollment}/lanjutan', [PembayaranController::class, 'settleForm'])
            ->name('pembayaran.settle');
        Route::post('/pembayaran/{enrollment}/lanjutan', [PembayaranController::class, 'settleStore'])
            ->name('pembayaran.settle.store');
        Route::get('/pembayaran/{enrollment}/gabungan', [PembayaranController::class, 'settleBundleForm'])
            ->name('pembayaran.settle.bundle');
        Route::post('/pembayaran/{enrollment}/gabungan', [PembayaranController::class, 'settleBundleStore'])
            ->name('pembayaran.settle.bundle.store');
        Route::get('pembayaran/{enrollment}/invoice-tagihan', [PembayaranController::class, 'invoiceTagihan'])
            ->name('pembayaran.invoice-tagihan');
    });

    // INVOICE
    Route::prefix('payments')->group(function () {
        Route::get('/{payment}/invoice', [PaymentInvoiceController::class, 'show'])
            ->name('pembayaran.invoice');
    });

    // JURNAL MENGAJAR
    Route::prefix('jurnal-mengajar')->group(function () {
        Route::get('/', [JurnalMengajarController::class, 'index'])
            ->name('jurnal-mengajar');

        Route::get('/{journal}', [JurnalMengajarController::class, 'show'])
            ->name('jurnal-mengajar.show');

        Route::post('/ingatkan', [JurnalMengajarController::class, 'remind'])
            ->name('jurnal-mengajar.remind');
    });

    // KURIKULUM & MATERI (read-only)
    Route::get('/kurikulum-materi', [KurikulumMateriController::class, 'index'])
        ->name('kurikulum-materi');

    Route::get('/kurikulum-materi/{material}/unduh', [KurikulumMateriController::class, 'unduh'])
        ->name('kurikulum-materi.unduh');
    
    // PROGRESS REPORT
    Route::get('/progress-report', [ProgressReportController::class, 'index'])
        ->name('progress-report');
    Route::post('/progress-report/remind', [ProgressReportController::class, 'remind'])
        ->name('progress-report.remind');
    Route::get('/progress-report/{report}/lihat', [ProgressReportController::class, 'lihat'])
        ->name('progress-report.lihat');
    Route::get('/progress-report/{report}/unduh', [ProgressReportController::class, 'unduh'])
        ->name('progress-report.unduh');

    // DOKUMEN
    Route::get('/dokumen', [DokumenController::class, 'index'])
        ->name('dokumen');

    Route::post('/dokumen', [DokumenController::class, 'store'])
        ->name('dokumen.store');

    Route::put('/dokumen/{document}', [DokumenController::class, 'update'])
        ->name('dokumen.update');

    Route::delete('/dokumen/{document}', [DokumenController::class, 'destroy'])
        ->name('dokumen.destroy');

    Route::get('/dokumen/{document}/lihat', [DokumenController::class, 'lihat'])
        ->name('dokumen.lihat');

    Route::get('/dokumen/{document}/unduh', [DokumenController::class, 'unduh'])
        ->name('dokumen.unduh');

    Route::post('/dokumen/folder', [DokumenController::class, 'storeFolder'])
        ->name('dokumen.folder.store');

    Route::delete('/dokumen/folder/{folder}', [DokumenController::class, 'destroyFolder'])
        ->name('dokumen.folder.destroy');

    // REKAP PENGAJUAN (Poin 5)
    Route::get('/pengajuan', [SubmissionRekapController::class, 'index'])
        ->name('pengajuan.index');
    Route::post('/pengajuan/{submission}/verify', [SubmissionRekapController::class, 'adminVerify'])
        ->name('pengajuan.verify');
    Route::get('/pengajuan/{submission}/cetak', [SubmissionRekapController::class, 'printSubmission'])
        ->name('pengajuan.print');
    
    // KAS OPERASIONAL
    Route::prefix('kas-operasional')->name('kas.')->group(function () {
        Route::get('/', [OperationalExpenseController::class, 'index'])->name('index');
        Route::post('/', [OperationalExpenseController::class, 'store'])->name('store');
        Route::put('/{expense}', [OperationalExpenseController::class, 'update'])->name('update');
        Route::delete('/{expense}', [OperationalExpenseController::class, 'destroy'])->name('destroy');
        Route::post('/kas-masuk', [OperationalExpenseController::class, 'storeCash'])->name('cash.store');
        Route::delete('/kas-masuk/{cashFund}', [OperationalExpenseController::class, 'destroyCash'])
            ->whereNumber('cashFund')->name('cash.destroy');
    });

    Route::get('/retention', [RetentionController::class, 'index'])
        ->name('retention.index');
    Route::get('/retention/guru/{teacherId}', [RetentionController::class, 'teacher'])
        ->whereNumber('teacherId')
        ->name('retention.teacher');
    Route::get('/retention/siswa', [RetentionController::class, 'students'])
        ->name('retention.students');

    // REQUEST BELAJAR SISWA (Poin 10)
    Route::get('/request-belajar', [AdminStudentLearningRequestController::class, 'index'])
        ->name('request-belajar.index');
    Route::post('/request-belajar', [AdminStudentLearningRequestController::class, 'store'])
        ->name('request-belajar.store');
    Route::delete('/request-belajar/{studentLearningRequest}', [AdminStudentLearningRequestController::class, 'destroy'])
        ->name('request-belajar.destroy');

    // MATERI TRAINING & SOP ADMIN (Poin 12 - Read Only)
    Route::get('/training', [AdminTrainingMaterialController::class, 'index'])
        ->name('training.index');
    Route::get('/training/{id}/download', [AdminTrainingMaterialController::class, 'download'])
        ->name('training.download');
    Route::get('/training/{id}/stream', [AdminTrainingMaterialController::class, 'streamVideo'])
        ->name('training.stream');

    Route::get('/follow-up-template', [FollowUpTemplateController::class, 'index'])
        ->name('follow-up-template.index');
    Route::post('/follow-up-template', [FollowUpTemplateController::class, 'store'])
        ->name('follow-up-template.store');
    Route::put('/follow-up-template/{template}', [FollowUpTemplateController::class, 'update'])
        ->name('follow-up-template.update');
    Route::delete('/follow-up-template/{template}', [FollowUpTemplateController::class, 'destroy'])
        ->name('follow-up-template.destroy');

    Route::post('follow-up-status', [FollowUpStatusController::class, 'store'])
        ->name('follow-up-status.store');
    Route::put('follow-up-status/{status}', [FollowUpStatusController::class, 'update'])
        ->name('follow-up-status.update');
    Route::delete('follow-up-status/{status}', [FollowUpStatusController::class, 'destroy'])
        ->name('follow-up-status.destroy');
    
     // PENGATURAN LANDING PAGE
    Route::get('/landing-page/{section?}', [LandingPageController::class, 'edit'])->name('landing.edit');
    Route::put('/landing-page/{section}', [LandingPageController::class, 'update'])->name('landing.update');
    Route::delete('/landing-page/{section}', [LandingPageController::class, 'reset'])->name('landing.reset');

        // PEMBERITAHUAN SURAT
    Route::get('/surat', [AdminLetterController::class, 'index'])->name('surat');
    Route::post('/surat', [AdminLetterController::class, 'store'])->name('surat.store');
    Route::put('/surat/{document}', [AdminLetterController::class, 'update'])->name('surat.update');
    Route::get('/surat/{document}/berkas', [AdminLetterController::class, 'file'])->name('surat.file');
    Route::get('/surat/{document}/download', [AdminLetterController::class, 'download'])->name('surat.download');
    Route::delete('/surat/{document}', [AdminLetterController::class, 'destroy'])->name('surat.destroy');
});
