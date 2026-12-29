<?php

namespace Tests\Feature;

use App\Support\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * Feature "lms": the NexoraLMS site reads the teachers (read only, with its
 * key), and admins get a link to the LMS. Off by default; nothing else changes.
 */
class LmsFeatureTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    private const KEY = 'test-lms-key-0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildInstitute();
        config(['services.nexora.lms_key' => self::KEY, 'services.nexora.lms_url' => 'https://savidya.nexoralms.com']);
        DB::table('teachers')->where('custom_id', 'T1')->update(['graduation_details' => 'BSc (Hons) Maths', 'experience' => '10 years']);
    }

    private function teachers(?string $key = self::KEY)
    {
        return $this->getJson('/api/lms/teachers', $key === null ? [] : ['X-Lms-Key' => $key]);
    }

    public function test_it_is_off_until_switched_on(): void
    {
        $this->assertFalse(feature('lms'));
        $this->assertArrayHasKey('lms', Features::all());
        $this->teachers()->assertNotFound();
        $this->actingAs($this->adminUser())->get('/lms')->assertNotFound();
    }

    public function test_the_lms_reads_teachers_with_the_right_key_only(): void
    {
        Features::set('lms', true);

        $this->teachers(null)->assertNotFound();
        $this->teachers('wrong')->assertNotFound();
        config(['services.nexora.lms_key' => '']);
        $this->teachers()->assertNotFound(); // no key set: never open
        config(['services.nexora.lms_key' => self::KEY]);

        $res = $this->teachers()->assertOk()->assertJson(['success' => true]);
        $t = $res->json('data.0');
        $this->assertSame(['T1', 'Nimal Perera', '0770000000', 't@test.lk', 'BSc (Hons) Maths', '10 years', ['Maths'], true],
            [$t['custom_id'], $t['name'], $t['mobile'], $t['email'], $t['qualifications'], $t['experience'], $t['subjects'], $t['is_active']]);

        // Never personal or bank details.
        foreach (['nic', 'bday', 'address1', 'account_number', 'bank_branch_id', 'gender'] as $hidden) {
            $this->assertArrayNotHasKey($hidden, $t);
        }
        $this->assertStringNotContainsString('900000000V', $res->getContent());
    }

    public function test_admins_get_a_link_to_the_lms(): void
    {
        Features::set('lms', true);

        $this->actingAs($this->adminUser())->get('/lms')->assertRedirect('https://savidya.nexoralms.com/manage');
        $this->actingAs($this->adminUser())->get(route('dashboard'))->assertSee('Online classes (LMS)');

        config(['services.nexora.lms_url' => '']);
        $this->actingAs($this->adminUser())->get('/lms')->assertNotFound();
        $this->actingAs($this->adminUser())->get(route('dashboard'))->assertDontSee('Online classes (LMS)');
    }

    private function adminUser()
    {
        return \App\Models\User::query()->where('name', 'Admin')->firstOrFail();
    }
}
