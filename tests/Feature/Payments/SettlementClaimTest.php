<?php

namespace Tests\Feature\Payments;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Settlement;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Klaim dana payment gateway dari Admin mitra ke Super Admin.
 */
class SettlementClaimTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');
    }

    /**
     * @return array{0: Tenant, 1: User, 2: Customer, 3: Invoice}
     */
    protected function tenantWithInvoice(): array
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();
        $customer = Customer::factory()->forTenant($tenant)->create([
            'name' => 'Budi Santoso',
            'internet_number' => 'budi01',
        ]);
        $invoice = Invoice::factory()->forCustomer($customer)->period(2026, 7)->create([
            'base_amount' => 150000,
            'due_date' => '2026-07-05',
        ]);

        return [$tenant, $admin, $customer, $invoice];
    }

    /**
     * Buat pembayaran dengan status & metode tertentu pada bulan tertentu.
     */
    protected function payment(
        Invoice $invoice,
        string $method,
        string $status,
        float $amount,
        string $paidAt = '2026-07-10 10:00:00',
        ?string $channel = null,
    ): Payment {
        return Payment::factory()->forInvoice($invoice)->create([
            'method' => $method,
            'channel' => $channel,
            'provider' => $method === Payment::METHOD_GATEWAY ? Payment::PROVIDER_MIDTRANS : null,
            'status' => $status,
            'amount' => $amount,
            'paid_at' => $status === Payment::STATUS_PAID ? Carbon::parse($paidAt) : null,
            'payment_number' => 'PAY/TEST/'.strtoupper(substr(md5($method.$status.$amount.$paidAt), 0, 6)),
        ]);
    }

    public function test_preview_counts_only_paid_gateway_payments(): void
    {
        [$tenant, $admin, , $invoice] = $this->tenantWithInvoice();

        $this->payment($invoice, Payment::METHOD_GATEWAY, Payment::STATUS_PAID, 150000, channel: 'qris');
        $this->payment($invoice, Payment::METHOD_GATEWAY, Payment::STATUS_PAID, 200000, '2026-07-11 09:00:00', 'va_bca');
        // Tidak boleh ikut: tunai, transfer manual, dan gateway yang masih pending.
        $this->payment($invoice, Payment::METHOD_CASH, Payment::STATUS_PAID, 999000);
        $this->payment($invoice, Payment::METHOD_TRANSFER, Payment::STATUS_PAID, 888000);
        $this->payment($invoice, Payment::METHOD_GATEWAY, Payment::STATUS_PENDING, 777000);

        $response = $this->actingAs($admin)
            ->post(route('admin.claims.preview'), ['period_month' => 7, 'period_year' => 2026])
            ->assertOk();

        $preview = $response->viewData('preview');

        $this->assertSame(2, $preview['count']);
        $this->assertEquals(350000, $preview['amount']);
    }

    public function test_admin_can_submit_claim_and_payments_are_locked(): void
    {
        [$tenant, $admin, , $invoice] = $this->tenantWithInvoice();

        $first = $this->payment($invoice, Payment::METHOD_GATEWAY, Payment::STATUS_PAID, 150000, channel: 'qris');
        $second = $this->payment($invoice, Payment::METHOD_GATEWAY, Payment::STATUS_PAID, 50000, '2026-07-12 08:00:00', 'va_bca');

        $this->actingAs($admin)
            ->post(route('admin.claims.store'), [
                'period_month' => 7,
                'period_year' => 2026,
                'notes' => 'Mohon transfer ke BCA 123',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $claim = Settlement::query()->forTenant($tenant->getKey())->firstOrFail();

        $this->assertSame(Settlement::STATUS_SUBMITTED, $claim->status);
        $this->assertEquals(200000, (float) $claim->claimed_amount);
        $this->assertSame(2, $claim->payment_count);
        $this->assertSame($admin->getKey(), $claim->requested_by);
        $this->assertStringStartsWith('CLM/202607/'.$tenant->code.'/', $claim->claim_number);

        $this->assertSame($claim->getKey(), $first->fresh()->settlement_id);
        $this->assertSame($claim->getKey(), $second->fresh()->settlement_id);
        $this->assertTrue($first->fresh()->isClaimed());
        $this->assertFalse($first->fresh()->isClaimable());
    }

    public function test_manual_payments_are_never_part_of_a_claim(): void
    {
        [$tenant, $admin, , $invoice] = $this->tenantWithInvoice();

        $this->payment($invoice, Payment::METHOD_CASH, Payment::STATUS_PAID, 150000);
        $this->payment($invoice, Payment::METHOD_TRANSFER, Payment::STATUS_PAID, 50000);

        $this->actingAs($admin)
            ->post(route('admin.claims.store'), ['period_month' => 7, 'period_year' => 2026])
            ->assertRedirect(route('admin.claims.index'))
            ->assertSessionHasErrors('settlement');

        $this->assertSame(0, Settlement::query()->withoutTenantScope()->count());
    }

    public function test_second_claim_for_the_same_open_period_is_rejected(): void
    {
        [, $admin, , $invoice] = $this->tenantWithInvoice();

        $this->payment($invoice, Payment::METHOD_GATEWAY, Payment::STATUS_PAID, 150000, channel: 'qris');

        $this->actingAs($admin)
            ->post(route('admin.claims.store'), ['period_month' => 7, 'period_year' => 2026])
            ->assertSessionHasNoErrors();

        // Pembayaran baru pada bulan yang sama, klaim lama masih berjalan.
        $this->payment($invoice, Payment::METHOD_GATEWAY, Payment::STATUS_PAID, 25000, '2026-07-20 10:00:00', 'qris');

        $this->actingAs($admin)
            ->post(route('admin.claims.store'), ['period_month' => 7, 'period_year' => 2026])
            ->assertSessionHasErrors('settlement');

        $this->assertSame(1, Settlement::query()->withoutTenantScope()->count());
    }

    public function test_admin_only_sees_claims_of_their_own_tenant(): void
    {
        [$tenantA, $adminA, , $invoiceA] = $this->tenantWithInvoice();
        Settlement::factory()->forTenant($tenantA)->period(2026, 7)->create([
            'claim_number' => 'CLM/202607/MTR-A/0001',
        ]);

        $tenantB = Tenant::factory()->create();
        Settlement::factory()->forTenant($tenantB)->period(2026, 7)->create([
            'claim_number' => 'CLM/202607/MTR-B/0001',
        ]);

        $this->actingAs($adminA)
            ->get(route('admin.claims.index'))
            ->assertOk()
            ->assertSee('CLM/202607/MTR-A/0001')
            ->assertDontSee('CLM/202607/MTR-B/0001');

        $this->assertNotNull($invoiceA);
    }

    public function test_petugas_cannot_submit_a_claim(): void
    {
        [$tenant, , , $invoice] = $this->tenantWithInvoice();
        $this->payment($invoice, Payment::METHOD_GATEWAY, Payment::STATUS_PAID, 150000, channel: 'qris');

        $petugas = User::factory()->petugas()->forTenant($tenant)->create();

        $this->actingAs($petugas)
            ->post(route('admin.claims.store'), ['period_month' => 7, 'period_year' => 2026])
            ->assertForbidden();
    }

    public function test_admin_cannot_open_superadmin_review_routes(): void
    {
        [$tenant, $admin] = $this->tenantWithInvoice();
        $claim = Settlement::factory()->forTenant($tenant)->period(2026, 7)->create();

        $this->actingAs($admin)
            ->get(route('admin.settlements.review.index'))
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('admin.settlements.review.handle', $claim), ['action' => 'approve'])
            ->assertForbidden();
    }

    public function test_superadmin_can_approve_and_mark_the_claim_paid(): void
    {
        [$tenant, $admin, , $invoice] = $this->tenantWithInvoice();
        $payment = $this->payment($invoice, Payment::METHOD_GATEWAY, Payment::STATUS_PAID, 150000, channel: 'qris');

        $this->actingAs($admin)
            ->post(route('admin.claims.store'), ['period_month' => 7, 'period_year' => 2026]);

        $claim = Settlement::query()->forTenant($tenant->getKey())->firstOrFail();
        $superadmin = User::factory()->superadmin()->create();

        $this->actingAs($superadmin)
            ->post(route('admin.settlements.review.handle', $claim), ['action' => 'approve'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(Settlement::STATUS_APPROVED, $claim->fresh()->status);
        $this->assertSame($superadmin->getKey(), $claim->fresh()->reviewed_by);

        $this->actingAs($superadmin)
            ->post(route('admin.settlements.review.handle', $claim), [
                'action' => 'pay',
                'transfer_reference' => 'TRF-20260710-001',
                'proof' => UploadedFile::fake()->image('bukti-transfer.jpg'),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $claim->refresh();

        $this->assertSame(Settlement::STATUS_PAID, $claim->status);
        $this->assertNotNull($claim->paid_at);
        $this->assertSame('TRF-20260710-001', $claim->transfer_reference);
        $this->assertNotNull($claim->proof_path);
        Storage::disk('local')->assertExists($claim->proof_path);

        // Pembayaran tetap terkait klaim yang sudah dibayar.
        $this->assertSame($claim->getKey(), $payment->fresh()->settlement_id);
    }

    public function test_rejection_releases_payments_for_a_new_claim(): void
    {
        [$tenant, $admin, , $invoice] = $this->tenantWithInvoice();
        $payment = $this->payment($invoice, Payment::METHOD_GATEWAY, Payment::STATUS_PAID, 150000, channel: 'qris');

        $this->actingAs($admin)
            ->post(route('admin.claims.store'), ['period_month' => 7, 'period_year' => 2026]);

        $claim = Settlement::query()->forTenant($tenant->getKey())->firstOrFail();
        $superadmin = User::factory()->superadmin()->create();

        $this->actingAs($superadmin)
            ->post(route('admin.settlements.review.handle', $claim), [
                'action' => 'reject',
                'rejection_reason' => 'Nominal tidak sesuai mutasi',
            ])
            ->assertSessionHasNoErrors();

        $claim->refresh();

        $this->assertSame(Settlement::STATUS_REJECTED, $claim->status);
        $this->assertSame('Nominal tidak sesuai mutasi', $claim->rejection_reason);
        $this->assertNull($payment->fresh()->settlement_id);
        $this->assertTrue($payment->fresh()->isClaimable());

        // Mitra dapat mengajukan klaim baru untuk periode yang sama.
        $this->actingAs($admin)
            ->post(route('admin.claims.store'), ['period_month' => 7, 'period_year' => 2026])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Settlement::query()->withoutTenantScope()->count());
        $this->assertSame(
            Settlement::query()->withoutTenantScope()->latest('id')->value('id'),
            $payment->fresh()->settlement_id
        );
    }

    public function test_superadmin_sees_platform_obligation_summary(): void
    {
        [$tenant, $admin, , $invoice] = $this->tenantWithInvoice();
        $this->payment($invoice, Payment::METHOD_GATEWAY, Payment::STATUS_PAID, 150000, channel: 'qris');
        $this->payment($invoice, Payment::METHOD_GATEWAY, Payment::STATUS_PAID, 100000, '2026-07-15 10:00:00', 'qris');

        $superadmin = User::factory()->superadmin()->create();

        $response = $this->actingAs($superadmin)
            ->get(route('admin.settlements.review.index'))
            ->assertOk();

        $summary = $response->viewData('summary');

        $this->assertEquals(250000, $summary['unclaimed']);
        $this->assertEquals(0, $summary['claimed_open']);

        $this->assertNotNull($tenant);
        $this->assertNotNull($admin);
    }
}
