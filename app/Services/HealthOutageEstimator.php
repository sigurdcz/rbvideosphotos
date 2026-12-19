<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

final class HealthOutageEstimator
{
    /** @param iterable<array{checked_at: string, status: string}> $checks Chronological checks in UTC. */
    public static function estimate(iterable $checks, DateTimeImmutable $now): array
    {
        $maxGap = HealthCheckService::STALE_AFTER_MINUTES * 60;
        $utc = new DateTimeZone('UTC');
        $incidents = [];
        $previousHealthy = null;
        $incident = null;
        $finish = static function (array $incident, ?int $recovered, string $state) use (&$incidents): void {
            $incident['recovered_at'] = $recovered;
            $incident['state'] = $state;
            $incident['min_seconds'] = $incident['last_failure'] - $incident['first_failure'];
            $incident['max_seconds'] = $recovered !== null && $incident['previous_healthy'] !== null
                ? $recovered - $incident['previous_healthy']
                : null;
            $incidents[] = $incident;
        };

        foreach ($checks as $check) {
            $time = (new DateTimeImmutable($check['checked_at'], $utc))->getTimestamp();
            if ($incident !== null && $time - $incident['last_failure'] > $maxGap) {
                $finish($incident, null, 'unknown');
                $incident = null;
                $previousHealthy = null;
            }
            if ($check['status'] === 'healthy') {
                if ($incident !== null) {
                    $finish($incident, $time, 'recovered');
                    $incident = null;
                }
                $previousHealthy = $time;
                continue;
            }

            $incident ??= [
                'first_failure' => $time,
                'previous_healthy' => $previousHealthy !== null && $time - $previousHealthy <= $maxGap
                    ? $previousHealthy
                    : null,
            ];
            $incident['last_failure'] = $time;
        }

        if ($incident !== null) {
            $finish($incident, null, $now->getTimestamp() - $incident['last_failure'] > $maxGap ? 'unknown' : 'ongoing');
        }
        return $incidents;
    }
}
