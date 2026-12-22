<?php

namespace App\Http\Controllers\Admin\Career;

use App\Http\Controllers\Controller;
use App\Models\AsnPositionHistory;
use App\Models\Data;
use App\Models\PeriodicSalaryHistory;
use App\Services\PdfService;
use App\Services\Personnel\RetirementCalculator;
use App\Services\SchoolProfile;
use App\Services\Staff\StaffDocumentService;
use App\Support\TableSort;
use Carbon\Carbon;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class SalariesHistoryController extends Controller
{
    /** Kode kategori dokumen untuk SK berkala (tabel staff_document_categories). */
    private const SK_CATEGORY = 'sk_berkala';

    /** Status kepegawaian (slug) yang ditampilkan di daftar gaji berkala. */
    private const INCLUDED_EMPLOYMENT_SLUGS = ['pns'];

    private const PER_PAGE = 10;

    public function index(Request $request)
    {
        $input = function (string $key) use ($request): string {
            $value = $request->input($key, '');

            return is_string($value) ? trim($value) : '';
        };

        $search       = $input('search');
        $filterStatus = $input('filter_verification_status');
        $filterYear   = $input('filter_year');

        $filterStatus = in_array($filterStatus, ['verified', 'draft', 'rejected'], true) ? $filterStatus : '';
        $filterYear   = ctype_digit($filterYear) ? $filterYear : '';

        $sorter = TableSort::make($request, [
            'name'           => null,
            'effective_date' => null,
            'next_date'      => null,
        ], default: 'name', defaultDirection: 'asc');

        $allItems = $this->buildPeriodicRows();

        $filteredItems = $allItems->filter(function (PeriodicSalaryHistory $h) use ($search, $filterStatus, $filterYear) {
            if ($search !== '' && mb_stripos((string) ($h->staff?->name ?? ''), $search) === false) {
                return false;
            }

            if ($filterStatus === 'draft') {
                if (in_array($h->verification_status, ['verified', 'rejected'], true)) {
                    return false;
                }
            } elseif (in_array($filterStatus, ['verified', 'rejected'], true)) {
                if ($h->verification_status !== $filterStatus) {
                    return false;
                }
            }

            if ($filterYear !== '') {
                $nextYear = $h->effective_date
                    ? (string) Carbon::parse($h->effective_date)->addYears(2)->year
                    : null;

                if ($nextYear !== $filterYear) {
                    return false;
                }
            }

            return true;
        })->values();

        $dir = $sorter->direction() === 'desc' ? -1 : 1;
        $sortKey = $sorter->key();

        $sortedItems = $filteredItems->sort(function (PeriodicSalaryHistory $a, PeriodicSalaryHistory $b) use ($sortKey, $dir) {
            if ($sortKey === 'effective_date') {
                $valA = $a->effective_date;
                $valB = $b->effective_date;
                if ($valA === $valB) {
                    return strcmp(mb_strtolower((string) $a->staff?->name), mb_strtolower((string) $b->staff?->name));
                }
                if ($valA === null) return 1;
                if ($valB === null) return -1;
                return ($valA <=> $valB) * $dir;
            }

            if ($sortKey === 'next_date') {
                $valA = $a->tmt_berikut;
                $valB = $b->tmt_berikut;
                if ($valA === $valB) {
                    return strcmp(mb_strtolower((string) $a->staff?->name), mb_strtolower((string) $b->staff?->name));
                }
                if ($valA === null) return 1;
                if ($valB === null) return -1;
                return ($valA <=> $valB) * $dir;
            }

            return strcmp(mb_strtolower((string) $a->staff?->name), mb_strtolower((string) $b->staff?->name)) * $dir;
        })->values();

        $histories = $this->paginateCollection($sortedItems, $request);

        $filterVerificationStatus = $filterStatus;

        $yearOptions = $allItems
            ->map(fn($h) => $h->effective_date ? Carbon::parse($h->effective_date)->addYears(2)->year : null)
            ->filter()
            ->unique()
            ->sortDesc()
            ->values();

        if ($request->header('HX-Request')) {
            return view('pages.admin.career.salaries.partials._table', compact('histories') + $sorter->viewData());
        }

        return view(
            'pages.admin.career.salaries.index',
            compact('histories', 'search', 'filterVerificationStatus', 'filterYear', 'yearOptions') + $sorter->viewData()
        );
    }

    public function show(Request $request, $id)
    {
        $staff = Data::completed()->active()->with(['vault', 'employmentStatus', 'gradeHistories.grade.group'])->findOrFail($id);

        $histories = PeriodicSalaryHistory::with('documents.category')
            ->where('staff_id', $id)
            ->latest('effective_date')
            ->paginate(self::PER_PAGE);

        $histories->getCollection()->each->setRelation('staff', $staff);

        if ($request->header('HX-Request')) {
            return view('pages.admin.career.salaries.show.partials._table', compact('staff', 'histories'));
        }

        return view('pages.admin.career.salaries.show.index', compact('staff', 'histories'));
    }

    public function create($id)
    {
        $staff = Data::completed()->active()->findOrFail($id);

        return view('pages.admin.career.salaries.show.partials._modal-form', compact('staff'));
    }

    public function store(Request $request, $id)
    {
        $staff = Data::completed()->active()->findOrFail($id);

        try {
            $validated = $this->validated($request, $staff);

            DB::transaction(function () use ($request, $staff, $validated) {
                $history = $staff->periodicSalaries()->create(
                    Arr::except($validated, ['file', 'verification_status']) + ['created_by' => Auth::id()]
                );

                $this->storeSk($history, $request, $validated['verification_status'] ?? null);
            });
        } catch (ValidationException $e) {
            return $this->respondWithModalErrors($request, $e, $staff, null);
        }

        if ($request->header('HX-Request')) {
            return response($this->show($request, $id)->render())
                ->header('HX-Trigger', json_encode([
                    'close-modal' => true,
                    'showAlert' => [
                        'icon'  => 'success',
                        'title' => 'Berhasil!',
                        'text'  => 'Data gaji berkala berhasil ditambahkan.',
                    ],
                ]));
        }

        return redirect()->route('admin.personnel.periodic-salary.show', $id);
    }

    public function edit($staff_id, $history_id)
    {
        $staff = Data::completed()->active()->findOrFail($staff_id);
        $history = PeriodicSalaryHistory::where('staff_id', $staff_id)->findOrFail($history_id);

        return view('pages.admin.career.salaries.show.partials._modal-form', compact('staff', 'history'));
    }

    public function update(Request $request, $staff_id, $history_id)
    {
        $staff = Data::completed()->active()->findOrFail($staff_id);
        $history = PeriodicSalaryHistory::where('staff_id', $staff_id)->findOrFail($history_id);

        try {
            $validated = $this->validated($request, $staff, $history_id);

            DB::transaction(function () use ($request, $history, $validated) {
                $history->update(
                    Arr::except($validated, ['file', 'verification_status']) + ['updated_by' => Auth::id()]
                );

                $status = $validated['verification_status'] ?? null;

                $this->syncSkMeta($history, $status);
                $this->storeSk($history, $request, $status);
            });
        } catch (ValidationException $e) {
            return $this->respondWithModalErrors($request, $e, $staff, $history);
        }

        if ($request->header('HX-Request')) {
            return response($this->show($request, $staff_id)->render())
                ->header('HX-Trigger', json_encode([
                    'close-modal' => true,
                    'showAlert' => [
                        'icon'  => 'success',
                        'title' => 'Berhasil!',
                        'text'  => 'Data gaji berkala berhasil diperbarui.',
                    ],
                ]));
        }

        return redirect()->route('admin.personnel.periodic-salary.show', $staff_id);
    }

    public function destroy(Request $request, $staff_id, $history_id)
    {
        Data::completed()->active()->findOrFail($staff_id);

        try {
            $history = PeriodicSalaryHistory::where('staff_id', $staff_id)->findOrFail($history_id);
            $history->delete();
        } catch (\Throwable $e) {
            report($e);

            if ($request->header('HX-Request')) {
                return response($this->show($request, $staff_id)->render())
                    ->header('HX-Trigger', json_encode([
                        'showAlert' => [
                            'icon'  => 'error',
                            'title' => 'Gagal!',
                            'text'  => 'Riwayat gaji berkala gagal dihapus. Silakan coba lagi.',
                        ],
                    ]));
            }

            return redirect()->route('admin.personnel.periodic-salary.show', $staff_id)
                ->with('error', 'Riwayat gaji berkala gagal dihapus.');
        }

        if ($request->header('HX-Request')) {
            return response($this->show($request, $staff_id)->render())
                ->header('HX-Trigger', json_encode([
                    'showAlert' => [
                        'icon'  => 'success',
                        'title' => 'Berhasil!',
                        'text'  => 'Riwayat gaji berkala berhasil dihapus.',
                    ],
                ]));
        }

        return redirect()->route('admin.personnel.periodic-salary.show', $staff_id);
    }

    public function generatePdf(Request $request, PdfService $pdf)
    {
        $year = $request->input('year');
        $year = is_string($year) && preg_match('/^\d{4}$/', $year) ? $year : null;

        $items = $this->buildPeriodicRows();

        if ($year !== null) {
            $items = $items->filter(function (PeriodicSalaryHistory $h) use ($year) {
                return $h->effective_date
                    && (string) Carbon::parse($h->effective_date)->addYears(2)->year === $year;
            })->values();
        }

        $rows = $items->map(function (PeriodicSalaryHistory $h) {
            return [
                'name'        => $h->staff?->name ?? '-',
                'nip'         => $h->staff?->vault?->nip ?: '-',
                'tmt'         => $this->indonesianDate($h->effective_date),
                'masa_kerja'  => $h->masa_kerja,
                'tmt_berikut' => $this->indonesianDate($h->tmt_berikut),
                'raw_next'    => $h->tmt_berikut,
                'tahun_ke'    => $h->tahun_ke_berikut ?? '-',
            ];
        });

        $rows = $rows->sort(function ($a, $b) {
            if ($a['raw_next'] === $b['raw_next']) return 0;
            if ($a['raw_next'] === null) return 1;
            if ($b['raw_next'] === null) return -1;
            return $a['raw_next'] <=> $b['raw_next'];
        })->values();

        return $pdf->output(
            'pages.admin.pdf.periodic_salary',
            [
                'title'   => 'Daftar Kenaikan Gaji Berkala',
                'periode' => $year ?? 'Semua Tahun',
                'school'  => SchoolProfile::get()['name'],
                'rows'    => $rows,
            ],
            'kgb-periode-' . ($year ?? 'semua') . '-' . now()->format('Ymd') . '.pdf',
            $request->boolean('download'),
        );
    }

    /**
     * Ambil seluruh PNS aktif yang lengkap (baik yang sudah punya berkala maupun belum),
     * tempelkan riwayat berkala terbaru (atau instance kosong jika belum ada),
     * lalu saring yang melewati batas masa kerja golongan dan yang sudah mencapai batas usia pensiun.
     */
    private function buildPeriodicRows(): Collection
    {
        $staffList = Data::completed()
            ->active()
            ->whereHas('employmentStatus', fn($q) => $q->whereIn('slug', self::INCLUDED_EMPLOYMENT_SLUGS))
            ->with([
                'vault',
                'gradeHistories.grade.group',
                'periodicSalaries' => fn($q) => $q->with('documents.category')->orderByDesc('effective_date')->orderByDesc('id'),
            ])
            ->get();

        if ($staffList->isEmpty()) {
            return collect();
        }

        $rows = $staffList->map(function (Data $staff) {
            /** @var PeriodicSalaryHistory|null $latest */
            $latest = $staff->periodicSalaries->first();

            if ($latest !== null) {
                $latest->setRelation('staff', $staff);

                return $latest;
            }

            $placeholder = new PeriodicSalaryHistory([
                'staff_id' => $staff->id,
            ]);
            $placeholder->setRelation('staff', $staff);
            $placeholder->setRelation('documents', collect());

            return $placeholder;
        });

        // Saring yang sudah melewati batas masa kerja berkala golongannya
        $rows = $rows->filter(function (PeriodicSalaryHistory $h) {
            if (! $h->effective_date || ! $h->staff?->prior_service_period_effective_date) {
                return true;
            }

            $limit = $h->staff->maxPeriodicServiceYearsAt($h->effective_date);
            if ($limit === null) {
                return true;
            }

            $months = Carbon::parse($h->staff->prior_service_period_effective_date)
                ->diffInMonths(Carbon::parse($h->effective_date), false);

            return $months < ($limit - 1) * 12;
        })->values();

        return $this->excludeRetiredAtNextPeriodic($rows);
    }

    /**
     * Sembunyikan pegawai yang pada TMT berkala berikutnya (atau hari ini jika belum punya berkala)
     * sudah mencapai batas usia pensiun (58 / 60 tahun sesuai jabatan ASN aktif).
     * Pegawai yang tanggal lahirnya kosong / tidak valid tetap ditampilkan.
     */
    private function excludeRetiredAtNextPeriodic(Collection $histories): Collection
    {
        if ($histories->isEmpty()) {
            return $histories;
        }

        $staffIds = $histories->pluck('staff_id')->filter()->unique()->values();

        $activePositions = AsnPositionHistory::with('asnPosition')
            ->whereIn('staff_id', $staffIds)
            ->where('is_active', true)
            ->orderByDesc('effective_date')
            ->get()
            ->unique('staff_id')
            ->keyBy('staff_id');

        return $histories->filter(function (PeriodicSalaryHistory $history) use ($activePositions) {
            $nextDateRaw = $history->tmt_berikut;

            if (! $nextDateRaw && $history->effective_date) {
                $nextDateRaw = Carbon::parse($history->effective_date)->addYears(2)->format('Y-m-d');
            }

            $referenceDate = $nextDateRaw ? new DateTimeImmutable($nextDateRaw) : new DateTimeImmutable('today');

            $staff    = $history->staff;
            $position = $staff ? $activePositions->get($staff->id)?->asnPosition : null;
            $limitAge = ($position !== null && ($position->retirement_age ?? null) !== null)
                ? (int) $position->retirement_age
                : null;

            $dob  = $staff ? $this->readDob($staff) : null;
            $calc = RetirementCalculator::calculate($dob, $limitAge, $referenceDate);

            return $calc['state'] !== RetirementCalculator::STATE_REACHED;
        })->values();
    }

    private function readDob(Data $staff): ?string
    {
        try {
            return $staff->vault?->dob;
        } catch (Throwable) {
            return null;
        }
    }

    private function paginateCollection(Collection $items, Request $request): LengthAwarePaginator
    {
        $total    = $items->count();
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page     = min(max(1, LengthAwarePaginator::resolveCurrentPage()), $lastPage);

        return (new LengthAwarePaginator(
            $items->slice(($page - 1) * self::PER_PAGE, self::PER_PAGE)->values(),
            $total,
            self::PER_PAGE,
            $page,
            ['path' => $request->url()]
        ))->withQueryString();
    }

    private function indonesianDate($value): string
    {
        return filled($value)
            ? Carbon::parse($value)->locale('id')->translatedFormat('j F Y')
            : '-';
    }

    private function validated(Request $request, Data $staff, ?string $ignoreId = null): array
    {
        $unique = Rule::unique('staff_periodic_salary_histories')
            ->where(fn($query) => $query->where('staff_id', $staff->id));

        if ($ignoreId) {
            $unique->ignore($ignoreId);
        }

        return $request->validate([
            'effective_date' => ['required', 'date', $unique],
            'decree_number'  => ['nullable', 'string', 'max:255', 'required_with:file'],
            'decree_date'    => ['required', 'date'],
            'base_salary'    => 'nullable|numeric',
            'verification_status' => 'nullable|in:draft,verified,rejected',
            'file'           => ['nullable', 'file', 'mimes:pdf', 'max:' . StaffDocumentService::MAX_SIZE_KB],
        ], [
            'effective_date.required'     => 'TMT Berkala (Terhitung Mulai Tanggal) wajib diisi.',
            'effective_date.unique'       => 'Riwayat gaji berkala pada TMT (Tanggal) tersebut sudah ada untuk pegawai ini.',
            'decree_date.required'        => 'Tanggal SK wajib diisi.',
            'decree_number.required_with' => 'Nomor SK wajib diisi jika mengunggah berkas SK.',
            'verification_status.in'      => 'Status dokumen tidak valid.',
            'file.mimes'                  => 'Berkas SK harus berformat PDF.',
            'file.max'                    => 'Ukuran berkas SK maksimal 1 MB.',
            'file.uploaded'               => 'Berkas SK gagal diunggah. Pastikan ukurannya maksimal 1 MB.',
        ]);
    }

    private function skDocuments(PeriodicSalaryHistory $history)
    {
        return $history->documents()
            ->whereHas('category', fn($c) => $c->where('code', self::SK_CATEGORY));
    }

    private function resolveDocumentName(PeriodicSalaryHistory $history): ?string
    {
        if (filled($history->effective_date)) {
            $year = Carbon::parse($history->effective_date)->format('Y');
            return 'Berkala ' . $year;
        }
        return null;
    }

    private function syncSkMeta(PeriodicSalaryHistory $history, ?string $status = null): void
    {
        $documentName = $this->resolveDocumentName($history);

        $meta = array_filter([
            'document_name'       => $documentName,
            'document_number'     => $history->decree_number,
            'document_date'       => $history->decree_date,
            'verification_status' => $status,
        ], fn($value) => filled($value));

        if ($meta) {
            $this->skDocuments($history)->update($meta + ['updated_by' => Auth::id()]);
        }
    }

    private function storeSk(PeriodicSalaryHistory $history, Request $request, ?string $status = null): void
    {
        if (! $request->hasFile('file')) {
            return;
        }

        $this->skDocuments($history)->get()->each->delete();

        $documentName = $this->resolveDocumentName($history);

        $history->attachDocument(
            $request->file('file'),
            self::SK_CATEGORY,
            array_merge(
                $documentName ? ['document_name' => $documentName] : [],
                array_filter(['verification_status' => $status], fn($value) => filled($value))
            )
        );
    }

    protected function respondWithModalErrors(Request $request, ValidationException $e, Data $staff, ?PeriodicSalaryHistory $history)
    {
        if ($request->header('HX-Request')) {
            $request->flash();

            $errorBag = new ViewErrorBag();
            $errorBag->put('default', $e->validator->errors());

            return response()
                ->view('pages.admin.career.salaries.show.partials._modal-form', [
                    'staff'   => $staff,
                    'history' => $history,
                    'errors'  => $errorBag,
                ], 200)
                ->header('HX-Retarget', '#modal-container')
                ->header('HX-Reswap', 'innerHTML');
        }

        throw $e;
    }
}
