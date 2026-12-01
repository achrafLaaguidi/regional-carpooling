<?php

declare(strict_types=1);

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HealthController
{
    #[Route('/healthz', name: 'app_health', methods: ['GET'])]
    public function __invoke(Connection $db): Response
    {
        $ready = false;
        try {
            $ready = $db->fetchOne('SELECT 1 FROM map_provider_quota LIMIT 1') !== false;
        } catch (Exception) {
            // Health checks deliberately disclose no database or exception information.
        }

        return new Response($ready ? "ok\n" : "unavailable\n", $ready ? 200 : 503, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Cache-Control' => 'no-store',
        ]);
    }
}
