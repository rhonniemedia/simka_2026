<?php

namespace App\Http\Controllers\Admin\Master\Reference;

use App\Http\Controllers\Controller;
use App\Models\EmploymentStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class EmployeeStatusController extends Controller
{
    public function index(Request $request)
    {
        if (!$request->header('HX-Request')) {
            // Kirim identitas tab langsung dari Controller
            return view('pages.admin.master.references.index', [
                'activeTab' => 'employment_statuses',
                'fetchUrl'  => $request->fullUrl()
            ]);
        }

        $employmentStatuses = EmploymentStatus::orderBy('code')->get();
        return view('pages.admin.master.references.status.employment-statuses', compact('employmentStatuses'));
    }

    public function create()
    {
        $item = null;
        return view('pages.admin.master.references.status.partials._employment-status-form', compact('item'));
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request);
        $validated['slug'] = $this->generateUniqueSlug($validated['alias'] ?? null, $validated['name']);
        $validated['is_system'] = false; // Status buatan admin selalu non-sistem

        EmploymentStatus::create($validated);

        return $this->respondWithSuccess('Status Kepegawaian berhasil ditambahkan.');
    }

    public function edit($id)
    {
        $item = EmploymentStatus::findOrFail($id);
        return view('pages.admin.master.references.status.partials._employment-status-form', compact('item'));
    }

    public function update(Request $request, $id)
    {
        $item = EmploymentStatus::findOrFail($id);
        $validated = $this->validated($request, $id);

        if ($item->is_system) {
            // Nama/alias & flag tetap bisa diubah, tapi slug dikunci agar aman
            $validated['slug'] = $item->slug;
        } else {
            $validated['slug'] = $this->generateUniqueSlug($validated['alias'] ?? null, $validated['name'], $item->id);
        }

        $item->update($validated);

        return $this->respondWithSuccess('Status Kepegawaian berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $item = EmploymentStatus::findOrFail($id);

        if ($item->is_system) {
            return $this->respondWithAlert('error', 'Ditolak!', 'Status kepegawaian bawaan sistem tidak dapat dihapus.');
        }

        $item->delete();

        return $this->respondWithSuccess('Status Kepegawaian berhasil dihapus.');
    }

    /*
    |--------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------
    */

    private function validated(Request $request, ?string $ignoreId = null): array
    {
        $data = $request->validate([
            'code'               => 'required|string|max:50|unique:staff_employment_statuses,code' . ($ignoreId ? ",{$ignoreId}" : ''),
            'name'               => 'required|string|max:255',
            'alias'              => 'nullable|string|max:255',
            'is_asn'             => 'nullable|boolean',
            'has_grade_history'  => 'nullable|boolean',
            'has_salary_history' => 'nullable|boolean',
            'has_prior_service'  => 'nullable|boolean',
        ]);

        // Pastikan checkbox yang tidak dicentang tersimpan sebagai false
        $data['is_asn']             = $request->boolean('is_asn');
        $data['has_grade_history']  = $request->boolean('has_grade_history');
        $data['has_salary_history'] = $request->boolean('has_salary_history');
        $data['has_prior_service']  = $request->boolean('has_prior_service');

        return $data;
    }

    private function generateUniqueSlug(?string $alias, string $name, ?string $ignoreId = null): string
    {
        $base = Str::slug(filled($alias) ? $alias : $name);

        if ($base === '') {
            $base = Str::slug($name);
        }

        $base = $base !== '' ? $base : 'status-kepegawaian';
        $slug = $base;
        $i = 1;

        while (
            EmploymentStatus::where('slug', $slug)
            ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
            ->exists()
        ) {
            $i++;
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    private function respondWithSuccess(string $message)
    {
        return response('')
            ->header('HX-Trigger', json_encode([
                'close-modal' => true,
                'refreshEmploymentStatuses' => true, // Memicu refresh tabel status
                'showAlert' => [
                    'icon'  => 'success',
                    'title' => 'Berhasil!',
                    'text'  => $message,
                ],
            ]));
    }

    private function respondWithAlert(string $icon, string $title, string $message)
    {
        return response('')
            ->header('HX-Trigger', json_encode([
                'showAlert' => [
                    'icon'  => $icon,
                    'title' => $title,
                    'text'  => $message,
                ],
            ]));
    }
}
