<?php

declare(strict_types=1);

namespace App\Geo;

use Doctrine\DBAL\Connection;

final class MySqlProviderGate implements ProviderGate
{
    private const NOW = '(UNIX_TIMESTAMP(NOW(6)) * 1000000)';

    public function __construct(private readonly Connection $db)
    {
    }

    public function run(string $provider, callable $request): array
    {
        if ($this->db->isTransactionActive()) {
            throw new \LogicException('External requests are prohibited in database transactions.');
        }
        $lock = 'carpool-map-'.hash('sha1', $this->db->getDatabase().':'.$provider);
        if ((int) $this->db->fetchOne('SELECT GET_LOCK(?, 0)', [$lock]) !== 1) {
            throw new MapFailure('rate_limit');
        }
        try {
            // The persistent deadline also outlives a worker crashing in flight.
            if ($this->db->executeStatement(
                'UPDATE map_provider_quota SET next_request_us = '.self::NOW.' + 12000000
                 WHERE provider = ? AND next_request_us <= '.self::NOW,
                [$provider],
            ) !== 1) {
                throw new MapFailure('rate_limit');
            }
            $wait = 1;
            try {
                return $request();
            } catch (MapFailure $failure) {
                $wait = max(1, $failure->retryAfter);
                throw $failure;
            } finally {
                $this->db->executeStatement(
                    'UPDATE map_provider_quota SET next_request_us = '.self::NOW.' + ? WHERE provider = ?',
                    [$wait * 1000000, $provider],
                );
            }
        } finally {
            $this->db->fetchOne('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }
}
