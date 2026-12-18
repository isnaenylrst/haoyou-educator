<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassEnrollment;
use App\Models\Payment;
use App\Models\ProgramCategory;
use App\Models\ProgramPackage;
use App\Services\PaketGabunganService;
use App\Services\PaymentInstallmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PembayaranController extends Controller
{
    private const STAGES = [...PaymentInstallmentService::TERMIN_STAGES, 'Pelunasan'];

    private const METHODS = ['Transfer Bank', 'Cash', 'QRIS'];

    // Nilai filter "type" -> payments.payment_type untuk biaya tambahan.
    // Di database saat ini: 'Package' dan 'Replacement' ('Home Visit' belum ada barisnya).
    private const EXTRA_TYPES = [
        'kelas_pengganti' => Payment::TYPE_REPLACEMENT,
        'home_visit'      => Payment::TYPE_HOME_VISIT,
    ];

    // Sama dengan PaymentInstallmentService::totalBillFor():
    // harga paket (termin: installment_price x lama paket) + pendaftaran + aktivitas + Home Visit (pertemuan x tarif) - diskon, minimal 0.
    private const BILL_SQL = 'GREATEST(COALESCE(
        (select case
            when class_enrollments.payment_scheme = \'Termin\' and program_packages.installment_price > 0
                then program_packages.installment_price * GREATEST(COALESCE(program_packages.duration_months, 1), 1)
            else program_packages.price
         end
         from program_packages where program_packages.id = class_enrollments.program_package_id),
        (select price from private_packages where private_packages.id = class_enrollments.private_package_id),
        0)
        + class_enrollments.registration_fee
        + class_enrollments.activity_fee
        + (case when class_enrollments.private_package_id is not null
                and coalesce(class_enrollments.home_visit_address, \'\') <> \'\'
                and not exists (
                    select 1 from payments hv
                    join payments pk on pk.enrollment_id = hv.enrollment_id and pk.invoice_number = hv.invoice_number
                    where hv.enrollment_id = class_enrollments.id
                        and hv.payment_type = \'Home Visit\' and pk.payment_type = \'Package\'
                        and hv.deleted_at is null and pk.deleted_at is null)
            then coalesce((select total_meetings from private_packages
                    where private_packages.id = class_enrollments.private_package_id), 0)
                * ' . \App\Services\ExtraFeeService::FEE_HOME_VISIT . '
            else 0 end)
        - class_enrollments.discount, 0)';

    // Hanya pembayaran paket yang mengurangi tagihan paket.
    private const PAID_SQL = 'COALESCE(
        (
            select sum(amount_paid)
            from payments
            where payments.enrollment_id = class_enrollments.id
                and payments.payment_type = \'Package\'
                and payments.deleted_at is null
        ),
        0
    )';

    // Kategori enrollment: paket HSK punya category_id sendiri; paket Daily Activity category_id-nya null,
    // jadi diambil dari level kelas yang diikuti. Enrollment "Waiting Class" (belum ada kelas) => NULL.
    private const CATEGORY_SQL = 'COALESCE(
        (select program_packages.category_id
           from program_packages
          where program_packages.id = class_enrollments.program_package_id),
        (select program_levels.category_id
           from classes
           join program_levels on program_levels.id = classes.level_id
          where classes.id = class_enrollments.class_id)
    )';

    public function __construct(private PaymentInstallmentService $payments)
    {
    }

    /* ============================================================
       INDEX
    ============================================================ */
    public function index(Request $request)
    {
        [$from, $to] = $this->resolveRange($request);
        $period = $this->describePeriod($from, $to);
        [$type] = $this->parseType($request);

        // Replacement / Home Visit hanya masuk akal sebagai daftar transaksi (satu baris per invoice)
        $view = ($request->input('view') === 'transaksi' || isset(self::EXTRA_TYPES[$type]))
            ? 'transaksi'
            : 'tagihan';

        $enrollments  = null;
        $transactions = null;

        if ($view === 'tagihan') {
            /* ---------- Tabel tagihan per enrollment ---------- */
            $enrollments = $this->scopedEnrollments($request, $from, $to)
                ->select('class_enrollments.*')
                ->selectRaw(self::BILL_SQL . ' as total_bill')
                ->selectRaw(self::PAID_SQL . ' as total_paid')
                ->selectRaw('(select category_name from program_categories where program_categories.id = '
                    . self::CATEGORY_SQL . ') as category_name')
                ->with([
                    'student:id,name',
                    'programPackage',   // kolom harga dibutuhkan untuk menghitung pembayaran berikutnya
                    'privatePackage',
                    'packagePayments:id,enrollment_id,payment_stage',
                ])
                // Lunas = sisa 0 dan enrollment punya paket (tagihan Rp 0 karena program gratis tetap Lunas)
                ->when($request->payment_status === 'lunas', fn ($q) => $q
                    ->where(fn ($w) => $w->whereNotNull('class_enrollments.program_package_id')
                        ->orWhereNotNull('class_enrollments.private_package_id')
                        ->orWhereRaw(self::BILL_SQL . ' > 0'))
                    ->whereRaw(self::PAID_SQL . ' >= ' . self::BILL_SQL))
                ->when($request->payment_status === 'sebagian', fn ($q) => $q->whereRaw(
                    self::PAID_SQL . ' > 0 and ' . self::PAID_SQL . ' < ' . self::BILL_SQL
                ))
                ->when($request->payment_status === 'belum', fn ($q) => $q->whereRaw(
                    self::PAID_SQL . ' = 0 and ' . self::BILL_SQL . ' > 0'
                ))
                // yang masih punya sisa tagihan tampil duluan
                ->orderByRaw('(' . self::BILL_SQL . ' - ' . self::PAID_SQL . ' > 0) desc')
                ->latest('id')
                ->paginate(10)
                ->withQueryString();

            // Pembayaran berikutnya menurut aturan DP / Lunas / Termin (null kalau sudah lunas)
            $enrollments->getCollection()->each(function ($enrollment) {
                $next = $this->payments->nextPayment($enrollment);

                $enrollment->next_stage  = $next['stage'] ?? null;
                $enrollment->next_amount = $next['amount'] ?? null;   // null = DP (nominal bebas)
                $enrollment->next_min    = $next['min'] ?? null;
                $enrollment->next_exact  = $next['exact'] ?? false;
                $enrollment->bundle_partner_id = $this->bundlePartner($enrollment)?->id;
            });

            // Dua program sepaket tampil sebagai satu baris: tagihan, terbayar, sisa, status digabung
            $onPage = $enrollments->getCollection()->pluck('id')->all();

            $enrollments->getCollection()->each(function ($enrollment) use ($onPage) {
                if (! $enrollment->bundle_partner_id) {
                    return;
                }

                $partner = ClassEnrollment::with('programPackage')->find($enrollment->bundle_partner_id);

                $enrollment->bundle_bill = (float) $this->payments->totalBillFor($enrollment) + (float) $this->payments->totalBillFor($partner);
                $enrollment->bundle_paid = (float) $this->payments->totalPaid($enrollment) + (float) $this->payments->totalPaid($partner);
                $enrollment->bundle_names = collect([$enrollment->programPackage?->package_name, $partner->programPackage?->package_name])
                    ->filter()->implode(' + ');
                $enrollment->bundle_label = '#' . $enrollment->id . ' + #' . $partner->id;
                // Bisa dibayar gabungan hanya kalau kedua program di tahap yang sama dan nominalnya pasti (termin/pelunasan)
                $enrollment->bundle_can_pay = $this->bundleNext($enrollment, $partner) !== null;
                $enrollment->self_due       = ! $this->payments->isFullyPaid($enrollment);
                // baris pasangan yang id-nya lebih kecil disembunyikan kalau satu halaman
                $enrollment->bundle_hide = $enrollment->id < $partner->id && in_array($partner->id, $onPage, true);
            });

            // Tombol invoice: pembayaran paket terakhir (baris gabungan: milik salah satu programnya)
            $enrollments->getCollection()->each(function ($enrollment) {
                $enrollment->invoice_payment_id = $enrollment->packagePayments->max('id');

                if (! $enrollment->invoice_payment_id && $enrollment->bundle_partner_id) {
                    $enrollment->invoice_payment_id = Payment::where('enrollment_id', $enrollment->bundle_partner_id)
                        ->where('payment_type', Payment::TYPE_PACKAGE)->max('id');
                }

                // Belum ada pembayaran sama sekali (mis. dari impor Excel): invoice tagihan dari data enrollment
                $enrollment->invoice_tagihan_url = (! $enrollment->invoice_payment_id
                    && ($enrollment->program_package_id || $enrollment->private_package_id))
                    ? route('admin.pembayaran.invoice-tagihan', $enrollment)
                    : null;
            });
        } else {
            /* ---------- Tabel transaksi (semua jenis pembayaran) ---------- */
            $transactions = $this->transactionsQuery($request, $from, $to)
                ->paginate(10)
                ->withQueryString();

            // Pembayaran gabungan (dua program, tanggal dan bukti sama) tampil satu baris dengan total keduanya
            $page = $transactions->getCollection();

            $page->each(function (Payment $p) use ($page) {
                if ($p->payment_type !== Payment::TYPE_PACKAGE || ! $p->enrollment) {
                    return;
                }

                $mate = $this->bundleMate($p->enrollment);
                $twin = $mate ? $page->first(fn (Payment $o) => $o->id !== $p->id
                    && $o->enrollment_id === $mate->id
                    && $o->payment_type === Payment::TYPE_PACKAGE
                    && $o->payment_date?->toDateString() === $p->payment_date?->toDateString()
                    && $o->payment_proof_path === $p->payment_proof_path) : null;

                if (! $twin) {
                    return;
                }

                $p->bundle_amount    = (float) $p->amount_paid + (float) $twin->amount_paid;
                $p->bundle_remaining = (float) $p->remaining_bill + (float) $twin->remaining_bill;
                $p->bundle_paket     = collect([$p->enrollment->programPackage?->package_name, $twin->enrollment?->programPackage?->package_name])
                    ->filter()->implode(' + ');
                $p->bundle_stage     = $p->payment_stage === $twin->payment_stage
                    ? $p->payment_stage : $p->payment_stage . ' & ' . $twin->payment_stage;
                $p->bundle_label     = '#' . $p->enrollment_id . ' + #' . $twin->enrollment_id;
                $p->bundle_hide      = $p->id < $twin->id;
            });
        }

        /* ---------- Kartu statistik ----------
           Tagihan: enrollment yang daftar di rentang, ATAU ada pembayaran di rentang,
           ATAU masih punya sisa tagihan (utang tidak hilang saat ganti bulan).
           Terkumpul: semua jenis pembayaran (paket + biaya tambahan) menurut tanggal bayar,
           mengikuti filter cari dan jenis. */
        $rows = $this->scopedEnrollments($request, $from, $to)
            ->select('class_enrollments.id', 'class_enrollments.student_id',
                     'class_enrollments.program_package_id', 'class_enrollments.private_package_id')
            ->selectRaw(self::BILL_SQL . ' as total_bill')
            ->selectRaw(self::PAID_SQL . ' as total_paid')
            ->get();

        $unpaidRows = $rows->filter(fn ($e) => $e->total_bill - $e->total_paid > 0);

        // Lunas = sisa 0 dan punya paket (tagihan Rp 0 karena program gratis tetap dihitung lunas)
        $paidCount   = $rows->filter(fn ($e) => ($e->total_bill > 0 || $e->program_package_id || $e->private_package_id)
                                                && $e->total_bill - $e->total_paid <= 0)->count();
        $outstanding = $unpaidRows->sum(fn ($e) => $e->total_bill - $e->total_paid);
        $unpaidCount = $unpaidRows->pluck('student_id')->unique()->count();

        $collected = $this->transactionsQuery($request, $from, $to)
            ->reorder()
            ->sum('amount_paid');

        return view('admin.pembayaran', [
            'view'         => $view,
            'enrollments'  => $enrollments,
            'transactions' => $transactions,
            'categories'   => ProgramCategory::with('program:id,program_name')
                                ->orderBy('program_id')
                                ->orderBy('id')
                                ->get(['id', 'program_id', 'category_name']),
            'period'       => $period,
            'from'         => $from?->toDateString(),
            'to'           => $to?->toDateString(),
            'paidCount'    => $paidCount,
            'outstanding'  => $outstanding,
            'unpaidCount'  => $unpaidCount,
            'collected'    => $collected,
            'stages'       => self::STAGES,
            'methods'      => self::METHODS,
        ]);
    }

    /* ============================================================
       SHOW — riwayat pembayaran satu enrollment (JSON untuk modal)
    ============================================================ */
    public function show(ClassEnrollment $enrollment)
    {
        $enrollment->load(['student:id,name', 'programPackage', 'privatePackage']);

        $mate = $this->bundleMate($enrollment);
        $mate?->load(['programPackage']);

        $all = $mate ? [$enrollment, $mate] : [$enrollment];

        $payments = Payment::query()
            ->whereIn('enrollment_id', collect($all)->pluck('id'))
            ->orderBy('payment_date')
            ->orderBy('id')
            ->get();

        $nameOf = fn (ClassEnrollment $e) => $e->programPackage?->package_name ?? $e->privatePackage?->package_name;
        $sum    = fn (callable $f) => collect($all)->sum(fn ($e) => (float) ($f($e) ?? 0));

        $isPaid = collect($all)->every(fn ($e) => $this->payments->totalBillFor($e) !== null && $this->payments->isFullyPaid($e));

        return response()->json([
            'student_name' => $enrollment->student?->name,
            'package_name' => collect($all)->map($nameOf)->filter()->implode(' + '),
            'is_bundle'    => (bool) $mate,
            'total_bill'   => $sum(fn ($e) => $this->payments->totalBillFor($e)),
            'total_paid'   => $sum(fn ($e) => $this->payments->totalPaid($e)),
            'remaining'    => $sum(fn ($e) => $this->payments->remainingBill($e)),
            'is_paid'      => $isPaid,
            'next_payment' => $this->payments->nextPayment($enrollment),
            'payments' => $payments->map(fn (Payment $p) => [
                'id'             => $p->id,
                'program'        => $nameOf(collect($all)->firstWhere('id', $p->enrollment_id) ?? $enrollment),
                'invoice_number' => $p->invoice_number,
                'invoice_url'    => route('admin.pembayaran.invoice', $p),
                'payment_type'   => $p->payment_type,
                'stage'          => $p->payment_stage,
                'amount_paid'    => (float) $p->amount_paid,
                'remaining_bill' => (float) $p->remaining_bill,
                'method'         => $p->payment_method,
                'date'           => $p->payment_date?->format('d M Y'),
                'status'         => $p->status,
                'proof_url'      => $p->payment_proof_path
                    ? asset('storage/' . $p->payment_proof_path)
                    : null,
            ]),
        ]);
    }

    /* ============================================================
       STORE — catat satu transaksi termin lanjutan
    ============================================================ */
    /**
     * PDF invoice tagihan untuk enrollment yang belum punya pembayaran (fungsinya penagihan, jadi tidak
     * perlu menunggu bayar). Kalau pembayaran sudah ada, arahkan ke invoice pembayaran terakhir.
     */
    public function invoiceTagihan(ClassEnrollment $enrollment)
    {
        $lastId = $enrollment->packagePayments()->max('id');

        if ($lastId) {
            return redirect()->route('admin.pembayaran.invoice', $lastId);
        }

        $number = $this->payments->billingInvoiceNumber($enrollment);

        return response(app(\App\Services\InvoiceService::class)->generateForEnrollment($enrollment), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $number . '.pdf"',
        ]);
    }

    public function store(Request $request, ClassEnrollment $enrollment)
    {
        abort_if($enrollment->status === 'Cancelled', 422, 'Enrollment yang dibatalkan tidak bisa menerima pembayaran.');

        $enrollment->loadMissing(['programPackage', 'privatePackage']);

        if ($this->payments->totalBillFor($enrollment) !== null && $this->payments->isFullyPaid($enrollment)) {
            throw ValidationException::withMessages([
                'amount_paid' => 'Tagihan enrollment ini sudah lunas.',
            ]);
        }

        // Tahap dan nominal ditentukan PaymentInstallmentService::nextPayment (Pelunasan atau Termin 1..N sesuai jumlah termin enrollment,
        // nominal harus sesuai jadwal). Input payment_stage dari form lama diabaikan.
        $next = $this->payments->nextPayment($enrollment);

        $data = $request->validate([
            'amount_paid'    => ['required', 'numeric', 'min:1'],
            'payment_method' => ['required', Rule::in(self::METHODS)],
            'payment_date'   => ['required', 'date'],
            'payment_proof'  => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:2048'],
        ], [], [
            'amount_paid'    => 'nominal',
            'payment_method' => 'metode pembayaran',
            'payment_date'   => 'tanggal pembayaran',
            'payment_proof'  => 'bukti pembayaran',
        ]);

        $proofPath = $request->hasFile('payment_proof')
            ? $request->file('payment_proof')->store('payment-proofs', 'public')
            : null;

        try {
            DB::transaction(fn () => $this->payments->recordPayment(
                $enrollment,
                $next['stage'] ?? 'Pelunasan',
                (float) $data['amount_paid'],
                $data['payment_method'],
                $data['payment_date'],
                $proofPath,
            ));
        } catch (ValidationException $e) {
            // service menolak (mis. melebihi sisa tagihan) — jangan tinggalkan file yatim
            if ($proofPath) {
                Storage::disk('public')->delete($proofPath);
            }
            throw $e;
        }

        return redirect()
            ->route('admin.pembayaran', $request->only(['search', 'type', 'payment_status', 'view', 'from', 'to', 'page']))
            ->with('success', 'Pembayaran berhasil dicatat.');
    }

    /* ============================================================
       PEMBAYARAN LANJUTAN (halaman penuh, sama seperti alur Siswa)
       step 1: pembayaran & bukti, step 2: invoice & formulir terbaru
    ============================================================ */
    public function settleForm(ClassEnrollment $enrollment)
    {
        abort_if($enrollment->status === 'Cancelled', 404);

        $enrollment->loadMissing([
            'student.currentLevel',
            'programPackage.program',
            'privatePackage',
            'class.programPackage',
        ]);

        if ($this->payments->totalBillFor($enrollment) === null || $this->payments->isFullyPaid($enrollment)) {
            return redirect()->route('admin.pembayaran')
                ->with('success', 'Tagihan enrollment ini sudah lunas.');
        }

        $package = $enrollment->programPackage
            ?? $enrollment->class?->programPackage
            ?? $enrollment->privatePackage;

        $total     = (float) $this->payments->totalBillFor($enrollment);
        $paid      = (float) $this->payments->totalPaid($enrollment);
        $remaining = (float) $this->payments->remainingBill($enrollment);

        return view('admin.calon-siswa.convert', [
            'step'           => 2,
            'personName'     => $enrollment->student?->name,
            'personLabel'    => 'Siswa',
            'eyebrow'        => 'Pelunasan:',
            'subtitle'       => 'Catat pembayaran lanjutan untuk tagihan program ini.',
            'formAction'     => route('admin.pembayaran.settle.store', $enrollment),
            'backUrl'        => route('admin.pembayaran'),
            'cancelUrl'      => route('admin.pembayaran'),
            'package'        => $package,
            'isPrivate'      => (bool) $enrollment->private_package_id,
            'totalBill'      => $remaining,
            'canInstallment' => $this->payments->enrollmentAllowsInstallment($enrollment),
            'settlement'     => ['total' => $total, 'paid' => $paid, 'remaining' => $remaining],
            'nextPayment'    => $this->payments->nextPayment($enrollment),
            'stepLabels'     => [1 => 'Pembayaran & Bukti', 2 => 'Invoice & Formulir'],
            'stepDisplay'    => 1,
        ]);
    }

    public function settleStore(Request $request, ClassEnrollment $enrollment)
    {
        abort_if($enrollment->status === 'Cancelled', 404);

        $enrollment->loadMissing(['student', 'programPackage', 'privatePackage']);

        if ($this->payments->totalBillFor($enrollment) === null || $this->payments->isFullyPaid($enrollment)) {
            return redirect()->route('admin.pembayaran')->with('success', 'Tagihan enrollment ini sudah lunas.');
        }

        $remaining = (float) $this->payments->remainingBill($enrollment);

        // Tahap dan nominal ditentukan PaymentInstallmentService::nextPayment; service menolak nominal yang tidak sesuai.
        $data = $request->validate([
            'amount_paid'    => ['required', 'numeric', 'min:1', 'max:' . $remaining],
            'payment_method' => ['required', Rule::in(self::METHODS)],
            'payment_date'   => ['required', 'date', 'before_or_equal:today'],
            'proof'          => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:4096'],
        ], [
            'amount_paid.max' => 'Nominal melebihi sisa tagihan (Rp ' . number_format($remaining, 0, ',', '.') . ').',
        ]);

        $amount = (float) $data['amount_paid'];
        $stage  = $this->payments->nextPayment($enrollment)['stage'] ?? 'Pelunasan';

        $proofPath = $request->file('proof')->store('payment-proofs', 'public');

        try {
            DB::transaction(fn () => $this->payments->recordPayment(
                $enrollment,
                $stage,
                $amount,
                $data['payment_method'],
                $data['payment_date'],
                $proofPath,
            ));
        } catch (ValidationException $e) {
            Storage::disk('public')->delete($proofPath); // jangan tinggalkan file yatim
            throw $e;
        }

        $after = max($remaining - $amount, 0);

        // Halaman akhir (invoice + formulir pendaftaran terbaru) dipakai bersama dengan alur Siswa
        return redirect()
            ->route('admin.siswa.continue.done', [
                $enrollment->student_id,
                $enrollment,
                'jenis' => 'pelunasan',
                'dari'  => 'pembayaran',
            ])
            ->with('success', $after <= 0
                ? 'Pembayaran ' . $enrollment->student?->name . ' sudah lunas.'
                : 'Pembayaran dicatat. Sisa tagihan Rp ' . number_format($after, 0, ',', '.') . '.');
    }

    /* ============================================================
       BAYAR GABUNGAN: dua program sepaket dibayar dengan satu nominal dan satu bukti
    ============================================================ */

    /** Pendaftaran lain milik siswa yang sama, satu kelompok gabungan, dan masih punya sisa. Null kalau bukan tepat satu. */
    private function bundlePartner(ClassEnrollment $enrollment): ?ClassEnrollment
    {
        if (! $enrollment->program_package_id || $enrollment->private_package_id) {
            return null;
        }

        if (blank(ProgramPackage::find($enrollment->program_package_id)?->gabungan_kelompok)) {
            return null;
        }

        $partners = ClassEnrollment::query()
            ->where('student_id', $enrollment->student_id)
            ->where('id', '!=', $enrollment->id)
            ->whereIn('program_package_id', app(PaketGabunganService::class)->idSetara($enrollment->program_package_id))
            ->whereIn('status', ['Active', 'Waiting Class'])
            ->get()
            ->filter(fn ($e) => $this->payments->totalBillFor($e) !== null && ! $this->payments->isFullyPaid($e));

        return $partners->count() === 1 ? $partners->first() : null;
    }

    /** Pasangan satu kelompok gabungan untuk tampilan riwayat dan transaksi (tidak peduli sudah lunas atau belum). */
    private function bundleMate(ClassEnrollment $enrollment): ?ClassEnrollment
    {
        if (! $enrollment->program_package_id || $enrollment->private_package_id) {
            return null;
        }

        if (blank(ProgramPackage::find($enrollment->program_package_id)?->gabungan_kelompok)) {
            return null;
        }

        $mates = ClassEnrollment::query()
            ->where('student_id', $enrollment->student_id)
            ->where('id', '!=', $enrollment->id)
            ->whereIn('program_package_id', app(PaketGabunganService::class)->idSetara($enrollment->program_package_id))
            ->whereIn('status', ['Active', 'Waiting Class'])
            ->whereDate('enrollment_date', $enrollment->enrollment_date)
            ->get();

        return $mates->count() === 1 ? $mates->first() : null;
    }

    /** Pembayaran berikutnya kedua program; null kalau salah satunya belum bisa dibayar gabungan (mis. belum ada DP). */
    private function bundleNext(ClassEnrollment $a, ClassEnrollment $b): ?array
    {
        $na = $this->payments->nextPayment($a);
        $nb = $this->payments->nextPayment($b);

        if (empty($na['exact']) || empty($nb['exact'])) {
            return null;
        }

        $sum = round((float) $na['amount'] + (float) $nb['amount'], 2);

        return [
            'stage'     => $na['stage'] === $nb['stage'] ? $na['stage'] : $na['stage'] . ' & ' . $nb['stage'],
            'exact'     => true,
            'amount'    => $sum,
            'min'       => $sum,
            'max'       => $sum,
            'remaining' => round((float) $this->payments->remainingBill($a) + (float) $this->payments->remainingBill($b), 2),
            'a'         => $na,
            'b'         => $nb,
        ];
    }

    public function settleBundleForm(ClassEnrollment $enrollment)
    {
        abort_if($enrollment->status === 'Cancelled', 404);

        $partner = $this->bundlePartner($enrollment);

        if (! $partner) {
            return redirect()->route('admin.pembayaran.settle', $enrollment);
        }

        $next = $this->bundleNext($enrollment, $partner);

        if (! $next) {
            return redirect()->route('admin.pembayaran')
                ->with('error', 'Bayar gabungan hanya untuk termin lanjutan. Salah satu program belum punya pembayaran pertama (DP), catat lewat baris masing-masing.');
        }

        $enrollment->loadMissing(['student.currentLevel', 'programPackage.program', 'class.programPackage']);
        $partner->loadMissing(['programPackage.program']);

        $total = (float) $this->payments->totalBillFor($enrollment) + (float) $this->payments->totalBillFor($partner);
        $paid  = (float) $this->payments->totalPaid($enrollment) + (float) $this->payments->totalPaid($partner);

        return view('admin.calon-siswa.convert', [
            'step'           => 2,
            'personName'     => $enrollment->student?->name,
            'personLabel'    => 'Siswa',
            'eyebrow'        => 'Pembayaran Gabungan:',
            'subtitle'       => 'Satu pembayaran untuk dua program (' . $next['stage'] . ').',
            'formAction'     => route('admin.pembayaran.settle.bundle.store', $enrollment),
            'backUrl'        => route('admin.pembayaran'),
            'cancelUrl'      => route('admin.pembayaran'),
            'package'        => $enrollment->programPackage,
            'secondPackage'  => $partner->programPackage,
            'isPrivate'      => false,
            'totalBill'      => $next['remaining'],
            'canInstallment' => true,
            'settlement'     => ['total' => $total, 'paid' => $paid, 'remaining' => $next['remaining']],
            'nextPayment'    => $next,
            'stepLabels'     => [1 => 'Pembayaran & Bukti', 2 => 'Invoice & Formulir'],
            'stepDisplay'    => 1,
        ]);
    }

    public function settleBundleStore(Request $request, ClassEnrollment $enrollment)
    {
        abort_if($enrollment->status === 'Cancelled', 404);

        $partner = $this->bundlePartner($enrollment) ?? abort(422, 'Program pasangan tidak ditemukan.');
        $next    = $this->bundleNext($enrollment, $partner)
            ?? throw ValidationException::withMessages(['amount_paid' => 'Salah satu program belum bisa dibayar gabungan.']);

        $data = $request->validate([
            'amount_paid'    => ['required', 'numeric', 'min:1'],
            'payment_method' => ['required', Rule::in(self::METHODS)],
            'payment_date'   => ['required', 'date', 'before_or_equal:today'],
            'proof'          => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:4096'],
        ]);

        if (abs((float) $data['amount_paid'] - $next['amount']) > 0.01) {
            throw ValidationException::withMessages([
                'amount_paid' => 'Nominal harus Rp ' . number_format($next['amount'], 0, ',', '.') . ' (' . $next['stage'] . ' kedua program).',
            ]);
        }

        $proofPath = $request->file('proof')->store('payment-proofs', 'public');

        try {
            DB::transaction(function () use ($enrollment, $partner, $next, $data, $proofPath) {
                foreach ([[$enrollment, $next['a']], [$partner, $next['b']]] as [$e, $n]) {
                    $this->payments->recordPayment(
                        $e, $n['stage'], (float) $n['amount'],
                        $data['payment_method'], $data['payment_date'], $proofPath
                    );
                }
            });
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($proofPath);
            throw $e;
        }

        return redirect()
            ->route('admin.siswa.continue.done', [
                $enrollment->student_id,
                $enrollment,
                'jenis' => 'pelunasan',
                'dari'  => 'pembayaran',
            ])
            ->with('success', 'Pembayaran gabungan ' . $enrollment->student?->name . ' dicatat untuk dua program.');
    }

    /* ============================================================
       Filter & rentang tanggal
    ============================================================ */

    /**
     * Enrollment aktif + filter cari & jenis, dan salah satu dari:
     *  (a) daftar di rentang, (b) ada pembayaran di rentang, (c) masih punya sisa tagihan.
     */
    private function scopedEnrollments(Request $request, ?Carbon $from, ?Carbon $to)
    {
        $query = ClassEnrollment::query()->where('status', '!=', 'Cancelled');

        $this->applyEnrollmentFilters($query, $request);

        return $query->where(function ($w) use ($from, $to) {
            $w->where(function ($q) use ($from, $to) {
                $q->when($from, fn ($x) => $x->whereDate('class_enrollments.enrollment_date', '>=', $from->toDateString()))
                  ->when($to, fn ($x) => $x->whereDate('class_enrollments.enrollment_date', '<=', $to->toDateString()));
            })
            ->orWhereHas('payments', function ($p) use ($from, $to) {
                $p->when($from, fn ($x) => $x->whereDate('payment_date', '>=', $from->toDateString()))
                  ->when($to, fn ($x) => $x->whereDate('payment_date', '<=', $to->toDateString()));
            })
            ->orWhereRaw(self::BILL_SQL . ' - ' . self::PAID_SQL . ' > 0');
        });
    }

    /** Filter cari nama siswa + jenis paket (reguler / kategori tertentu / private). */
    private function applyEnrollmentFilters($query, Request $request): void
    {
        [$type, $categoryId] = $this->parseType($request);

        $query
            ->when($request->filled('search'), fn ($q) => $q->whereHas(
                'student',
                fn ($s) => $s->where('name', 'like', '%' . $request->search . '%')
            ))
            ->when($type === 'reguler', fn ($q) => $q->whereNotNull('program_package_id'))
            ->when($type === 'private', fn ($q) => $q->whereNotNull('private_package_id'))
            ->when($categoryId, fn ($q) => $q
                ->whereNotNull('program_package_id')
                ->whereRaw(self::CATEGORY_SQL . ' = ?', [$categoryId]));
    }

    /**
     * Nilai ?type= : '' | reguler | kategori:ID | private | kelas_pengganti | home_visit
     *
     * @return array{0: string, 1: ?int}  [jenis, id kategori]
     */
    private function parseType(Request $request): array
    {
        $t = (string) $request->input('type', '');

        if (str_starts_with($t, 'kategori:')) {
            $id = (int) substr($t, strlen('kategori:'));

            return ['reguler', $id > 0 ? $id : null];
        }

        return [$t, null];
    }

    /**
     * Satu baris per pembayaran (semua jenis: Package, Replacement, Home Visit),
     * ikut filter cari, jenis, dan rentang tanggal bayar.
     */
    private function transactionsQuery(Request $request, ?Carbon $from, ?Carbon $to)
    {
        [$type, $categoryId] = $this->parseType($request);

        return Payment::query()
            ->with(['enrollment.student:id,name', 'enrollment.programPackage', 'enrollment.privatePackage'])
            ->whereHas('enrollment', function ($q) use ($request) {
                $q->where('status', '!=', 'Cancelled');
                $this->applyEnrollmentFilters($q, $request);
            })
            ->when(
                isset(self::EXTRA_TYPES[$type]),
                fn ($q) => $q->where('payment_type', self::EXTRA_TYPES[$type])
            )
            ->when(
                in_array($type, ['reguler', 'private'], true) || $categoryId !== null,
                fn ($q) => $q->where('payment_type', Payment::TYPE_PACKAGE)
            )
            ->when($from, fn ($q) => $q->whereDate('payment_date', '>=', $from->toDateString()))
            ->when($to, fn ($q) => $q->whereDate('payment_date', '<=', $to->toDateString()))
            ->orderByDesc('payment_date')
            ->orderByDesc('id');
    }

    /**
     * Rentang tanggal untuk tabel dan kartu statistik.
     *  1. Tidak ada filter tanggal  -> bulan ini (tanggal 1 sampai akhir bulan)
     *  2. Ada filter (?from=&to=)   -> sesuai filter
     * Tidak ada mode "semua waktu".
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resolveRange(Request $request): array
    {
        $from = $this->parseDate($request->input('from'));
        $to   = $this->parseDate($request->input('to'));

        if (! $from && ! $to) {
            return [now()->startOfMonth(), now()->endOfMonth()];
        }

        // kalau hanya satu tanggal terisi, anggap rentang satu hari
        $from ??= $to->copy();
        $to   ??= $from->copy();

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return [$from->startOfDay(), $to->endOfDay()];
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Label kartu mengikuti rentang yang dipilih:
     * satu hari -> "Hari", satu minggu penuh -> "Minggu", satu bulan penuh -> "Bulan", selain itu "Periode".
     *
     * @return array{key: ?string, current: bool, label: string, note: string}
     */
    private function describePeriod(?Carbon $from, ?Carbon $to): array
    {
        $fmt = fn (Carbon $d) => $d->copy()->locale('id')->translatedFormat('j M Y');

        if (! $from || ! $to) {
            return [
                'key'     => 'periode',
                'current' => false,
                'label'   => 'Periode Terpilih',
                'note'    => $from ? 'Sejak ' . $fmt($from) : 'Sampai ' . $fmt($to),
            ];
        }

        $now = now();
        $f = $from->toDateString();
        $t = $to->toDateString();

        if ($f === $t) {
            $key = 'hari';
            $current = $f === $now->toDateString();
            $note = $fmt($from);
        } elseif ($f === $from->copy()->startOfWeek()->toDateString() && $t === $from->copy()->endOfWeek()->toDateString()) {
            $key = 'minggu';
            $current = $f === $now->copy()->startOfWeek()->toDateString();
            $note = $fmt($from) . ' – ' . $fmt($to);
        } elseif ($f === $from->copy()->startOfMonth()->toDateString() && $t === $from->copy()->endOfMonth()->toDateString()) {
            $key = 'bulan';
            $current = $f === $now->copy()->startOfMonth()->toDateString();
            $note = $from->copy()->locale('id')->translatedFormat('F Y');
        } else {
            $key = 'periode';
            $current = false;
            $note = $fmt($from) . ' – ' . $fmt($to);
        }

        $names = ['hari' => 'Hari', 'minggu' => 'Minggu', 'bulan' => 'Bulan', 'periode' => 'Periode'];

        $label = match (true) {
            $key === 'periode' => 'Periode Terpilih',
            $current           => $names[$key] . ' Ini',
            default            => $names[$key] . ' Terpilih',
        };

        return ['key' => $key, 'current' => $current, 'label' => $label, 'note' => $note];
    }
}