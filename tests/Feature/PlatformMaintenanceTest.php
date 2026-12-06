<?php

namespace Tests\Feature;

use App\Models\GitHubSetting;
use App\Models\MaintenanceLog;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Maintenance\CommandResult;
use App\Services\Maintenance\ProcessRunner;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeProcessRunner;
use Tests\TestCase;

/**
 * Menu Pemeliharaan platform (khusus Super Admin).
 *
 * Mencakup penyimpanan token GitHub, tombol migrasi/cache/symlink, tombol
 * pull GitHub, serta penyimpanan keluaran terminal.
 */
class PlatformMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    protected function superadmin(): User
    {
        return User::factory()->superadmin()->create();
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    protected function credentialPayload(array $overrides = []): array
    {
        return array_merge([
            'token' => 'github_pat_'.str_repeat('a', 24),
            'repository' => 'aangwie/InBill',
            'branch' => 'main',
        ], $overrides);
    }

    public function test_only_superadmin_can_open_the_maintenance_page(): void
    {
        $this->actingAs($this->superadmin())
            ->get(route('admin.settings.maintenance.index'))
            ->assertOk()
            ->assertSee('Pemeliharaan Platform')
            ->assertSee('Token GitHub')
            ->assertSee('Terminal');

        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();
        $petugas = User::factory()->petugas()->forTenant($tenant)->create();

        $this->actingAs($admin)->get(route('admin.settings.maintenance.index'))->assertForbidden();
        $this->actingAs($petugas)->get(route('admin.settings.maintenance.index'))->assertForbidden();
    }

    public function test_superadmin_can_store_a_github_token(): void
    {
        $superadmin = $this->superadmin();

        $this->actingAs($superadmin)
            ->put(route('admin.settings.maintenance.github'), $this->credentialPayload())
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $setting = GitHubSetting::singleton();

        $this->assertTrue($setting->isConfigured());
        $this->assertSame('aangwie/InBill', $setting->repository);
        $this->assertSame('main', $setting->branch);
        $this->assertSame($superadmin->getKey(), $setting->updated_by);

        // Token disimpan terenkripsi, bukan teks biasa.
        $raw = DB::table('github_settings')->value('token');
        $this->assertNotSame($this->credentialPayload()['token'], $raw);
    }

    public function test_token_format_is_validated(): void
    {
        $this->actingAs($this->superadmin())
            ->put(route('admin.settings.maintenance.github'), $this->credentialPayload([
                'token' => 'ghp_bukanformatbaru',
            ]))
            ->assertSessionHasErrors('token');

        $this->actingAs($this->superadmin())
            ->put(route('admin.settings.maintenance.github'), $this->credentialPayload([
                'token' => 'github_pat_pendek',
            ]))
            ->assertSessionHasErrors('token');
    }

    public function test_repository_and_branch_format_are_validated(): void
    {
        $this->actingAs($this->superadmin())
            ->put(route('admin.settings.maintenance.github'), $this->credentialPayload([
                'repository' => 'bukan-repo',
                'branch' => 'main; rm -rf /',
            ]))
            ->assertSessionHasErrors(['repository', 'branch']);
    }

    public function test_token_is_required_on_first_save_but_optional_afterwards(): void
    {
        $this->actingAs($this->superadmin())
            ->put(route('admin.settings.maintenance.github'), $this->credentialPayload(['token' => '']))
            ->assertSessionHasErrors('token');

        $this->actingAs($this->superadmin())
            ->put(route('admin.settings.maintenance.github'), $this->credentialPayload())
            ->assertSessionHasNoErrors();

        // Simpan ulang tanpa token → token lama dipertahankan.
        $this->actingAs($this->superadmin())
            ->put(route('admin.settings.maintenance.github'), $this->credentialPayload([
                'token' => '',
                'branch' => 'production',
            ]))
            ->assertSessionHasNoErrors();

        $setting = GitHubSetting::singleton();

        $this->assertTrue($setting->isConfigured());
        $this->assertSame('production', $setting->branch);
        $this->assertSame($this->credentialPayload()['token'], $setting->token);
    }

    public function test_masked_token_never_shows_the_full_value(): void
    {
        $this->actingAs($this->superadmin())
            ->put(route('admin.settings.maintenance.github'), $this->credentialPayload())
            ->assertSessionHasNoErrors();

        $setting = GitHubSetting::singleton();
        $masked = (string) $setting->maskedToken();

        $this->assertStringStartsWith(GitHubSetting::TOKEN_PREFIX, $masked);
        $this->assertStringNotContainsString(str_repeat('a', 24), $masked);

        // Token tidak ikut terserialisasi.
        $this->assertArrayNotHasKey('token', $setting->toArray());

        $this->actingAs($this->superadmin())
            ->get(route('admin.settings.maintenance.index'))
            ->assertOk()
            ->assertDontSee($this->credentialPayload()['token']);
    }

    public function test_superadmin_can_forget_the_token(): void
    {
        $this->actingAs($this->superadmin())
            ->put(route('admin.settings.maintenance.github'), $this->credentialPayload())
            ->assertSessionHasNoErrors();

        $this->actingAs($this->superadmin())
            ->delete(route('admin.settings.maintenance.github.forget'))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertFalse(GitHubSetting::singleton()->isConfigured());
    }

    public function test_admin_tenant_cannot_change_the_github_token(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();

        $this->actingAs($admin)
            ->put(route('admin.settings.maintenance.github'), $this->credentialPayload())
            ->assertForbidden();
    }

    public function test_migrate_button_runs_the_command_and_records_terminal_output(): void
    {
        $this->actingAs($this->superadmin())
            ->post(route('admin.settings.maintenance.migrate'))
            ->assertRedirect()
            ->assertSessionHas('status');

        $log = MaintenanceLog::query()->where('action', MaintenanceLog::ACTION_MIGRATE)->firstOrFail();

        $this->assertTrue($log->isSuccessful());
        $this->assertSame('php artisan migrate --force', $log->command);
        $this->assertStringContainsString('php artisan migrate --force', (string) $log->output);
        $this->assertNotEmpty($log->terminalLines());
    }

    public function test_cache_button_runs_the_clear_commands(): void
    {
        $this->actingAs($this->superadmin())
            ->post(route('admin.settings.maintenance.cache'))
            ->assertRedirect();

        $log = MaintenanceLog::query()->where('action', MaintenanceLog::ACTION_CACHE)->firstOrFail();

        $this->assertTrue($log->isSuccessful());
        $this->assertStringContainsString('optimize:clear', $log->command);
        $this->assertStringContainsString('config:clear', $log->command);
        $this->assertStringContainsString('cache:clear', $log->command);
    }

    public function test_symlink_button_records_a_log(): void
    {
        $this->actingAs($this->superadmin())
            ->post(route('admin.settings.maintenance.symlink'))
            ->assertRedirect();

        $log = MaintenanceLog::query()->where('action', MaintenanceLog::ACTION_SYMLINK)->firstOrFail();

        $this->assertSame('php artisan storage:link', $log->command);
        $this->assertStringContainsString('storage:link', (string) $log->output);
    }

    public function test_terminal_panel_shows_the_recorded_output(): void
    {
        $this->actingAs($this->superadmin())
            ->post(route('admin.settings.maintenance.migrate'))
            ->assertRedirect();

        $log = MaintenanceLog::query()->latest('id')->firstOrFail();

        $this->actingAs($this->superadmin())
            ->get(route('admin.settings.maintenance.index', ['log' => $log->getKey()]))
            ->assertOk()
            ->assertSee('php artisan migrate --force')
            ->assertSee('Riwayat Perintah');
    }

    public function test_admin_tenant_cannot_run_maintenance_commands(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->admin()->forTenant($tenant)->create();

        $this->actingAs($admin)->post(route('admin.settings.maintenance.migrate'))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.settings.maintenance.cache'))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.settings.maintenance.symlink'))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.settings.maintenance.pull'))->assertForbidden();
    }

    /**
     * Pull tanpa token/kredensial → dicatat sebagai gagal dengan pesan jelas.
     */
    public function test_pull_fails_when_credentials_are_missing(): void
    {
        $this->useFakeProcess();

        $this->actingAs($this->superadmin())
            ->post(route('admin.settings.maintenance.pull'))
            ->assertRedirect()
            ->assertSessionHas('maintenance_error');

        $log = MaintenanceLog::query()->where('action', MaintenanceLog::ACTION_PULL)->firstOrFail();

        $this->assertFalse($log->isSuccessful());
        $this->assertStringContainsString('Token GitHub belum diisi', (string) $log->output);
    }

    public function test_pull_runs_fetch_and_merge_then_records_the_commit_summary(): void
    {
        $fake = $this->useFakeProcess();

        $this->storeCredentials();

        $fake->queue([
            CommandResult::success(['git version 2.56.1'], 5),
            CommandResult::success(['true'], 5),
            CommandResult::success(['998cd21'], 5),
            CommandResult::success(['From github.com:aangwie/InBill', '   998cd21..a1b2c3d  main -> FETCH_HEAD'], 120),
            CommandResult::success(['Updating 998cd21..a1b2c3d', 'Fast-forward'], 30),
            CommandResult::success(['a1b2c3d Tambah menu pemeliharaan (Admin, 2 minutes ago)'], 5),
        ]);

        $this->actingAs($this->superadmin())
            ->post(route('admin.settings.maintenance.pull'))
            ->assertRedirect()
            ->assertSessionHas('status');

        $log = MaintenanceLog::query()->where('action', MaintenanceLog::ACTION_PULL)->firstOrFail();

        $this->assertTrue($log->isSuccessful());
        $this->assertStringContainsString('fetch --prune', (string) $log->output);
        $this->assertStringContainsString('merge --ff-only', (string) $log->output);
        $this->assertStringContainsString('Fast-forward', (string) $log->output);
        $this->assertStringContainsString('Tambah menu pemeliharaan', (string) $log->output);

        // Ringkasan commit disimpan pada pengaturan.
        $setting = GitHubSetting::singleton();
        $this->assertSame(MaintenanceLog::STATUS_SUCCESS, $setting->last_pull_status);
        $this->assertStringContainsString('Tambah menu pemeliharaan', (string) $setting->last_pull_message);
        $this->assertNotNull($setting->last_pulled_at);

        // Fetch memakai URL ber-token, bukan remote tersimpan.
        $fetch = collect($fake->calls)->first(fn (array $call): bool => in_array('fetch', $call, true));
        $this->assertNotNull($fetch);
        $this->assertStringContainsString('x-access-token', implode(' ', $fetch));
    }

    public function test_pull_stops_when_git_is_unavailable(): void
    {
        $fake = $this->useFakeProcess();
        $this->storeCredentials();

        $fake->queue([
            CommandResult::failure(['git: command not found'], 5),
        ]);

        $this->actingAs($this->superadmin())
            ->post(route('admin.settings.maintenance.pull'))
            ->assertRedirect()
            ->assertSessionHas('maintenance_error');

        $log = MaintenanceLog::query()->where('action', MaintenanceLog::ACTION_PULL)->firstOrFail();

        $this->assertFalse($log->isSuccessful());
        $this->assertStringContainsString('Git tidak tersedia', (string) $log->output);

        // Hanya satu perintah dijalankan (tidak lanjut ke fetch).
        $this->assertCount(1, $fake->calls);
    }

    public function test_pull_reports_failure_when_the_merge_cannot_fast_forward(): void
    {
        $fake = $this->useFakeProcess();
        $this->storeCredentials();

        $fake->queue([
            CommandResult::success(['git version 2.56.1'], 5),
            CommandResult::success(['true'], 5),
            CommandResult::success(['998cd21'], 5),
            CommandResult::success(['From github.com:aangwie/InBill'], 90),
            CommandResult::failure([
                'error: Your local changes to the following files would be overwritten by merge:',
                '        resources/views/layouts/app.blade.php',
            ], 20),
            CommandResult::success(['998cd21 commit lama'], 5),
        ]);

        $this->actingAs($this->superadmin())
            ->post(route('admin.settings.maintenance.pull'))
            ->assertRedirect()
            ->assertSessionHas('maintenance_error');

        $log = MaintenanceLog::query()->where('action', MaintenanceLog::ACTION_PULL)->firstOrFail();

        $this->assertFalse($log->isSuccessful());
        $this->assertStringContainsString('would be overwritten', (string) $log->output);
        $this->assertSame(MaintenanceLog::STATUS_FAILED, GitHubSetting::singleton()->last_pull_status);
    }

    /**
     * Ganti ProcessRunner dengan versi palsu agar tidak memanggil git.
     */
    protected function useFakeProcess(): FakeProcessRunner
    {
        $fake = new FakeProcessRunner;

        $this->app->instance(ProcessRunner::class, $fake);

        return $fake;
    }

    protected function storeCredentials(): void
    {
        $this->actingAs($this->superadmin())
            ->put(route('admin.settings.maintenance.github'), $this->credentialPayload())
            ->assertSessionHasNoErrors();
    }
}
