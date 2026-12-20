<?php

declare(strict_types=1);

namespace BeautyVan\Identity;

enum AdminRole: string
{
    case Owner = 'owner';
    case Operations = 'operations';
    case Reception = 'reception';
    case Accountant = 'accountant';
    case Practitioner = 'practitioner';
    case Driver = 'driver';

    public function canViewOverview(): bool
    {
        return match ($this) {
            self::Owner, self::Operations, self::Reception, self::Accountant => true,
            self::Practitioner, self::Driver => false,
        };
    }

    public function canManageAppearance(): bool
    {
        return $this === self::Owner;
    }

    public function canUseMobile(): bool
    {
        return $this === self::Driver || $this === self::Practitioner;
    }
}
