<?php

namespace App\Http\Controllers\Admin\Career;

use App\Http\Controllers\Controller;
use App\Models\Data;
use App\Models\Grade;
use App\Models\GradeHistory;
use App\Services\Staff\StaffDocumentService;
use App\Support\TableSort;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GradeHistoryController extends Controller
{
    /** Kode kategori dokumen untuk SK pangkat (tabel staff_document_categories). */
    private const SK_CATEGORY = 'sk_pangkat';

    /** Status kepegawaian (slug) yang ditampilkan di daftar kepangkatan. */
    private const INCLUDED_EMPLOYMENT_SLUGS = ['pns'];

    private const PER_PAGE = 10;

    public function index(Request $request)
    {
        $search        = is_string($request->search) ? trim($request->search) : '';
        $filterGradeId = $request->filter_grade_id;
        $filterYear    = $request->filter_year;

        $sorter = TableSort::make($request, [
            'name'           => null,
            'grade'          => null,
            'effective_date' => null,
        ], default: 'name', defaultDirection: 'asc');

        $allItems = $this->buildGradeRows();

        $filteredItems = $allItems->filter(function (GradeHistory $h) use ($search, $filterGradeId, $filterYear) {
            if ($search !== '') {
                $nameMatch = mb_stripos((string) ($h->staff?->name ?? ''), $search) !== false;
                $gradeNameMatch = mb_stripos((string) ($h->grade?->grade_name ?? ''), $search) !== false;
                $gradeCodeMatch = mb_stripos((string) ($h->grade?->grade_code ?? ''), $search) !== false;

                if (! $nameMatch && ! $gradeNameMatch && ! $gradeCodeMatch) {
                    return false;
                }
            }

            if ($filterGradeId && (string) $h->grade_id !== (string) $filterGradeId) {
                return false;
            }

            if ($filterYear) {
                $itemYear = $h->effective_date
                    ? (string) Carbon::parse($h->effective_date)->year
                    : null;

                if ($itemYear !== (string) $filterYear) {
                    return false;
                }
            }

            return true;
        })->values();

        $dir = $sorter->direction() === 'desc' ? -1 : 1;
        $sortKey = $sorter->key();

        $sortedItems = $filteredItems->sort(function (GradeHistory $a, GradeHistory $b) use ($sortKey, $dir) {
            if ($sortKey === 'grade') {
                $valA = $a->grade?->grade_code;
                $valB = $b->grade?->grade_code;
                if ($valA === $valB) {
                    return strcmp(mb_strtolower((string) $a->staff?->name), mb_strtolower((string) $b->staff?->name));
                }
                if ($valA === null) return 1;
                if ($valB === null) return -1;
                return strcmp((string) $valA, (string) $valB) * $dir;
            }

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

            return strcmp(mb_strtolower((string) $a->staff?->name), mb_strtolower((string) $b->staff?->name)) * $dir;
        })->values();

        $histories = $this->paginateCollection($sortedItems, $request);

        $grades = Grade::orderBy('grade_code')->get();

        $yearOptions = [];
        $currentYear = date('Y');
        for ($i = 0; $i < 5; $i++) {
            $yearOptions[] = $currentYear - $i;
        }

        if ($request->header('HX-Request')) {
            return view('pages.admin.career.grades.partials._table', compact('histories') + $sorter->viewData());
        }

        return view(
            'pages.admin.career.grades.index',
            compact('histories', 'search', 'grades', 'filterGradeId', 'yearOptions', 'filterYear') + $sorter->viewData()
        );
    }

    public function show(Request $request, $id)
    {
        $staff = Data::completed()->active()->with(['vault', 'employmentStatus'])->findOrFail($id);

        $histories = GradeHistory::with(['grade', 'documents.category'])
            ->where('staff_id', $id)
            ->orderBy('effective_date', 'desc')
            ->paginate(self::PER_PAGE);

        if ($request->header('HX-Request')) {
            return view('pages.admin.career.grades.show.partials._table', compact('staff', 'histories'));
        }

        return view('pages.admin.career.grades.show.index', compact('staff', 'histories'));
    }

    public function create($id)
    {
        $staff = Data::completed()->active()->findOrFail($id);
        $grades = Grade::orderBy('grade_code')->get();

        return view('pages.admin.career.grades.show.partials._modal-form', compact('staff', 'grades'));
    }

    public function store(Request $request, $id)
    {
        $staff = Data::completed()->active()->findOrFail($id);

        try {
            $validated = $this->validated($request, $staff);

            DB::transaction(function () use ($request, $staff, $validated) {
                $history = GradeHistory::create(
                    Arr::except($validated, ['file', 'verification_status']) + [
                        'staff_id'   => $staff->id,
                        'created_by' => Auth::id(),
                    ]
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
                        'text'  => 'Data kepangkatan berhasil ditambahkan.',
                    ],
                ]));
        }

        return redirect()->route('admin.personnel.promotions.show', $id);
    }

    public function edit($staff_id, $history_id)
    {
        $staff = Data::completed()->active()->findOrFail($staff_id);
        $history = GradeHistory::where('staff_id', $staff_id)->findOrFail($history_id);
        $grades = Grade::orderBy('grade_code')->get();

        return view('pages.admin.career.grades.show.partials._modal-form', compact('staff', 'history', 'grades'));
    }

    public function update(Request $request, $staff_id, $history_id)
    {
        $staff = Data::completed()->active()->findOrFail($staff_id);
        $history = GradeHistory::where('staff_id', $staff_id)->findOrFail($history_id);

        try {
            $validated = $this->validated($request, $staff, $history_id);

            DB::transaction(function () use ($request, $history, $validated) {
                $history->update(
                    Arr::except($validated, ['file', 'verification_status']) + ['updated_by' => Auth::id()]
                );

                $history->load('grade');
                $status = $validated['verification_status'] ?? null;
                $documentName = $this->resolveDocumentName($history);

                $this->skDocuments($history)->update(array_merge(
                    $documentName ? ['document_name' => $documentName] : [],
                    [
                        'document_number' => $history->decree_number,
                        'document_date'   => $history->decree_date,
                        'updated_by'      => Auth::id(),
                    ],
                    filled($status) ? ['verification_status' => $status] : []
                ));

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
                        'text'  => 'Data kepangkatan berhasil diperbarui.',
                    ],
                ]));
        }

        return redirect()->route('admin.personnel.promotions.show', $staff_id);
    }

    public function destroy(Request $request, $staff_id, $history_id)
    {
        Data::completed()->active()->findOrFail($staff_id);

        try {
            $history = GradeHistory::where('staff_id', $staff_id)->findOrFail($history_id);
            $history->delete();
        } catch (\Throwable $e) {
            report($e);

            if ($request->header('HX-Request')) {
                return response($this->show($request, $staff_id)->render())
                    ->header('HX-Trigger', json_encode([
                        'showAlert' => [
                            'icon'  => 'error',
                            'title' => 'Gagal!',
                            'text'  => 'Riwayat kepangkatan gagal dihapus. Silakan coba lagi.',
                        ],
                    ]));
            }

            return redirect()->route('admin.personnel.promotions.show', $staff_id)
                ->with('error', 'Riwayat kepangkatan gagal dihapus.');
        }

        if ($request->header('HX-Request')) {
            return response($this->show($request, $staff_id)->render())
                ->header('HX-Trigger', json_encode([
                    'showAlert' => [
                        'icon'  => 'success',
                        'title' => 'Berhasil!',
                        'text'  => 'Riwayat kepangkatan berhasil dihapus.',
                    ],
                ]));
        }

        return redirect()->route('admin.personnel.promotions.show', $staff_id);
    }

    /**
     * Ambil seluruh PNS aktif yang lengkap (baik yang sudah punya riwayat kepangkatan maupun belum),
     * lalu tempelkan riwayat pangkat terbaru (atau instance kosong jika belum ada).
     */
    private function buildGradeRows(): Collection
    {
        $staffList = Data::completed()
            ->active()
            ->whereHas('employmentStatus', fn($q) => $q->whereIn('slug', self::INCLUDED_EMPLOYMENT_SLUGS))
            ->with([
                'vault',
                'gradeHistories' => fn($q) => $q->with(['grade', 'documents.category'])
                    ->orderByDesc('effective_date')
                    ->orderByDesc('id'),
            ])
            ->get();

        if ($staffList->isEmpty()) {
            return collect();
        }

        return $staffList->map(function (Data $staff) {
            /** @var GradeHistory|null $latest */
            $latest = $staff->gradeHistories->first();

            if ($latest !== null) {
                $latest->setRelation('staff', $staff);

                return $latest;
            }

            $placeholder = new GradeHistory([
                'staff_id' => $staff->id,
            ]);
            $placeholder->setRelation('staff', $staff);
            $placeholder->setRelation('grade', null);
            $placeholder->setRelation('documents', collect());

            return $placeholder;
        })->values();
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

    private function validated(Request $request, Data $staff, ?string $ignoreId = null): array
    {
        $unique = Rule::unique('staff_grade_histories')
            ->where(fn($query) => $query->where('staff_id', $staff->id));

        if ($ignoreId) {
            $unique->ignore($ignoreId);
        }

        return $request->validate([
            'grade_id'             => 'required|exists:staff_grades,id',
            'effective_date'       => ['required', 'date', $unique],
            'decree_number'        => ['nullable', 'string', 'max:255', 'required_with:file'],
            'decree_date'          => 'nullable|date',
            'service_period_years' => 'nullable|integer|min:0',
            'service_period_months' => 'nullable|integer|min:0|max:11',
            'approval_reference'   => 'nullable|string|max:255',
            'approval_date'        => 'nullable|date',
            'position_at_time'     => 'nullable|string|max:255',
            'verification_status'  => 'nullable|in:draft,verified,rejected',
            'file'                 => ['nullable', 'file', 'mimes:pdf', 'max:' . StaffDocumentService::MAX_SIZE_KB],
        ], [
            'grade_id.required'              => 'Golongan wajib dipilih.',
            'grade_id.exists'                => 'Golongan yang dipilih tidak valid.',
            'effective_date.required'        => 'TMT Pangkat wajib diisi.',
            'effective_date.date'            => 'Format TMT Pangkat tidak valid.',
            'effective_date.unique'          => 'Riwayat kepangkatan pada TMT (Tanggal) tersebut sudah ada untuk pegawai ini.',
            'decree_number.required_with'    => 'Nomor SK wajib diisi jika mengunggah berkas SK.',
            'verification_status.in'         => 'Status dokumen tidak valid.',
            'file.mimes'                     => 'Berkas SK harus berformat PDF.',
            'file.max'                       => 'Ukuran berkas SK maksimal 1 MB.',
            'file.uploaded'                  => 'Berkas SK gagal diunggah. Pastikan ukurannya maksimal 1 MB.',
        ]);
    }

    private function skDocuments(GradeHistory $history)
    {
        return $history->documents()
            ->whereHas('category', fn($c) => $c->where('code', self::SK_CATEGORY));
    }

    private function resolveDocumentName(GradeHistory $history): ?string
    {
        $gradeCode = $history->grade?->grade_code;
        return filled($gradeCode) ? 'Pangkat ' . $gradeCode : null;
    }

    private function storeSk(GradeHistory $history, Request $request, ?string $status = null): void
    {
        if (! $request->hasFile('file')) {
            return;
        }

        $this->skDocuments($history)->get()->each->delete();

        $history->load('grade');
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

    protected function respondWithModalErrors(Request $request, ValidationException $e, Data $staff, ?GradeHistory $history)
    {
        if ($request->header('HX-Request')) {
            $request->flash();

            $errorBag = new ViewErrorBag();
            $errorBag->put('default', $e->validator->errors());

            return response()
                ->view('pages.admin.career.grades.show.partials._modal-form', [
                    'staff'   => $staff,
                    'history' => $history,
                    'grades'  => Grade::orderBy('grade_code')->get(),
                    'errors'  => $errorBag,
                ], 200)
                ->header('HX-Retarget', '#modal-container')
                ->header('HX-Reswap', 'innerHTML');
        }

        throw $e;
    }
}
