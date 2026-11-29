<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Grade;
use App\Models\Course;
use App\Models\LiveClass;
use App\Models\SubscriptionPlan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PlanController extends Controller
{
    public function index(): View
    {
        $plans = SubscriptionPlan::with(['grade', 'grades'])->withCount(['subscriptions', 'programEnrollments'])
            ->orderBy('order')
            ->get();
        $grades = Grade::active()->get();

        return view('admin.plans.index', compact('plans', 'grades'));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name'             => 'required|string|max:100',
            'tier'             => 'nullable|in:regular,exclusive',
            'grade_ids'        => 'nullable|array',
            'grade_ids.*'      => 'integer|exists:grades,id',
            'duration_months'  => 'required|integer|min:1',
            'start_date'       => 'nullable|date',
            'end_date'         => 'nullable|date|after_or_equal:start_date',
            'quota'            => 'nullable|integer|min:1',
            'price'            => 'required|integer|min:0',
            'original_price'   => 'required|integer|min:0',
            'features'         => 'nullable|string',
            'bonus'            => 'nullable|string|max:255',
            'is_popular'       => 'boolean',
            'is_collective'    => 'boolean',
            'is_tryout_only' => 'boolean',
            'order'            => 'nullable|integer',
            'flyer_image'      => 'nullable|image|max:4096',
        ]);

        // Parse fitur dari textarea (satu baris = satu fitur)
        $features = array_filter(
            array_map('trim', explode("\n", $request->input('features', ''))),
            fn($f) => $f !== ''
        );

        $flyerPath = null;
        if ($request->hasFile('flyer_image')) {
            $flyerPath = $request->file('flyer_image')->store('flyers', 'public');
        }

        $gradeIds = $this->normalizeGradeIds($request);

        $plan = SubscriptionPlan::create([
            'name'            => $request->name,
            'slug'            => Str::slug($request->name) . '-' . $request->duration_months . 'bln',
            'tier'            => $request->input('tier', 'regular'),
            // Program khusus akun kolektif: tidak tampil ke publik, didaftarkan admin.
            'is_collective'   => $request->boolean('is_collective'),
            'is_tryout_only'  => $request->boolean('is_tryout_only'),
            // Fallback lama: simpan kelas pertama agar data lama/fitur lain tetap aman.
            // Relasi utama banyak kelas disimpan di subscription_plan_grades.
            'grade_id'        => $gradeIds[0] ?? null,
            'duration_months' => $request->duration_months,
            'start_date'      => $request->start_date,
            'end_date'        => $request->end_date,
            'quota'           => $request->filled('quota') ? (int) $request->quota : null,
            'flyer_image'     => $flyerPath,
            'price'           => $request->price,
            'original_price'  => $request->original_price,
            'features'        => array_values($features),
            'bonus'           => $request->bonus,
            'is_popular'      => $request->boolean('is_popular'),
            'is_active'       => true,
            'order'           => $request->input('order', SubscriptionPlan::max('order') + 1),
        ]);

        $plan->grades()->sync($gradeIds);

        return back()->with('success', 'Program berhasil ditambahkan.');
    }

    public function update(Request $request, SubscriptionPlan $plan): RedirectResponse
    {
        $request->validate([
            'name'            => 'required|string|max:100',
            'tier'            => 'nullable|in:regular,exclusive',
            'grade_ids'       => 'nullable|array',
            'grade_ids.*'     => 'integer|exists:grades,id',
            'duration_months' => 'required|integer|min:1',
            'start_date'      => 'nullable|date',
            'end_date'        => 'nullable|date|after_or_equal:start_date',
            'quota'           => 'nullable|integer|min:1',
            'price'           => 'required|integer|min:0',
            'original_price'  => 'required|integer|min:0',
            'features'        => 'nullable|string',
            'bonus'           => 'nullable|string|max:255',
            'is_popular'      => 'boolean',
            'is_active'       => 'boolean',
            'is_collective'   => 'boolean',
            'is_tryout_only' => 'boolean',
            'order'           => 'nullable|integer',
            'flyer_image'     => 'nullable|image|max:4096',
        ]);

        if ($request->boolean('is_tryout_only') && ! $plan->is_tryout_only
            && (Course::where('plan_id', $plan->id)->exists() || LiveClass::where('plan_id', $plan->id)->exists())) {
            return back()->with('error', 'Pindahkan kelas dan kelas online ke program lain sebelum memilih Khusus tryout.');
        }

        $features = array_filter(
            array_map('trim', explode("\n", $request->input('features', ''))),
            fn($f) => $f !== ''
        );

        $gradeIds = $this->normalizeGradeIds($request);

        $data = [
            'name'            => $request->name,
            'tier'            => $request->input('tier', $plan->tier ?? 'regular'),
            'is_collective'   => $request->boolean('is_collective'),
            'is_tryout_only'  => $request->boolean('is_tryout_only'),
            // Fallback lama: kelas pertama. Jika tidak memilih kelas, program = Semua Kelas.
            'grade_id'        => $gradeIds[0] ?? null,
            'duration_months' => $request->duration_months,
            'start_date'      => $request->start_date,
            'end_date'        => $request->end_date,
            'quota'           => $request->filled('quota') ? (int) $request->quota : null,
            'price'           => $request->price,
            'original_price'  => $request->original_price,
            'features'        => array_values($features),
            'bonus'           => $request->bonus,
            'is_popular'      => $request->boolean('is_popular'),
            'is_active'       => $request->boolean('is_active'),
            'order'           => $request->input('order', $plan->order),
        ];

        if ($request->hasFile('flyer_image')) {
            // hapus flyer lama bila ada
            if ($plan->flyer_image) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($plan->flyer_image);
            }
            $data['flyer_image'] = $request->file('flyer_image')->store('flyers', 'public');
        }

        $plan->update($data);
        $plan->grades()->sync($gradeIds);

        return back()->with('success', 'Program berhasil diperbarui.');
    }

    public function destroy(SubscriptionPlan $plan): RedirectResponse
    {
        if ($plan->subscriptions()->whereIn('status', ['active', 'pending'])->exists()) {
            return back()->with('error', 'Tidak bisa menghapus program yang masih memiliki subscriber aktif.');
        }

        if ($plan->is_collective && $plan->programEnrollments()->exists()) {
            return back()->with('error', 'Tidak bisa menghapus program yang masih dipakai akun kolektif.');
        }

        $plan->delete();
        return back()->with('success', 'Program berhasil dihapus.');
    }

    /**
     * Ambil daftar kelas program dari checkbox admin.
     * Kosong berarti berlaku untuk Semua Kelas.
     */
    private function normalizeGradeIds(Request $request): array
    {
        return collect($request->input('grade_ids', []))
            ->filter(fn ($id) => $id !== null && $id !== '')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }
}
