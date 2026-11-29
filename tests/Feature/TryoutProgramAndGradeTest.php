<?php

namespace Tests\Feature;

use App\Models\Grade;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\Tryout;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TryoutProgramAndGradeTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_assign_a_master_grade_and_profile_edits_preserve_it(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $grade = Grade::create(['name' => 'SMP Delapan', 'code' => 'smp-delapan', 'is_active' => true]);
        $data = ['name' => 'Siswa Demo', 'email' => 'murid@example.test', 'role' => 'student',
            'phone' => '081234567890', 'password' => 'password123', 'grade_id' => $grade->id];

        $this->actingAs($admin)->get(route('admin.users.create'))->assertOk()->assertSee($grade->name);
        $this->post(route('admin.users.store'), $data)->assertSessionHasNoErrors();
        $student = User::whereEmail($data['email'])->firstOrFail();
        $this->assertEquals($grade->id, $student->grade_id);
        $this->get(route('admin.users.edit', $student))->assertOk()->assertSee($grade->name);
        $this->actingAs($student)->get(route('student.settings.index'))->assertOk()->assertSee('SMP Delapan');
        $this->actingAs($admin);
        $next = Grade::where('code', '11')->firstOrFail();
        $this->put(route('admin.users.update', $student), array_merge($data, ['grade_id' => $next->id]))
            ->assertSessionHasNoErrors();
        $this->actingAs($student->fresh())->post(route('student.settings.profile'), ['name' => 'Nama Baru'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['id' => $student->id, 'grade_id' => $next->id, 'grade' => '11']);
    }

    public function test_first_grade_choice_uses_master_and_subsequent_changes_need_approval(): void
    {
        $student = User::factory()->create(['role' => 'student', 'grade_id' => null, 'grade_locked' => false]);
        $grade = Grade::create(['name' => 'Kelas Persiapan', 'code' => 'persiapan', 'is_active' => true]);
        $this->actingAs($student)->get(route('student.settings.index'))->assertOk()->assertSee($grade->name);
        $this->post(route('student.settings.profile'), ['name' => $student->name, 'grade_id' => $grade->id])
            ->assertSessionHasNoErrors();
        $this->post(route('student.settings.profile'), [
            'name' => $student->name, 'grade_id' => Grade::where('code', '11')->value('id'),
        ])->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $student->id, 'grade_id' => $grade->id, 'grade_locked' => true]);
    }

    public function test_free_tryout_is_discoverable_and_paid_attempt_requires_program_activation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $grade = Grade::where('code', '11')->firstOrFail();
        $student = User::factory()->create(['role' => 'student', 'grade_id' => $grade->id, 'grade' => '11']);
        $this->actingAs($admin)->post(route('admin.plans.store'), [
            'name' => 'Program Ujian', 'duration_months' => 1, 'price' => 50000,
            'original_price' => 50000, 'is_tryout_only' => 1, 'grade_ids' => [$grade->id],
        ])->assertSessionHasNoErrors();
        $plan = SubscriptionPlan::whereName('Program Ujian')->firstOrFail();
        $this->assertTrue($plan->is_tryout_only);
        $types = ['Gratis Latihan' => 'free', 'Semua Peserta' => 'both', 'Paket Lanjutan' => 'paid'];
        $items = [];
        foreach ($types as $title => $tier) {
            $items[$tier] = Tryout::create(['title' => $title, 'slug' => $tier, 'plan_id' => $plan->id,
                'grade_id' => $grade->id, 'access_tier' => $tier, 'is_premium' => $tier !== 'paid',
                'is_published' => true, 'duration_minutes' => 30]);
        }

        $this->actingAs($student)->get(route('student.tryout.index', ['filter' => 'gratis']))->assertOk()
            ->assertSee('Gratis Latihan')->assertSee('Semua Peserta')->assertDontSee('Paket Lanjutan');
        $this->get(route('student.tryout.start', $items['free']->id))->assertOk()->assertViewIs('student.tryout.exam');
        $this->assertDatabaseHas('program_enrollments', ['plan_id' => $plan->id, 'user_id' => $student->id, 'status' => 'free']);
        $this->get(route('student.program.show', $plan))->assertOk()->assertSee('Upgrade Berbayar')
            ->assertDontSee('Belum ada kelas di program ini');
        $this->get(route('student.tryout.start', $items['paid']->id))->assertRedirect(route('student.program.show', $plan));
        $this->post(route('upgrade.checkout', $plan->slug))->assertRedirect();
        $order = Subscription::where('user_id', $student->id)->where('plan_id', $plan->id)->firstOrFail();
        $this->assertSame('pending', $order->status);
        $this->get(route('student.tryout.start', $items['paid']->id))->assertRedirect();
        $this->actingAs($admin)->patch(route('admin.subscriptions.activate', $order))->assertRedirect();
        $this->actingAs($student->fresh())->get(route('student.tryout.start', $items['paid']->id))
            ->assertOk()->assertViewIs('student.tryout.exam');

        // Akses program mengikuti pilihan di pivot walau kolom lama belum selaras.
        $otherGrade = Grade::where('code', '10')->firstOrFail();
        $plan->update(['grade_id' => $otherGrade->id]);
        $items['free']->update(['grade_id' => null]);
        $other = User::factory()->create(['grade_id' => $otherGrade->id, 'role' => 'student']);
        $this->actingAs($other)->get(route('student.tryout.index'))->assertOk()->assertDontSee('Gratis Latihan');
        $this->get(route('student.tryout.start', $items['free']->id))->assertNotFound();
    }
}
