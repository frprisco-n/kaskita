<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\BillMember;
use App\Models\Member;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RupiahFormattingConsistencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_decimal_amounts_render_consistently_across_admin_and_member_pages(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->member()->create();
        $member = Member::factory()->for($memberUser)->create([
            'membership_status' => 'active',
        ]);

        $bill = Bill::factory()->published()->create([
            'title' => 'Iuran Desimal Konsisten',
            'amount' => '82500.75',
            'due_date' => now()->addDays(5)->toDateString(),
            'created_by' => $admin->id,
        ]);

        $billMember = BillMember::factory()->for($bill)->for($member)->create();

        $pendingPayment = Payment::factory()->for($billMember)->pending()->create([
            'amount' => '82500.75',
        ]);

        $adminUrls = [
            route('admin.dashboard'),
            route('admin.financial-summary.index'),
            route('admin.bills.index'),
            route('admin.bills.show', $bill),
            route('admin.payments.index'),
            route('admin.payments.show', $pendingPayment),
        ];

        foreach ($adminUrls as $url) {
            $this->actingAs($admin)
                ->withoutVite()
                ->get($url)
                ->assertOk()
                ->assertSee('Rp 82.500,75')
                ->assertDontSee('Rp 82.501');
        }

        $memberUrls = [
            route('member.dashboard'),
            route('member.bills.index'),
            route('member.bills.show', $billMember),
            route('member.payments.index'),
        ];

        foreach ($memberUrls as $url) {
            $this->actingAs($memberUser)
                ->withoutVite()
                ->get($url)
                ->assertOk()
                ->assertSee('Rp 82.500,75')
                ->assertDontSee('Rp 82.501');
        }
    }
}
