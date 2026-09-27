<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AKUN KOLEKTIF
 *
 * Konsep:
 * - 1 akun siswa dipakai banyak orang (mis. 1 kelas di 1 sekolah) dan hanya
 *   dibuat oleh admin (users.is_collective).
 * - Akun kolektif terdaftar BERBAYAR di program khusus (subscription_plans.is_collective)
 *   yang tidak tampil di landing page, halaman upgrade, maupun daftar program umum.
 * - Setiap peserta tryout di akun kolektif mengisi nama sendiri
 *   (user_tryout_attempts.participant_name) sehingga hasilnya bisa dibedakan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'is_collective')) {
            Schema::table('users', function (Blueprint $t) {
                $t->boolean('is_collective')->default(false)->after('role')->index();
            });
        }

        if (!Schema::hasColumn('subscription_plans', 'is_collective')) {
            Schema::table('subscription_plans', function (Blueprint $t) {
                $t->boolean('is_collective')->default(false)->after('tier')->index();
            });
        }

        if (!Schema::hasColumn('user_tryout_attempts', 'participant_name')) {
            Schema::table('user_tryout_attempts', function (Blueprint $t) {
                $t->string('participant_name', 100)->nullable()->after('tryout_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('user_tryout_attempts', 'participant_name')) {
            Schema::table('user_tryout_attempts', fn (Blueprint $t) => $t->dropColumn('participant_name'));
        }

        if (Schema::hasColumn('subscription_plans', 'is_collective')) {
            Schema::table('subscription_plans', function (Blueprint $t) {
                $t->dropIndex(['is_collective']);
                $t->dropColumn('is_collective');
            });
        }

        if (Schema::hasColumn('users', 'is_collective')) {
            Schema::table('users', function (Blueprint $t) {
                $t->dropIndex(['is_collective']);
                $t->dropColumn('is_collective');
            });
        }
    }
};
