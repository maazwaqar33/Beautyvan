<?php

declare(strict_types=1);

namespace BeautyVan\Operations;

use BeautyVan\Identity\AdminAccess;
use BeautyVan\Identity\AdminPrincipal;
use PDO;
use PDOStatement;
use Throwable;

final readonly class Store
{
    public function __construct(
        private PDO $db,
        public AdminPrincipal $actor,
        private AdminAccess $identity,
    ) {
    }

    /** @param array<string, scalar|null> $parameters */
    public function query(string $sql, array $parameters = []): PDOStatement
    {
        $statement = $this->db->prepare($sql);
        $statement->execute(['tenant' => $this->actor->organizationId] + $parameters);
        return $statement;
    }

    /** @param array<string, scalar|null> $parameters
     * @return list<array<string, mixed>>
     */
    public function rows(string $sql, array $parameters = []): array
    {
        return array_values($this->query($sql, $parameters)->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @param array<string, scalar|null> $parameters
     * @return array<string, mixed>|null
     */
    public function row(string $sql, array $parameters = []): ?array
    {
        $row = $this->query($sql, $parameters)->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function lastId(): int
    {
        return (int) $this->db->lastInsertId();
    }

    /**
     * @template Result
     * @param callable(): Result $work
     * @return Result
     */
    public function write(callable $work): mixed
    {
        $this->db->beginTransaction();
        try {
            // A company lock makes configuration changes and resource reservations atomic within that company.
            $this->query('SELECT id FROM organizations WHERE id = :tenant FOR UPDATE')->fetchColumn();
            $result = $work();
            $this->db->commit();
            return $result;
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function audit(string $event): void
    {
        $this->identity->audit($this->actor->organizationId, $this->actor->accountId, $event);
    }
}
