<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Grade;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        if ($user->isStudent() && ! $user->isCollective()) {
            $user->ensureAffiliateCode();
        }
        $activeSubscription = $user->activeSubscription();

        // Akun kolektif: tampilkan program khusus yang didaftarkan admin.
        $collectiveEnrollments = $user->isCollective()
            ? $user->programEnrollments()->with('plan')->get()
            : collect();

        $grades = $user->isStudent() && ! $user->isCollective() && ! $user->grade_id && ! $user->grade_locked
            ? Grade::active()->get() : collect();

        return view('student.settings.index', compact('user', 'activeSubscription', 'collectiveEnrollments', 'grades'));
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name'       => 'required|string|max:100',
            'phone'      => 'nullable|string|max:20',
            'school'     => 'nullable|string|max:200',
            'city'       => 'nullable|string|max:100',
            'province'   => 'nullable|string|max:100',
            'birth_date' => 'nullable|date',
            'grade_id'   => 'nullable|integer|exists:grades,id,is_active,1',
        ]);

        if ($request->filled('grade_id') && $user->isStudent()) {
            $grade = Grade::active()->findOrFail($data['grade_id']);
            $data['grade'] = $grade->code;
            $data['grade_locked'] = true;
            $updated = User::whereKey($user->id)->whereNull('grade_id')->where('grade_locked', false)->update($data);
            if (! $updated) {
                return back()->with('error', 'Gunakan Pindah Kelas untuk mengajukan perubahan kelas.');
            }
        } else {
            unset($data['grade_id']);
            $user->update($data);
        }

        return back()->with('success', 'Profil berhasil diperbarui.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => 'required',
            'password'         => 'required|min:8|confirmed',
        ]);

        if (!Hash::check($request->current_password, $request->user()->password)) {
            return back()->withErrors(['current_password' => 'Password saat ini tidak sesuai.']);
        }

        $request->user()->update([
            'password' => Hash::make($request->password),
        ]);

        return back()->with('success', 'Password berhasil diubah.');
    }
}
