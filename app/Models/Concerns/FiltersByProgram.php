<?php

namespace App\Models\Concerns;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Builder;

/**
 * Filter konten ber-plan_id (course / tryout / live class) sesuai program
 * yang boleh dilihat user.
 */
trait FiltersByProgram
{
    /**
     * - Staff / tanpa user: tidak difilter.
     * - Akun kolektif: hanya konten dari program khususnya yang masih berlaku.
     * - Siswa biasa: konten program khusus akun kolektif disembunyikan.
     */
    public function scopeWithinProgramsOf(Builder $query, $user): Builder
    {
        if (! $user || in_array($user->role, ['superadmin', 'admin', 'mentor'], true)) {
            return $query;
        }

        $column = $query->qualifyColumn('plan_id');

        if ($user->isCollective()) {
            return $query->whereIn($column, $user->activeCollectivePlanIds());
        }

        return $query->where(fn (Builder $q) => $q
            ->whereNull($column)
            ->orWhereNotIn($column, SubscriptionPlan::collective()->select('id')));
    }
}
