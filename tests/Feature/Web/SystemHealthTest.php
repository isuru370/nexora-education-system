<?php

namespace Tests\Feature\Web;

use App\Mail\SystemHealthMail;
use App\Models\BackupLog;
use App\Models\User;
use App\Services\System\SystemHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/** Super Admin > System Health + the report / alert emails */
class SystemHealthTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->buildInstitute();
        config(['services.nexora.monitor_email' => 'monitor@nexorait.lk']);
    }

    protected function superAdmin(): User
    {
        $user = $this->inst['admin'];
        $type = DB::table('user_types')->where('code', 'SUPER_ADMIN')->value('id')
            ?? DB::table('user_types')->insertGetId(['code' => 'SUPER_ADMIN', 'name' => 'Super Admin']);
        $user->forceFill(['user_type_id' => $type])->save();

        return $user->fresh();
    }

    private function check(array $snapshot, string $key): array
    {
        return collect($snapshot['checks'])->firstWhere('key', $key);
    }

    public function test_only_the_super_admin_sees_the_page(): void
    {
        $this->actingAs($this->inst['admin'])->get(route('system-health.index'))->assertForbidden();
        $this->actingAs($this->inst['cashier'])->get(route('system-health.index'))->assertForbidden();

        $this->actingAs($this->superAdmin())->get(route('system-health.index'))
            ->assertOk()->assertSee('Scheduler')->assertSee('Database backup')->assertSee('monitor@nexorait.lk');
    }

    public function test_scheduler_and_backup_checks(): void
    {
        $health = app(SystemHealthService::class);

        $this->assertSame('fail', $this->check($health->snapshot(), 'scheduler')['status']);
        $this->assertSame('warn', $this->check($health->snapshot(), 'backup')['status']);

        Cache::put(SystemHealthService::HEARTBEAT_KEY, now()->toIso8601String());
        BackupLog::create(['action' => 'automatic', 'status' => 'success', 'file_name' => 'b.sql.gz', 'started_at' => now()->subHour(), 'completed_at' => now()->subHour()]);

        $snapshot = $health->snapshot();
        $this->assertSame('ok', $this->check($snapshot, 'scheduler')['status']);
        $this->assertSame('ok', $this->check($snapshot, 'backup')['status']);
        $this->assertSame('ok', $this->check($snapshot, 'database')['status']);

        BackupLog::create(['action' => 'automatic', 'status' => 'failed', 'message' => 'Drive upload failed', 'started_at' => now(), 'completed_at' => now()]);
        $backup = $this->check($health->snapshot(), 'backup');
        $this->assertSame('fail', $backup['status']);
        $this->assertStringContainsString('Drive upload failed', $backup['detail']);

        // the scheduler stopped
        Cache::put(SystemHealthService::HEARTBEAT_KEY, now()->subHour()->toIso8601String());
        $this->assertSame('fail', $this->check($health->snapshot(), 'scheduler')['status']);
    }

    public function test_daily_report_and_alerts_are_emailed_once_a_day_per_problem(): void
    {
        Mail::fake();
        Cache::put(SystemHealthService::HEARTBEAT_KEY, now()->toIso8601String());
        BackupLog::create(['action' => 'automatic', 'status' => 'failed', 'message' => 'Drive upload failed', 'started_at' => now(), 'completed_at' => now()]);

        $this->artisan('nexora:health --email')->assertSuccessful();
        Mail::assertSent(SystemHealthMail::class, fn ($mail) => !$mail->onlyProblems && $mail->hasTo('monitor@nexorait.lk'));

        $this->artisan('nexora:health --alert')->assertSuccessful();
        Mail::assertSent(SystemHealthMail::class, fn ($mail) => $mail->onlyProblems
            && collect($mail->health['checks'])->pluck('key')->contains('backup')
            && !collect($mail->health['checks'])->pluck('key')->contains('scheduler'));
        $alerts = Mail::sent(SystemHealthMail::class, fn ($mail) => $mail->onlyProblems)->count();

        // the same problem again: no second alert today
        $this->artisan('nexora:health --alert')->assertSuccessful();
        $this->assertSame($alerts, Mail::sent(SystemHealthMail::class, fn ($mail) => $mail->onlyProblems)->count());

        // the email renders
        $html = (new SystemHealthMail(app(SystemHealthService::class)->snapshot()))->render();
        $this->assertStringContainsString('Database backup', $html);
    }

    public function test_no_email_address_means_no_email(): void
    {
        Mail::fake();
        config(['services.nexora.monitor_email' => '']);

        $this->artisan('nexora:health --email --alert')->assertSuccessful();
        Mail::assertNothingSent();

        $this->actingAs($this->superAdmin())->post(route('system-health.send'))->assertSessionHas('error');
    }
}
