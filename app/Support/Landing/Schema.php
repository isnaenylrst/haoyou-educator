<?php

namespace App\Support\Landing;

/**
 * Skema form editor admin. Tipe field: text, textarea, lines (satu baris = satu poin),
 * image, video, chk (centang), list (daftar yang bisa tambah/hapus/urut, bisa bersarang).
 * Mau menambah field baru? Tambahkan di sini + nilai bawaannya di Defaults.php + tampilkan di landing.blade.php.
 */
class Schema
{
    public static function section(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    public static function all(): array
    {
        $kartu = self::list('cards', 'Kartu', [
            self::t('t', 'Judul kartu'),
            self::ta('p', 'Isi kartu', 'Boleh pakai **teks tebal**'),
        ], ['singular' => 'Kartu', 'title_field' => 't', 'max' => 12, 'add' => 'Tambah kartu']);

        $bagianKelas = self::list('sections', 'Bagian penjelasan', [
            self::t('title', 'Judul bagian'),
            self::img('img', 'Foto bagian (opsional)'),
            self::ta('text', 'Paragraf'),
            self::lines('list', 'Daftar poin (centang)', 'Satu baris = satu poin. Boleh pakai **tebal**.'),
            self::ta('text2', 'Paragraf tambahan (tampil setelah daftar poin)'),
            $kartu,
            self::chk('cols1', 'Kartu ditampilkan 1 kolom (untuk teks panjang)'),
            self::ta('note', 'Catatan sorot (kotak kuning)'),
        ], ['singular' => 'Bagian', 'title_field' => 'title', 'max' => 12, 'add' => 'Tambah bagian']);

        return [
            'hero' => ['label' => 'Hero', 'icon' => 'fa-house', 'fields' => [
                self::t('tag', 'Label kecil di atas judul'),
                self::t('title', 'Judul utama'),
                self::t('highlight', 'Kata yang diberi highlight kuning', 'Harus sama persis dengan sebagian tulisan di judul.'),
                self::ta('lead', 'Paragraf pembuka'),
                self::t('quote', 'Kutipan'),
                self::t('btn_trial', 'Teks tombol Trial Gratis'),
                self::t('btn_konsul', 'Teks tombol Konsultasi Gratis'),
                self::img('photo', 'Foto hero (gambar sampul / cadangan jika video kosong)'),
                self::vid('video', 'Video hero', 'Jika diisi, video akan diputar otomatis di kanan hero (foto di atas dipakai sebagai gambar sampul). Kosongkan untuk menampilkan foto saja.'),
                self::list('chips', 'Chip melayang di foto (maks. 5)', [
                    self::t('icon', 'Ikon / emoji / teks Mandarin'),
                    self::t('text', 'Tulisan'),
                ], ['singular' => 'Chip', 'title_field' => 'text', 'max' => 5, 'add' => 'Tambah chip']),
                self::list('strip', 'Ringkasan 4 poin di bawah hero', [
                    self::t('icon', 'Ikon / emoji'),
                    self::t('title', 'Judul'),
                    self::t('text', 'Keterangan'),
                ], ['singular' => 'Poin', 'title_field' => 'title', 'max' => 4, 'add' => 'Tambah poin']),
            ]],

            'program' => ['label' => 'Program kursus', 'icon' => 'fa-list-check', 'fields' => [
                self::t('pill', 'Label kecil'),
                self::t('title', 'Judul section'),
                self::t('subtitle', 'Sub judul'),
                self::t('masalah_pill', 'Label kotak masalah'),
                self::t('masalah_title', 'Judul kotak masalah'),
                self::lines('masalah', 'Daftar masalah (maks. 5)', 'Satu baris = satu poin.'),
                self::t('masalah_quote', 'Kutipan di bawah daftar masalah'),
                self::t('solusi_pill', 'Label kotak solusi'),
                self::t('solusi_title', 'Judul kotak solusi'),
                self::lines('solusi', 'Daftar solusi / metode belajar (maks. 5)', 'Satu baris = satu poin.'),
                self::t('umur_pill', 'Label kelompok umur'),
                self::t('umur_title', 'Judul kelompok umur'),
                self::list('umur', 'Kelompok umur', [
                    self::t('nama', 'Nama'),
                    self::t('usia', 'Rentang usia'),
                    self::img('foto', 'Foto'),
                ], ['singular' => 'Kelompok', 'title_field' => 'nama', 'max' => 4, 'add' => 'Tambah kelompok']),
            ]],

            'kelas' => ['label' => 'Pilihan kelas', 'icon' => 'fa-school', 'fields' => [
                self::t('pill', 'Label kecil'),
                self::t('title', 'Judul'),
                self::t('hint', 'Petunjuk di bawah tombol'),
                self::list('classes', 'Kelas (tombol + isi popup)', [
                    self::t('label', 'Tulisan tombol'),
                    self::t('judul', 'Judul popup'),
                    self::img('img', 'Foto utama popup'),
                    self::vid('video', 'Video utama popup (jika diisi, menggantikan foto)'),
                    self::ta('intro', 'Paragraf pengantar', 'Boleh pakai **teks tebal**. Baris kosong = paragraf baru.', 6),
                    $bagianKelas,
                ], ['singular' => 'Kelas', 'title_field' => 'label', 'max' => 12, 'add' => 'Tambah kelas']),
            ]],

            'layanan' => ['label' => 'Layanan kami', 'icon' => 'fa-briefcase', 'fields' => [
                self::t('pill', 'Label kecil'),
                self::t('title', 'Judul'),
                self::t('subtitle', 'Sub judul'),
                self::list('items', 'Daftar layanan', [
                    self::t('icon', 'Ikon / emoji'),
                    self::t('text', 'Nama layanan'),
                ], ['singular' => 'Layanan', 'title_field' => 'text', 'max' => 12, 'add' => 'Tambah layanan']),
                self::vid('video', 'Video layanan kami (opsional)', 'Tampil di sisi kanan daftar layanan. Kosongkan jika hanya ingin menampilkan daftar layanan.'),
            ]],

            'reward' => ['label' => 'Reward', 'icon' => 'fa-gift', 'fields' => [
                self::t('pill', 'Label kecil'),
                self::t('title', 'Judul'),
                self::t('subtitle', 'Sub judul'),
                self::list('items', 'Katalog hadiah', [
                    self::t('nama', 'Nama hadiah'),
                    self::img('gambar', 'Gambar'),
                ], ['singular' => 'Hadiah', 'title_field' => 'nama', 'max' => 10, 'add' => 'Tambah hadiah']),
            ]],

            'event' => ['label' => 'Event', 'icon' => 'fa-calendar-days', 'fields' => [
                self::t('pill', 'Label kecil'),
                self::t('title', 'Judul'),
                self::ta('intro', 'Kotak pembuka', 'Teks yang dibungkus **tanda bintang dua** akan di-highlight.', 4),
                self::t('label', 'Tulisan pill "Event edukasi interaktif"'),
                self::ta('text', 'Penjelasan event', 'Boleh pakai **tebal**.', 5),
                self::vid('video', 'Video recap event'),
                self::img('poster', 'Gambar sampul video'),
                self::ta('band', 'Paragraf panjang (band lebar)', 'Boleh pakai **tebal**.', 5),
                self::lines('closing', 'Paragraf penutup', 'Satu baris = satu paragraf. Boleh pakai **tebal**.'),
            ]],

            'testimoni' => ['label' => 'Testimoni', 'icon' => 'fa-comments', 'fields' => [
                self::t('pill', 'Label kecil'),
                self::t('title', 'Judul'),
                self::ta('subtitle', 'Sub judul'),
                self::list('photos', 'Foto testimoni', [
                    self::img('img', 'Foto'),
                ], ['singular' => 'Foto', 'max' => 30, 'add' => 'Tambah foto']),
            ]],

            'biaya' => ['label' => 'Biaya kursus', 'icon' => 'fa-receipt', 'fields' => [
                self::t('pill', 'Label kecil'),
                self::t('title', 'Judul'),
                self::ta('subtitle', 'Sub judul'),
                self::t('price_label', 'Tulisan di atas harga'),
                self::t('price', 'Harga'),
                self::t('price_unit', 'Tulisan di bawah harga'),
                self::t('btn', 'Teks tombol'),
            ]],

            'kontak' => ['label' => 'Kontak footer', 'icon' => 'fa-phone', 'fields' => [
                self::t('whatsapp', 'Nomor WhatsApp admin (untuk link, angka saja)', 'Contoh: 62895352684913. Juga dipakai tombol Konsultasi & Trial Gratis.'),
                self::t('whatsapp_display', 'Nomor WhatsApp (tampilan)'),
                self::t('instagram', 'Username Instagram'),
                self::t('tiktok', 'Username TikTok'),
                self::ta('address', 'Alamat', 'Baris baru dipertahankan.', 2),
                self::t('copyright', 'Teks hak cipta'),
            ]],
        ];
    }

    private static function f(string $type, string $key, string $label, ?string $help = null, array $extra = []): array
    {
        return array_merge(['key' => $key, 'label' => $label, 'type' => $type, 'help' => $help], $extra);
    }

    private static function t($k, $l, $h = null)  { return self::f('text', $k, $l, $h); }
    private static function ta($k, $l, $h = null, $rows = 3) { return self::f('textarea', $k, $l, $h, ['rows' => $rows]); }
    private static function lines($k, $l, $h = null) { return self::f('lines', $k, $l, $h); }
    private static function img($k, $l, $h = null) { return self::f('image', $k, $l, $h); }
    private static function vid($k, $l, $h = null) { return self::f('video', $k, $l, $h); }
    private static function chk($k, $l, $h = null) { return self::f('chk', $k, $l, $h); }
    private static function list($k, $l, array $item, array $extra = []) { return self::f('list', $k, $l, null, array_merge($extra, ['item' => $item])); }
}