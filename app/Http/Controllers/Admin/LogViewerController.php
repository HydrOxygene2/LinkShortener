<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LogEntry;
use App\Services\LogQueryService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin log viewer (issue #55): a filterable, paginated view over the `logs`
 * table written by App\Logging\DatabaseLogHandler.
 *
 * Like AdminController, authorization lives entirely on the route
 * (`permission:access admin`); no per-action Gate calls are repeated here.
 */
class LogViewerController extends Controller
{
    /** Rows per page. Not overridable by ?per_page= — an unbounded page size is a trivial memory DoS. */
    public const PER_PAGE = 25;

    /** Characters of message/url kept in the list payload. */
    public const PREVIEW = 200;

    /** Re-exported from the service so views/tests have one obvious source. */
    public const LEVELS = LogQueryService::LEVELS;

    public const RANGES = LogQueryService::RANGES;

    public const METHODS = LogQueryService::METHODS;

    public const SORTS = LogQueryService::SORTS;

    public function __construct(private readonly LogQueryService $logs) {}

    /**
     * Paginated log list.
     */
    public function index(Request $request): Response
    {
        $filters = $this->logs->sanitise($request);

        // sanitise() already guarantees a whitelisted key; the fallback keeps a
        // future drift between the two whitelists from becoming a 500.
        [$column, $direction] = self::SORTS[$filters['sort']] ?? self::SORTS['newest'];

        $logs = $this->logs
            ->apply(LogEntry::query()->with('user:id,name,email'), $filters)
            // created_at only has second resolution and the handler writes
            // bursts, so id is a tiebreak to keep paging stable (no row shown
            // twice or skipped between pages).
            ->orderBy($column, $direction)
            ->orderBy('id', $direction)
            ->paginate(perPage: self::PER_PAGE, page: $filters['page'])
            ->withQueryString()
            ->through(fn (LogEntry $log): array => $this->listRow($log));

        return Inertia::render('admin/logs/Index', [
            'logs' => $logs,
            'filters' => $filters,
            'levels' => self::LEVELS,
            'ranges' => self::RANGES,
            'methods' => self::METHODS,
            'channels' => $this->logs->channelOptions(),
            // Unfiltered existence check: the frontend uses it to distinguish
            // "no logs have ever been recorded" from "no logs match these
            // filters", which a total of 0 cannot tell apart.
            'hasAnyLogs' => LogEntry::query()->exists(),
        ]);
    }

    /**
     * One row of the log list.
     *
     * Named rather than inlined so the list payload has a single definition:
     * the frontend's LogRow interface and the payload-shape tests both describe
     * exactly this array.
     *
     * @return array<string, mixed>
     */
    private function listRow(LogEntry $log): array
    {
        return [
            'id' => $log->id,
            'level' => $log->level,
            'level_name' => $log->level_name,
            'message' => Str::limit((string) $log->message, self::PREVIEW),
            'channel' => $log->channel,
            'exception_class' => $log->exception_class,
            'method' => $log->method,
            // Null preserved (the column is nullable for console/queue logs);
            // an empty string would render as a blank link target.
            'url' => $log->url === null ? null : Str::limit($log->url, self::PREVIEW),
            'ip' => $log->ip,
            'user' => $this->userPayload($log),
            // Booleans instead of the values themselves: a page of stack traces
            // and context blobs is megabytes of JSON the list never renders.
            // The detail view loads them for one row instead.
            'has_context' => $log->getRawOriginal('context') !== null,
            'has_trace' => $log->getRawOriginal('trace') !== null,
            'created_at' => $log->created_at,
        ];
    }

    /**
     * A single log record, with full message, context and stack trace.
     */
    public function show(LogEntry $log): Response
    {
        $log->loadMissing('user:id,name,email');

        $context = $log->context;
        $rawContext = $log->getRawOriginal('context');

        return Inertia::render('admin/logs/Show', [
            'log' => [
                'id' => $log->id,
                'level' => $log->level,
                'level_name' => $log->level_name,
                'message' => $log->message,
                'channel' => $log->channel,
                'context' => $context,
                // Surfaced only when the array cast produced nothing from a
                // non-null column, i.e. the stored JSON is malformed. Showing
                // the raw text beats silently pretending there was no context.
                'context_raw' => $context === null && $rawContext !== null ? $rawContext : null,
                'exception_class' => $log->exception_class,
                'file' => $log->file,
                'line' => $log->line,
                'trace' => $log->trace,
                'user' => $this->userPayload($log),
                'url' => $log->url,
                'method' => $log->method,
                'ip' => $log->ip,
                'created_at' => $log->created_at,
            ],
        ]);
    }

    /**
     * Describe the user a log row belongs to.
     *
     * `logs.user_id` intentionally has no foreign key so records outlive the
     * accounts they reference — which means a set user_id with no matching row
     * is normal, not corruption, and is reported as deleted rather than as no
     * user at all.
     *
     * @return array{id:int, name:?string, email:?string, deleted:bool}|null
     */
    private function userPayload(LogEntry $log): ?array
    {
        if ($log->user_id === null) {
            return null;
        }

        $user = $log->user;

        return [
            'id' => (int) $log->user_id,
            'name' => $user?->name,
            'email' => $user?->email,
            'deleted' => $user === null,
        ];
    }
}
