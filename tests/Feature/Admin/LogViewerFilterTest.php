<?php

namespace Tests\Feature\Admin;

use App\Models\LogEntry;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Query-string filtering for the admin log viewer (issue #55).
 *
 * Everything goes through the real HTTP layer and the real database so the
 * LIKE escaping and date windows are exercised as SQL, not as string building.
 */
class LogViewerFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    /**
     * The rows the index returned for a query string.
     *
     * @return list<array<string, mixed>>
     */
    private function rows(string $query = ''): array
    {
        $response = $this->actingAs($this->admin)->get('/admin/logs'.$query);
        $response->assertOk();

        return $response->viewData('page')['props']['logs']['data'];
    }

    /**
     * The `message` of every returned row.
     *
     * @return list<string>
     */
    private function messages(string $query = ''): array
    {
        return array_map(static fn (array $row): string => (string) $row['message'], $this->rows($query));
    }

    // ------------------------------------------------------- single filters

    public function test_level_filter_returns_only_that_level(): void
    {
        LogEntry::factory()->count(2)->level('error')->create();
        LogEntry::factory()->critical()->create();

        $this->assertCount(2, $this->rows('?level=error'));
        $this->assertCount(1, $this->rows('?level=critical'));
    }

    public function test_unrecognised_level_is_ignored(): void
    {
        LogEntry::factory()->count(2)->level('error')->create();
        LogEntry::factory()->critical()->create();

        $this->assertCount(3, $this->rows('?level=bogus'));
        // Array input must degrade to "no filter" rather than raising
        // "Array to string conversion" inside the query builder.
        $this->assertCount(3, $this->rows('?level[]=error'));
    }

    public function test_channel_filter_returns_only_that_channel(): void
    {
        LogEntry::factory()->count(2)->fromChannel('database')->create();
        LogEntry::factory()->fromChannel('queue')->create();

        $this->assertCount(2, $this->rows('?channel=database'));
        $this->assertCount(1, $this->rows('?channel=queue'));
    }

    public function test_method_filter_ignores_the_case_of_the_verb(): void
    {
        LogEntry::factory()->method('GET')->create();
        LogEntry::factory()->method('POST')->create();

        $this->assertCount(1, $this->rows('?method=get'));
        $this->assertCount(1, $this->rows('?method=GET'));
    }

    public function test_unrecognised_method_is_ignored(): void
    {
        LogEntry::factory()->method('GET')->create();
        LogEntry::factory()->method('POST')->create();

        $this->assertCount(2, $this->rows('?method=BOGUS'));
    }

    public function test_url_filter_matches_a_substring_of_the_path(): void
    {
        LogEntry::factory()->atUrl('https://example.test/checkout/step-1')->create();
        LogEntry::factory()->atUrl('https://example.test/cart')->create();

        $this->assertCount(1, $this->rows('?url=/checkout'));
        $this->assertCount(0, $this->rows('?url=/dashboard'));
    }

    // ---------------------------------------------------------- date windows

    public function test_rows_older_than_thirty_days_are_hidden_by_default(): void
    {
        LogEntry::factory()->at(now()->subDays(60))->create(['message' => 'ancient']);
        LogEntry::factory()->at(now()->subDay())->create(['message' => 'recent']);

        $this->assertSame(['recent'], $this->messages());
        $this->assertCount(2, $this->rows('?range=all'));
    }

    public function test_today_range_excludes_yesterday(): void
    {
        LogEntry::factory()->at(now()->startOfDay()->subHour())->create(['message' => 'yesterday']);
        LogEntry::factory()->at(now()->subMinute())->create(['message' => 'today']);

        $this->assertSame(['today'], $this->messages('?range=today'));
    }

    public function test_seven_day_range_covers_exactly_the_last_week(): void
    {
        LogEntry::factory()->at(now()->subDays(10))->create(['message' => 'ten days ago']);
        LogEntry::factory()->at(now()->subDays(3))->create(['message' => 'three days ago']);

        $this->assertSame(['three days ago'], $this->messages('?range=7d'));
    }

    public function test_custom_range_includes_the_whole_of_the_end_day(): void
    {
        $to = now()->subDays(2);
        $from = now()->subDays(5);

        // 23:50 on the `to` date: an exclusive end bound would drop this row and
        // the range would silently lose most of its last day.
        LogEntry::factory()->at($to->copy()->setTime(23, 50))->create(['message' => 'late on the last day']);
        LogEntry::factory()->at($from->copy()->subDay())->create(['message' => 'before the window']);

        $this->assertSame(
            ['late on the last day'],
            $this->messages('?range=custom&from='.$from->toDateString().'&to='.$to->toDateString())
        );
    }

    public function test_unparseable_custom_dates_fall_back_instead_of_erroring(): void
    {
        LogEntry::factory()->create();

        $this->actingAs($this->admin)
            ->get('/admin/logs?range=custom&from=garbage&to=also-bad')
            ->assertOk();
    }

    public function test_custom_range_with_only_an_end_date_has_no_lower_bound(): void
    {
        // Regression: an empty `from` used to be filled in with "30 days ago",
        // so this search returned nothing at all — the only row it should match
        // is older than that floor. Reachable with valid input, because the UI
        // switches to range=custom as soon as either date field is touched.
        LogEntry::factory()->at(now()->subDays(100))->create(['message' => 'very old']);
        LogEntry::factory()->at(now()->subDay())->create(['message' => 'recent']);

        $to = now()->subDays(50)->toDateString();

        $this->assertSame(['very old'], $this->messages('?range=custom&from=&to='.$to));
    }

    public function test_custom_range_with_only_a_start_date_has_no_upper_bound(): void
    {
        LogEntry::factory()->at(now()->subDays(400))->create(['message' => 'before the start']);
        LogEntry::factory()->at(now()->subDays(100))->create(['message' => 'after the start']);
        LogEntry::factory()->at(now()->subMinute())->create(['message' => 'just now']);

        $from = now()->subDays(300)->toDateString();

        // Newest first, and nothing is cut off at the top of the range.
        $this->assertSame(
            ['just now', 'after the start'],
            $this->messages('?range=custom&from='.$from.'&to=')
        );
    }

    public function test_inverted_custom_range_falls_back_to_the_default_window(): void
    {
        // from after to can never match anything, so the viewer shows the
        // default 30-day window rather than an empty page.
        LogEntry::factory()->at(now()->subDay())->create(['message' => 'recent']);

        $from = now()->subDays(2)->toDateString();
        $to = now()->subDays(10)->toDateString();

        $this->assertSame(['recent'], $this->messages('?range=custom&from='.$from.'&to='.$to));
    }

    // ---------------------------------------------------------------- search

    public function test_search_matches_a_word_in_the_message(): void
    {
        LogEntry::factory()->create(['message' => 'Payment gateway timeout']);
        LogEntry::factory()->create(['message' => 'Cache miss']);

        $this->assertSame(['Payment gateway timeout'], $this->messages('?search=gateway'));
    }

    public function test_search_matches_a_term_only_present_in_the_context(): void
    {
        // The context blob is searchable too, otherwise ids and codes that only
        // ever appear in structured data would be unfindable.
        LogEntry::factory()->create(['message' => 'unrelated', 'context' => ['reference' => 'zzqqxx']]);
        LogEntry::factory()->create(['message' => 'also unrelated', 'context' => ['reference' => 'other']]);

        $this->assertSame(['unrelated'], $this->messages('?search=zzqqxx'));
    }

    public function test_search_treats_a_percent_sign_as_a_literal_character(): void
    {
        // '%' is the SQL multi-character wildcard: unescaped, 'a%b' would also
        // match 'axb' and the search would appear to work while being wrong.
        LogEntry::factory()->create(['message' => 'a%b']);
        LogEntry::factory()->create(['message' => 'axb']);

        $this->assertSame(['a%b'], $this->messages('?search=a%25b'));
    }

    public function test_search_treats_an_underscore_as_a_literal_character(): void
    {
        // '_' is the SQL single-character wildcard.
        LogEntry::factory()->create(['message' => 'a_b']);
        LogEntry::factory()->create(['message' => 'axb']);

        $this->assertSame(['a_b'], $this->messages('?search=a_b'));
    }

    public function test_search_treats_the_escape_character_as_a_literal_character(): void
    {
        // '!' is the LIKE ESCAPE character, so it must itself be doubled;
        // otherwise '%a!b%' means "literal b" and 'ab' matches too.
        LogEntry::factory()->create(['message' => 'a!b']);
        LogEntry::factory()->create(['message' => 'ab']);

        $this->assertSame(['a!b'], $this->messages('?search=a!b'));
    }

    public function test_oversized_search_term_is_accepted_without_a_database_error(): void
    {
        LogEntry::factory()->create();

        $this->actingAs($this->admin)
            ->get('/admin/logs?search='.str_repeat('a', 5000))
            ->assertOk();
    }

    public function test_search_is_scoped_by_the_other_filters(): void
    {
        // The search OR-group must stay nested: if it escapes, the error row
        // containing the term leaks past the level=critical filter.
        LogEntry::factory()->critical()->create(['message' => 'nothing of interest']);
        LogEntry::factory()->level('error')->create(['message' => 'contains zzmarker']);

        $this->assertCount(0, $this->rows('?level=critical&search=zzmarker'));
    }

    public function test_combining_level_channel_and_range_narrows_to_one_row(): void
    {
        LogEntry::factory()->level('error')->fromChannel('database')->at(now()->subDay())
            ->create(['message' => 'the only match']);
        // Each of the next three fails exactly one of the three conditions.
        LogEntry::factory()->critical()->fromChannel('database')->at(now()->subDay())->create();
        LogEntry::factory()->level('error')->fromChannel('queue')->at(now()->subDay())->create();
        LogEntry::factory()->level('error')->fromChannel('database')->at(now()->subDays(20))->create();

        $this->assertSame(
            ['the only match'],
            $this->messages('?level=error&channel=database&range=7d')
        );
    }

    // ------------------------------------------------------------------ user

    public function test_user_filter_accepts_a_user_id(): void
    {
        $user = User::factory()->create();
        LogEntry::factory()->forUser($user)->create(['message' => 'theirs']);
        LogEntry::factory()->forUser(User::factory()->create())->create(['message' => 'somebody else']);

        $this->assertSame(['theirs'], $this->messages('?user='.$user->id));
    }

    public function test_user_filter_accepts_an_email_fragment(): void
    {
        $user = User::factory()->create(['email' => 'zelda@example.test']);
        LogEntry::factory()->forUser($user)->create(['message' => 'theirs']);
        LogEntry::factory()->forUser(User::factory()->create(['email' => 'other@example.test']))->create();

        $this->assertSame(['theirs'], $this->messages('?user=zelda@'));
    }

    public function test_user_filter_accepts_a_name_fragment(): void
    {
        $user = User::factory()->create(['name' => 'Zelda Marker']);
        LogEntry::factory()->forUser($user)->create(['message' => 'theirs']);
        LogEntry::factory()->forUser(User::factory()->create(['name' => 'Someone Else']))->create();

        $this->assertSame(['theirs'], $this->messages('?user=Marker'));
    }

    public function test_user_filter_with_no_match_returns_nothing(): void
    {
        LogEntry::factory()->forUser(User::factory()->create())->create();

        $this->assertCount(0, $this->rows('?user=nobody-by-that-name'));
    }

    public function test_user_filter_finds_logs_of_an_already_deleted_user(): void
    {
        // The dangling id path: the row is still filterable even though no
        // matching users row exists, because logs.user_id has no foreign key.
        LogEntry::factory()->orphanUser(999999)->create(['message' => 'orphaned']);
        LogEntry::factory()->forUser(User::factory()->create())->create();

        $this->assertSame(['orphaned'], $this->messages('?user=999999'));
    }

    // ------------------------------------------------------------ pagination

    public function test_page_far_beyond_the_last_one_returns_an_empty_page(): void
    {
        LogEntry::factory()->count(3)->create();

        $this->assertCount(0, $this->rows('?page=99999999999999'));
    }

    public function test_invalid_page_values_fall_back_to_the_first_page(): void
    {
        LogEntry::factory()->count(3)->create();

        foreach (['?page=abc', '?page=-5', '?page[]=1'] as $query) {
            $this->assertCount(3, $this->rows($query), "Expected the first page for {$query}");
        }
    }

    public function test_page_size_cannot_be_raised_from_the_query_string(): void
    {
        LogEntry::factory()->count(30)->create();

        $this->assertCount(25, $this->rows('?per_page=1000000'));
    }

    // --------------------------------------------------------- echoed filters

    public function test_active_filters_are_echoed_back_as_sanitised_strings(): void
    {
        LogEntry::factory()->create();

        $this->actingAs($this->admin)
            ->get('/admin/logs?search=gateway&level=error&method=get')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('filters', fn (AssertableInertia $filters) => $filters
                    ->where('search', 'gateway')
                    ->where('level', 'error')
                    ->where('method', 'GET')
                    // Unset keys come back as empty strings, never null: the
                    // frontend binds them straight to native inputs.
                    ->where('channel', '')
                    ->where('user', '')
                    ->where('url', '')
                    ->where('from', '')
                    ->where('to', '')
                    ->where('range', '30d')
                    ->where('sort', 'newest')
                    ->where('page', 1)
                )
                ->etc()
            );
    }
}
