<?php

declare(strict_types=1);

namespace BeautyVan\Identity;

use PDO;
use SensitiveParameter;
use Throwable;

final readonly class MobileAccess
{
    public function __construct(private PDO $db, private AdminAccess $accounts)
    {
    }

    /** @return array{organizationId: int, accountId: int, staffId: int, displayName: string, role: string}|null */
    public function current(#[SensitiveParameter] string $token): ?array
    {
        if (preg_match('/^[0-9a-f]{64}$/D', $token) !== 1) {
            return null;
        }

        $query = $this->db->prepare(<<<'SQL'
            SELECT s.organization_id, s.account_id, a.staff_id, a.role, staff.display_name
            FROM mobile_sessions s
            JOIN admin_accounts a ON a.id = s.account_id AND a.organization_id = s.organization_id
            JOIN staff ON staff.id = a.staff_id AND staff.organization_id = a.organization_id
            WHERE s.token_hash = :hash AND s.expires_at > UTC_TIMESTAMP(6) AND a.enabled = TRUE
                AND a.role IN ('driver', 'practitioner')
            SQL);
        $query->execute(['hash' => hash('sha256', $token)]);
        $row = $query->fetch();
        if (!is_array($row)) {
            return null;
        }

        return [
            'organizationId' => (int) $row['organization_id'],
            'accountId' => (int) $row['account_id'],
            'staffId' => (int) $row['staff_id'],
            'displayName' => (string) $row['display_name'],
            'role' => (string) $row['role'],
        ];
    }

    public function revoke(#[SensitiveParameter] string $token, int $tenant, int $account): void
    {
        $this->db->beginTransaction();
        try {
            $delete = $this->db->prepare(<<<'SQL'
                DELETE FROM mobile_sessions WHERE token_hash = :hash
                    AND organization_id = :tenant AND account_id = :account
                SQL);
            $delete->execute(['hash' => hash('sha256', $token), 'tenant' => $tenant, 'account' => $account]);
            if ($delete->rowCount() === 1) {
                $this->accounts->audit($tenant, $account, 'mobile_logout');
            }
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }
}
