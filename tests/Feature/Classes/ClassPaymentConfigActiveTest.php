<?php

namespace Tests\Feature\Classes;

use App\Models\ClassCategoryFeeOption;
use App\Models\ClassPaymentConfig;
use App\Models\Payment;
use App\Models\StudentClass;
use App\Services\Web\Payment\PaymentSplitSnapshotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * A class's payment configuration is on exactly when the class is on.
 * Before: a class turned off and on again from the edit form kept its
 * configuration off, and every payment failed with "No active payment
 * configuration found for this class" while the list showed "Active".
 */
class ClassPaymentConfigActiveTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    private StudentClass $class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildInstitute();
        $this->class = StudentClass::findOrFail($this->inst['c1']);
    }

    private function config(): ClassPaymentConfig
    {
        return ClassPaymentConfig::where('student_class_id', $this->class->id)->firstOrFail();
    }

    /** The edit form, as the class page sends it. */
    private function saveForm(bool $active): void
    {
        $option = ClassCategoryFeeOption::query()
            ->whereHas('classCategoryFee', fn ($q) => $q->where('student_class_id', $this->class->id))
            ->firstOrFail();
        $theory = (int) DB::table('class_categories')->where('category_name', 'Theory')->value('id');

        $this->actingAs($this->inst['admin'])->put(route('student-classes.update', $this->class), [
            'branch_id' => $this->class->branch_id,
            'class_name' => $this->class->class_name,
            'class_type' => 'offline',
            'medium' => 'Sinhala',
            'teacher_id' => $this->class->teacher_id,
            'grade_id' => $this->class->grade_id,
            'subject_id' => $this->class->subject_id,
            'teacher_percentage' => 60,
            'organizer_percentage' => 0,
            'institution_percentage' => 40,
            'effective_from' => '2026-01-01',
            'is_active' => $active ? 1 : 0,
            'fees' => [[
                'id' => $option->class_category_fee_id, 'category_id' => $theory, 'is_active' => 1, 'default' => 1,
                'options' => [['id' => $option->id, 'label' => $option->label, 'fee' => $option->fee, 'is_active' => 1]],
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect(route('student-classes.index'));
    }

    private int $months = 0;

    /** A payment for a new month each time (one completed payment per class + month). */
    private function pay(): Payment
    {
        $id = DB::table('payments')->insertGetId([
            'branch_id' => $this->inst['b1'], 'student_id' => $this->inst['s1'], 'student_class_enrollment_id' => $this->inst['e1'],
            'user_id' => $this->inst['cashier']->id, 'amount' => 2000, 'paid_at' => now(), 'payment_month' => now()->startOfMonth()->addMonths($this->months++)->toDateString(),
            'payment_method' => 'cash', 'status' => 'completed', 'receipt_number' => 'RX' . uniqid(),
        ]);

        $payment = Payment::findOrFail($id);
        app(PaymentSplitSnapshotService::class)->createForPayment($payment);

        return $payment;
    }

    public function test_turning_a_class_off_and_on_from_the_edit_form_keeps_payments_working(): void
    {
        $this->saveForm(false);
        $this->assertFalse((bool) $this->config()->is_active);

        $this->saveForm(true);

        $this->assertTrue((bool) $this->config()->is_active);
        $this->pay();
        $this->assertDatabaseCount('payment_split_snapshots', 1);
    }

    public function test_saving_a_class_mends_a_configuration_left_off(): void
    {
        // The Maths G6 (2027) case: class on, its configuration off.
        $this->config()->update(['is_active' => false]);

        try {
            $this->pay();
            $this->fail('A payment should need an active configuration.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('No active payment configuration', $e->getMessage());
        }

        $this->saveForm(true);

        $this->assertTrue((bool) $this->config()->is_active);
        $this->pay();
    }

    public function test_any_change_of_the_class_switch_follows_to_the_configuration(): void
    {
        // CSV import and others change the class row directly.
        $this->class->update(['is_active' => false]);
        $this->assertFalse((bool) $this->config()->is_active);

        $this->class->update(['is_active' => true]);
        $this->assertTrue((bool) $this->config()->is_active);

        // Other changes leave it alone.
        $this->config()->update(['is_active' => false]);
        $this->class->update(['class_name' => 'Maths 10 CMB (renamed)']);
        $this->assertFalse((bool) $this->config()->is_active);
    }

    public function test_the_list_toggle_still_turns_both_off_and_on(): void
    {
        $this->actingAs($this->inst['admin'])->patch(route('student-classes.toggleActive', $this->class));
        $this->assertFalse((bool) $this->class->fresh()->is_active);
        $this->assertFalse((bool) $this->config()->is_active);

        $this->actingAs($this->inst['admin'])->patch(route('student-classes.toggleActive', $this->class));
        $this->assertTrue((bool) $this->class->fresh()->is_active);
        $this->assertTrue((bool) $this->config()->is_active);
    }

    public function test_the_class_list_shows_payments_off(): void
    {
        $this->actingAs($this->inst['admin'])->get(route('student-classes.index'))->assertOk()->assertDontSee('Payments off');

        $this->config()->update(['is_active' => false]);

        $this->actingAs($this->inst['admin'])->get(route('student-classes.index'))->assertOk()->assertSee('Payments off');
    }

    public function test_an_active_class_is_saved_as_ongoing_when_edited(): void
    {
        // Before: the read-only switch was never sent, so every edit turned it off.
        DB::table('student_classes')->where('id', $this->class->id)->update(['is_ongoing' => true]);

        $this->saveForm(true);
        $this->assertTrue((bool) $this->class->fresh()->is_ongoing);

        $this->saveForm(false);
        $this->assertFalse((bool) $this->class->fresh()->is_ongoing, 'an inactive class is not ongoing');

        $this->saveForm(true);
        $this->assertTrue((bool) $this->class->fresh()->is_ongoing);
    }

    public function test_a_new_active_class_is_ongoing(): void
    {
        $theory = (int) DB::table('class_categories')->where('category_name', 'Theory')->value('id');

        $this->actingAs($this->inst['admin'])->post(route('student-classes.store'), [
            'branch_id' => $this->inst['b1'],
            'class_name' => 'Maths G6 (2027)',
            'class_type' => 'offline',
            'medium' => 'Sinhala',
            'teacher_id' => $this->inst['teacher'],
            'grade_id' => DB::table('grades')->value('id'),
            'subject_id' => DB::table('subjects')->value('id'),
            'teacher_percentage' => 80,
            'organizer_percentage' => 0,
            'institution_percentage' => 20,
            'is_active' => 1,
            'fees' => [['category_id' => $theory, 'default' => 1, 'options' => [['label' => 'Normal', 'fee' => 1000]]]],
        ])->assertSessionHasNoErrors();

        $class = StudentClass::where('class_name', 'Maths G6 (2027)')->firstOrFail();
        $this->assertTrue((bool) $class->is_ongoing);
        $this->assertTrue((bool) ClassPaymentConfig::where('student_class_id', $class->id)->value('is_active'));
    }

    public function test_the_one_time_fix_turns_on_configurations_of_active_classes_only(): void
    {
        $this->config()->update(['is_active' => false]);

        $other = StudentClass::findOrFail($this->inst['c2']);
        DB::table('student_classes')->where('id', $other->id)->update(['is_active' => false]);
        DB::table('class_payment_configs')->where('student_class_id', $other->id)->update(['is_active' => false]);

        $migration = require database_path('migrations/2026_12_30_000001_turn_on_payment_configs_of_active_classes.php');
        $migration->up();

        $this->assertTrue((bool) $this->config()->is_active);
        $this->assertFalse((bool) ClassPaymentConfig::where('student_class_id', $other->id)->value('is_active'));
        $this->assertEquals(60, $this->config()->teacher_percentage);
    }
}
