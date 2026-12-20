<?php

declare(strict_types=1);

namespace BeautyVan\Identity;

final readonly class AdminPrincipal
{
    public function __construct(
        public int $organizationId,
        public string $organizationName,
        public int $accountId,
        public string $displayName,
        public AdminRole $role,
        public string $csrfToken,
    ) {
    }

    /** @return array<string, string|bool> */
    public function browserProfile(): array
    {
        return [
            'organization' => $this->organizationName,
            'displayName' => $this->displayName,
            'role' => $this->role->value,
            'csrfToken' => $this->csrfToken,
            'canManageAppearance' => $this->role->canManageAppearance(),
        ];
    }
}
