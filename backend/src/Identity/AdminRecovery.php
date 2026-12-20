<?php

declare(strict_types=1);

namespace BeautyVan\Identity;

use PDO;
use SensitiveParameter;
use Throwable;

final readonly class AdminRecovery
{
    public function __construct(private PDO $db, private AdminAccess $accounts, private AdminSecrets $secrets)
    {
    }

    public function request(string $organization, string $email): void
    {
        if (!$this->accounts->recordAttempt($this->secrets->loginBucket($organization, $email, 'recovery'))) {
            return;
        }

        $this->db->beginTransaction();
        try {
            $find = $this->db->prepare(<<<'SQL'
                SELECT a.id, a.organization_id FROM admin_accounts a JOIN organizations o ON o.id = a.organization_id
                WHERE o.slug = :organization AND a.email = :email AND a.enabled = TRUE
                    AND a.role IN ('owner', 'operations', 'reception', 'accountant') FOR UPDATE OF a
                SQL);
            $find->execute(['organization' => $organization, 'email' => $email]);
            $row = $find->fetch();
            if (is_array($row)) {
                $this->createChallenge((int) $row['organization_id'], (int) $row['id']);
            }
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function complete(
        #[SensitiveParameter] string $token,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] string $code,
    ): bool {
        $this->db->beginTransaction();
        try {
            $hash = hash('sha256', $token);
            $find = $this->db->prepare(<<<'SQL'
                SELECT r.organization_id, r.account_id, a.mfa_secret, a.last_totp_step FROM admin_recovery r
                JOIN admin_accounts a ON a.id = r.account_id AND a.organization_id = r.organization_id
                WHERE r.token_hash = :hash AND r.attempts < 5 AND r.expires_at > UTC_TIMESTAMP(6)
                    AND a.enabled = TRUE AND a.role IN ('owner', 'operations', 'reception', 'accountant') FOR UPDATE
                SQL);
            $find->execute(['hash' => $hash]);
            $row = $find->fetch();
            if (!is_array($row)) {
                $this->db->rollBack();
                return false;
            }

            $step = $this->accounts->verifyCode((string) $row['mfa_secret'], $code, (int) $row['last_totp_step']);
            if ($step === null) {
                $this->db->prepare('UPDATE admin_recovery SET attempts = attempts + 1 WHERE token_hash = :hash')
                    ->execute(['hash' => $hash]);
                $this->db->commit();
                return false;
            }

            $this->replacePassword((int) $row['organization_id'], (int) $row['account_id'], $password, $step);
            $this->db->prepare('DELETE FROM admin_recovery WHERE token_hash = :hash')->execute(['hash' => $hash]);
            $this->db->commit();
            return true;
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    private function createChallenge(int $tenant, int $account): void
    {
        $scope = ['tenant' => $tenant, 'account' => $account];
        $this->db->prepare(<<<'SQL'
            DELETE FROM admin_recovery WHERE organization_id = :tenant AND account_id = :account
                AND expires_at <= UTC_TIMESTAMP(6)
            SQL)->execute($scope);

        $code = bin2hex(random_bytes(32));
        $hash = hash('sha256', $code);
        $insert = $this->db->prepare(<<<'SQL'
            INSERT INTO admin_recovery (token_hash, organization_id, account_id, expires_at)
            VALUES (:hash, :tenant, :account, UTC_TIMESTAMP(6) + INTERVAL 15 MINUTE)
            ON DUPLICATE KEY UPDATE account_id = admin_recovery.account_id
            SQL);
        $insert->execute($scope + ['hash' => $hash]);
        if ($insert->rowCount() !== 1) {
            return;
        }

        $enqueue = $this->db->prepare(<<<'SQL'
            INSERT INTO outbox_jobs (organization_id, idempotency_key, kind, payload)
            VALUES (:tenant, :message, 'notify', :payload)
            SQL);
        $enqueue->execute([
            'tenant' => $tenant,
            'message' => 'admin-recovery-' . $hash,
            'payload' => json_encode([
                'channel' => 'email',
                'template' => 'admin_password_recovery',
                'protectedContent' => base64_encode($this->secrets->encrypt($code)),
            ], JSON_THROW_ON_ERROR),
        ]);
        $this->accounts->audit($tenant, $account, 'recovery_requested');
    }

    private function replacePassword(
        int $tenant,
        int $account,
        #[SensitiveParameter] string $password,
        int $step,
    ): void {
        $scope = ['tenant' => $tenant, 'account' => $account];
        $this->db->prepare(<<<'SQL'
            UPDATE admin_accounts SET password_hash = :password, last_totp_step = :step
            WHERE organization_id = :tenant AND id = :account
            SQL)->execute($scope + ['password' => password_hash($password, PASSWORD_ARGON2ID), 'step' => $step]);
        foreach (['admin_sessions', 'mobile_sessions'] as $table) {
            $this->db->prepare('DELETE FROM ' . $table . ' WHERE organization_id = :tenant AND account_id = :account')
                ->execute($scope);
        }
        $this->accounts->audit($tenant, $account, 'password_reset');
    }
}
