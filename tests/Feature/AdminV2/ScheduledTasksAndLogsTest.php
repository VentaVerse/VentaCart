<?php

namespace Tests\Feature\AdminV2;

use App\Models\ApiSyncLog;
use App\Models\ScheduledTask;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ScheduledTasksAndLogsTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_12_02_100000_rename_automations_to_scheduled_tasks.php';

    /** @var list<string> */
    private array $written = [];

    protected function tearDown(): void
    {
        foreach ($this->written as $path) {
            @unlink($path);
        }

        parent::tearDown();
    }

    private function task(array $overrides = []): ScheduledTask
    {
        return ScheduledTask::create($overrides + [
            'key' => 'demo_task',
            'name' => 'Demo task',
            'command' => 'inspire',
            'schedule_preset' => 'daily',
            'schedule_params' => ['hour' => 1, 'minute' => 0],
            'cron_expression' => '0 1 * * *',
            'enabled' => true,
        ]);
    }

    public function test_the_scheduled_tasks_page_shows_the_cron_line_and_the_tasks(): void
    {
        $this->actingAs(User::factory()->create());
        $this->task();

        $this->get(route('admin.scheduled-tasks.index'))
            ->assertOk()
            ->assertSee('<h1 class="phead__title">Scheduled tasks</h1>', false)
            ->assertSee('Cron line')
            ->assertSee('php artisan schedule:run')
            ->assertSee('data-copy="cron-line"', false)
            ->assertSee('Demo task');
    }

    public function test_the_earlier_addresses_move_permanently_to_the_new_one(): void
    {
        $this->actingAs(User::factory()->create());
        $prefix = '/' . config('admin.prefix', 'admin');

        foreach (['/settings/automations', '/settings/automations/index', '/automations'] as $old) {
            $this->get($prefix . $old)
                ->assertStatus(301)
                ->assertRedirect(route('admin.scheduled-tasks.index'));
        }
    }

    public function test_saving_the_switches_returns_to_the_page(): void
    {
        $this->actingAs(User::factory()->create());
        $task = $this->task();

        $this->put(route('admin.scheduled-tasks.update-all'), ['rows' => [$task->id => ['enabled' => '0']]])
            ->assertRedirect(route('admin.scheduled-tasks.index'));

        $this->assertFalse($task->fresh()->enabled);
    }

    public function test_the_rename_migration_is_safe_to_run_again_and_rolls_back(): void
    {
        $migration = require base_path(self::MIGRATION);

        // Already renamed: nothing changes.
        $migration->up();
        $this->assertTrue(Schema::hasTable('scheduled_tasks'));
        $this->assertFalse(Schema::hasTable('automations'));

        $this->task();
        $rows = ScheduledTask::count();
        $migration->down();
        $this->assertTrue(Schema::hasTable('automations'));
        $this->assertFalse(Schema::hasTable('scheduled_tasks'));

        $migration->up();
        $migration->up();
        $this->assertTrue(Schema::hasTable('scheduled_tasks'));
        $this->assertSame($rows, ScheduledTask::count());
    }

    public function test_a_task_key_cannot_reach_outside_its_log_folder(): void
    {
        $task = new ScheduledTask(['key' => '../../.env']);

        $this->assertSame(storage_path('logs/scheduled-tasks/env.log'), $task->outputLogPath());
    }

    public function test_the_logs_page_lists_erp_calls_and_each_tasks_last_output(): void
    {
        $this->actingAs(User::factory()->create());
        $task = $this->task(['last_run_at' => now(), 'last_run_status' => 'success']);
        ApiSyncLog::create(['method' => 'PUT', 'endpoint' => '/api/v1/products/stock', 'sku' => 'DEMO-001', 'status_code' => 200, 'response_time_ms' => 12]);

        $path = $task->outputLogPath();
        File::ensureDirectoryExists(dirname($path));
        File::put($path, "Generated the sitemap <b>now</b>.\n");
        $this->written[] = $path;

        $this->get(route('admin.settings.section', 'logs'))
            ->assertOk()
            ->assertSee('<h1 class="phead__title">Logs</h1>', false)
            ->assertSee('ERP sync')
            ->assertSee('/api/v1/products/stock')
            ->assertSee('DEMO-001')
            ->assertSee('href="' . route('admin.api-sync-logs.index') . '"', false)
            ->assertSee('Demo task')
            // The output is escaped, never drawn as markup.
            ->assertSee('Generated the sitemap &lt;b&gt;now&lt;/b&gt;.', false);
    }

    public function test_the_full_erp_log_keeps_its_filters_and_belongs_to_logs(): void
    {
        $this->actingAs(User::factory()->create());
        ApiSyncLog::create(['method' => 'PUT', 'endpoint' => '/api/v1/products/stock', 'sku' => 'DEMO-001', 'status_code' => 200, 'response_time_ms' => 12]);
        ApiSyncLog::create(['method' => 'POST', 'endpoint' => '/api/v1/orders', 'sku' => null, 'status_code' => 422, 'response_time_ms' => 9]);

        $this->get(route('admin.api-sync-logs.index', ['status' => 422]))
            ->assertOk()
            ->assertSee('ERP sync log')
            ->assertSee('/api/v1/orders')
            ->assertDontSee('DEMO-001');

        $html = $this->get(route('admin.api-sync-logs.index'))->getContent();
        $this->assertMatchesRegularExpression(
            '#href="' . preg_quote(route('admin.settings.section', 'logs'), '#') . '"\s+class="set-row is-active"#',
            $html
        );
    }
}
