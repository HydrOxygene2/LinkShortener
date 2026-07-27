<?php

namespace Tests\Unit\Services;

use App\Models\LogEntry;
use App\Services\LogQueryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Unit coverage for the log viewer's trust boundary (issue #55).
 *
 * `sanitise()` is driven with a synthetic Request so the query-string edge cases
 * can be enumerated without booting the HTTP stack; "now" is frozen so the date
 * windows can be asserted as exact timestamps.
 */
class LogQueryServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-07-27 12:00:00'));
    }

    private function service(): LogQueryService
    {
        return app(LogQueryService::class);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function sanitise(array $params = []): array
    {
        return $this->service()->sanitise(Request::create('/admin/logs', 'GET', $params));
    }

    // -------------------------------------------------------------- sanitise

    public function test_empty_request_produces_the_default_filters(): void
    {
        $this->assertSame([
            'search' => '',
            'level' => '',
            'channel' => '',
            'method' => '',
            'user' => '',
            'url' => '',
            'range' => '30d',
            'from' => '',
            'to' => '',
            'sort' => 'newest',
            'page' => 1,
        ], $this->sanitise());
    }

    public function test_array_parameters_are_dropped_instead_of_being_cast(): void
    {
        // Casting an array to string is a PHP warning/error, so array input has
        // to be rejected before it ever reaches the query builder.
        $filters = $this->sanitise([
            'search' => ['a'],
            'level' => ['error'],
            'channel' => ['database'],
            'method' => ['GET'],
            'user' => ['1'],
            'url' => ['/x'],
            'range' => ['all'],
            'from' => ['2026-01-01'],
            'to' => ['2026-01-31'],
            'sort' => ['oldest'],
            'page' => ['3'],
        ]);

        $this->assertSame('', $filters['search']);
        $this->assertSame('', $filters['level']);
        $this->assertSame('', $filters['channel']);
        $this->assertSame('', $filters['method']);
        $this->assertSame('', $filters['user']);
        $this->assertSame('', $filters['url']);
        $this->assertSame('30d', $filters['range']);
        $this->assertSame('', $filters['from']);
        $this->assertSame('', $filters['to']);
        $this->assertSame('newest', $filters['sort']);
        $this->assertSame(1, $filters['page']);
    }

    public function test_free_text_is_trimmed_and_capped_at_two_hundred_characters(): void
    {
        $filters = $this->sanitise(['search' => '  '.str_repeat('a', 5000).'  ']);

        $this->assertSame(str_repeat('a', 200), $filters['search']);
    }

    public function test_method_is_uppercased_and_checked_against_the_whitelist(): void
    {
        $this->assertSame('GET', $this->sanitise(['method' => 'get'])['method']);
        $this->assertSame('DELETE', $this->sanitise(['method' => 'DeLeTe'])['method']);
        $this->assertSame('', $this->sanitise(['method' => 'TRACE'])['method']);
    }

    public function test_level_range_and_sort_only_accept_known_values(): void
    {
        $this->assertSame('critical', $this->sanitise(['level' => 'critical'])['level']);
        $this->assertSame('', $this->sanitise(['level' => 'bogus'])['level']);
        $this->assertSame('all', $this->sanitise(['range' => 'all'])['range']);
        $this->assertSame('30d', $this->sanitise(['range' => 'bogus'])['range']);
        $this->assertSame('oldest', $this->sanitise(['sort' => 'oldest'])['sort']);
        $this->assertSame('newest', $this->sanitise(['sort' => 'created_at desc'])['sort']);
    }

    public function test_page_is_clamped_to_a_usable_range(): void
    {
        // The upper bound keeps a hand-crafted ?page= from forcing a pathological
        // OFFSET scan.
        $this->assertSame(1, $this->sanitise(['page' => '0'])['page']);
        $this->assertSame(1, $this->sanitise(['page' => '-3'])['page']);
        $this->assertSame(1, $this->sanitise(['page' => 'abc'])['page']);
        $this->assertSame(4, $this->sanitise(['page' => '4'])['page']);
        $this->assertSame(10000, $this->sanitise(['page' => '1e9'])['page']);
    }

    // ----------------------------------------------------------- resolveRange

    public function test_today_range_starts_at_midnight(): void
    {
        [$start, $end] = $this->service()->resolveRange('today');

        $this->assertSame('2026-07-27 00:00:00', $start?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-07-27 12:00:00', $end?->format('Y-m-d H:i:s'));
    }

    public function test_relative_ranges_span_the_expected_number_of_days(): void
    {
        $cases = [
            '7d' => '2026-07-20 12:00:00',
            '30d' => '2026-06-27 12:00:00',
            '90d' => '2026-04-28 12:00:00',
        ];

        foreach ($cases as $range => $expectedStart) {
            [$start, $end] = $this->service()->resolveRange($range);

            $this->assertSame($expectedStart, $start?->format('Y-m-d H:i:s'), "start for {$range}");
            $this->assertSame('2026-07-27 12:00:00', $end?->format('Y-m-d H:i:s'), "end for {$range}");
        }
    }

    public function test_all_range_has_no_bounds(): void
    {
        $this->assertSame([null, null], $this->service()->resolveRange('all'));
    }

    public function test_unknown_range_falls_back_to_thirty_days(): void
    {
        [$start, $end] = $this->service()->resolveRange('last-fortnight');

        $this->assertSame('2026-06-27 12:00:00', $start?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-07-27 12:00:00', $end?->format('Y-m-d H:i:s'));
    }

    public function test_custom_range_spans_whole_days(): void
    {
        [$start, $end] = $this->service()->resolveRange('custom', '2026-01-01', '2026-01-31');

        $this->assertSame('2026-01-01 00:00:00', $start?->format('Y-m-d H:i:s'));
        // End-of-day, so logs written late on the last day are still included.
        $this->assertSame('2026-01-31 23:59:59', $end?->format('Y-m-d H:i:s'));
    }

    public function test_custom_range_with_neither_bound_usable_falls_back_to_thirty_days(): void
    {
        [$start, $end] = $this->service()->resolveRange('custom', 'garbage', 'also-bad');

        $this->assertSame('2026-06-27 12:00:00', $start?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-07-27 12:00:00', $end?->format('Y-m-d H:i:s'));
    }

    public function test_custom_range_with_only_a_start_is_open_ended(): void
    {
        // The missing side must stay unbounded. Substituting a concrete date
        // would impose a limit the user never asked for.
        [$start, $end] = $this->service()->resolveRange('custom', '2026-07-01', null);

        $this->assertSame('2026-07-01 00:00:00', $start?->format('Y-m-d H:i:s'));
        $this->assertNull($end);
    }

    public function test_custom_range_with_only_an_end_has_no_lower_bound(): void
    {
        // Regression: this used to become [now()-30d, end], which silently
        // dropped every older row and matched nothing at all once `to` was
        // itself more than 30 days back.
        [$start, $end] = $this->service()->resolveRange('custom', null, '2026-01-31');

        $this->assertNull($start);
        $this->assertSame('2026-01-31 23:59:59', $end?->format('Y-m-d H:i:s'));
    }

    public function test_custom_range_with_an_unparseable_start_is_never_inverted(): void
    {
        // A bad `from` next to a valid `to` must not produce start > end, which
        // is a window no row can ever satisfy.
        [$start, $end] = $this->service()->resolveRange('custom', 'garbage', '2026-01-31');

        $this->assertNotNull($end);
        $this->assertTrue($start === null || $start->lessThan($end));
    }

    public function test_user_inverted_custom_range_falls_back_to_thirty_days(): void
    {
        // from after to: prefer the default window over an impossible range.
        [$start, $end] = $this->service()->resolveRange('custom', '2026-07-20', '2026-07-01');

        $this->assertSame('2026-06-27 12:00:00', $start?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-07-27 12:00:00', $end?->format('Y-m-d H:i:s'));
    }

    // --------------------------------------------------------------- likeTerm

    public function test_like_term_escapes_wildcards_and_the_escape_character(): void
    {
        // '!' is escaped first, otherwise the '!' introduced when escaping '%'
        // and '_' would be doubled a second time and break the pattern.
        $this->assertSame('%a!%b!_c!!d%', $this->service()->likeTerm('a%b_c!d'));
        $this->assertSame('%plain%', $this->service()->likeTerm('plain'));
    }

    // --------------------------------------------------------- channelOptions

    public function test_channel_options_are_distinct_sorted_and_skip_nulls(): void
    {
        LogEntry::factory()->count(2)->fromChannel('queue')->create();
        LogEntry::factory()->fromChannel('database')->create();
        LogEntry::factory()->create(['channel' => null]);

        $this->assertSame(['database', 'queue'], $this->service()->channelOptions());
    }

    public function test_channel_options_are_capped_at_fifty_entries(): void
    {
        // `channel` is effectively unbounded data, so a misconfigured logger
        // must not be able to render an unusable filter dropdown.
        for ($i = 0; $i < 60; $i++) {
            LogEntry::factory()->fromChannel('channel-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT))->create();
        }

        $this->assertCount(50, $this->service()->channelOptions());
    }
}
