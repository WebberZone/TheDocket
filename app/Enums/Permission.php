<?php

namespace App\Enums;

/**
 * What a person may see and change, by name. An add-on may add names of its own.
 *
 * @since 0.23.0
 */
enum Permission: string
{
    case ViewStatus = 'view-status';
    case RunTools = 'run-tools';
    case InstallUpdates = 'install-updates';
    case ManageServer = 'manage-server';
    case ManageFetching = 'manage-fetching';

    /**
     * @since 0.23.0
     */
    public function label(): string
    {
        return match ($this) {
            self::ViewStatus => 'View system status',
            self::RunTools => 'Run tools',
            self::InstallUpdates => 'Install updates',
            self::ManageServer => 'Manage the server',
            self::ManageFetching => 'Manage fetching',
        };
    }

    /**
     * @since 0.23.0
     */
    public function description(): string
    {
        return match ($this) {
            self::ViewStatus => 'See the System status page and its Dashboard card.',
            self::RunTools => 'Use the Tools page.',
            self::InstallUpdates => 'Check for and install new versions.',
            self::ManageServer => 'Email, Backups and Server settings, the cron address and the installation reset.',
            self::ManageFetching => 'Everything on the Fetching & images tab, including feed limits.',
        };
    }
}
