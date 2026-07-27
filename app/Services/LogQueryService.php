<?php

namespace App\Services;

use App\Models\LogEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Filtering/sanitisation for the admin log viewer (issue #55).
 *
 * Split out of the controller because every value here originates in the query
 * string: the sanitiser is the single trust boundary, and keeping it in one
 * class makes it unit-testable without booting HTTP.
 *
 * Everything is written in portable SQL (no FULLTEXT/MATCH AGAINST): the test
 * suite runs on SQLite and must exercise the exact code path MySQL runs in
 * production, otherwise the filters are effectively untested.
 */
class LogQueryService
{
    /** Longest accepted length for any free-text filter value. */
    public const MAX_INPUT = 200;

    /** Highest accepted page number, so a huge ?page= can't force a pathological OFFSET scan. */
    public const MAX_PAGE = 10000;

    /** Most channels offered in the filter dropdown. */
    public const MAX_CHANNELS = 50;

    /** PSR-3 levels, ordered most to least severe. */
    public const LEVELS = ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'];

    /** Date-window presets; 'custom' reads from/to. */
    public const RANGES = ['today', '7d', '30d', '90d', 'all', 'custom'];

    /** HTTP methods a log row can carry. */
    public const METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'];

    /**
     * Sort options. Values are [column, direction] pairs, so `orderBy` is only
     * ever fed literals from this map — never a user-supplied string.
     */
    public const SORTS = [
        'newest' => ['created_at', 'desc'],
        'oldest' => ['created_at', 'asc'],
    ];

    /**
     * Normalise the query string into a fully-populated filter array.
     *
     * Every key is always present and every free-text key is a string ('' when
     * unset, never null) because the frontend binds these straight to native
     * inputs, which cannot render null.
     *
     * @return array{search:string, level:string, channel:string, method:string, user:string, url:string, range:string, from:string, to:string, sort:string, page:int}
     */
    public function sanitise(Request $request): array
    {
        $level = $this->text($request->query('level'));
        $range = $this->text($request->query('range'));
        $sort = $this->text($request->query('sort'));

        // Uppercased before the whitelist check so ?method=get still filters.
        $method = strtoupper($this->text($request->query('method')));

        return [
            'search' => $this->text($request->query('search')),
            'level' => in_array($level, self::LEVELS, true) ? $level : '',
            'channel' => $this->text($request->query('channel')),
            'method' => in_array($method, self::METHODS, true) ? $method : '',
            'user' => $this->text($request->query('user')),
            'url' => $this->text($request->query('url')),
            'range' => in_array($range, self::RANGES, true) ? $range : '30d',
            'from' => $this->text($request->query('from')),
            'to' => $this->text($request->query('to')),
            'sort' => array_key_exists($sort, self::SORTS) ? $sort : 'newest',
            'page' => $this->page($request->query('page')),
        ];
    }

    /**
     * Coerce one raw query-string value into a bounded string.
     *
     * The is_string() guard comes first so array input (?level[]=x) degrades to
     * '' instead of raising "Array to string conversion"; mb_substr caps the
     * length so a multi-megabyte LIKE term can't be used to burn CPU.
     */
    private function text(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        return mb_substr(trim($value), 0, self::MAX_INPUT);
    }

    /**
     * Clamp the page number into [1, MAX_PAGE].
     */
    private function page(mixed $value): int
    {
        if (! is_string($value) && ! is_int($value)) {
            return 1;
        }

        return is_numeric($value) ? max(1, min(self::MAX_PAGE, (int) $value)) : 1;
    }

    /**
     * Apply the sanitised filters to a logs query.
     *
     * @param  Builder<LogEntry>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<LogEntry>
     */
    public function apply(Builder $query, array $filters): Builder
    {
        [$start, $end] = $this->resolveRange(
            (string) ($filters['range'] ?? '30d'),
            ($filters['from'] ?? '') !== '' ? (string) $filters['from'] : null,
            ($filters['to'] ?? '') !== '' ? (string) $filters['to'] : null,
        );

        $search = (string) ($filters['search'] ?? '');
        $url = (string) ($filters['url'] ?? '');
        $user = (string) ($filters['user'] ?? '');

        return $query
            ->when($start, fn (Builder $q): Builder => $q->where('created_at', '>=', $start))
            ->when($end, fn (Builder $q): Builder => $q->where('created_at', '<=', $end))
            ->when(($filters['level'] ?? '') !== '', fn (Builder $q): Builder => $q->where('level', $filters['level']))
            ->when(($filters['channel'] ?? '') !== '', fn (Builder $q): Builder => $q->where('channel', $filters['channel']))
            ->when(($filters['method'] ?? '') !== '', fn (Builder $q): Builder => $q->where('method', $filters['method']))
            ->when($url !== '', fn (Builder $q): Builder => $q->whereRaw("url LIKE ? ESCAPE '!'", [$this->likeTerm($url)]))
            ->when($user !== '', fn (Builder $q): Builder => $this->applyUser($q, $user))
            // Nested group: without it the OR would escape the surrounding
            // filters and match rows outside the level/date window.
            ->when($search !== '', function (Builder $q) use ($search): void {
                $term = $this->likeTerm($search);

                $q->where(function (Builder $q) use ($term): void {
                    $q->whereRaw("message LIKE ? ESCAPE '!'", [$term])
                        ->orWhereRaw("context LIKE ? ESCAPE '!'", [$term]);
                });
            });
    }

    /**
     * Dual-mode user filter: a bare id, or a name/email substring.
     *
     * ctype_digit (not is_numeric) so '1e3', '-1' and '1.5' take the text path
     * rather than being silently cast to a nonsense user id.
     *
     * @param  Builder<LogEntry>  $query
     * @return Builder<LogEntry>
     */
    private function applyUser(Builder $query, string $value): Builder
    {
        if (ctype_digit($value)) {
            return $query->where('user_id', (int) $value);
        }

        $term = $this->likeTerm($value);

        // Subquery rather than a join: logs.user_id has no foreign key, so a
        // join would silently drop rows whose user has been deleted.
        return $query->whereIn('user_id', DB::table('users')
            ->select('id')
            ->whereRaw("email LIKE ? ESCAPE '!'", [$term])
            ->orWhereRaw("name LIKE ? ESCAPE '!'", [$term]));
    }

    /**
     * Wrap a search value in wildcards, escaping the LIKE metacharacters.
     *
     * '!' is the escape character (not the more familiar backslash) because
     * SQLite has no default LIKE escape and rejects multi-character escape
     * strings; '!' works identically on MySQL and SQLite. Public so the
     * escaping rules can be unit-tested directly.
     */
    public function likeTerm(string $value): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value).'%';
    }

    /**
     * Resolve a range key (or custom from/to) into [start, end].
     * A null start means all-time.
     *
     * Deliberately not AnalyticsService::resolveRange: that one returns a third
     * "grouping" element which is meaningless for a log list.
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    public function resolveRange(string $range, ?string $from = null, ?string $to = null): array
    {
        return match ($range) {
            'today' => [now()->startOfDay(), now()],
            '7d' => [now()->subDays(7), now()],
            '90d' => [now()->subDays(90), now()],
            'all' => [null, null],
            'custom' => $this->resolveCustom($from, $to),
            default => $this->defaultWindow(), // 30d
        };
    }

    /**
     * Resolve a custom from/to pair, treating each bound independently.
     *
     * A missing or unparseable bound leaves that side *unbounded* rather than
     * defaulting to 30 days ago. That matters because it is reachable with
     * entirely valid input: the UI's date fields switch the range to 'custom'
     * as soon as either one is touched, so filling in only "to" used to inject a
     * 30-day floor and silently drop every older row — returning nothing at all
     * once "to" was itself more than 30 days back.
     *
     * If neither bound is usable, or the user inverted them, fall back to the
     * default window instead of returning a range that can never match.
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    private function resolveCustom(?string $from, ?string $to): array
    {
        $start = $this->parseOrNull($from)?->startOfDay();
        $end = $this->parseOrNull($to)?->endOfDay();

        if ($start === null && $end === null) {
            return $this->defaultWindow();
        }

        if ($start !== null && $end !== null && $start->greaterThan($end)) {
            return $this->defaultWindow();
        }

        return [$start, $end];
    }

    /**
     * The window applied whenever no usable range was supplied.
     *
     * Every unfiltered view carries this lower bound so the database can range
     * scan created_at before the unindexable LIKE filters are applied.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function defaultWindow(): array
    {
        return [now()->subDays(30), now()];
    }

    /**
     * Parse a user-supplied date, returning null when missing or unparseable so
     * a bad ?from=/&to= falls back to the default window instead of throwing.
     *
     * report: false is essential here — the default rescue() behaviour would
     * report the InvalidFormatException, which writes a row into the very
     * `logs` table this page renders. Every malformed date would then create
     * new noise for the viewer to display: a self-amplifying loop.
     */
    private function parseOrNull(?string $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        return rescue(fn () => Carbon::parse($value), null, false);
    }

    /**
     * Distinct channels present in the table, for the filter dropdown.
     *
     * Capped: the column is unbounded user-ish data (a misconfigured channel
     * name would otherwise render an unusable select).
     *
     * @return list<string>
     */
    public function channelOptions(): array
    {
        $channels = LogEntry::query()
            ->whereNotNull('channel')
            ->distinct()
            ->limit(self::MAX_CHANNELS)
            ->pluck('channel')
            ->map(fn (mixed $channel): string => (string) $channel)
            ->all();

        sort($channels);

        return array_values($channels);
    }
}
