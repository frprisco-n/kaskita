<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\BillMember;
use App\Models\Member;
use App\Models\Payment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TimezoneConfigurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_application_php_and_database_timezone_configurations_are_aligned_for_wib(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
        $this->assertSame('Asia/Jakarta', date_default_timezone_get());
        $this->assertSame('+07:00', config('database.connections.mysql.timezone'));
        $this->assertSame('+07:00', config('database.connections.mariadb.timezone'));
    }

    public function test_mysql_session_timezone_applies_configured_offset_on_fresh_connection(): void
    {
        $activeSessionTimezone = DB::selectOne('SELECT @@session.time_zone AS tz')?->tz;
        $this->assertSame('+07:00', $activeSessionTimezone);

        $connectionName = 'mysql_timezone_verification';
        $baseConfig = config('database.connections.mysql');

        try {
            config()->set("database.connections.{$connectionName}", array_merge($baseConfig, [
                'timezone' => '+00:00',
            ]));
            DB::purge($connectionName);

            $utcSessionTimezone = DB::connection($connectionName)
                ->selectOne('SELECT @@session.time_zone AS tz')?->tz;
            $this->assertSame('+00:00', $utcSessionTimezone);

            config()->set("database.connections.{$connectionName}", $baseConfig);
            DB::purge($connectionName);

            $wibSessionTimezone = DB::connection($connectionName)
                ->selectOne('SELECT @@session.time_zone AS tz')?->tz;
            $this->assertSame('+07:00', $wibSessionTimezone);
        } finally {
            DB::purge($connectionName);
        }
    }

    public function test_early_morning_wib_boundary_handles_due_dates_publish_readiness_dashboard_and_utc_epochs(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create([
            'membership_status' => 'active',
        ]);

        // 2026-07-10 00:30:00 WIB equals 2026-07-09 17:30:00 UTC (epoch 1783618200).
        $wibBoundary = Carbon::create(2026, 7, 10, 0, 30, 0, 'Asia/Jakarta');
        $expectedEpoch = $wibBoundary->timestamp;
        Carbon::setTestNow($wibBoundary);

        try {
            $yesterdayDraft = Bill::factory()->create([
                'title' => 'Draft Kemarin WIB',
                'amount' => '50000.00',
                'due_date' => '2026-07-09',
                'created_by' => $admin->id,
            ]);
            BillMember::factory()->for($yesterdayDraft)->for($member)->create();

            $this->actingAs($admin)
                ->patch(route('admin.bills.publish', $yesterdayDraft))
                ->assertRedirect(route('admin.bills.show', $yesterdayDraft))
                ->assertSessionHas('error');

            $yesterdayDraft->refresh();
            $this->assertSame('draft', $yesterdayDraft->status);
            $this->assertNull($yesterdayDraft->published_at);

            $todayDraft = Bill::factory()->create([
                'title' => 'Draft Hari Ini WIB',
                'amount' => '75000.00',
                'due_date' => '2026-07-10',
                'created_by' => $admin->id,
            ]);
            BillMember::factory()->for($todayDraft)->for($member)->create();

            $this->actingAs($admin)
                ->patch(route('admin.bills.publish', $todayDraft))
                ->assertRedirect(route('admin.bills.show', $todayDraft))
                ->assertSessionHas('status');

            $todayDraft->refresh();
            $this->assertSame('published', $todayDraft->status);
            $this->assertNotNull($todayDraft->published_at);
            $this->assertSame('Asia/Jakarta', $todayDraft->published_at->timezoneName);
            $this->assertSame('2026-07-10 00:30:00', $todayDraft->published_at->format('Y-m-d H:i:s'));
            $this->assertSame($expectedEpoch, $todayDraft->published_at->timestamp);

            $storedPublishedEpoch = (int) DB::table('bills')
                ->where('id', $todayDraft->id)
                ->selectRaw('UNIX_TIMESTAMP(published_at) AS epoch')
                ->value('epoch');
            $this->assertSame($expectedEpoch, $storedPublishedEpoch);

            $overduePublishedBill = Bill::factory()->published($wibBoundary->copy()->subDays(2))->create([
                'title' => 'Tagihan Terlambat WIB',
                'amount' => '60000.00',
                'due_date' => '2026-07-09',
                'created_by' => $admin->id,
            ]);
            $overdueObligation = BillMember::factory()->for($overduePublishedBill)->for($member)->create();

            $payment = Payment::factory()->for($overdueObligation)->pending()->create([
                'amount' => '60000.00',
                'created_at' => $wibBoundary,
                'updated_at' => $wibBoundary,
            ]);

            $storedPaymentEpoch = (int) DB::table('payments')
                ->where('id', $payment->id)
                ->selectRaw('UNIX_TIMESTAMP(created_at) AS epoch')
                ->value('epoch');
            $this->assertSame($expectedEpoch, $storedPaymentEpoch);

            $reloadedPayment = Payment::query()->findOrFail($payment->id);
            $this->assertSame('Asia/Jakarta', $reloadedPayment->created_at->timezoneName);
            $this->assertSame('2026-07-10 00:30:00', $reloadedPayment->created_at->format('Y-m-d H:i:s'));
            $this->assertSame($expectedEpoch, $reloadedPayment->created_at->timestamp);

            $dashboardResponse = $this->actingAs($memberUser)
                ->withoutVite()
                ->get(route('member.dashboard'));

            $dashboardResponse->assertOk();
            $dashboardResponse->assertViewHas('summary', function (array $summary): bool {
                return $summary['unpaid_obligations_count'] === 2
                    && $summary['overdue_obligations_count'] === 1
                    && $summary['due_soon_obligations_count'] === 1;
            });
            $dashboardResponse->assertSee('10 Jul 2026 00:30');
            $dashboardResponse->assertDontSee('09 Jul 2026 17:30');
        } finally {
            Carbon::setTestNow();
        }
    }
}
