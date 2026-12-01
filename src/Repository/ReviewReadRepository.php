<?php

declare(strict_types=1);

namespace App\Repository;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

final class ReviewReadRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** @return array{average: ?string, count: int} */
    public function summary(int $recipient): array
    {
        return $this->db->fetchAssociative('SELECT AVG(rating) AS average, COUNT(*) AS count FROM review WHERE recipient_id = ?', [$recipient]);
    }

    /**
     * @param list<int> $recipients
     * @return array<int, array{average: string, count: int}>
     */
    public function summaries(array $recipients): array
    {
        if ($recipients === []) {
            return [];
        }

        return $this->db->fetchAllAssociativeIndexed(
            'SELECT recipient_id, AVG(rating) AS average, COUNT(*) AS count FROM review WHERE recipient_id IN (?) GROUP BY recipient_id',
            [array_values(array_unique($recipients))],
            [ArrayParameterType::INTEGER],
        );
    }

    public function received(int $recipient, int $offset): array
    {
        return array_map(static function (array $row): array {
            $row['created_at'] = new DateTimeImmutable($row['created_at'], new DateTimeZone('UTC'));

            return $row;
        }, $this->db->fetchAllAssociative(
            'SELECT r.id, r.rating, r.comment, r.created_at, a.id AS author_id, a.first_name, a.last_name
             FROM review r JOIN app_user a ON a.id = r.author_id
             WHERE r.recipient_id = ? ORDER BY r.id DESC LIMIT 21 OFFSET '.max(0, $offset),
            [$recipient],
        ));
    }
}
