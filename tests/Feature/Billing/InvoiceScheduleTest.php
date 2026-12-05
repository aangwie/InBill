<?php

namespace Tests\Feature\Billing;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Tenant;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class InvoiceScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    protected function tenantWithCustomer(int $dueDay, ?string $slug = null): Tenant
    {
        $tenant = Tenant::factory()->create([
            'slug' => $slug,
            'settings' => ['billing_due_day' => $dueDay],
        ]);

        Customer::factory()->forTenant($tenant)->create(['monthly_fee' => 150000]);

        return $tenant;
    }

    public function test_due_date_follows_the_tenant_billing_due_day(): void
    {
        $tenant = $this->tenantWithCustomer(10);

        $this->assertSame(10, $tenant->billingDueDay());
        $this->assertSame('2026-07-10', $tenant->billingDueDateFor(2026, 7)->toDateString());
    }

    public function test_due_day_above_28_is_clamped(): void
    {
        $tenant = Tenant::factory()->create(['settings' => ['billing_due_day' => 31]]);

        $this->assertSame(28, $tenant->billingDueDay());
        $this->assertSame('2026-02-28', $tenant->billingDueDateFor(2026, 2)->toDateString());
    }

    public function test_missing_due_day_defaults_to_first_of_month(): void
    {
        $tenant = Tenant::factory()->create(['settings' => null]);

        $this->assertSame(Tenant::DEFAULT_BILLING_DUE_DAY, $tenant->billingDueDay());
        $this->assertSame('2026-03-01', $tenant->billingDueDateFor(2026, 3)->toDateString());
    }

    public function test_scheduler_command_only_generates_for_tenants_due_today(): void
    {
        $dueToday = $this->tenantWithCustomer(5, 'mitra-tanggal-5');
        $notDue = $this->tenantWithCustomer(10, 'mitra-tanggal-10');

        $this->travelTo(Carbon::parse('2026-07-05 01:00:00'));

        $this->artisan('invoices:generate')->assertExitCode(0);

        $this->assertSame(1, Invoice::query()->forTenant($dueToday->getKey())->count());
        $this->assertSame(0, Invoice::query()->forTenant($notDue->getKey())->count());
    }

    public function test_force_option_generates_for_every_tenant(): void
    {
        $first = $this->tenantWithCustomer(5, 'mitra-a');
        $second = $this->tenantWithCustomer(10, 'mitra-b');

        $this->travelTo(Carbon::parse('2026-07-20 01:00:00'));

        $this->artisan('invoices:generate', ['--force' => true])->assertExitCode(0);

        $this->assertSame(1, Invoice::query()->forTenant($first->getKey())->count());
        $this->assertSame(1, Invoice::query()->forTenant($second->getKey())->count());
    }

    public function test_command_can_target_a_single_tenant(): void
    {
        $target = $this->tenantWithCustomer(5, 'mitra-target');
        $other = $this->tenantWithCustomer(5, 'mitra-lain');

        $this->travelTo(Carbon::parse('2026-07-20 01:00:00'));

        $this->artisan('invoices:generate', ['--tenant' => 'mitra-target'])->assertExitCode(0);

        $this->assertSame(1, Invoice::query()->forTenant($target->getKey())->count());
        $this->assertSame(0, Invoice::query()->forTenant($other->getKey())->count());
    }

    public function test_dry_run_does_not_persist_invoices(): void
    {
        $tenant = $this->tenantWithCustomer(5);

        $this->travelTo(Carbon::parse('2026-07-05 01:00:00'));

        $this->artisan('invoices:generate', ['--dry-run' => true])->assertExitCode(0);

        $this->assertSame(0, Invoice::query()->forTenant($tenant->getKey())->count());
    }

    public function test_mark_overdue_command_updates_invoices_past_due_date(): void
    {
        $tenant = $this->tenantWithCustomer(5);

        $this->travelTo(Carbon::parse('2026-07-05 01:00:00'));
        $this->artisan('invoices:generate')->assertExitCode(0);

        $invoice = Invoice::query()->forTenant($tenant->getKey())->firstOrFail();
        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->status);

        // Sehari setelah jatuh tempo.
        $this->travelTo(Carbon::parse('2026-07-06 01:15:00'));
        $this->artisan('invoices:mark-overdue')->assertExitCode(0);

        $invoice->refresh();

        $this->assertSame(Invoice::STATUS_OVERDUE, $invoice->status);
        $this->assertNotNull($invoice->overdue_at);
        $this->assertSame(1, $invoice->daysLate());
    }

    public function test_effective_status_reports_overdue_even_before_the_command_runs(): void
    {
        $tenant = $this->tenantWithCustomer(5);

        $this->travelTo(Carbon::parse('2026-07-05 01:00:00'));
        $this->artisan('invoices:generate')->assertExitCode(0);

        $invoice = Invoice::query()->forTenant($tenant->getKey())->firstOrFail();

        $this->travelTo(Carbon::parse('2026-07-20 10:00:00'));

        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->status);
        $this->assertSame(Invoice::STATUS_OVERDUE, $invoice->effectiveStatus());
        $this->assertSame('Tunggakan', $invoice->statusLabel());
        $this->assertSame(15, $invoice->daysLate());
    }

    public function test_marking_invoice_paid_also_settles_carried_invoices(): void
    {
        $tenant = $this->tenantWithCustomer(1);

        $this->travelTo(Carbon::parse('2026-06-01 01:00:00'));
        $this->artisan('invoices:generate')->assertExitCode(0);

        $this->travelTo(Carbon::parse('2026-07-01 01:00:00'));
        $this->artisan('invoices:generate')->assertExitCode(0);

        $june = Invoice::query()->forTenant($tenant->getKey())->period(2026, 6)->firstOrFail();
        $july = Invoice::query()->forTenant($tenant->getKey())->period(2026, 7)->firstOrFail();

        $this->assertSame($july->getKey(), $june->carried_into_invoice_id);
        $this->assertSame(Invoice::STATUS_UNPAID, $june->status);

        $july->markPaid();

        $this->assertSame(Invoice::STATUS_PAID, $july->fresh()->status);
        $this->assertSame(Invoice::STATUS_PAID, $june->fresh()->status);
        $this->assertEquals(300000, (float) $july->fresh()->paid_amount);
    }
}
