<?php

namespace App\Http\Controllers;

use App\Models\Program;
use App\Models\Testimoni;
use App\Support\Landing\LandingPage;   // BARU
use Illuminate\Http\Request;

class LandingController extends Controller
{
    /**
     * Menampilkan Landing Page (Bagian 0 pada flowchart — publik, belum login).
     */
    public function index()
    {
        $programList = Program::orderBy('id')->get();

        return view('landing', [
            'c'             => LandingPage::all(),        // BARU: isi landing dari pengaturan admin
            'programList'   => $programList,
            'testimoniList' => [],
            'whatsappAdmin' => LandingPage::whatsapp(),   // UBAH: dari pengaturan admin
        ]);
    }

    /**
     * Tombol "Konsultasi Gratis" di Hero Section -> redirect ke WhatsApp Admin.
     */
    public function konsultasiGratis()
    {
        $nomor = LandingPage::whatsapp();                 // UBAH
        $pesan = urlencode('Halo Admin Haoyou, saya ingin konsultasi mengenai kelas Mandarin.');

        return redirect()->away("https://wa.me/{$nomor}?text={$pesan}");
    }

    /**
     * Form "DAFTAR TRIAL GRATIS" (hanya Nama + No. WhatsApp).
     * Setelah divalidasi, data dikirim ke WhatsApp Admin lewat pesan otomatis.
     */
    public function trialGratis(Request $request)
    {
        $data = $request->validate([
            'nama'     => ['required', 'string', 'max:100'],
            'whatsapp' => ['required', 'regex:/^[0-9+\-\s]{8,20}$/'],
        ], [
            'nama.required'     => 'Nama wajib diisi.',
            'whatsapp.required' => 'Nomor WhatsApp wajib diisi.',
            'whatsapp.regex'    => 'Nomor WhatsApp tidak valid (contoh: 0812xxxxxxx).',
        ]);

        // Rapikan nomor: 0812... -> 62812...
        $wa = preg_replace('/\D+/', '', $data['whatsapp']);
        if (str_starts_with($wa, '0')) {
            $wa = '62' . substr($wa, 1);
        }

        $nomorAdmin = LandingPage::whatsapp();            // UBAH
        $pesan = "Halo Admin Haoyou, saya ingin DAFTAR TRIAL GRATIS.\n"
               . "Nama: {$data['nama']}\n"
               . "No. WhatsApp: {$wa}";

        return redirect()->away("https://wa.me/{$nomorAdmin}?text=" . rawurlencode($pesan));
    }
}