<?php

namespace App\Http\Controllers\Admin\Administration;

use App\Enums\Staff\FamilyRelation as FamilyRelationEnum;
use App\Enums\Staff\Gender;
use App\Enums\Staff\Profession;
use App\Http\Controllers\Controller;
use App\Models\Data as Staff;
use App\Models\Data;
use App\Models\DataVault;
use App\Models\FamilyMember;
use App\Models\FamilyRelation;
use App\Services\Staff\StaffDocumentService;
use App\Support\NameFormatter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FamilyController extends Controller
{
    private const AKTA_CATEGORY = [
        'husband' => 'akta_nikah',
        'wife'    => 'akta_nikah',
        'child'   => 'akta_kelahiran_anak',
    ];

    public function index(Request $request)
    {
        $search = $request->search;
        $spouseRelations = ['husband', 'wife'];

        $query = Staff::completed()
            ->active()
            ->with(['familyRelations' => function ($qRelation) use ($spouseRelations) {
                $qRelation->whereIn('relationship', $spouseRelations)->with('familyMember');
            }])
            ->when($search, function ($q) use ($search, $spouseRelations) {
                $q->where(function ($w) use ($search, $spouseRelations) {
                    $w->where('name', 'like', "%{$search}%")
                        ->orWhereHas('familyRelations', function ($qRelation) use ($search, $spouseRelations) {
                            $qRelation->whereIn('relationship', $spouseRelations)
                                ->whereHas('familyMember', function ($qMember) use ($search) {
                                    $qMember->where('name', 'like', "%{$search}%");
                                });
                        });
                });
            })
            ->orderBy('name', 'asc');

        $staffs = $query->paginate(10)->withQueryString();

        if ($request->header('HX-Request')) {
            return view('pages.admin.administration.family.partials._table', compact('staffs'));
        }

        return view('pages.admin.administration.family.index', compact('staffs', 'search'));
    }

    public function show(Request $request, $id)
    {
        $staff = Data::completed()->active()->with(['vault', 'employmentStatus'])->findOrFail($id);

        $families = $staff->familyRelations()
            ->select('staff_family_relations.*')
            ->join('staff_family_members', 'staff_family_relations.family_member_id', '=', 'staff_family_members.id')
            ->with([
                'familyMember' => function ($q) {
                    $q->withCount('relations')->with(['educationLevel', 'linkedStaff']);
                },
                'documents.category',
            ])
            ->orderBy('staff_family_members.name', 'asc')
            ->paginate(10);

        if ($request->header('HX-Request')) {
            return view('pages.admin.administration.family.show.partials._table', compact('staff', 'families'));
        }

        return view('pages.admin.administration.family.show.index', compact('staff', 'families'));
    }

    public function create(Request $request, $id)
    {
        $staff = Data::completed()->active()->findOrFail($id);

        [$prefill, $linkToFamilyMemberId] = $this->resolvePrefillFromRequest($request);

        $view = $request->boolean('refresh')
            ? 'pages.admin.administration.family.show.partials._modal-form-content'
            : 'pages.admin.administration.family.show.partials._modal-form';

        return view($view, [
            'staff'                => $staff,
            'prefill'              => $prefill,
            'linkToFamilyMemberId' => $linkToFamilyMemberId,
        ]);
    }

    public function checkNik(Request $request, $id)
    {
        $staff = Data::completed()->active()->findOrFail($id);
        $nik = trim((string) $request->input('nik'));
        $ignoreRelationId = $request->input('ignore_relation_id');

        $relation = $ignoreRelationId
            ? $staff->familyRelations()->find($ignoreRelationId)
            : null;

        if (strlen($nik) < 6) {
            return response('');
        }

        $existing = FamilyMember::whereNik($nik)
            ->with(['relations' => function ($q) {
                $q->with('staff');
            }])
            ->first();

        $matchedVault = DataVault::whereNik($nik)->with(['staff.highestEducation'])->first();
        $matchedStaff = $matchedVault?->staff;

        if (!$existing && !$matchedStaff) {
            return response('');
        }

        $alreadyLinkedToThisStaff = $existing
            ? $existing->relations
            ->where('id', '!=', $ignoreRelationId)
            ->contains(fn(FamilyRelation $relation) => $relation->staff_id === $staff->id)
            : false;

        return view('pages.admin.administration.family.show.partials._nik-check-result', [
            'staff'                    => $staff,
            'relation'                 => $relation,
            'existing'                 => $existing,
            'matchedStaff'             => $matchedStaff,
            'matchedVault'             => $matchedVault,
            'alreadyLinkedToThisStaff' => $alreadyLinkedToThisStaff,
        ]);
    }

    public function store(Request $request, $id)
    {
        $staff = Data::completed()->active()->findOrFail($id);

        try {
            $this->normalizeInput($request);
            $validated = $request->validate($this->rules(withLink: true), $this->messages());

            $relation = DB::transaction(function () use ($request, $staff, $validated) {
                $familyMember = $this->resolveFamilyMember($staff, $validated);

                if ($familyMember === null) {
                    return null;
                }

                $validated['name'] = $familyMember->name;

                $relation = $staff->familyRelations()->create([
                    'family_member_id'         => $familyMember->id,
                    'relationship'             => $validated['relationship'],
                    'family_relation_code'     => FamilyRelationEnum::from($validated['relationship'])->dapodikCode(),
                    'marriage_date_encrypted'  => $validated['marriage_date_encrypted'] ?? null,
                    'created_by'               => Auth::id(),
                ]);

                $this->storeAkta($relation, $request, $validated);

                return $relation;
            });
        } catch (ValidationException $e) {
            return $this->respondWithValidationError($request, $e);
        }

        if ($relation === null) {
            return $this->respondWithError($request, $id, 'NIK ini sudah terdaftar sebagai anggota keluarga staff ini juga.');
        }

        if ($request->header('HX-Request')) {
            return response($this->show($request, $id)->render())
                ->header('HX-Trigger', json_encode([
                    'close-modal' => true,
                    'showAlert' => [
                        'icon'  => 'success',
                        'title' => 'Berhasil!',
                        'text'  => 'Data anggota keluarga berhasil ditambahkan.',
                    ],
                ]));
        }

        return redirect()->route('admin.personnel.family.show', $id);
    }

    public function edit(Request $request, $staff_id, $family_id)
    {
        $staff = Data::completed()->active()->findOrFail($staff_id);
        $relation = $staff->familyRelations()->with('familyMember')->findOrFail($family_id);

        [$prefill, $linkToFamilyMemberId] = $this->resolvePrefillFromRequest($request);

        $view = $request->boolean('refresh')
            ? 'pages.admin.administration.family.show.partials._modal-form-content'
            : 'pages.admin.administration.family.show.partials._modal-form';

        return view($view, [
            'staff'                => $staff,
            'relation'             => $relation,
            'prefill'              => $prefill,
            'linkToFamilyMemberId' => $linkToFamilyMemberId,
        ]);
    }

    public function update(Request $request, $staff_id, $family_id)
    {
        $staff = Data::completed()->active()->findOrFail($staff_id);
        $relation = $staff->familyRelations()->with('familyMember')->findOrFail($family_id);

        try {
            $this->normalizeInput($request);
            $validated = $request->validate($this->rules(), $this->messages());

            DB::transaction(function () use ($request, $relation, $validated) {
                $relation->familyMember->update([
                    'name'               => $validated['name'],
                    'gender'             => $validated['gender'],
                    'nik'                => $validated['nik'] ?? null,
                    'birth_place'        => $validated['birth_place'] ?? null,
                    'birth_date'         => $validated['birth_date'] ?? null,
                    'telephone'          => $validated['telephone'] ?? null,
                    'occupation'         => $validated['occupation'] ?? null,
                    'education_level_id' => $validated['education_level_id'] ?? null,
                    'is_studying'        => $validated['is_studying'] ?? null,
                ]);

                $this->refreshLinkedStaff($relation->familyMember, $validated['nik'] ?? null);

                $relation->update([
                    'relationship'            => $validated['relationship'],
                    'family_relation_code'    => FamilyRelationEnum::from($validated['relationship'])->dapodikCode(),
                    'marriage_date_encrypted' => $validated['marriage_date_encrypted'] ?? null,
                    'updated_by'              => Auth::id(),
                ]);

                $this->syncAktaMeta($relation, $validated);
                $this->storeAkta($relation, $request, $validated);
                $this->syncAktaNamesForMember($relation->familyMember);
            });
        } catch (ValidationException $e) {
            return $this->respondWithValidationError($request, $e);
        }

        if ($request->header('HX-Request')) {
            return response($this->show($request, $staff_id)->render())
                ->header('HX-Trigger', json_encode([
                    'close-modal' => true,
                    'showAlert' => [
                        'icon'  => 'success',
                        'title' => 'Berhasil!',
                        'text'  => 'Data anggota keluarga berhasil diperbarui.',
                    ],
                ]));
        }

        return redirect()->route('admin.personnel.family.show', $staff_id);
    }

    public function destroy(Request $request, $staff_id, $family_id)
    {
        $staff = Data::completed()->active()->findOrFail($staff_id);

        try {
            $relation = $staff->familyRelations()->findOrFail($family_id);
            $familyMember = $relation->familyMember;

            $relation->delete();

            if ($familyMember && $familyMember->relations()->doesntExist()) {
                $familyMember->delete();
            }
        } catch (\Throwable $e) {
            report($e);

            if ($request->header('HX-Request')) {
                return response($this->show($request, $staff_id)->render())
                    ->header('HX-Trigger', json_encode([
                        'showAlert' => [
                            'icon'  => 'error',
                            'title' => 'Gagal!',
                            'text'  => 'Data keluarga gagal dihapus. Silakan coba lagi.',
                        ],
                    ]));
            }
            return redirect()->route('admin.personnel.family.show', $staff_id);
        }

        if ($request->header('HX-Request')) {
            return response($this->show($request, $staff_id)->render())
                ->header('HX-Trigger', json_encode([
                    'showAlert' => [
                        'icon'  => 'success',
                        'title' => 'Dihapus!',
                        'text'  => 'Data keluarga berhasil dihapus.',
                    ],
                ]));
        }

        return redirect()->route('admin.personnel.family.show', $staff_id);
    }

    private function resolvePrefillFromRequest(Request $request): array
    {
        if ($linkId = $request->query('link_to_family_member_id')) {
            $familyMember = FamilyMember::find($linkId);

            return [$familyMember, $familyMember?->id];
        }

        if ($vaultNik = $request->query('prefill_from_staff_nik')) {
            $matchedVault = DataVault::whereNik($vaultNik)->with(['staff.highestEducation'])->first();
            $matchedStaff = $matchedVault?->staff;

            if ($matchedStaff) {
                $prefill = (object) [
                    'nik'                => $vaultNik,
                    'name'               => $matchedStaff->name,
                    'gender'             => $matchedStaff->gender,
                    'telephone'          => $matchedVault->phone_number,
                    'birth_place'        => $matchedVault->pob,
                    'birth_date'         => $matchedVault->dob,
                    'education_level_id' => $matchedStaff->highestEducation->education_level_id ?? null,
                    'occupation'         => null,
                    'is_studying'        => null,
                ];

                return [$prefill, null];
            }
        }

        return [null, null];
    }

    private function resolveFamilyMember(Staff $staff, array $validated): ?FamilyMember
    {
        $linkId = $validated['link_to_family_member_id'] ?? null;

        if ($linkId) {
            $familyMember = FamilyMember::findOrFail($linkId);

            $alreadyLinked = $staff->familyRelations()
                ->where('family_member_id', $familyMember->id)
                ->exists();

            if ($alreadyLinked) {
                return null;
            }

            return $familyMember;
        }

        $familyMember = FamilyMember::create([
            'name'               => $validated['name'],
            'gender'             => $validated['gender'],
            'nik'                => $validated['nik'] ?? null,
            'birth_place'        => $validated['birth_place'] ?? null,
            'birth_date'         => $validated['birth_date'] ?? null,
            'telephone'          => $validated['telephone'] ?? null,
            'occupation'         => $validated['occupation'] ?? null,
            'education_level_id' => $validated['education_level_id'] ?? null,
            'is_studying'        => $validated['is_studying'] ?? null,
        ]);

        $this->refreshLinkedStaff($familyMember, $validated['nik'] ?? null);

        return $familyMember;
    }

    private function refreshLinkedStaff(FamilyMember $familyMember, ?string $nik): void
    {
        $matchedStaffId = $nik
            ? DataVault::whereNik($nik)->value('staff_id')
            : null;

        $familyMember->update(['linked_staff_id' => $matchedStaffId]);
    }

    private function normalizeInput(Request $request): void
    {
        if (is_string($request->input('name'))) {
            $request->merge(['name' => NameFormatter::normalize($request->input('name'))]);
        }
    }

    private function rules(bool $withLink = false): array
    {
        $rules = [
            'name'                     => ['required', 'string', 'max:255', 'regex:/\p{L}/u'],
            'relationship'             => ['required', Rule::enum(FamilyRelationEnum::class)],
            'gender'                   => ['required', Rule::enum(Gender::class)],
            'nik'                      => 'nullable|string|max:50',
            'birth_place'              => 'nullable|string|max:255',
            'birth_date'               => 'nullable|date',
            'telephone'                => 'nullable|string|max:255',
            'occupation'               => ['nullable', Rule::enum(Profession::class)],
            'education_level_id'       => 'nullable|exists:staff_education_levels,id',
            'is_studying'              => 'nullable|boolean',
            'marriage_date_encrypted'  => 'nullable|date',
            'document_number'          => 'nullable|string|max:255',
            'document_date'            => 'nullable|date',
            'verification_status'      => 'nullable|in:draft,verified,rejected',
            'file'                     => ['nullable', 'file', 'mimes:pdf', 'max:' . StaffDocumentService::MAX_SIZE_KB],
        ];

        if ($withLink) {
            $rules['link_to_family_member_id'] = 'nullable|uuid|exists:staff_family_members,id';
        }

        return $rules;
    }

    private function messages(): array
    {
        return [
            'name.required' => 'Nama anggota keluarga wajib diisi.',
            'name.regex'    => 'Nama anggota keluarga harus mengandung huruf.',
            'file.mimes'    => 'Berkas akta harus berformat PDF.',
            'file.max'      => 'Ukuran berkas akta maksimal 1 MB.',
            'file.uploaded' => 'Berkas akta gagal diunggah. Pastikan ukurannya maksimal 1 MB.',
            'verification_status.in' => 'Status dokumen tidak valid.',
        ];
    }

    private function aktaDocuments(FamilyRelation $relation)
    {
        return $relation->documents()->whereHas(
            'category',
            fn($c) => $c->whereIn('code', array_values(array_unique(self::AKTA_CATEGORY)))
        );
    }

    private function resolveDocumentName(string $code, string $familyName): string
    {
        $categoryLabel = match ($code) {
            'akta_nikah'          => 'Akta Nikah',
            'akta_kelahiran_anak' => 'Akta Kelahiran',
            default               => 'Akta',
        };

        return $categoryLabel . ' ' . trim($familyName);
    }

    private function syncAktaMeta(FamilyRelation $relation, array $validated): void
    {
        $code = self::AKTA_CATEGORY[$validated['relationship']] ?? null;
        $documentName = ($code && isset($validated['name']))
            ? $this->resolveDocumentName($code, $validated['name'])
            : null;

        $meta = array_filter([
            'document_name'       => $documentName,
            'document_number'     => $validated['document_number'] ?? null,
            'document_date'       => $validated['document_date'] ?? null,
            'verification_status' => $validated['verification_status'] ?? null,
        ], fn($value) => filled($value));

        if ($meta) {
            $this->aktaDocuments($relation)->update($meta + ['updated_by' => Auth::id()]);
        }
    }

    private function storeAkta(FamilyRelation $relation, Request $request, array $validated): void
    {
        if (! $request->hasFile('file')) {
            return;
        }

        $code = self::AKTA_CATEGORY[$validated['relationship']] ?? null;

        if ($code === null) {
            throw ValidationException::withMessages([
                'file' => 'Berkas akta hanya bisa diunggah untuk hubungan Suami, Istri, atau Anak.',
            ]);
        }

        $relation->documents()
            ->whereHas('category', fn($c) => $c->where('code', $code))
            ->get()
            ->each->delete();

        $documentName = $this->resolveDocumentName($code, $validated['name']);

        $relation->attachDocument($request->file('file'), $code, array_merge([
            'document_name' => $documentName,
        ], array_filter([
            'document_number'     => $validated['document_number'] ?? null,
            'document_date'       => $validated['document_date'] ?? null,
            'verification_status' => $validated['verification_status'] ?? null,
        ], fn($value) => filled($value))));
    }

    private function syncAktaNamesForMember(FamilyMember $familyMember): void
    {
        $familyMember->relations()->get()->each(function (FamilyRelation $relation) use ($familyMember) {
            $code = self::AKTA_CATEGORY[$relation->relationship] ?? null;

            if ($code === null) {
                return;
            }

            $relation->documents()
                ->whereHas('category', fn($c) => $c->where('code', $code))
                ->update([
                    'document_name' => $this->resolveDocumentName($code, $familyMember->name),
                    'updated_by'    => Auth::id(),
                ]);
        });
    }

    private function respondWithValidationError(Request $request, ValidationException $e)
    {
        if ($request->header('HX-Request')) {
            $message = collect($e->errors())->flatten()->first() ?? 'Periksa kembali data yang dimasukkan.';

            return response('', 422)->header('HX-Trigger', json_encode([
                'showAlert' => [
                    'icon'  => 'error',
                    'title' => 'Gagal!',
                    'text'  => $message,
                ],
            ]));
        }

        throw $e;
    }

    private function respondWithError(Request $request, $staffId, string $message)
    {
        if ($request->header('HX-Request')) {
            return response($this->show($request, $staffId)->render())
                ->header('HX-Trigger', json_encode([
                    'showAlert' => [
                        'icon'  => 'error',
                        'title' => 'Tidak Bisa Ditambahkan',
                        'text'  => $message,
                    ],
                ]));
        }

        return redirect()->route('admin.personnel.family.show', $staffId)->withErrors(['nik' => $message]);
    }
}
