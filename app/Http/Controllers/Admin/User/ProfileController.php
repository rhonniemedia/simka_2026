<?php

namespace App\Http\Controllers\Admin\User;

use App\Http\Controllers\Controller;
use App\Models\User; // sesuaikan namespace model Anda
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class ProfileController extends Controller
{
    private const VIEW = 'pages.admin.user.profile';

    /**
     * Cast $request->user() ke model konkret agar dikenali Intelephense.
     */
    private function currentUser(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    public function index(Request $request)
    {
        $user  = $this->currentUser($request)->load('staff.vault');
        $staff = $user->staff;

        $roleName = $user->roles()
            ->wherePivot('app_id', config('app.core_id'))
            ->value('user_roles.name');

        $photoUrl = null;
        if ($staff?->photo) {
            /** @var FilesystemAdapter $disk */
            $disk     = Storage::disk('r2');
            $photoUrl = $disk->url($staff->photo);
        }

        $userData = [
            'name'      => $staff->name ?? $user->username,
            'email'     => $staff->vault->email ?? null,
            'telephone' => $staff->vault->phone_number ?? null,
            'nip'       => $staff->vault->nip ?? null,
            'role'      => $roleName ? ucwords($roleName) : '-',
            'photo'     => $photoUrl,
        ];

        return view(self::VIEW . '.index', compact('userData'));
    }

    public function uploadPhoto(Request $request)
    {
        $request->validate([
            'photo' => 'required|image|mimes:jpg,jpeg,png|max:1024',
        ], [
            'photo.required' => 'Pilih foto terlebih dahulu.',
            'photo.image'    => 'File harus berupa gambar.',
            'photo.mimes'    => 'Foto harus berformat JPG atau PNG.',
            'photo.max'      => 'Ukuran foto maksimal 1MB.',
        ]);

        $user  = $this->currentUser($request);
        $staff = $user->staff;

        if (! $staff) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Data staf tidak ditemukan, foto tidak dapat disimpan.',
            ], 422);
        }

        $oldPhoto = $staff->photo;

        /** @var UploadedFile $photo */
        $photo = $request->file('photo');
        $path  = $photo->store('staff-profiles', 'r2');

        $staff->update([
            'photo'      => $path,
            'updated_by' => $user->id,
        ]);

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('r2');

        if ($oldPhoto && $disk->exists($oldPhoto)) {
            $disk->delete($oldPhoto);
        }

        return response()->json([
            'status'    => 'success',
            'message'   => 'Foto profil berhasil diperbarui.',
            'photo_url' => $disk->url($path),
        ]);
    }

    public function editData(Request $request)
    {
        $user = $this->currentUser($request)->load('staff.vault');

        return view(self::VIEW . '.partials._modal-edit-data', compact('user'));
    }

    public function updateData(Request $request)
    {
        $user = $this->currentUser($request)->load('staff.vault');

        $request->merge([
            'telephone' => preg_replace('/\s+/', '', (string) $request->input('telephone')),
        ]);

        $validator = Validator::make($request->all(), [
            'telephone' => 'required|numeric|digits_between:10,15',
        ], [
            'telephone.required'       => 'Nomor telepon wajib diisi.',
            'telephone.numeric'        => 'Nomor telepon hanya boleh berisi angka.',
            'telephone.digits_between' => 'Nomor telepon harus terdiri dari 10 hingga 15 digit.',
        ]);

        $validator->after(function ($v) use ($user) {
            if (! $user->staff?->vault) {
                $v->errors()->add('telephone', 'Data kontak staf tidak ditemukan. Hubungi administrator.');
            }
        });

        if ($validator->fails()) {
            $request->flash();

            /** @var View $view */
            $view = view(self::VIEW . '.partials._modal-edit-data', compact('user'));

            return $view->withErrors($validator->errors());
        }

        $user->staff->vault->update([
            'phone_number' => $request->input('telephone'),
            'updated_by'   => $user->id,
        ]);

        return response('', 200, [
            'HX-Trigger' => json_encode([
                'profileUpdated' => [
                    'telephone' => $request->input('telephone'),
                    'message'   => 'Data profil berhasil diperbarui.',
                ],
            ]),
        ]);
    }

    public function editPassword(Request $request)
    {
        $user = $this->currentUser($request);

        return view(self::VIEW . '.partials._modal-edit-password', compact('user'));
    }

    public function updatePassword(Request $request)
    {
        $user = $this->currentUser($request);

        $validator = Validator::make($request->all(), [
            'current_password' => ['required', 'current_password'],
            'new_password'     => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ], [
            'current_password.required'         => 'Kata sandi saat ini wajib diisi.',
            'current_password.current_password' => 'Kata sandi tidak cocok dengan data kami.',
            'new_password.required'             => 'Kata sandi baru wajib diisi.',
            'new_password.min'                  => 'Kata sandi baru minimal 8 karakter.',
            'new_password.confirmed'            => 'Konfirmasi sandi tidak cocok.',
            'new_password.different'            => 'Kata sandi baru tidak boleh sama dengan kata sandi saat ini.',
        ]);

        if ($validator->fails()) {
            /** @var View $view */
            $view = view(self::VIEW . '.partials._modal-edit-password', compact('user'));

            return $view->withErrors($validator->errors());
        }

        $user->update(['password' => $request->input('new_password')]);

        return response('', 200, [
            'HX-Trigger' => json_encode([
                'passwordUpdated' => [
                    'message' => 'Kata sandi Anda berhasil diperbarui.',
                ],
            ]),
        ]);
    }
}
