<?php

declare(strict_types=1);

namespace App\Controller\Api;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Smoke-test ендпоінт: перевіряє, що PHP, Nginx і БД між собою спілкуються.
 * Можна видалити, коли з'явиться реальний API.
 */
final class HealthController extends AbstractController
{
    #[Route('/api/health', name: 'api_health', methods: ['GET'])]
    public function __invoke(Connection $connection): JsonResponse
    {
        $dbOk = (bool) $connection->executeQuery('SELECT 1')->fetchOne();

        return $this->json([
            'status' => $dbOk ? 'ok' : 'degraded',
            'database' => $dbOk,
            'time' => (new \DateTimeImmutable())->format(\DATE_ATOM),
        ]);
    }
}
