<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Course;
use App\Models\LiveClass;
use App\Models\ProgramEnrollment;
use App\Models\SubscriptionPlan;
use App\Models\Tryout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProgramController extends Controller
{
    /**
     * Daftar semua program (plan aktif) + status enrollment user.
     * Akun kolektif hanya melihat program khusus yang didaftarkan admin.
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        $programs = SubscriptionPlan::active()
            ->with(['grade', 'grades'])
            ->when(
                $user->isCollective(),
                fn ($query) => $query->whereIn('id', $user->programEnrollments()->select('plan_id')),
                fn ($query) => $query->public()->forGrade($user->grade_id)
            )
            ->orderBy('order')
            ->get();

        // status enrollment user per plan_id: 'free' | 'paid' | null (belum daftar)
        $enrollments = $user->programEnrollments()
            ->get()
            ->keyBy('plan_id');

        return view('student.programs.index', compact('programs', 'enrollments'));
    }

    /**
     * Daftar (enroll) ke sebuah program secara gratis.
     */
    public function enroll(Request $request, int $planId): RedirectResponse
    {
        $user = $request->user();
        $plan = SubscriptionPlan::active()->public()->findOrFail($planId);

        if (! $plan->appliesToGrade($user->grade_id)) {
            return redirect()->route('student.program.index')
                ->with('error', 'Program ini tidak tersedia untuk kelasmu.');
        }

        ProgramEnrollment::firstOrCreate(
            ['user_id' => $user->id, 'plan_id' => $plan->id],
            ['status' => ProgramEnrollment::STATUS_FREE, 'enrolled_at' => now()]
        );

        return redirect()->route('student.program.show', $plan->id)
            ->with('success', 'Kamu berhasil terdaftar di program '.$plan->name.'. Selamat belajar!');
    }

    /**
     * Detail satu program: tampilkan course/tryout/kelas online di dalamnya.
     */
    public function show(Request $request, int $planId): View
    {
        $user = $request->user();
        $plan = SubscriptionPlan::active()->findOrFail($planId);

        // Program khusus kolektif hanya untuk akun yang didaftarkan admin,
        // dan akun kolektif tidak bisa membuka program lain.
        if ($plan->is_collective || $user->isCollective()) {
            abort_unless($user->isEnrolledInProgram($plan->id), 404);
        } elseif (! $plan->appliesToGrade($user->grade_id)) {
            abort(403, 'Program ini tidak tersedia untuk kelasmu.');
        }

        $enrollment = $user->programEnrollments()->where('plan_id', $plan->id)->first();
        $isEnrolled = $enrollment !== null;
        $isPaid = $enrollment ? $enrollment->isPaidActive() : false;

        // Konten dalam program ini
        $courses = $plan->is_tryout_only ? collect() : Course::published()
            ->where('plan_id', $plan->id)
            ->with(['subject', 'modules.materials'])
            ->orderBy('order')
            ->get();

        $tryouts = AppSetting::studentTryoutEnabled()
            ? Tryout::published()->forUser($user)
                ->where('plan_id', $plan->id)
                ->orderBy('order')
                ->get()
            : collect();

        $liveClasses = $plan->is_tryout_only ? collect() : LiveClass::where('plan_id', $plan->id)
            ->orderBy('scheduled_at')
            ->get();

        return view('student.programs.show', compact(
            'plan', 'enrollment', 'isEnrolled', 'isPaid',
            'courses', 'tryouts', 'liveClasses'
        ));
    }
}
