<?php

declare(strict_types=1);

namespace BeautyVan\Identity;

enum SessionAudience: string
{
    case Admin = 'admin';
    case Mobile = 'mobile';
}
