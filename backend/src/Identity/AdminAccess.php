<?php

declare(strict_types=1);

namespace BeautyVan\Identity;

use OTPHP\TOTP;
use PDO;
use SensitiveParameter;
use Throwable;

final readonly class AdminAccess
{
    // This hash has no corresponding account or usable password.
    private const DUMMY_PASSWORD_HASH = '$argon2id$v=19$m=65536,t=4,p=1$NzJmQTNyV2NMRTF0OFNlQQ'
        . '$LDYi0DVrTVZdt7TUmbfG0z3Hftqno+YSXJqAi0kid/k';

    public function __construct(private PDO $db, private AdminSecrets $secrets)
    {
    }

    public function login(
        string $organization,
        string $email,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] string $code,
        SessionAudience $audience = SessionAudience::Admin,
    ): ?string {
        $bucket = $this->secrets->loginBucket($organization, $email);
        if (!$this->recordAttempt($bucket)) {
            throw new LoginRateLimited();
        }

        $this->db->beginTransaction();
        try {
            $find = $this->db->prepare(<<<'SQL'
                SELECT a.id, a.organization_id, a.role, a.password_hash, a.mfa_secret, a.last_totp_step, a.enabled
                FROM admin_accounts a JOIN organizations o ON o.id = a.organization_id
                WHERE o.slug = :organization AND a.email = :email FOR UPDATE OF a
                SQL);
            $find->execute(['organization' => $organization, 'email' => $email]);
            $row = $find->fetch();
            $passwordHash = is_array($row) ? (string) $row['password_hash'] : self::DUMMY_PASSWORD_HASH;
            $verified = password_verify($password, $passwordHash);
            if (!is_array($row)) {
                $this->db->rollBack();
                return null;
            }

            $id = (int) $row['id'];
            $tenant = (int) $row['organization_id'];
            $role = AdminRole::from((string) $row['role']);
            $permission = $audience === SessionAudience::Mobile ? $role->canUseMobile() : $role->canViewOverview();
            $prefix = $audience === SessionAudience::Mobile ? 'mobile_' : '';
            if (!$verified || !(bool) $row['enabled'] || !$permission) {
                $this->audit($tenant, $id, $prefix . 'login_denied');
                $this->db->commit();
                return null;
            }

            $step = $this->verifyCode((string) $row['mfa_secret'], $code, (int) $row['last_totp_step']);
            if ($step === null) {
                $this->audit($tenant, $id, $prefix . 'login_denied');
                $this->db->commit();
                return null;
            }

            $account = $this->db->prepare(<<<'SQL'
                UPDATE admin_accounts SET last_totp_step = :step, password_hash = :password
                WHERE id = :id AND organization_id = :tenant
                SQL);
            $account->execute([
                'step' => $step,
                'password' => password_needs_rehash($passwordHash, PASSWORD_ARGON2ID)
                    ? password_hash($password, PASSWORD_ARGON2ID)
                    : $passwordHash,
                'id' => $id,
                'tenant' => $tenant,
            ]);
            $token = bin2hex(random_bytes(32));
            $this->createSession($audience, hash('sha256', $token), $tenant, $id);
            $this->audit($tenant, $id, $prefix . 'login_succeeded');
            $this->db->prepare('DELETE FROM admin_login_limits WHERE bucket = :bucket')
                ->execute(['bucket' => $bucket]);
            $this->db->commit();
            return $token;
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function current(#[SensitiveParameter] string $token): ?AdminPrincipal
    {
        if (preg_match('/^[0-9a-f]{64}$/D', $token) !== 1) {
            return null;
        }

        $hash = hash('sha256', $token);
        $session = $this->db->prepare(<<<'SQL'
            SELECT session.organization_id, session.account_id, session.csrf_token,
                o.name AS organization_name, staff.display_name, a.role
            FROM admin_sessions session
            JOIN admin_accounts a ON a.id = session.account_id AND a.organization_id = session.organization_id
            JOIN organizations o ON o.id = a.organization_id
            JOIN staff ON staff.id = a.staff_id AND staff.organization_id = a.organization_id
            WHERE session.token_hash = :hash AND a.enabled = TRUE
                AND session.expires_at > UTC_TIMESTAMP(6)
                AND session.last_used_at > UTC_TIMESTAMP(6) - INTERVAL 30 MINUTE
            SQL);
        $session->execute(['hash' => $hash]);
        $row = $session->fetch();
        if (!is_array($row)) {
            return null;
        }

        $role = AdminRole::from((string) $row['role']);
        if (!$role->canViewOverview()) {
            return null;
        }

        $this->db->prepare(<<<'SQL'
            UPDATE admin_sessions SET last_used_at = UTC_TIMESTAMP(6)
            WHERE token_hash = :hash AND last_used_at < UTC_TIMESTAMP(6) - INTERVAL 1 MINUTE
            SQL)->execute(['hash' => $hash]);

        return new AdminPrincipal(
            (int) $row['organization_id'],
            (string) $row['organization_name'],
            (int) $row['account_id'],
            (string) $row['display_name'],
            $role,
            (string) $row['csrf_token'],
        );
    }

    public function logout(#[SensitiveParameter] string $token, AdminPrincipal $principal): void
    {
        $this->db->beginTransaction();
        try {
            $delete = $this->db->prepare(<<<'SQL'
                DELETE FROM admin_sessions WHERE token_hash = :hash
                    AND organization_id = :tenant AND account_id = :id
                SQL);
            $delete->execute([
                'hash' => hash('sha256', $token),
                'tenant' => $principal->organizationId,
                'id' => $principal->accountId,
            ]);
            if ($delete->rowCount() === 1) {
                $this->audit($principal->organizationId, $principal->accountId, 'logout');
            }
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function audit(int $tenant, int $account, string $action): void
    {
        $event = $this->db->prepare(<<<'SQL'
            INSERT INTO admin_audit (organization_id, account_id, action) VALUES (:tenant, :account, :action)
            SQL);
        $event->execute(['tenant' => $tenant, 'account' => $account, 'action' => $action]);
    }

    public function verifyCode(
        #[SensitiveParameter] string $sealedSecret,
        #[SensitiveParameter] string $code,
        int $previousStep,
    ): ?int {
        $now = time();
        $totp = TOTP::createFromSecret($this->secrets->decrypt($sealedSecret));
        $step = intdiv($now, $totp->getPeriod());
        return $code !== '' && $step > $previousStep && $totp->verify($code, $now) ? $step : null;
    }

    private function createSession(SessionAudience $audience, string $hash, int $tenant, int $id): void
    {
        $parameters = ['hash' => $hash, 'tenant' => $tenant, 'id' => $id];
        if ($audience === SessionAudience::Mobile) {
            $statement = $this->db->prepare(<<<'SQL'
                INSERT INTO mobile_sessions (token_hash, organization_id, account_id, expires_at)
                VALUES (:hash, :tenant, :id, UTC_TIMESTAMP(6) + INTERVAL 20 MINUTE)
                SQL);
        } else {
            $statement = $this->db->prepare(<<<'SQL'
                INSERT INTO admin_sessions (token_hash, organization_id, account_id, csrf_token, expires_at)
                VALUES (:hash, :tenant, :id, :csrf, UTC_TIMESTAMP(6) + INTERVAL 8 HOUR)
                SQL);
            $parameters['csrf'] = bin2hex(random_bytes(32));
        }
        $statement->execute($parameters);
    }

    public function recordAttempt(string $bucket): bool
    {
        $this->db->beginTransaction();
        try {
            $increment = $this->db->prepare(<<<'SQL'
                INSERT INTO admin_login_limits (bucket, attempts) VALUES (:bucket, 1)
                ON DUPLICATE KEY UPDATE
                    attempts = IF(window_started < UTC_TIMESTAMP(6) - INTERVAL 10 MINUTE, 1, LEAST(attempts + 1, 6)),
                    window_started = IF(window_started < UTC_TIMESTAMP(6) - INTERVAL 10 MINUTE,
                        UTC_TIMESTAMP(6), window_started)
                SQL);
            $increment->execute(['bucket' => $bucket]);
            $count = $this->db->prepare('SELECT attempts FROM admin_login_limits WHERE bucket = :bucket');
            $count->execute(['bucket' => $bucket]);
            $allowed = (int) $count->fetchColumn() <= 5;
            $this->db->commit();
            return $allowed;
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }
}
