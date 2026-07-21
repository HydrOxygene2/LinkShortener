<?php

namespace App\Logging;

use Monolog\Logger;

/**
 * Custom log channel factory (config/logging.php → 'database').
 *
 * Returns a Monolog logger backed by DatabaseLogHandler, which persists records
 * to the `logs` table. Registered via `'driver' => 'custom', 'via' => ...`.
 */
class DatabaseLogger
{
    /**
     * @param  array{level?: string}  $config
     */
    public function __invoke(array $config): Logger
    {
        $logger = new Logger('database');
        $logger->pushHandler(new DatabaseLogHandler($config['level'] ?? 'error'));

        return $logger;
    }
}
