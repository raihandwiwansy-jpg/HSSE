<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use App\Services\PortalService;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $user = User::where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Email atau password salah',
            ], 401);
        }

        if (!$user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Akun dinonaktifkan. Hubungi Admin HSE.',
            ], 403);
        }

        return $this->issueToken($user, 'Login berhasil');
    }

    /**
     * Login from the InTes portal. The portal redirects here with a one-time
     * token; we verify it with the portal and open a local session.
     */
    public function ssoLogin(Request $request, PortalService $portal)
    {
        $request->validate([
            'ssoToken' => 'required|string',
            'appId' => 'nullable|string',
        ]);

        $portalUser = $portal->verifySsoToken($request->ssoToken, $request->appId);

        if (!$portalUser || empty($portalUser['email'])) {
            return response()->json([
                'success' => false,
                'message' => 'Token SSO tidak valid atau sudah kedaluwarsa. Buka kembali aplikasi dari portal InTes.',
            ], 401);
        }

        $employee = $portalUser['employee'] ?? null;
        $portalUserId = (string) $portalUser['id'];
        $employeeId = $employee['id'] ?? null;

        // Match the portal account first, then the employee, then an existing
        // local account with the same email (accounts made before the integration).
        $user = User::where('portal_user_id', $portalUserId)->first();
        if (!$user && $employeeId) {
            $user = User::where('employee_id', $employeeId)->first();
        }
        if (!$user) {
            $user = User::where('email', $portalUser['email'])->first();
        }

        $profile = [
            'portal_user_id' => $portalUserId,
            'employee_id' => $employeeId,
            'name' => $employee['namaLengkap'] ?? $employee['nama'] ?? $portalUser['email'],
            'jabatan' => $employee['jabatan'] ?? null,
            'departemen' => $employee['unit']['nama'] ?? null,
            'no_hp' => $employee['nomorHp'] ?? null,
            'tipe_akun' => 'karyawan',
        ];

        if ($user) {
            if (!$user->is_active) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akun dinonaktifkan. Hubungi Admin HSE.',
                ], 403);
            }
            // Keep data the portal does not have (role, username) and refresh the rest.
            $user->update(array_filter($profile, fn ($value) => $value !== null));
        } else {
            $user = User::create($profile + [
                'email' => $portalUser['email'],
                'password' => Hash::make(Str::random(40)),
                'role' => 'user',
            ]);
        }

        return $this->issueToken($user, 'Login SSO berhasil');
    }

    private function issueToken(User $user, string $message)
    {
        $user->tokens()->delete();

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'username' => $user->username,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'tipe_akun' => $user->tipe_akun,
                    'employee_id' => $user->employee_id,
                    'jabatan' => $user->jabatan,
                    'perusahaan' => $user->perusahaan,
                    'tempat_lahir' => $user->tempat_lahir,
                    'tanggal_lahir' => $user->tanggal_lahir,
                    'no_hp' => $user->no_hp,
                    'departemen' => $user->departemen,
                    'avatar' => $user->avatar ? asset('storage/' . $user->avatar) : null,
                    'photo_url' => $user->photo_url ? asset('storage/' . $user->photo_url) : null,
                ],
                'token' => $token,
            ],
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil',
        ]);
    }

    public function user(Request $request)
    {
        $user = $request->user();
        $user->avatar = $user->avatar ? asset('storage/' . $user->avatar) : null;
        return response()->json([
            'success' => true,
            'data' => $user,
        ]);
    }

    public function profile(Request $request)
    {
        $user = $request->user();
        $user->avatar = $user->avatar ? asset('storage/' . $user->avatar) : null;
        return response()->json([
            'success' => true,
            'data' => $user,
        ]);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'email' => 'sometimes|email|unique:users,email,' . $user->id,
            'no_hp' => 'nullable|string|max:20',
            'departemen' => 'nullable|string|max:100',
        ]);

        $user->update($validated);
        $user->avatar = $user->avatar ? asset('storage/' . $user->avatar) : null;

        return response()->json([
            'success' => true,
            'message' => 'Profile berhasil diupdate',
            'data' => $user,
        ]);
    }

    public function changePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => 'required',
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if (!Hash::check($validated['current_password'], $request->user()->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Password lama salah',
            ], 422);
        }

        $request->user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Password berhasil diubah',
        ]);
    }

    public function changeEmail(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'email' => 'required|email|unique:users,email,' . $user->id,
            'password' => 'required',
        ]);

        if (!Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Password salah',
            ], 422);
        }

        $user->update([
            'email' => $validated['email'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Email berhasil diubah',
            'data' => [
                'email' => $user->email,
            ],
        ]);
    }

    public function uploadAvatar(Request $request)
    {
        $request->validate([
            'avatar' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:10240',
        ]);

        $user = $request->user();

        if ($request->hasFile('avatar')) {
            $path = $request->file('avatar')->store('avatars', 'public');
            $user->update(['avatar' => $path]);
        }

        $avatarUrl = $user->avatar ? asset('storage/' . $user->avatar) : null;

        return response()->json([
            'success' => true,
            'message' => 'Foto profil berhasil diperbarui',
            'data' => [
                'avatar' => $avatarUrl,
                'foto' => $avatarUrl,
            ],
        ]);
    }

    public function updateProfilePhoto(Request $request)
    {
        $request->validate([
            'photo' => 'required|image|mimes:jpeg,png,jpg|max:10240',
        ]);

        $user = $request->user();

        if ($user->photo_url) {
            Storage::disk('public')->delete($user->photo_url);
        }

        $path = $request->file('photo')->store('profiles', 'public');
        $user->update(['photo_url' => $path]);

        $fullUrl = asset('storage/' . $path);

        return response()->json([
            'success' => true,
            'data' => [
                'photo_url' => $fullUrl,
            ],
        ]);
    }
}
