<?php

namespace App\Logging;

use Illuminate\Support\Facades\DB;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\LogRecord;
use Throwable;

/**
 * Persists log records to the `logs` table (issue #45).
 *
 * Self-guarding: the whole write is wrapped in try/catch and any failure is
 * swallowed. A logging backend must never take down the request that triggered
 * it, and must never recurse (a failed DB insert logging itself would loop).
 * The daily file channel remains the source of truth if this degrades.
 */
class DatabaseLogHandler extends AbstractProcessingHandler
{
    /**
     * Write one record. Never throws.
     */
    protected function write(LogRecord $record): void
    {
        try {
            $exception = $record->context['exception'] ?? null;
            $isThrowable = $exception instanceof Throwable;

            // Context minus the raw exception object (not JSON-serializable and
            // captured separately below).
            $context = $record->context;
            unset($context['exception']);

            DB::table('logs')->insert([
                'level' => $record->level->toPsrLogLevel(),
                'level_name' => $record->level->getName(),
                'message' => $record->message,
                'channel' => $record->channel,
                'context' => $context === [] ? null : $this->encode($context),
                'exception_class' => $isThrowable ? $exception::class : null,
                'file' => $isThrowable ? $exception->getFile() : null,
                'line' => $isThrowable ? $exception->getLine() : null,
                'trace' => $isThrowable ? $exception->getTraceAsString() : null,
                'user_id' => $this->currentUserId(),
                'url' => $this->requestValue(fn () => request()->fullUrl()),
                'method' => $this->requestValue(fn () => request()->method()),
                'ip' => $this->requestValue(fn () => request()->ip()),
                'created_at' => $record->datetime,
            ]);
        } catch (Throwable) {
            // Degrade silently: logging must not break the caller or recurse.
        }
    }

    /**
     * JSON-encode context, tolerating unencodable values.
     */
    private function encode(array $context): ?string
    {
        $json = json_encode($context, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return $json === false ? null : $json;
    }

    /**
     * Authenticated user id, or null in console/guest context. Guarded because
     * the auth stack may be unavailable when logging very early or from a queue.
     */
    private function currentUserId(): ?int
    {
        return $this->requestValue(fn () => auth()->id());
    }

    /**
     * Resolve a request/auth-dependent value, returning null if unavailable
     * (console commands, queue workers, early-boot failures).
     *
     * @template T
     *
     * @param  callable(): T  $resolver
     * @return T|null
     */
    private function requestValue(callable $resolver)
    {
        try {
            return app()->runningInConsole() ? null : $resolver();
        } catch (Throwable) {
            return null;
        }
    }
}
