<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Customers\InternetNumberGenerator;
use App\Support\InternetNumber;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Penomoran internet pelanggan: kode mitra 3 digit + 8 digit angka.
 *
 * Aturan yang diuji:
 *  - nomor dibangkitkan otomatis atau diisi manual (8 atau 11 digit);
 *  - nomor unik global dan tidak pernah dipakai ulang;
 *  - kode mitra selalu 3 digit dan berbeda antar mitra.
 */
class CustomerNumberingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    /**
     * @return array{0: Tenant, 1: User}
     */
    protected function tenantWithAdmin(): array
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();

        return [$tenant, $admin];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Pelanggan Uji',
            'status' => Customer::STATUS_ACTIVE,
            'mikrotik_service_type' => Customer::SERVICE_PPP,
        ], $overrides);
    }

    public function test_tenant_code_is_three_digits_and_unique(): void
    {
        $first = Tenant::factory()->create();
        $second = Tenant::factory()->create();

        $this->assertMatchesRegularExpression('/^\d{3}$/', $first->code);
        $this->assertMatchesRegularExpression('/^\d{3}$/', $second->code);
        $this->assertNotSame($first->code, $second->code);
    }

    public function test_number_is_generated_automatically_with_tenant_prefix(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $this->actingAs($admin)
            ->post(route('admin.customers.store'), $this->payload())
            ->assertSessionHasNoErrors();

        $customer = Customer::query()->forTenant($tenant->getKey())->firstOrFail();

        $this->assertSame(InternetNumber::LENGTH, strlen($customer->internet_number));
        $this->assertSame($tenant->numberPrefix(), InternetNumber::codeOf($customer->internet_number));
        $this->assertGreaterThanOrEqual(1, InternetNumber::digitsOf($customer->internet_number));

        // Nomor otomatis juga tercatat di ledger.
        $this->assertDatabaseHas('internet_numbers', ['number' => $customer->internet_number]);
    }

    /**
     * 8 digit angka dibangkitkan acak (bukan berurutan) dan selalu unik
     * di antara pelanggan milik mitra yang sama.
     */
    public function test_generated_numbers_are_random_and_unique_per_tenant(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        foreach (range(1, 8) as $index) {
            $this->actingAs($admin)
                ->post(route('admin.customers.store'), $this->payload(['name' => 'Pelanggan '.$index]))
                ->assertSessionHasNoErrors();
        }

        $numbers = Customer::query()
            ->forTenant($tenant->getKey())
            ->pluck('internet_number')
            ->all();

        // Unik: tidak ada nomor yang sama antar pelanggan mitra ini.
        $this->assertCount(8, array_unique($numbers));

        // Semua bernomor lengkap dengan prefiks kode mitra.
        foreach ($numbers as $number) {
            $this->assertSame(InternetNumber::LENGTH, strlen($number));
            $this->assertSame($tenant->numberPrefix(), InternetNumber::codeOf($number));
        }

        // Bukan pola berurutan 00000001..00000008.
        $sequential = array_map(
            fn (int $sequence): string => InternetNumber::format($tenant->numberPrefix(), $sequence),
            range(1, 8),
        );

        $this->assertNotSame($sequential, $numbers);
    }

    public function test_eight_digit_manual_input_is_prefixed_with_tenant_code(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $this->actingAs($admin)
            ->post(route('admin.customers.store'), $this->payload(['internet_number' => '00000123']))
            ->assertSessionHasNoErrors();

        $this->assertSame(
            $tenant->numberPrefix().'00000123',
            Customer::query()->forTenant($tenant->getKey())->value('internet_number')
        );
    }

    public function test_full_eleven_digit_manual_input_is_accepted(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $number = InternetNumber::format($tenant->numberPrefix(), 987654);

        $this->actingAs($admin)
            ->post(route('admin.customers.store'), $this->payload(['internet_number' => $number]))
            ->assertSessionHasNoErrors();

        $this->assertSame(
            $number,
            Customer::query()->forTenant($tenant->getKey())->value('internet_number')
        );
    }

    public function test_manual_number_with_foreign_prefix_is_rejected(): void
    {
        [, $admin] = $this->tenantWithAdmin();

        $otherTenant = Tenant::factory()->create();
        $foreign = InternetNumber::format($otherTenant->numberPrefix(), 5);

        $this->actingAs($admin)
            ->post(route('admin.customers.store'), $this->payload(['internet_number' => $foreign]))
            ->assertSessionHasErrors('internet_number');
    }

    public function test_manual_number_must_not_be_ambiguous_length(): void
    {
        [, $admin] = $this->tenantWithAdmin();

        // 9–10 digit ambigu: bisa urutan kepanjangan atau nomor terpotong.
        $this->actingAs($admin)
            ->post(route('admin.customers.store'), $this->payload(['internet_number' => '123456789']))
            ->assertSessionHasErrors('internet_number');
    }

    public function test_number_already_used_cannot_be_reused(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $this->actingAs($admin)
            ->post(route('admin.customers.store'), $this->payload(['internet_number' => '00000042']))
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->post(route('admin.customers.store'), $this->payload([
                'name' => 'Pelanggan Kedua',
                'internet_number' => '00000042',
            ]))
            ->assertSessionHasErrors('internet_number');

        $this->assertSame(1, Customer::query()->forTenant($tenant->getKey())->count());
    }

    public function test_number_of_soft_deleted_customer_is_not_reused(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $customer = Customer::factory()->forTenant($tenant)->create();
        $number = $customer->internet_number;

        $customer->delete();

        $this->actingAs($admin)
            ->post(route('admin.customers.store'), $this->payload(['internet_number' => $number]))
            ->assertSessionHasErrors('internet_number');
    }

    /**
     * Bila angka acak yang terpilih ternyata sudah terpakai, generator mencoba
     * angka lain sampai mendapat nomor yang bebas (termasuk nomor di ledger).
     */
    public function test_random_generation_retries_until_an_unused_number_is_found(): void
    {
        [$tenant] = $this->tenantWithAdmin();

        $generator = app(InternetNumberGenerator::class);
        $prefix = $tenant->numberPrefix();

        // 11111111 dipakai pelanggan, 22222222 tercatat di ledger.
        Customer::factory()->forTenant($tenant)->create([
            'internet_number' => '11111111',
        ]);
        $generator->register($prefix.'22222222', $tenant);

        $sequence = [11111111, 22222222, 58465882];

        $number = $generator->random($tenant, function () use (&$sequence): int {
            return (int) array_shift($sequence);
        });

        // 58465882 = angka bebas pertama → nomor inilah yang dipakai.
        $this->assertSame($prefix.'58465882', $number);
        $this->assertSame([], $sequence);
    }

    /**
     * Nomor acak tidak boleh sama dengan nomor pelanggan mitra yang sama,
     * walaupun pelanggan tersebut sudah di-soft-delete.
     */
    public function test_random_generation_never_reuses_numbers_of_the_same_tenant(): void
    {
        [$tenant] = $this->tenantWithAdmin();

        $generator = app(InternetNumberGenerator::class);
        $prefix = $tenant->numberPrefix();

        // Tiga nomor sudah dipakai pelanggan mitra ini (8 digit → diprefiks).
        Customer::factory()->forTenant($tenant)->create(['internet_number' => '00000001']);
        Customer::factory()->forTenant($tenant)->create(['internet_number' => '58465882']);
        $softDeleted = Customer::factory()->forTenant($tenant)->create(['internet_number' => '12345678']);

        // Nomor pelanggan yang dihapus (soft delete) tetap tidak boleh dipakai.
        $softDeleted->delete();

        $used = [$prefix.'00000001', $prefix.'58465882', $prefix.'12345678'];

        // Paksa generator mencoba angka yang sudah dipakai lebih dulu.
        $sequence = [1, 58465882, 12345678, 99999999];

        $number = $generator->random($tenant, function () use (&$sequence): int {
            return (int) array_shift($sequence);
        });

        $this->assertSame($prefix.'99999999', $number);
        $this->assertNotContains($number, $used);
    }

    public function test_number_is_kept_when_edit_form_leaves_it_blank(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $customer = Customer::factory()->forTenant($tenant)->create();
        $number = $customer->internet_number;

        $this->actingAs($admin)
            ->put(route('admin.customers.update', $customer), $this->payload([
                'name' => 'Nama Baru',
                'internet_number' => '',
            ]))
            ->assertSessionHasNoErrors();

        $customer->refresh();

        $this->assertSame($number, $customer->internet_number);
        $this->assertSame('Nama Baru', $customer->name);
    }

    public function test_replacing_a_number_keeps_the_old_one_reserved(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $customer = Customer::factory()->forTenant($tenant)->create();
        $old = $customer->internet_number;
        $new = InternetNumber::format($tenant->numberPrefix(), 500);

        $this->actingAs($admin)
            ->put(route('admin.customers.update', $customer), $this->payload([
                'internet_number' => $new,
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame($new, $customer->refresh()->internet_number);
        $this->assertDatabaseHas('internet_numbers', ['number' => $old]);
        $this->assertDatabaseHas('internet_numbers', ['number' => $new]);
    }

    /**
     * Tombol Generate meminta nomor acak 8 digit yang belum terpakai mitra ini.
     */
    public function test_suggestion_endpoint_returns_a_random_unused_number(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $existing = Customer::factory()->forTenant($tenant)->create();

        $response = $this->actingAs($admin)
            ->getJson(route('admin.customers.number-suggestion'))
            ->assertOk();

        $number = (string) $response->json('number');
        $digits = (string) $response->json('digits');

        $this->assertSame($tenant->numberPrefix(), $response->json('code'));
        $this->assertMatchesRegularExpression('/^\d{8}$/', $digits);
        $this->assertSame($tenant->numberPrefix().$digits, $number);

        // Bukan nomor pelanggan yang sudah ada dan belum pernah terbit.
        $this->assertNotSame($existing->internet_number, $number);
        $this->assertTrue(app(InternetNumberGenerator::class)->isAvailable($number));
    }

    public function test_suggestion_endpoint_gives_different_numbers_each_time(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $numbers = [];

        foreach (range(1, 5) as $attempt) {
            $numbers[] = (string) $this->actingAs($admin)
                ->getJson(route('admin.customers.number-suggestion'))
                ->assertOk()
                ->json('number');
        }

        // 5 angka acak dari 10^8 kemungkinan: duplikat praktis tidak terjadi.
        $this->assertGreaterThanOrEqual(4, count(array_unique($numbers)));

        foreach ($numbers as $number) {
            $this->assertSame($tenant->numberPrefix(), InternetNumber::codeOf($number));
        }
    }

    public function test_create_form_shows_prefix_suggestion_and_generate_button(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $response = $this->actingAs($admin)
            ->get(route('admin.customers.create'))
            ->assertOk();

        $suggested = (string) $response->viewData('suggestedNumber');
        $digits = (string) $response->viewData('numberDigits');

        $this->assertSame($tenant->numberPrefix(), $response->viewData('numberPrefix'));

        // Saran berupa nomor acak lengkap: prefiks mitra + 8 digit.
        $this->assertSame(InternetNumber::LENGTH, strlen($suggested));
        $this->assertSame($tenant->numberPrefix(), InternetNumber::codeOf($suggested));

        // Input hanya berisi 8 digit (kode mitra ditampilkan terpisah).
        $this->assertMatchesRegularExpression('/^\d{8}$/', $digits);
        $this->assertSame($tenant->numberPrefix().$digits, $suggested);

        $response->assertSee('Generate')
            ->assertSee($tenant->numberPrefix())
            ->assertSee('8 digit angka')
            ->assertSee('maxlength="8"', false);
    }

    public function test_edit_form_fills_only_eight_digits(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $customer = Customer::factory()->forTenant($tenant)->create([
            'internet_number' => '00000123',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.customers.edit', $customer))
            ->assertOk();

        // Nomor lengkap 11 digit, tetapi isian input hanya 8 digit.
        $this->assertSame(InternetNumber::LENGTH, strlen($customer->internet_number));
        $this->assertSame('00000123', $response->viewData('numberDigits'));

        $response->assertSee('value="00000123"', false)
            ->assertSee('maxlength="8"', false)
            ->assertSee($tenant->numberPrefix().'00000123', false);
    }

    public function test_edit_form_truncates_a_redisplayed_old_number_to_eight_digits(): void
    {
        [$tenant, $admin] = $this->tenantWithAdmin();

        $customer = Customer::factory()->forTenant($tenant)->create([
            'internet_number' => '00000456',
        ]);

        // Simulasikan input lama 11 digit dari percobaan submit sebelumnya.
        $response = $this->actingAs($admin)
            ->withSession(['_old_input' => [
                'internet_number' => $tenant->numberPrefix().'00000999',
            ]])
            ->get(route('admin.customers.edit', $customer))
            ->assertOk();

        $response->assertSee('value="00000999"', false)
            ->assertDontSee('value="'.$tenant->numberPrefix().'00000999"', false);
    }

    public function test_customer_number_label_is_grouped_for_display(): void
    {
        [$tenant] = $this->tenantWithAdmin();

        $customer = Customer::factory()->forTenant($tenant)->create([
            'internet_number' => '00000123',
        ]);

        $this->assertSame(
            $tenant->numberPrefix().' 00000123',
            $customer->internetNumberLabel()
        );
    }
}
