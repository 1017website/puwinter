<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Grade;
use App\Models\ProgramEnrollment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserTryoutAttempt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Akun kolektif: 1 akun siswa dipakai banyak orang (mis. kelas 10 di 1 sekolah).
 * Hanya admin yang membuat akun ini, sekaligus mendaftarkannya BERBAYAR ke
 * program khusus kolektif (subscription_plans.is_collective).
 */
class CollectiveAccountController extends Controller
{
    public function index(Request $request): View
    {
        $query = User::where('is_collective', true)
            ->with('programEnrollments.plan')
            ->withCount(['tryoutAttempts' => fn ($q) => $q->whereNotNull('submitted_at')]);

        if ($request->filled('plan_id')) {
            $query->whereHas('programEnrollments', fn ($q) => $q->where('plan_id', $request->integer('plan_id')));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('school', 'like', "%{$search}%"));
        }

        $accounts = $query->latest()->paginate(15)->withQueryString();
        $plans = SubscriptionPlan::collective()->orderBy('order')->get();
        $grades = Grade::pluck('name', 'id');

        $stats = [
            'accounts' => User::where('is_collective', true)->count(),
            'active' => User::where('is_collective', true)
                ->where('is_active', true)
                ->whereHas('programEnrollments', fn ($q) => $q->paidActive())
                ->count(),
            'attempts' => UserTryoutAttempt::whereNotNull('submitted_at')
                ->whereHas('user', fn ($q) => $q->where('is_collective', true))
                ->count(),
        ];

        return view('admin.collective-accounts.index', compact('accounts', 'plans', 'grades', 'stats'));
    }

    public function create(): View
    {
        return view('admin.collective-accounts.create', [
            'account' => new User(['is_active' => true]),
            'enrollment' => null,
            'plans' => SubscriptionPlan::collective()->where('is_active', true)->orderBy('order')->get(),
            'grades' => Grade::active()->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateAccount($request);
        $plan = SubscriptionPlan::collective()->findOrFail($data['plan_id']);
        $grade = isset($data['grade_id']) ? Grade::find($data['grade_id']) : null;

        $account = DB::transaction(function () use ($data, $request, $plan, $grade) {
            $account = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'role' => 'student',
                'is_collective' => true,
                'phone' => $data['phone'] ?? null,
                'school' => $data['school'] ?? null,
                'city' => $data['city'] ?? null,
                'province' => $data['province'] ?? null,
                'grade_id' => $grade?->id,
                'grade' => $grade?->code,
                'grade_locked' => true,
                'is_active' => $request->boolean('is_active', true),
            ]);

            // Akun dibuat admin dianggap terverifikasi (email_verified_at di luar $fillable)
            $account->forceFill(['email_verified_at' => now()])->save();

            $this->syncProgram($account, $plan, $this->resolveExpiry($data['expires_at'] ?? null, $plan));

            return $account;
        });

        return redirect()->route('admin.collective-accounts.show', $account)
            ->with('success', "Akun kolektif {$account->name} berhasil dibuat dan didaftarkan ke program {$plan->name}.");
    }

    public function show(Request $request, User $collectiveAccount): View
    {
        $account = $collectiveAccount->load('programEnrollments.plan');
        $participant = trim((string) $request->get('peserta', ''));

        $submitted = UserTryoutAttempt::where('user_id', $account->id)->whereNotNull('submitted_at');

        // Rekap per nama peserta
        $participants = (clone $submitted)
            ->selectRaw('participant_name, COUNT(*) as attempts_count, MAX(score) as best_score, AVG(score) as avg_score, MAX(submitted_at) as last_submitted_at')
            ->groupBy('participant_name')
            ->orderBy('participant_name')
            ->get();

        $attempts = (clone $submitted)
            ->when($participant !== '', fn ($q) => $q->where('participant_name', 'like', "%{$participant}%"))
            ->with('tryout:id,title')
            ->latest('submitted_at')
            ->paginate(20)
            ->withQueryString();

        $gradeName = $account->grade_id ? Grade::whereKey($account->grade_id)->value('name') : null;

        return view('admin.collective-accounts.show', compact('account', 'participants', 'attempts', 'participant', 'gradeName'));
    }

    public function edit(User $collectiveAccount): View
    {
        $enrollment = $this->currentEnrollment($collectiveAccount);

        return view('admin.collective-accounts.edit', [
            'account' => $collectiveAccount,
            'enrollment' => $enrollment,
            // Program yang sedang dipakai tetap muncul walau sudah dinonaktifkan.
            'plans' => SubscriptionPlan::collective()
                ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $enrollment?->plan_id))
                ->orderBy('order')
                ->get(),
            'grades' => Grade::active()->orWhere('id', $collectiveAccount->grade_id)->get(),
        ]);
    }

    public function update(Request $request, User $collectiveAccount): RedirectResponse
    {
        $data = $this->validateAccount($request, $collectiveAccount);
        $plan = SubscriptionPlan::collective()->findOrFail($data['plan_id']);
        $grade = isset($data['grade_id']) ? Grade::find($data['grade_id']) : null;

        DB::transaction(function () use ($data, $request, $plan, $grade, $collectiveAccount) {
            $collectiveAccount->fill([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'school' => $data['school'] ?? null,
                'city' => $data['city'] ?? null,
                'province' => $data['province'] ?? null,
                'grade_id' => $grade?->id,
                'grade' => $grade?->code,
                'is_active' => $request->boolean('is_active'),
            ]);

            if (! empty($data['password'])) {
                $collectiveAccount->password = Hash::make($data['password']);
            }

            $collectiveAccount->save();

            $this->syncProgram($collectiveAccount, $plan, $this->resolveExpiry($data['expires_at'] ?? null, $plan));
        });

        // Password diganti / akun dinonaktifkan: keluarkan semua perangkat yang sedang login.
        if (! empty($data['password']) || ! $collectiveAccount->is_active) {
            $this->logoutAllDevices($collectiveAccount);
        }

        return redirect()->route('admin.collective-accounts.show', $collectiveAccount)
            ->with('success', 'Akun kolektif berhasil diperbarui.');
    }

    public function toggleActive(User $collectiveAccount): RedirectResponse
    {
        $collectiveAccount->update(['is_active' => ! $collectiveAccount->is_active]);

        if (! $collectiveAccount->is_active) {
            $this->logoutAllDevices($collectiveAccount);
        }

        $status = $collectiveAccount->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Akun kolektif {$collectiveAccount->name} berhasil {$status}.");
    }

    private function validateAccount(Request $request, ?User $account = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($account?->id)],
            'password' => [$account ? 'nullable' : 'required', 'string', 'min:8'],
            'phone' => ['nullable', 'string', 'max:20'],
            'school' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'province' => ['nullable', 'string', 'max:255'],
            'grade_id' => ['nullable', 'integer', Rule::exists('grades', 'id')],
            'plan_id' => ['required', 'integer', Rule::exists('subscription_plans', 'id')->where('is_collective', true)],
            'expires_at' => ['nullable', 'date'],
            'is_active' => ['boolean'],
        ], [
            'plan_id.required' => 'Pilih program khusus untuk akun kolektif ini.',
            'plan_id.exists' => 'Program harus bertanda "Khusus Akun Kolektif" di menu Program.',
        ]);
    }

    /**
     * Tanggal berakhir akses: input admin, atau tanggal selesai program,
     * atau durasi program dihitung dari hari ini.
     */
    private function resolveExpiry(?string $input, SubscriptionPlan $plan): Carbon
    {
        if ($input) {
            return Carbon::parse($input)->endOfDay();
        }

        if ($plan->end_date) {
            return $plan->end_date->copy()->endOfDay();
        }

        return now()->addMonths(max(1, (int) $plan->duration_months));
    }

    /**
     * Akun kolektif memakai 1 program khusus: program kolektif lain dilepas,
     * program terpilih ditandai BERBAYAR sampai tanggal berakhir.
     */
    private function syncProgram(User $account, SubscriptionPlan $plan, Carbon $expiresAt): void
    {
        $account->programEnrollments()
            ->where('plan_id', '!=', $plan->id)
            ->whereIn('plan_id', SubscriptionPlan::collective()->select('id'))
            ->delete();

        $enrollment = ProgramEnrollment::firstOrNew(['user_id' => $account->id, 'plan_id' => $plan->id]);
        $enrollment->fill([
            'status' => ProgramEnrollment::STATUS_PAID,
            'enrolled_at' => $enrollment->enrolled_at ?? now(),
            'paid_at' => $enrollment->paid_at ?? now(),
            'paid_expires_at' => $expiresAt,
        ])->save();

        $account->unsetRelation('programEnrollments');
    }

    private function currentEnrollment(User $account): ?ProgramEnrollment
    {
        return $account->programEnrollments()
            ->whereIn('plan_id', SubscriptionPlan::collective()->select('id'))
            ->latest('updated_at')
            ->first();
    }

    private function logoutAllDevices(User $account): void
    {
        $table = config('session.table', 'sessions');

        if (config('session.driver') === 'database' && Schema::hasTable($table)) {
            DB::table($table)->where('user_id', $account->id)->delete();
        }
    }
}
