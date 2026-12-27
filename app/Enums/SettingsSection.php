<?php

namespace App\Enums;

use App\Services\Epub\Kindle;
use App\Services\Features;
use App\Services\Permissions;

/**
 * The tabs of the Settings area. The backing value is the URL segment
 * (`/settings/{section}`), so an unknown segment is a 404 through
 * implicit enum route binding.
 */
enum SettingsSection: string
{
    case Features = 'features';
    case Reading = 'reading';
    case Fetching = 'fetching';
    case Screenshots = 'screenshots';
    case Rules = 'rules';
    case EmailCapture = 'email-capture';
    case Ai = 'ai';
    case Sync = 'sync';

    /** @since 0.24.0 */
    case Assistants = 'assistants';
    case Kindle = 'kindle';
    case Email = 'email';
    case Backups = 'backups';
    case Security = 'security';
    case Server = 'server';

    /**
     * The heading it sits under in the list of sections.
     *
     * @since 0.23.0
     */
    public function group(): string
    {
        return match ($this) {
            self::Reading, self::Features => 'General',
            self::Fetching, self::Screenshots, self::Rules, self::EmailCapture => 'Saving',
            self::Ai, self::Sync, self::Assistants, self::Kindle => 'Connections',
            self::Security => 'Account',
            self::Email, self::Backups, self::Server => 'System',
        };
    }

    /**
     * The permission the tab needs, if any.
     *
     * @since 0.23.0
     */
    public function permission(): ?Permission
    {
        return match ($this) {
            self::Email, self::Backups, self::Server => Permission::ManageServer,
            self::Fetching => Permission::ManageFetching,
            default => null,
        };
    }

    /**
     * Whether the tab is under Admin settings rather than the person's own
     * Settings: every tab that needs a permission is.
     *
     * @since 0.23.0
     */
    public function isAdmin(): bool
    {
        return $this->permission() !== null;
    }

    /**
     * The tabs this install offers: hosted mode drops the ones that belong
     * to whoever runs the server, and a tab goes with its feature.
     *
     * @since 0.22.0
     *
     * @return list<self>
     */
    public static function available(): array
    {
        // One instance, so the switches are read once for all the tabs.
        $features = app(Features::class);

        return array_values(array_filter(self::cases(), static fn (self $section): bool => $section->isAvailable($features)));
    }

    /**
     * Whether this tab is offered.
     *
     * @since 0.22.0
     */
    public function isAvailable(?Features $features = null): bool
    {
        $permission = $this->permission();

        // The server is the operator's on a hosted install, whatever is granted.
        if ($permission === Permission::ManageServer && config('docket.hosted')) {
            return false;
        }

        if ($permission !== null && ! app(Permissions::class)->allows($permission)) {
            return false;
        }

        // The hosting service takes the screenshots with its own account.
        if ($this === self::Screenshots && config('docket.hosted')) {
            return false;
        }

        // A hosted library only has Kindle sending once the service turns it on.
        if ($this === self::Kindle && ! app(Kindle::class)->available()) {
            return false;
        }

        $feature = $this->feature();

        return $feature === null || ($features ?? app(Features::class))->enabled($feature);
    }

    /**
     * The feature this tab configures, if it is one that can be turned off.
     *
     * @since 0.23.0
     */
    public function feature(): ?Feature
    {
        return match ($this) {
            self::Screenshots => Feature::Screenshots,
            self::Rules => Feature::Rules,
            self::EmailCapture => Feature::EmailCapture,
            self::Kindle => Feature::Epub,
            self::Ai => Feature::Ai,
            self::Sync => Feature::HighlightSync,
            self::Assistants => Feature::Assistants,
            default => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Reading => 'Reading',
            self::Features => 'Features',
            self::Fetching => 'Fetching & images',
            self::Screenshots => 'Screenshots',
            self::Rules => 'Rules',
            self::EmailCapture => 'Email capture',
            self::Kindle => 'Kindle',
            self::Ai => 'AI',
            self::Sync => 'Highlights to apps',
            self::Assistants => 'AI assistants',
            self::Email => 'Email',
            self::Backups => 'Backups',
            self::Security => 'Security',
            self::Server => 'Server',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Features => __('Turn parts of :app on or off.'),
            self::Reading => 'How lists are paged, how reading time is estimated and what is kept for offline reading.',
            self::Fetching => 'How pages are downloaded, how many images are saved with them and how gently imports run.',
            self::Rules => 'Tag and list new links automatically.',
            self::EmailCapture => 'The address, token and senders for saving by email.',
            self::Kindle => 'Where books are sent.',
            self::Screenshots => 'Small pictures of pages, used as their thumbnails, taken by Cloudflare.',
            self::Ai => 'Optional summaries and tag suggestions from an AI service, with your own key.',
            self::Sync => 'Send highlights to other apps: Readwise, Notion or Obsidian.',
            self::Assistants => __('Let an AI assistant search and read your :app library.'),
            self::Email => 'Outgoing email for password resets and backup failure alerts.',
            self::Backups => 'Verified off-site backups to an S3-compatible bucket.',
            self::Security => 'Two-factor authentication and API tokens.',
            self::Server => 'Proxy detection, background tasks and host details.',
        };
    }
}
