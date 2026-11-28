<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Template awal follow up. Aman dijalankan ulang (updateOrInsert berdasarkan template_name).
 *
 * Catatan: menjalankan ulang seeder ini akan menimpa isi pesan template dengan nama yang sama.
 * Kalau isi pesan sudah diubah lewat tampilan admin, jangan jalankan ulang seeder ini.
 *
 * Placeholder: {nama} {program} {tanggal} {jam} {guru} {ruangan} {nominal} {jatuh_tempo} {nama_admin}
 */
class FollowUpTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $templates = [
            // ===== Calon siswa =====
            ['template_name' => 'Lead Baru (Sapaan Pertama)', 'category' => 'Lead Nurturing', 'target' => 'calon_siswa', 'status_trigger' => null,
             'description' => 'Sapaan pertama ke lead baru.',
             'message_body' => 'Halo {nama}, terima kasih sudah tertarik dengan Haoyou Educator 😊 Saya {nama_admin} dari tim admin. Boleh tahu tujuan belajar Mandarinnya untuk apa (HSK, komunikasi sehari-hari, atau lainnya)? Supaya kami bisa rekomendasikan program yang paling cocok.'],
            ['template_name' => 'Reminder Jadwal Trial', 'category' => 'Trial', 'target' => 'calon_siswa', 'status_trigger' => null,
             'description' => 'Mengingatkan calon siswa jadwal kelas trial.',
             'message_body' => 'Halo {nama}, besok ({tanggal}) pukul {jam} ada kelas trial {program} bersama {guru} di {ruangan}. Mohon hadir 10 menit lebih awal. Sampai bertemu! 😊'],
            ['template_name' => 'Follow Up Setelah Trial', 'category' => 'Trial', 'target' => 'calon_siswa', 'status_trigger' => null,
             'description' => 'Menanyakan kesan calon siswa setelah kelas trial.',
             'message_body' => 'Halo {nama}, terima kasih sudah mengikuti kelas trial kemarin. Bagaimana kesannya? Kalau tertarik lanjut, kami bisa bantu proses pendaftaran {program}. Ada yang ingin ditanyakan soal jadwal atau biayanya?'],
            ['template_name' => 'Penawaran Promo Bulanan', 'category' => 'Promo', 'target' => 'calon_siswa', 'status_trigger' => null,
             'description' => 'Mengirimkan info promo paket bulan berjalan.',
             'message_body' => 'Halo {nama}, bulan ini ada promo untuk program {program}. Mau kami kirimkan detail paket dan jadwalnya? 😊'],
            ['template_name' => 'Reminder Pendaftaran', 'category' => 'Pendaftaran', 'target' => 'calon_siswa', 'status_trigger' => null,
             'description' => 'Mengingatkan calon siswa untuk menyelesaikan pendaftaran.',
             'message_body' => 'Halo {nama}, kami mengingatkan pembayaran pendaftaran {program} sebesar {nominal}. Jika sudah transfer, mohon kirimkan bukti pembayarannya. Jika ada kendala, kabari kami ya.'],
            ['template_name' => 'Follow Up Lead Dingin', 'category' => 'Lead Nurturing', 'target' => 'calon_siswa', 'status_trigger' => null,
             'description' => 'Menghubungi ulang lead yang sudah lama tidak merespons.',
             'message_body' => 'Halo {nama}, kami ingin menanyakan kembali apakah Anda masih berminat belajar di Haoyou Educator. Kalau masih, kami siap bantu atur jadwalnya. Kalau belum, tidak apa-apa, kabari saja ya 😊'],
            ['template_name' => 'Reminder Konsultasi', 'category' => 'Konsultasi', 'target' => 'calon_siswa', 'status_trigger' => null,
             'description' => 'Mengingatkan jadwal konsultasi calon siswa.',
             'message_body' => 'Halo {nama}, kami mengingatkan jadwal konsultasi Anda pada {tanggal} pukul {jam}. Mohon konfirmasi kehadirannya ya. Kalau perlu ganti jadwal, kabari kami sebelumnya. Terima kasih 🙏'],
            ['template_name' => 'Menunggu Jadwal Kelas', 'category' => 'Pendaftaran', 'target' => 'calon_siswa', 'status_trigger' => null,
             'description' => 'Info bahwa pendaftaran diterima dan jadwal kelas sedang disesuaikan.',
             'message_body' => 'Halo {nama}, pendaftaran {program} sudah kami terima. Saat ini kami sedang menyesuaikan jadwal kelas dengan ketersediaan guru. Begitu jadwalnya pasti, kami langsung kabari. Terima kasih sudah bersabar 🙏'],

            // ===== Siswa (lanjut program, per status EnrollmentFollowUp) =====
            ['template_name' => 'Tawaran Lanjut Program', 'category' => 'Lanjut Program', 'target' => 'siswa', 'status_trigger' => 'Belum Dihubungi',
             'description' => 'Kontak pertama untuk menawarkan lanjut program.',
             'message_body' => 'Halo {nama}, kelas {program} akan berakhir pada {tanggal}. Progress report belajar Anda juga sudah kami siapkan, dan kami senang melihat perkembangannya! Mau lanjut ke program berikutnya? Kami bisa bantu atur jadwal dan pendaftarannya supaya belajarnya tidak terputus 😊'],
            ['template_name' => 'Pengingat Lembut Lanjut Program', 'category' => 'Lanjut Program', 'target' => 'siswa', 'status_trigger' => 'Sudah Dihubungi',
             'description' => 'Menanyakan kembali karena belum ada jawaban.',
             'message_body' => 'Halo {nama}, kami ingin menanyakan kembali soal rencana lanjut belajar setelah {program}. Kalau ada pertanyaan soal jadwal atau biaya, silakan kabari kami ya 😊'],
            ['template_name' => 'Info Pendaftaran Program Berikutnya', 'category' => 'Lanjut Program', 'target' => 'siswa', 'status_trigger' => 'Tertarik Lanjut',
             'description' => 'Mengirim info pendaftaran dan jadwal untuk siswa yang tertarik.',
             'message_body' => 'Halo {nama}, senang Anda tertarik lanjut belajar! Berikut info pendaftaran dan jadwal program berikutnya. Kalau sudah cocok, kami bisa langsung proses pendaftarannya. Ada jadwal yang Anda prioritaskan?'],
            ['template_name' => 'Follow Up Pikir-pikir', 'category' => 'Lanjut Program', 'target' => 'siswa', 'status_trigger' => 'Pikir-pikir',
             'description' => 'Follow up ringan untuk siswa yang masih mempertimbangkan.',
             'message_body' => 'Halo {nama}, tidak perlu terburu-buru. Kalau berkenan, kami bisa jadwalkan obrolan singkat untuk membahas kebutuhan belajar Anda dan program yang paling pas. Kabari kami kapan waktu yang nyaman ya 😊'],
            ['template_name' => 'Pengingat Pembayaran Lanjut Program', 'category' => 'Lanjut Program', 'target' => 'siswa', 'status_trigger' => 'Akan Bayar',
             'description' => 'Mengingatkan pembayaran program berikutnya.',
             'message_body' => 'Halo {nama}, kami mengingatkan pembayaran {program} sebesar {nominal} dengan jatuh tempo {jatuh_tempo}. Jika sudah dibayar, mohon kirim bukti transfernya. Terima kasih 🙏'],
            ['template_name' => 'Penutup & Pintu Terbuka', 'category' => 'Lanjut Program', 'target' => 'siswa', 'status_trigger' => 'Tidak Lanjut',
             'description' => 'Ucapan terima kasih untuk siswa yang tidak lanjut.',
             'message_body' => 'Halo {nama}, terima kasih sudah belajar bersama Haoyou Educator. Kalau suatu saat ingin lanjut ke level berikutnya, kami selalu siap membantu. Semoga sukses dengan Mandarinnya! 😊'],
        ];

        foreach ($templates as $template) {
            DB::table('follow_up_templates')->updateOrInsert(
                ['template_name' => $template['template_name']],
                array_merge($template, ['created_at' => $now, 'updated_at' => $now])
            );
        }
    }
}