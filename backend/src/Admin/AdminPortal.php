<?php

declare(strict_types=1);

namespace BeautyVan\Admin;

use BeautyVan\Identity\AdminAccess;
use PDO;
use RuntimeException;
use Throwable;

final readonly class AdminPortal
{
    public function __construct(private PDO $db, private AdminAccess $access)
    {
    }

    /** @return array<string, int> */
    public function overview(int $organizationId): array
    {
        $query = $this->db->prepare(<<<'SQL'
            SELECT
                (SELECT COUNT(*) FROM vans WHERE organization_id = o.id) AS vans,
                (SELECT COUNT(*) FROM staff WHERE organization_id = o.id) AS staff,
                (SELECT COUNT(*) FROM customers WHERE organization_id = o.id) AS customers,
                (SELECT COUNT(*) FROM services WHERE organization_id = o.id AND kind = 'treatment') AS treatments,
                (SELECT COUNT(*) FROM services WHERE organization_id = o.id AND kind = 'consultation') AS consultations
            FROM organizations o WHERE o.id = :organization
            SQL);
        $query->execute(['organization' => $organizationId]);
        $data = $query->fetch();
        if (!is_array($data)) {
            throw new RuntimeException('The organization is unavailable.');
        }

        return [
            'vans' => (int) $data['vans'],
            'staff' => (int) $data['staff'],
            'customers' => (int) $data['customers'],
            'treatments' => (int) $data['treatments'],
            'consultations' => (int) $data['consultations'],
        ];
    }

    /** @return array{palette: string, version: int} */
    public function appearance(int $organizationId): array
    {
        $select = $this->db->prepare(<<<'SQL'
            SELECT palette, version FROM organization_appearance WHERE organization_id = :id
            SQL);
        $select->execute(['id' => $organizationId]);
        $data = $select->fetch();
        if (!is_array($data)) {
            return ['palette' => 'sage', 'version' => 0];
        }

        return ['palette' => (string) $data['palette'], 'version' => (int) $data['version']];
    }

    /** @return array{palette: string, version: int}|null */
    public function publishAppearance(int $tenant, int $account, string $palette, int $version): ?array
    {
        $this->db->beginTransaction();
        try {
            $initialize = $this->db->prepare(<<<'SQL'
                INSERT INTO organization_appearance (organization_id) VALUES (:tenant)
                ON DUPLICATE KEY UPDATE organization_id = organization_appearance.organization_id
                SQL);
            $initialize->execute(['tenant' => $tenant]);
            $update = $this->db->prepare(<<<'SQL'
                UPDATE organization_appearance SET palette = :palette, version = version + 1
                WHERE organization_id = :tenant AND version = :version
                SQL);
            $update->execute(['palette' => $palette, 'tenant' => $tenant, 'version' => $version]);
            if ($update->rowCount() !== 1) {
                $this->db->rollBack();
                return null;
            }

            $this->access->audit($tenant, $account, 'appearance_published');
            $this->db->commit();
            return ['palette' => $palette, 'version' => $version + 1];
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }
}
