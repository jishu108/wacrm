<?php

namespace App\Enums;

enum AccountRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Agent = 'agent';
    case Viewer = 'viewer';

    /**
     * Role hierarchy rank: owner > admin > agent > viewer.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Owner => 4,
            self::Admin => 3,
            self::Agent => 2,
            self::Viewer => 1,
        };
    }

    /**
     * Whether this role meets (is at least) the given required role.
     */
    public function hasMinRole(AccountRole $required): bool
    {
        return $this->rank() >= $required->rank();
    }

    /**
     * Whether this role is allowed to write operational data.
     */
    public function canWrite(): bool
    {
        return $this->hasMinRole(self::Agent);
    }

    /**
     * Whether this role is allowed to modify settings-class data.
     */
    public function canManageSettings(): bool
    {
        return $this->hasMinRole(self::Admin);
    }
}
