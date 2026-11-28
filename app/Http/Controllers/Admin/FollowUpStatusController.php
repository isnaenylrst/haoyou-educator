<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FollowUpStatus;
use App\Models\FollowUpTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Tambah / ubah / hapus status follow up (calon siswa dan siswa).
 * Dikelola dari halaman Template Follow Up.
 */
class FollowUpStatusController extends Controller
{
    public function store(Request $request)
    {
        $target = $request->validate([
            'target' => ['required', Rule::in(array_keys(FollowUpTemplate::TARGETS))],
        ])['target'];

        $data = $this->validated($request, $target);

        $data['target']     = $target;
        $data['sort_order'] = $data['sort_order'] ?? ((int) FollowUpStatus::where('target', $target)->max('sort_order') + 1);

        FollowUpStatus::create($data);

        return $this->backToList($target, 'Status berhasil ditambahkan.');
    }

    public function update(Request $request, FollowUpStatus $status)
    {
        // target tidak bisa dipindah: riwayatnya tersimpan di tabel yang berbeda
        $data = $this->validated($request, $status->target, $status->id);

        DB::transaction(function () use ($status, $data) {
            $old = $status->name;

            $status->update([
                'name'       => $data['name'],
                'color'      => $data['color'],
                'sort_order' => $data['sort_order'] ?? $status->sort_order,
            ]);

            // Riwayat menyimpan status sebagai teks, jadi ikut diganti supaya tidak ada yang kehilangan statusnya
            $status->renameUsages($old);
        });

        return $this->backToList($status->target, 'Status berhasil diperbarui.');
    }

    public function destroy(FollowUpStatus $status)
    {
        if (FollowUpStatus::where('target', $status->target)->count() <= 1) {
            return back()->with('error', 'Minimal harus ada satu status. Ubah namanya saja kalau perlu.');
        }

        $used = $status->usageCount();

        if ($used > 0) {
            return back()->with(
                'error',
                "Status \"{$status->name}\" masih dipakai {$used} kali di riwayat/template, jadi tidak bisa dihapus. Ubah namanya saja."
            );
        }

        $target = $status->target;
        $status->delete();

        return $this->backToList($target, 'Status berhasil dihapus.');
    }

    private function validated(Request $request, string $target, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('follow_up_statuses', 'name')->where('target', $target)->ignore($ignoreId),
                function ($attribute, $value, $fail) use ($target) {
                    // "Belum Dihubungi" dipakai sistem untuk siswa yang belum pernah di-follow up
                    if ($target === 'siswa' && trim((string) $value) === FollowUpTemplate::FIRST_CONTACT) {
                        $fail('Nama itu sudah dipakai sistem untuk siswa yang belum pernah di-follow up.');
                    }
                },
            ],
            'color'      => ['required', Rule::in(array_keys(FollowUpStatus::COLORS))],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ], [
            'name.required' => 'Nama status wajib diisi.',
            'name.unique'   => 'Nama status sudah ada.',
            'color.required' => 'Warna wajib dipilih.',
        ]);
    }

    private function backToList(string $target, string $message)
    {
        return redirect()
            ->route('admin.follow-up-template.index', ['target' => $target])
            ->with('success', $message);
    }
}