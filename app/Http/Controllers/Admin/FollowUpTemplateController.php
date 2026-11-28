<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FollowUpStatus;
use App\Models\FollowUpTemplate;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Halaman admin untuk mengelola isi template follow up (calon siswa dan siswa)
 * tanpa mengubah kode. Isi pesan dipakai oleh tombol WhatsApp di halaman Siswa.
 */
class FollowUpTemplateController extends Controller
{
    public function index(Request $request)
    {
        $target = $request->query('target');

        if (! is_string($target) || ! array_key_exists($target, FollowUpTemplate::TARGETS)) {
            $target = 'calon_siswa';
        }

        $templates = FollowUpTemplate::query()
            ->withCount('followUps')
            ->where('target', $target)
            ->orderBy('category')
            ->orderBy('id')
            ->get();

        $counts = FollowUpTemplate::query()
            ->selectRaw('target, COUNT(*) as total')
            ->groupBy('target')
            ->pluck('total', 'target');

        $categories = FollowUpTemplate::query()
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        // Status follow up untuk target yang sedang dibuka, beserta jumlah pemakaiannya
        $statuses = FollowUpStatus::ordered($target)->get()
            ->each(fn (FollowUpStatus $st) => $st->setAttribute('usage', $st->usageCount()));

        return view('admin.follow-up-template.index', [
            'statuses'     => $statuses,
            'statusColors' => FollowUpStatus::COLORS,
            'target'       => $target,
            'targets'      => FollowUpTemplate::TARGETS,
            'templates'    => $templates,
            'counts'       => $counts,
            'categories'   => $categories,
            'placeholders' => FollowUpTemplate::PLACEHOLDERS,
            'triggers'     => FollowUpTemplate::statusTriggers(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        FollowUpTemplate::create($data);

        return $this->backToList($data['target'], 'Template berhasil ditambahkan.');
    }

    public function update(Request $request, FollowUpTemplate $template)
    {
        $data = $this->validated($request, $template);

        $template->update($data);

        return $this->backToList($data['target'], 'Template berhasil diperbarui.');
    }

    public function destroy(FollowUpTemplate $template)
    {
        // follow_ups.follow_up_template_id memakai restrictOnDelete, jadi template yang sudah dipakai tidak bisa dihapus
        if ($template->followUps()->exists()) {
            return back()->with(
                'error',
                "Template \"{$template->template_name}\" sudah dipakai di riwayat follow up, jadi tidak bisa dihapus. Ubah isinya saja."
            );
        }

        $target = $template->target;
        $template->delete();

        return $this->backToList($target, 'Template berhasil dihapus.');
    }

    private function validated(Request $request, ?FollowUpTemplate $template = null): array
    {
        $data = $request->validate([
            'template_name' => [
                'required', 'string', 'max:255',
                Rule::unique('follow_up_templates', 'template_name')->ignore($template?->id),
            ],
            'category'       => ['required', 'string', 'max:100'],
            'target'         => ['required', Rule::in(array_keys(FollowUpTemplate::TARGETS))],
            'status_trigger' => ['nullable', Rule::in(FollowUpTemplate::statusTriggers())],
            'description'    => ['nullable', 'string', 'max:255'],
            'message_body'   => [
                'required', 'string', 'max:2000',
                function ($attribute, $value, $fail) {
                    preg_match_all('/\{([^{}\s]+)\}/', (string) $value, $matches);

                    $unknown = array_values(array_diff(
                        array_unique($matches[1]),
                        array_keys(FollowUpTemplate::PLACEHOLDERS)
                    ));

                    if ($unknown) {
                        $fail('Placeholder tidak dikenal: {' . implode('}, {', $unknown) . '}.');
                    }
                },
            ],
        ], [
            'template_name.required' => 'Nama template wajib diisi.',
            'template_name.unique'   => 'Nama template sudah dipakai.',
            'category.required'      => 'Kategori wajib diisi.',
            'message_body.required'  => 'Isi pesan wajib diisi.',
            'message_body.max'       => 'Isi pesan maksimal 2000 karakter.',
        ]);

        // status pemicu hanya berlaku untuk template siswa
        if ($data['target'] !== 'siswa') {
            $data['status_trigger'] = null;
        }

        return $data;
    }

    private function backToList(string $target, string $message)
    {
        return redirect()
            ->route('admin.follow-up-template.index', ['target' => $target])
            ->with('success', $message);
    }
}