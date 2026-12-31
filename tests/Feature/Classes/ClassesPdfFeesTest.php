<?php

namespace Tests\Feature\Classes;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * The classes PDF shows each class's fees: category and its fee options.
 */
class ClassesPdfFeesTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    public function test_pdf_lists_categories_and_fee_options(): void
    {
        $this->buildInstitute();

        $fee = DB::table('class_category_fees')->where('student_class_id', $this->inst['c1'])->value('id');
        DB::table('class_category_fee_options')->insert([
            'class_category_fee_id' => $fee, 'label' => 'Half card', 'fee' => 750, 'is_default' => false, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $classes = app(\App\Services\Web\StudentClass\StudentClassService::class);
        $this->actingAs($this->inst['admin']);

        $html = view('pdf.student-class.index', [
            'classes' => \App\Models\StudentClass::query()->whereKey($this->inst['c1'])->with([
                'branch', 'teacher', 'subject', 'grade', 'paymentConfig.organizer',
                'categoryFees' => fn ($q) => $q->with(['category:id,category_name', 'feeOptions']),
            ])->get(),
        ])->render();

        $this->assertStringContainsString('Fees (category / options)', $html);
        $this->assertStringContainsString('Theory', $html);
        $this->assertStringContainsString('Half card: Rs. 750.00', $html);

        $response = $classes->exportPdf();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
    }
}
