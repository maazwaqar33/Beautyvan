<?php

declare(strict_types=1);

namespace BeautyVan\Identity;

use InvalidArgumentException;
use OTPHP\TOTP;
use PDO;
use SensitiveParameter;

final readonly class AdminEnrollment
{
    public function __construct(private PDO $db, private AdminSecrets $secrets)
    {
    }

    public function createDemoAccount(
        string $organization,
        string $staffCode,
        string $email,
        AdminRole $role,
        #[SensitiveParameter] string $password,
    ): TOTP {
        if (
            !str_starts_with($organization, 'demo-')
            || !str_ends_with($email, '.test')
            || strlen($email) > 254
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || strlen($password) < 12
            || strlen($password) > 128
        ) {
            throw new InvalidArgumentException('Use a demo company, a .test email and a password of 12 to 128 bytes.');
        }

        $totp = TOTP::generate()->withIssuer('Beauty Van Demo')->withLabel($email);
        $insert = $this->db->prepare(<<<'SQL'
            INSERT INTO admin_accounts (organization_id, staff_id, email, role, password_hash, mfa_secret)
            SELECT o.id, staff.id, :email, :role, :hash, :mfa
            FROM organizations o JOIN staff ON staff.organization_id = o.id
            WHERE o.slug = :organization AND staff.code = :staff
            SQL);
        $insert->execute([
            'email' => $email,
            'role' => $role->value,
            'hash' => password_hash($password, PASSWORD_ARGON2ID),
            'mfa' => $this->secrets->encrypt($totp->getSecret()),
            'organization' => $organization,
            'staff' => $staffCode,
        ]);
        if ($insert->rowCount() !== 1) {
            throw new InvalidArgumentException('The demo company or staff record does not exist.');
        }

        return $totp;
    }
}
