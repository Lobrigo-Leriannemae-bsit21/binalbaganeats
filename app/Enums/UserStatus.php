<?php

namespace App\Enums;

enum UserStatus: string
{
    case Approved = 'approved';
    case Pending = 'pending';
    case Rejected = 'rejected';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** The wording the administrator sees. "Rejected" also covers a suspended account. */
    public function adminLabel(): string
    {
        return match ($this) {
            self::Approved => 'Active',
            self::Pending => 'Pending approval',
            self::Rejected => 'Rejected / suspended',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Approved => 'be-badge-success',
            self::Pending => 'be-badge-warning',
            self::Rejected => 'be-badge-danger',
        };
    }
}