<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Grade;
use App\Models\LeaderboardScore;
use App\Models\ProgramEnrollment;
use App\Models\Subject;
use App\Models\SubscriptionPlan;
use App\Models\Tryout;
use App\Models\TryoutQuestion;
use App\Models\User;
use App\Models\UserTryoutAttempt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CollectiveAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_collective_account_enrolled_in_collective_program(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $plan = $this->createPlan('Program Sekolah Mitra', true, ['end_date' => now()->addMonths(3)->toDateString()]);
        $grade = Grade::query()->firstOrFail();

        $response = $this->actingAs($admin)->post(route('admin.collective-accounts.store'), [
            'name' => 'SMAN 1 Bandung - Kelas 10',
            'email' => 'kelas10.sman1@example.com',
            'password' => 'rahasia123',
            'school' => 'SMAN 1 Bandung',
            'grade_id' => $grade->id,
            'plan_id' => $plan->id,
            'is_active' => '1',
        ]);

        $account = User::where('email', 'kelas10.sman1@example.com')->firstOrFail();

        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('admin.collective-accounts.show', $account));
        $this->assertTrue($account->isCollective());
        $this->assertSame('student', $account->role);
        $this->assertNotNull($account->email_verified_at);
        $this->assertNull($account->affiliate_code);
        $this->assertSame($grade->id, (int) $account->grade_id);

        $enrollment = ProgramEnrollment::where('user_id', $account->id)->firstOrFail();
        $this->assertSame($plan->id, (int) $enrollment->plan_id);
        $this->assertTrue($enrollment->isPaidActive());
        $this->assertSame($plan->end_date->toDateString(), $enrollment->paid_expires_at->toDateString());
        $this->assertTrue($account->fresh()->isPremium());

        $this->actingAs($admin)
            ->get(route('admin.collective-accounts.index'))
            ->assertOk()
            ->assertSee('SMAN 1 Bandung - Kelas 10');
    }

    public function test_collective_account_requires_a_collective_program(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $publicPlan = $this->createPlan('Program Umum', false);

        $this->actingAs($admin)->post(route('admin.collective-accounts.store'), [
            'name' => 'Akun Salah Program',
            'email' => 'salah@example.com',
            'password' => 'rahasia123',
            'plan_id' => $publicPlan->id,
        ])->assertSessionHasErrors('plan_id');

        $this->assertDatabaseMissing('users', ['email' => 'salah@example.com']);
    }

    public function test_admin_route_only_resolves_collective_accounts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['role' => 'student']);

        $this->actingAs($admin)
            ->get(route('admin.collective-accounts.show', $student))
            ->assertNotFound();
    }

    public function test_collective_program_is_hidden_from_regular_students_and_public(): void
    {
        $collectivePlan = $this->createPlan('Program Rahasia Sekolah', true);
        $publicPlan = $this->createPlan('Program Umum Terbuka', false);
        $student = User::factory()->create(['role' => 'student']);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee($publicPlan->name)
            ->assertDontSee($collectivePlan->name);

        $this->actingAs($student)
            ->get(route('student.program.index'))
            ->assertOk()
            ->assertSee($publicPlan->name)
            ->assertDontSee($collectivePlan->name);

        $this->actingAs($student)->get(route('student.program.show', $collectivePlan->id))->assertNotFound();
        $this->actingAs($student)->post(route('student.program.enroll', $collectivePlan->id))->assertNotFound();
        $this->actingAs($student)->post(route('upgrade.checkout', $collectivePlan->slug))->assertNotFound();

        $this->assertDatabaseMissing('program_enrollments', ['user_id' => $student->id, 'plan_id' => $collectivePlan->id]);
    }

    public function test_collective_account_only_accesses_content_of_its_program(): void
    {
        $collectivePlan = $this->createPlan('Program Kelas 10 Mitra', true);
        $publicPlan = $this->createPlan('Program Umum', false);
        $account = $this->createCollectiveAccount($collectivePlan);

        $ownCourse = $this->createCourse('Kelas Khusus Mitra', $collectivePlan);
        $publicCourse = $this->createCourse('Kelas Program Umum', $publicPlan);
        $generalCourse = $this->createCourse('Kelas Umum Tanpa Program', null);
        $publicExtra = $this->createCourse('TOEFL Umum', null, Course::TYPE_EXTRA);

        $this->assertTrue($ownCourse->isAccessibleBy($account));
        $this->assertFalse($publicCourse->isAccessibleBy($account));
        $this->assertFalse($generalCourse->isAccessibleBy($account));
        $this->assertFalse($publicExtra->isAccessibleBy($account));

        $this->actingAs($account)
            ->get(route('student.course.explore'))
            ->assertOk()
            ->assertSee($ownCourse->title)
            ->assertDontSee($publicCourse->title)
            ->assertDontSee($generalCourse->title);

        $this->actingAs($account)
            ->get(route('student.extra.index'))
            ->assertOk()
            ->assertDontSee($publicExtra->title);

        $this->actingAs($account)
            ->get(route('student.program.index'))
            ->assertOk()
            ->assertSee($collectivePlan->name)
            ->assertDontSee($publicPlan->name);

        $this->actingAs($account)->get(route('student.program.show', $publicPlan->id))->assertNotFound();
        $this->actingAs($account)->get(route('student.course.show', $ownCourse->slug))->assertOk();
    }

    public function test_regular_students_cannot_see_collective_program_content(): void
    {
        $collectivePlan = $this->createPlan('Program Kelas 10 Mitra', true);
        $student = User::factory()->create(['role' => 'student']);
        $course = $this->createCourse('Kelas Khusus Mitra', $collectivePlan);
        $extra = $this->createCourse('TOEFL Khusus Mitra', $collectivePlan, Course::TYPE_EXTRA);

        $this->assertFalse($course->isAccessibleBy($student));
        $this->assertFalse($extra->isAccessibleBy($student));

        $this->actingAs($student)
            ->get(route('student.course.explore'))
            ->assertOk()
            ->assertDontSee($course->title);

        $this->actingAs($student)
            ->get(route('student.extra.index'))
            ->assertOk()
            ->assertDontSee($extra->title);
    }

    public function test_expired_or_inactive_collective_account_loses_access(): void
    {
        $plan = $this->createPlan('Program Mitra', true);
        $account = $this->createCollectiveAccount($plan, now()->subDay());
        $course = $this->createCourse('Kelas Mitra', $plan);

        $this->assertFalse($course->isAccessibleBy($account));
        $this->assertFalse($account->isPremium());

        ProgramEnrollment::where('user_id', $account->id)->update(['paid_expires_at' => now()->addMonth()]);
        $account->refresh()->update(['is_active' => false]);

        $this->assertFalse($course->isAccessibleBy($account->fresh()));
    }

    public function test_collective_login_keeps_other_devices_signed_in(): void
    {
        config(['session.driver' => 'database']);

        $plan = $this->createPlan('Program Mitra', true);
        $account = $this->createCollectiveAccount($plan);
        $this->insertSession('perangkat-lain-kolektif', $account);

        $this->post(route('login'), [
            'email' => $account->email,
            'password' => 'password',
        ])->assertRedirect();

        $this->assertAuthenticatedAs($account);
        $this->assertDatabaseHas('sessions', ['id' => 'perangkat-lain-kolektif']);
    }

    public function test_regular_student_login_still_signs_out_other_devices(): void
    {
        config(['session.driver' => 'database']);

        $student = User::factory()->create(['role' => 'student']);
        $this->insertSession('perangkat-lain-siswa', $student);

        $this->post(route('login'), [
            'email' => $student->email,
            'password' => 'password',
        ])->assertRedirect();

        $this->assertAuthenticatedAs($student);
        $this->assertDatabaseMissing('sessions', ['id' => 'perangkat-lain-siswa']);
    }

    public function test_inactive_collective_account_cannot_login(): void
    {
        $plan = $this->createPlan('Program Mitra', true);
        $account = $this->createCollectiveAccount($plan);
        $account->update(['is_active' => false]);

        $this->post(route('login'), [
            'email' => $account->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_collective_account_cannot_change_shared_account_data(): void
    {
        $plan = $this->createPlan('Program Mitra', true);
        $account = $this->createCollectiveAccount($plan);

        $this->actingAs($account)->get(route('upgrade.index'))->assertRedirect(route('dashboard'));
        $this->actingAs($account)->get(route('student.grade-change.index'))->assertRedirect(route('dashboard'));
        $this->actingAs($account)->get(route('profile.edit'))->assertRedirect(route('dashboard'));
        $this->actingAs($account)->post(route('student.settings.password'), [
            'current_password' => 'password',
            'password' => 'diganti123',
            'password_confirmation' => 'diganti123',
        ])->assertRedirect(route('dashboard'));

        $this->assertTrue(Hash::check('password', $account->fresh()->password));

        $this->actingAs($account)
            ->get(route('student.settings.index'))
            ->assertOk()
            ->assertSee('Akun Kolektif')
            ->assertDontSee(route('student.settings.password'), false);
    }

    public function test_each_participant_of_collective_account_gets_own_tryout_attempt(): void
    {
        $plan = $this->createPlan('Program Mitra', true);
        $account = $this->createCollectiveAccount($plan);
        [$tryout, $question] = $this->createTryout($plan);

        // Peserta 1: wajib isi nama dulu.
        $this->actingAs($account)
            ->get(route('student.tryout.start', $tryout->id))
            ->assertOk()
            ->assertViewIs('student.tryout.participant');

        $this->actingAs($account)
            ->post(route('student.tryout.participant', $tryout->id), ['participant_name' => '  Budi   Santoso '])
            ->assertRedirect(route('student.tryout.start', $tryout->id));

        $budi = UserTryoutAttempt::where('participant_name', 'Budi Santoso')->firstOrFail();

        $this->actingAs($account)
            ->get(route('student.tryout.start', $tryout->id))
            ->assertOk()
            ->assertViewIs('student.tryout.exam')
            ->assertViewHas('attempt', fn ($attempt) => $attempt->id === $budi->id);

        // Peserta 2 di perangkat lain (session berbeda) tidak memakai attempt Budi.
        $this->flushSession();

        $this->actingAs($account)
            ->get(route('student.tryout.start', $tryout->id))
            ->assertViewIs('student.tryout.participant');

        $this->actingAs($account)
            ->post(route('student.tryout.participant', $tryout->id), ['participant_name' => 'Siti'])
            ->assertRedirect(route('student.tryout.start', $tryout->id));

        $siti = UserTryoutAttempt::where('participant_name', 'Siti')->firstOrFail();
        $this->assertNotSame($budi->id, $siti->id);
        $this->assertSame(2, UserTryoutAttempt::where('user_id', $account->id)->whereNull('submitted_at')->count());

        $this->actingAs($account)
            ->post(route('student.tryout.submit', $siti->id), ['answers' => [$question->id => 'a']])
            ->assertRedirect(route('student.tryout.result', $siti->id));

        $this->assertNotNull($siti->fresh()->submitted_at);
        $this->assertNull($budi->fresh()->submitted_at);
        $this->assertSame(0, LeaderboardScore::where('user_id', $account->id)->count());

        // Setelah selesai, peserta berikutnya di perangkat yang sama isi nama lagi.
        $this->actingAs($account)
            ->get(route('student.tryout.start', $tryout->id))
            ->assertViewIs('student.tryout.participant')
            ->assertSee('value="Siti"', false);

        $this->actingAs($account)
            ->get(route('student.tryout.history'))
            ->assertOk()
            ->assertSee('Siti');
    }

    public function test_regular_student_tryout_flow_is_unchanged(): void
    {
        $plan = $this->createPlan('Program Umum', false);
        $student = User::factory()->create(['role' => 'student']);
        ProgramEnrollment::create([
            'user_id' => $student->id,
            'plan_id' => $plan->id,
            'status' => ProgramEnrollment::STATUS_FREE,
            'enrolled_at' => now(),
        ]);
        [$tryout] = $this->createTryout($plan);

        $this->actingAs($student)
            ->get(route('student.tryout.start', $tryout->id))
            ->assertOk()
            ->assertViewIs('student.tryout.exam');

        $this->actingAs($student)
            ->post(route('student.tryout.participant', $tryout->id), ['participant_name' => 'Iseng'])
            ->assertNotFound();
    }

    public function test_leaderboard_excludes_collective_accounts(): void
    {
        $plan = $this->createPlan('Program Mitra', true);
        $account = $this->createCollectiveAccount($plan);
        $student = User::factory()->create(['role' => 'student', 'name' => 'Siswa Juara']);

        LeaderboardScore::insert([
            ['user_id' => $account->id, 'subject_id' => null, 'total_score' => 999, 'updated_at' => now()],
            ['user_id' => $student->id, 'subject_id' => null, 'total_score' => 50, 'updated_at' => now()],
        ]);

        $this->actingAs($student)
            ->get(route('student.leaderboard.index'))
            ->assertOk()
            ->assertSee('Siswa Juara')
            ->assertDontSee($account->name);
    }

    public function test_admin_collective_pages_render_and_update_account(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $plan = $this->createPlan('Program Mitra', true);
        $otherPlan = $this->createPlan('Program Mitra Lanjutan', true);
        $account = $this->createCollectiveAccount($plan);
        [$tryout] = $this->createTryout($plan);
        $attempt = UserTryoutAttempt::create([
            'user_id' => $account->id,
            'tryout_id' => $tryout->id,
            'participant_name' => 'Rina Absen 12',
            'started_at' => now()->subHour(),
            'submitted_at' => now(),
            'score' => 1,
            'correct_count' => 1,
            'rank_at_submit' => 1,
        ]);

        $this->actingAs($admin)->get(route('admin.collective-accounts.create'))->assertOk()->assertSee($plan->name);
        $this->actingAs($admin)->get(route('admin.collective-accounts.edit', $account))->assertOk();
        $this->actingAs($admin)->get(route('admin.collective-accounts.show', $account))->assertOk()->assertSee('Rina Absen 12');
        $this->actingAs($admin)->get(route('admin.plans.index'))->assertOk()->assertSee('Khusus Kolektif');
        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()->assertSee('Kolektif');
        $this->actingAs($admin)->get(route('admin.tryout-results.index', ['search' => 'Rina']))->assertOk()->assertSee('Rina Absen 12');
        $this->actingAs($admin)->get(route('admin.tryout-results.show', $attempt))->assertOk()->assertSee('Rina Absen 12');

        $this->actingAs($admin)->put(route('admin.collective-accounts.update', $account), [
            'name' => 'Akun Kolektif Kelas 10 (Baru)',
            'email' => $account->email,
            'password' => '',
            'plan_id' => $otherPlan->id,
            'expires_at' => now()->addMonths(6)->toDateString(),
            'is_active' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.collective-accounts.show', $account));

        $this->assertSame('Akun Kolektif Kelas 10 (Baru)', $account->fresh()->name);
        $this->assertTrue(Hash::check('password', $account->fresh()->password));
        $this->assertSame([$otherPlan->id], ProgramEnrollment::where('user_id', $account->id)->pluck('plan_id')->map(fn ($id) => (int) $id)->all());

        $this->actingAs($admin)
            ->patch(route('admin.collective-accounts.toggle-active', $account))
            ->assertSessionHas('success');
        $this->assertFalse($account->fresh()->is_active);
    }

    public function test_collective_student_pages_render(): void
    {
        $plan = $this->createPlan('Program Mitra', true);
        $account = $this->createCollectiveAccount($plan);
        [$tryout, $question] = $this->createTryout($plan);
        $this->createCourse('Kelas Mitra', $plan);

        $this->actingAs($account)->post(route('student.tryout.participant', $tryout->id), ['participant_name' => 'Doni']);
        $attempt = UserTryoutAttempt::where('participant_name', 'Doni')->firstOrFail();
        $this->actingAs($account)->post(route('student.tryout.submit', $attempt->id), ['answers' => [$question->id => 'b']]);

        $this->actingAs($account)->get(route('dashboard'))->assertOk()->assertSee('Akun Kolektif')->assertDontSee('Upgrade Sekarang');
        $this->actingAs($account)->get(route('student.program.show', $plan->id))->assertOk()->assertSee('Program Khusus')->assertDontSee('Upgrade Berbayar');
        $this->actingAs($account)->get(route('student.tryout.index'))->assertOk()->assertSee($tryout->title);
        $this->actingAs($account)->get(route('student.tryout.result', $attempt->id))->assertOk()->assertSee('Peserta: Doni');
        $this->actingAs($account)->get(route('student.tryout.history', ['peserta' => 'Doni']))->assertOk()->assertSee('Doni');
        $this->actingAs($account)->get(route('student.pembahasan.index'))->assertOk();
        $this->actingAs($account)->get(route('student.live.index'))->assertOk();
        $this->actingAs($account)->get(route('student.pdf.index'))->assertOk();
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function createPlan(string $name, bool $collective, array $attributes = []): SubscriptionPlan
    {
        return SubscriptionPlan::create([
            'name' => $name,
            'slug' => \Illuminate\Support\Str::slug($name).'-'.uniqid(),
            'is_collective' => $collective,
            'duration_months' => 3,
            'price' => 100000,
            'original_price' => 150000,
            'is_active' => true,
            ...$attributes,
        ]);
    }

    private function createCollectiveAccount(SubscriptionPlan $plan, $expiresAt = null): User
    {
        $account = User::factory()->create([
            'role' => 'student',
            'is_collective' => true,
            'name' => 'Akun Kolektif Kelas 10',
        ]);

        ProgramEnrollment::create([
            'user_id' => $account->id,
            'plan_id' => $plan->id,
            'status' => ProgramEnrollment::STATUS_PAID,
            'enrolled_at' => now(),
            'paid_at' => now(),
            'paid_expires_at' => $expiresAt ?? now()->addMonths(3),
        ]);

        return $account;
    }

    private function createCourse(string $title, ?SubscriptionPlan $plan, string $type = Course::TYPE_REGULAR): Course
    {
        return Course::create([
            'subject_id' => $this->subject()->id,
            'mentor_id' => User::factory()->create(['role' => 'mentor'])->id,
            'plan_id' => $plan?->id,
            'course_type' => $type,
            'access_tier' => 'both',
            'title' => $title,
            'slug' => \Illuminate\Support\Str::slug($title).'-'.uniqid(),
            'is_premium' => false,
            'is_published' => true,
        ]);
    }

    private function createTryout(SubscriptionPlan $plan): array
    {
        $tryout = Tryout::create([
            'title' => 'Tryout Mitra 1',
            'slug' => 'tryout-mitra-'.uniqid(),
            'subject_id' => $this->subject()->id,
            'plan_id' => $plan->id,
            'access_tier' => 'both',
            'duration_minutes' => 60,
            'total_questions' => 1,
            'is_premium' => false,
            'is_published' => true,
        ]);

        $question = TryoutQuestion::create([
            'tryout_id' => $tryout->id,
            'subject_id' => $this->subject()->id,
            'question_type' => 'single',
            'question_text' => 'Berapa 1 + 1?',
            'option_a' => '2',
            'option_b' => '3',
            'option_c' => '4',
            'option_d' => '5',
            'correct_answer' => 'a',
            'order' => 1,
        ]);

        return [$tryout, $question];
    }

    private function subject(): Subject
    {
        return Subject::firstOrCreate(
            ['slug' => 'matematika'],
            ['name' => 'Matematika', 'is_active' => true]
        );
    }

    private function insertSession(string $id, User $user): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => base64_encode(serialize([])),
            'last_activity' => now()->timestamp,
        ]);
    }
}
