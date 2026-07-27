<?php

namespace Tests\Feature\Admin;

use App\Models\LogEntry;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Authorization and payload shape for the admin log viewer (issue #55).
 *
 * Rows are created with LogEntry::factory() rather than the Log facade so
 * created_at can be pinned and the tests don't depend on the handler; the one
 * end-to-end test at the bottom is the exception.
 */
class LogViewerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    // ---------------------------------------------------------------- access

    public function test_guest_is_redirected_to_login_from_both_log_pages(): void
    {
        $log = LogEntry::factory()->create();

        $this->get(route('admin.logs.index'))->assertRedirect(route('login'));
        $this->get(route('admin.logs.show', $log))->assertRedirect(route('login'));
    }

    public function test_ordinary_user_cannot_view_logs(): void
    {
        $log = LogEntry::factory()->create();
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get(route('admin.logs.index'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.logs.show', $log))->assertForbidden();
    }

    public function test_user_with_no_role_at_all_cannot_view_logs(): void
    {
        $log = LogEntry::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.logs.index'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.logs.show', $log))->assertForbidden();
    }

    public function test_admin_can_view_both_log_pages(): void
    {
        $log = LogEntry::factory()->create();

        $this->actingAs($this->admin())->get(route('admin.logs.index'))->assertOk();
        $this->actingAs($this->admin())->get(route('admin.logs.show', $log))->assertOk();
    }

    public function test_roleless_user_granted_the_admin_permission_can_view_logs(): void
    {
        // Proves the gate is the 'access admin' permission, not the admin role:
        // this user has no role at all.
        $log = LogEntry::factory()->create();
        $user = User::factory()->create();
        $user->givePermissionTo('access admin');

        $this->actingAs($user)->get(route('admin.logs.index'))->assertOk();
        $this->actingAs($user)->get(route('admin.logs.show', $log))->assertOk();
    }

    // ----------------------------------------------------------- index props

    public function test_index_renders_the_log_list_with_every_expected_prop(): void
    {
        LogEntry::factory()->count(3)->create();

        $this->actingAs($this->admin())
            ->get(route('admin.logs.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/logs/Index')
                ->has('logs.data', 3)
                ->has('filters')
                ->has('levels')
                ->has('ranges')
                ->has('methods')
                ->has('channels')
                ->where('hasAnyLogs', true)
                ->etc()
            );
    }

    public function test_list_row_hides_the_heavy_fields_but_flags_that_they_exist(): void
    {
        // The list must never ship stack traces or context blobs; it only says
        // whether the detail page has something to show.
        LogEntry::factory()
            ->withException()
            ->create(['context' => ['order_id' => 42]]);

        $this->actingAs($this->admin())
            ->get(route('admin.logs.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('logs.data.0', fn (AssertableInertia $row) => $row
                    ->missing('trace')
                    ->missing('context')
                    ->has('id')
                    ->has('level')
                    ->has('level_name')
                    ->has('message')
                    ->has('channel')
                    ->where('exception_class', RuntimeException::class)
                    ->has('method')
                    ->has('url')
                    ->has('ip')
                    ->has('user')
                    ->where('has_context', true)
                    ->where('has_trace', true)
                    ->has('created_at')
                )
                ->etc()
            );
    }

    public function test_long_message_is_truncated_in_the_list(): void
    {
        $long = str_repeat('a', 1000);
        LogEntry::factory()->create(['message' => $long]);

        $this->actingAs($this->admin())
            ->get(route('admin.logs.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                // 200 kept characters plus the ellipsis Str::limit appends.
                ->where('logs.data.0.message', fn (string $message): bool => strlen($message) <= 203
                    && str_starts_with($long, substr($message, 0, 200))
                )
                ->etc()
            );
    }

    public function test_list_shows_twenty_five_rows_per_page(): void
    {
        LogEntry::factory()->count(30)->create();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.logs.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('logs.data', 25)->etc());

        $this->actingAs($admin)
            ->get(route('admin.logs.index', ['page' => 2]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('logs.data', 5)->etc());
    }

    public function test_newest_log_is_listed_first_by_default(): void
    {
        $old = LogEntry::factory()->at(now()->subDays(3))->create();
        $new = LogEntry::factory()->at(now()->subHour())->create();

        $this->assertSame([$new->id, $old->id], $this->idsFor(''));
    }

    public function test_oldest_sort_reverses_the_order(): void
    {
        $old = LogEntry::factory()->at(now()->subDays(3))->create();
        $new = LogEntry::factory()->at(now()->subHour())->create();

        $this->assertSame([$old->id, $new->id], $this->idsFor('?sort=oldest'));
    }

    public function test_unknown_sort_falls_back_to_newest_first(): void
    {
        $old = LogEntry::factory()->at(now()->subDays(3))->create();
        $new = LogEntry::factory()->at(now()->subHour())->create();

        $this->assertSame([$new->id, $old->id], $this->idsFor('?sort=DROP+TABLE'));
    }

    public function test_pagination_links_keep_the_active_filters(): void
    {
        LogEntry::factory()->count(30)->level('error')->create();

        $this->actingAs($this->admin())
            ->get('/admin/logs?level=error&page=2')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                // Losing the filter here would silently reset the list when the
                // user pages through filtered results.
                ->where('logs.links', fn ($links): bool => collect($links)
                    ->contains(fn (array $link): bool => is_string($link['url'] ?? null)
                        && str_contains($link['url'], 'level=error')
                    )
                )
                ->etc()
            );
    }

    public function test_channel_options_list_the_distinct_channels_in_use(): void
    {
        LogEntry::factory()->count(2)->fromChannel('database')->create();
        LogEntry::factory()->fromChannel('queue')->create();

        $this->actingAs($this->admin())
            ->get(route('admin.logs.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('channels', ['database', 'queue'])
                ->etc()
            );
    }

    public function test_list_user_payload_exposes_only_id_name_email_and_deleted(): void
    {
        $user = User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.test']);
        LogEntry::factory()->forUser($user)->create();

        $this->actingAs($this->admin())
            ->get(route('admin.logs.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                // No etc(): the scope fails if the full User model (password
                // hash, remember_token, ...) leaks into the payload.
                ->has('logs.data.0.user', fn (AssertableInertia $u) => $u
                    ->where('id', $user->id)
                    ->where('name', 'Ada Lovelace')
                    ->where('email', 'ada@example.test')
                    ->where('deleted', false)
                )
                ->etc()
            );
    }

    public function test_has_any_logs_is_false_only_when_the_table_is_empty(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.logs.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('hasAnyLogs', false)->etc());

        // Deliberately outside the default 30-day window: the flag answers
        // "have any logs ever been recorded", not "does anything match".
        LogEntry::factory()->at(now()->subDays(60))->create();

        $this->actingAs($admin)
            ->get(route('admin.logs.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('logs.data', 0)
                ->where('hasAnyLogs', true)
                ->etc()
            );
    }

    // ------------------------------------------------------------ show props

    public function test_show_renders_the_untruncated_record_with_context_and_trace(): void
    {
        $long = str_repeat('b', 1000);
        $log = LogEntry::factory()
            ->withException()
            ->create(['message' => $long, 'context' => ['order_id' => 42]]);

        $this->actingAs($this->admin())
            ->get(route('admin.logs.show', $log))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/logs/Show')
                ->has('log', fn (AssertableInertia $l) => $l
                    ->where('message', $long)
                    ->where('context', ['order_id' => 42])
                    ->where('context_raw', null)
                    ->where('exception_class', RuntimeException::class)
                    ->has('file')
                    ->has('line')
                    ->has('trace')
                    ->has('user')
                    ->has('url')
                    ->has('method')
                    ->has('ip')
                    ->has('created_at')
                    ->etc()
                )
            );
    }

    public function test_unknown_log_id_is_not_found(): void
    {
        $this->actingAs($this->admin())->get('/admin/logs/999999')->assertNotFound();
    }

    public function test_non_numeric_log_id_is_not_found(): void
    {
        // Guarded by the route's numeric constraint, so it never reaches the
        // controller (and never shadows a future /admin/logs/<word> route).
        $this->actingAs($this->admin())->get('/admin/logs/abc')->assertNotFound();
    }

    public function test_malformed_context_json_is_surfaced_as_raw_text(): void
    {
        // Inserted straight through the query builder: the array cast cannot
        // produce invalid JSON, but a hand-edited or truncated row can.
        $id = DB::table('logs')->insertGetId([
            'level' => 'error',
            'level_name' => 'ERROR',
            'message' => 'Broken context',
            'channel' => 'database',
            'context' => '{not json',
            'created_at' => now(),
        ]);

        $this->actingAs($this->admin())
            ->get('/admin/logs/'.$id)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('log.context', null)
                ->where('log.context_raw', '{not json')
                ->etc()
            );
    }

    public function test_log_pointing_at_a_deleted_user_is_reported_as_deleted(): void
    {
        // logs.user_id has no foreign key, so a dangling id is expected rather
        // than corruption: both pages must render, flagged as deleted.
        $log = LogEntry::factory()->orphanUser()->create();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.logs.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('logs.data.0.user.id', (int) $log->user_id)
                ->where('logs.data.0.user.name', null)
                ->where('logs.data.0.user.email', null)
                ->where('logs.data.0.user.deleted', true)
                ->etc()
            );

        $this->actingAs($admin)
            ->get(route('admin.logs.show', $log))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('log.user.deleted', true)
                ->where('log.user.id', (int) $log->user_id)
                ->etc()
            );
    }

    public function test_log_recorded_outside_a_user_session_has_no_user(): void
    {
        $log = LogEntry::factory()->create(['user_id' => null]);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.logs.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('logs.data.0.user', null)->etc());

        $this->actingAs($admin)
            ->get(route('admin.logs.show', $log))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('log.user', null)->etc());
    }

    // -------------------------------------------------------------------- e2e

    public function test_an_exception_logged_at_runtime_is_visible_on_both_pages(): void
    {
        // The only test wired to the real DatabaseLogHandler: it proves what the
        // handler writes is what the viewer can read.
        config(['logging.channels.stack.channels' => ['database']]);

        Log::channel('database')->error('Boom', ['exception' => new RuntimeException('kaboom')]);

        $log = LogEntry::query()->firstOrFail();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.logs.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('logs.data.0.message', 'Boom')
                ->where('logs.data.0.exception_class', RuntimeException::class)
                ->where('logs.data.0.has_trace', true)
                ->etc()
            );

        $this->actingAs($admin)
            ->get(route('admin.logs.show', $log))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('log.message', 'Boom')
                ->where('log.exception_class', RuntimeException::class)
                ->etc()
            );
    }

    /**
     * Log ids in the order the index returned them.
     *
     * @return list<int>
     */
    private function idsFor(string $query): array
    {
        $response = $this->actingAs($this->admin())->get('/admin/logs'.$query);
        $response->assertOk();

        $data = $response->viewData('page')['props']['logs']['data'];

        return array_map(static fn (array $row): int => (int) $row['id'], $data);
    }
}
