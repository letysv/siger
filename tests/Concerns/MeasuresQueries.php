<?php

namespace Tests\Concerns;

use Closure;
use Illuminate\Support\Facades\DB;

trait MeasuresQueries
{
    /**
     * Measures a warm render against the isolated test database.
     *
     * @return array{queries: int, sql_ms: float, elapsed_ms: float}
     */
    private function measureQueries(string $label, Closure $operation): array
    {
        $connection = DB::connection();
        $this->assertSame('sqlite', $connection->getDriverName());
        $this->assertSame(':memory:', $connection->getDatabaseName());

        $wasLogging = $connection->logging();
        $connection->disableQueryLog();
        $operation();
        $samples = [];

        try {
            for ($iteration = 0; $iteration < 5; $iteration++) {
                $connection->flushQueryLog();
                $connection->enableQueryLog();
                $start = hrtime(true);

                $operation();

                $elapsed = (hrtime(true) - $start) / 1_000_000;
                $queries = $connection->getQueryLog();
                $connection->disableQueryLog();
                $samples[] = [
                    'queries' => count($queries),
                    'sql_ms' => array_sum(array_column($queries, 'time')),
                    'elapsed_ms' => $elapsed,
                ];
            }
        } finally {
            $connection->disableQueryLog();
            $connection->flushQueryLog();

            if ($wasLogging) {
                $connection->enableQueryLog();
            }
        }

        $result = [];
        foreach (['queries', 'sql_ms', 'elapsed_ms'] as $metric) {
            $values = array_column($samples, $metric);
            sort($values);
            $result[$metric] = $metric === 'queries' ? (int) $values[2] : (float) $values[2];
        }

        if (getenv('HELPDESK_BENCHMARK') === '1') {
            fwrite(STDOUT, PHP_EOL.json_encode([
                'benchmark' => $label,
                'driver' => 'sqlite :memory:',
                'samples' => count($samples),
                ...$result,
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL);
        }

        return $result;
    }
}
