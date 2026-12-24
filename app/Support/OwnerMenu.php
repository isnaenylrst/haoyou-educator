<?php

namespace App\Support;

/**
 * Daftar SEMUA fitur untuk Owner, dikelompokkan per role.
 * Dipakai oleh: sidebar Owner, sidebar Guru/Kurikulum/Admin saat Owner login,
 * dan kartu "Semua Fitur per Role" di Dashboard Owner.
 *
 * Tambah fitur baru cukup di sini; semua menu ikut berubah.
 * Format item: [label, ikon FontAwesome, url, deskripsi singkat]
 */
class OwnerMenu
{
    public static function groups(): array
    {
        $groups = [
            [
                'key'   => 'owner',
                'label' => 'OWNER',
                'color' => '#b8860b',
                'desc'  => 'Ringkasan bisnis & manajerial',
                'items' => [
                    ['Dashboard Owner', 'fa-house', '/owner/dashboard', 'Keuangan, siswa, kelas, kinerja guru'],
                    ['Materi Training', 'fa-graduation-cap', '/owner/training', 'Upload dan kelola modul materi training pengajar'],
                    ['Video Belajar Mandiri', 'fa-circle-play', '/owner/self-learning', 'Video tutorial Belajar Mandiri untuk siswa'],
                    ['Nilai Belajar Mandiri', 'fa-sliders', '/owner/pengaturan-nilai-mandiri', 'Batas lulus dan bobot Vocab/Grammar sertifikat Mandiri'],
                    ['Konsultasi', 'fa-comments', '/owner/konsultasi', 'Hasil evaluasi, jadwal, dan konsultasi revisi'],
                    ['Antrean TTD', 'fa-signature', '/owner/ttd', 'Tanda tangan digital progress report & sertifikat'],
                    ['Rekap Pengajuan', 'fa-receipt', '/owner/pengajuan', 'Rekap dan persetujuan pengajuan reimburse & pembelian'],
                    ['Landing Page', 'fa-pen-ruler', '/owner/landing-page', 'Ubah teks, foto, dan video landing page'],
                    ['Surat Masuk', 'fa-inbox', '/owner/surat-masuk', 'Surat yang dikirim untuk Owner'],
                    ['Profil & Tanda Tangan', 'fa-signature', '/profil', 'Profil akun dan tanda tangan digital Owner'],
                ],
            ],
            [
                'key'   => 'admin',
                'label' => 'ADMIN',
                'color' => '#2563eb',
                'desc'  => 'Operasional harian: calon siswa, siswa, kelas, jadwal',
                'items' => [
                    ['Dashboard Admin',   'fa-house',         '/admin/dashboard',     'Ringkasan operasional harian'],
                    ['Calon Siswa (CRM)', 'fa-user-plus',     '/admin/calon-siswa',   'Lead, jadwal trial, follow-up, konversi'],
                    ['Siswa',             'fa-graduation-cap','/admin/siswa',         'Data siswa dan pendaftaran program'],
                    ['Kelas',             'fa-users',         '/admin/kelas',         'Kelola kelas, guru, dan kapasitas'],
                    ['Jadwal',            'fa-calendar-days', '/admin/jadwal',        'Jadwal kelas mingguan'],
                    ['Program & Level',   'fa-layer-group',   '/admin/program-level', 'Struktur program, level, paket, harga'],
                    ['Materi Training',   'fa-graduation-cap','/admin/training',      'Akses materi training dan SOP admin'],
                    ['Kurikulum & Guru',  'fa-chalkboard-user','/admin/guru',          'Data guru dan kurikulum'],
                    ['Jurnal Mengajar',   'fa-book',          '/admin/jurnal-mengajar','Jurnal mengajar guru'],
                    ['Progress Report',   'fa-chart-column',  '/admin/progress-report','Progress report siswa'],
                    ['Kurikulum Materi',  'fa-folder-open',   '/admin/kurikulum-materi','Materi kurikulum untuk admin'],
                    ['Pembayaran',        'fa-money-bill-wave','/admin/pembayaran',    'Pembayaran siswa'],
                    ['Kas Operasional',   'fa-wallet',        '/admin/kas-operasional','Kas masuk & pengeluaran operasional (lihat saja)'],
                    ['Rekap Keuangan (tampilan Admin)', 'fa-receipt', '/admin/pengajuan', 'Verifikasi berkas reimbursement guru'],
                    ['Retention Rate',    'fa-chart-line',    '/admin/retention',      'Retensi siswa dan guru'],
                    ['Dokumen',           'fa-file-lines',    '/admin/dokumen',        'Dokumen dan template dokumen'],
                    ['Template Follow Up','fa-envelope-open-text','/admin/follow-up-template','Template pesan follow up'],
                ],
            ],
            [
                'key'   => 'kurikulum',
                'label' => 'KURIKULUM',
                'color' => '#7c3aed',
                'desc'  => 'Materi, template progress report, review pengajuan guru, monitoring',
                'items' => [
                    ['Dashboard Kurikulum',     'fa-house',          '/kurikulum/dashboard',         'Pengajuan yang perlu ditindaklanjuti'],
                    ['Materi & Silabus',        'fa-folder-open',    '/kurikulum/materi',            'CCO, lesson plan, aktivitas, kode box'],
                    ['SOP',                     'fa-file-lines',     '/kurikulum/sop',               'SOP dan template progress report'],
                    ['Jadwal Konsultasi',       'fa-calendar-days',  '/kurikulum/jadwal-konsultasi', 'Konsultasi guru dengan kurikulum'],
                    ['Tugas Kelas',             'fa-clipboard-list', '/kurikulum/tugas-kelas',       'Tugas perbaikan kelas untuk guru'],
                    ['Video Pembelajaran',      'fa-circle-play',    '/kurikulum/video',             'Upload video untuk siswa'],
                    ['Materi Training',         'fa-graduation-cap', '/kurikulum/training',          'Akses modul materi training'],
                    ['Request Belajar',         'fa-book-open-reader','/kurikulum/request-belajar',  'Request belajar dari siswa'],
                    ['Video Belajar Mandiri', 'fa-circle-play', '/kurikulum/self-learning', 'Upload video tutorial Belajar Mandiri untuk siswa'],
                    ['Nilai Belajar Mandiri', 'fa-sliders',     '/kurikulum/pengaturan-nilai-mandiri', 'Batas lulus dan bobot Vocab/Grammar sertifikat Mandiri'],
                    ['Review Pengajuan',        'fa-circle-check',   '/kurikulum/review-pengajuan',  'ACC materi, jurnal, report, cuti, sertifikat, reimburse'],
                    ['Riwayat Pengajuan',       'fa-clock-rotate-left','/kurikulum/riwayat-pengajuan','Riwayat pengajuan yang sudah diproses'],
                    ['Template Progress Report','fa-table-list',     '/kurikulum/template-progress-report', 'Learning Materials per program (Feixiang, Maochong, HSK)'],
                    ['Observasi Guru',          'fa-magnifying-glass-chart', '/kurikulum/observasi', 'Observasi kelas mingguan guru'],
                    ['Hasil Konsultasi',        'fa-comments',       '/kurikulum/hasil-konsultasi',  'Hasil dan tindak lanjut konsultasi guru'],
                    ['Ketersediaan Guru',       'fa-user-clock',     '/kurikulum/ketersediaan-guru', 'Hari dan jam guru bisa mengajar'],
                    ['Monitoring Guru & Kelas', 'fa-chart-line',     '/kurikulum/monitoring',        'Jadwal mingguan, kehadiran, jurnal'],
                    ['Monitoring Belajar Mandiri', 'fa-chart-simple', '/kurikulum/belajar-mandiri', 'Progres Vocab dan Grammar semua siswa'],
                    ['Pemberitahuan Surat',     'fa-envelope',       '/kurikulum/surat',             'Surat dan dokumen untuk guru'],
                ],
            ],
            [
                'key'   => 'guru',
                'label' => 'GURU',
                'color' => '#16a34a',
                'desc'  => 'Menu pengajar (dibuka sebagai guru pilihan)',
                'items' => [
                    ['Pilih / Ganti Guru',   'fa-users',           '/owner/guru',           'Pilih guru yang ingin dilihat'],
                    ['Dashboard Guru',       'fa-house',           '/guru/dashboard',       'Ringkasan mengajar guru'],
                    ['Notifikasi',           'fa-bell',            '/guru/notifikasi',      'Tugas, surat, permintaan kelas'],
                    ['SOP',                  'fa-book',            '/guru/sop',             'SOP untuk guru'],
                    ['Materi & Silabus',     'fa-folder-open',     '/guru/materi',          'Materi dari kurikulum'],
                    ['Video Pembelajaran',   'fa-circle-play',     '/guru/video',           'Tonton video pembelajaran program'],
                    ['Materi Training',      'fa-graduation-cap',  '/guru/training',        'Materi dan video pelatihan guru'],
                    ['Kelas',                'fa-chalkboard',      '/guru/kelas',           'Upload LP dan PPT, konsultasi'],
                    ['Attendance & Journal', 'fa-user-check',      '/guru/attendance',      'Absensi siswa dan jurnal'],
                    ['Progress Report',      'fa-chart-column',    '/guru/progress-report', 'Nilai kompetensi per siswa'],
                    ['Sertifikat',           'fa-certificate',     '/guru/sertifikat',      'Buat dan ajukan sertifikat'],
                    ['Schedule',             'fa-calendar-days',   '/guru/schedule',        'Jadwal dan ketersediaan guru'],
                    ['Teaching Log',         'fa-clipboard-list',  '/guru/teaching-log',    'Riwayat mengajar'],
                    ['Pengajuan Reimburse',  'fa-receipt',         '/guru/pengajuan',       'Pengajuan reimburse dan pembelian bahan'],
                    ['Riwayat Pengajuan',    'fa-clock-rotate-left','/guru/riwayat-pengajuan','Riwayat pengajuan guru'],
                    ['Request Belajar',      'fa-book-open-reader','/guru/request-belajar', 'Request belajar dari siswa'],
                    ['Observasi Kelas',      'fa-magnifying-glass-chart','/guru/observasi',  'Hasil observasi mengajar dari kurikulum'],
                    ['Jadwal Konsultasi',    'fa-calendar-check',  '/guru/jadwal-konsultasi','Booking jadwal konsultasi dengan kurikulum'],
                    ['Hasil Konsultasi',     'fa-comments',        '/guru/hasil-konsultasi','Catatan tindak lanjut konsultasi'],
                    ['Surat',                'fa-envelope',        '/guru/surat',           'Surat dan dokumen untuk guru'],
                    ['Cuti / Ganti Kelas',   'fa-plane-departure', '/guru/cuti',            'Pengajuan cuti dan pengganti'],
                ],
            ],
        ];

        // ubah tiap item menjadi array bernama + pola "aktif"
        foreach ($groups as &$g) {
            $g['items'] = array_map(fn ($i) => [
                'label'   => $i[0],
                'icon'    => $i[1],
                'url'     => $i[2],
                'desc'    => $i[3],
                'pattern' => ltrim($i[2], '/') . '*',
            ], $g['items']);
        }
        unset($g);

        return $groups;
    }

    /**
     * Format yang dipakai langsung oleh loop menu di layout Guru, Kurikulum, dan Owner:
     * [['label' => ..., 'color' => ..., 'items' => [[teks, ikon, url, pola], ...]], ...]
     */
    public static function asLayoutMenu(): array
    {
        return array_map(fn ($g) => [
            'label' => $g['label'],
            'color' => $g['color'],
            'items' => array_map(fn ($i) => [$i['label'], $i['icon'], $i['url'], $i['pattern']], $g['items']),
        ], self::groups());
    }
}