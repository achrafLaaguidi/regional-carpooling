<?php

declare(strict_types=1);

namespace App\Repository;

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

    public function received(int $recipient, int $offset): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT r.id, r.rating, r.comment, r.created_at, a.id AS author_id, a.first_name, a.last_name
             FROM review r JOIN app_user a ON a.id = r.author_id
             WHERE r.recipient_id = ? ORDER BY r.id DESC LIMIT 21 OFFSET '.max(0, $offset),
            [$recipient],
        );
    }
}
