<?php

namespace App\Enums;

/**
 * The built-in roles. Each matches a row in Spatie's `roles` table.
 */
enum RoleName: string
{
    case Customer = 'customer';
    case ProjectLeader = 'project_leader';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Customer => 'Customer',
            self::ProjectLeader => 'Project Leader',
            self::Admin => 'Admin',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Customer => 'Can create and track their own tickets.',
            self::ProjectLeader => 'Responsible for leading and managing projects.',
            self::Admin => 'Full system management.',
        };
    }

    /**
     * The permissions this role starts with. Admins can change them later.
     *
     * @return array<int, PermissionName>
     */
    public function defaultPermissions(): array
    {
        return match ($this) {
            self::Customer => [
                PermissionName::CreateTickets,
                PermissionName::ViewOwnTickets,
                PermissionName::AddComments,
            ],
            self::ProjectLeader => [
                PermissionName::CreateTickets,
                PermissionName::ViewOwnTickets,
                PermissionName::ViewAllTickets,
                PermissionName::AssignTickets,
                PermissionName::ChangeTicketStatus,
                PermissionName::ResolveTickets,
                PermissionName::AddComments,
                PermissionName::AddInternalNotes,
                PermissionName::ViewUsers,
                PermissionName::ViewReports,
            ],
            self::Admin => PermissionName::cases(),
        };
    }
}
