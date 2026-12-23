<?php

namespace App\Services;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Container\Attributes\Singleton;

/**
 * Who may do what. A self-hosted owner holds every permission and a hosted
 * customer none; the docket.permissions filter changes that. Asked afresh
 * each time, so nothing carries from one library to another.
 *
 * @since 0.23.0
 */
#[Singleton]
class Permissions
{
    private int $jobs = 0;

    /**
     * @since 0.23.0
     */
    public function __construct(private readonly Hooks $hooks) {}

    /**
     * The names the account holds. Without one, none.
     *
     * @since 0.23.0
     *
     * @return list<string>
     */
    public function granted(?User $user = null): array
    {
        $user ??= $this->account();

        if ($user === null) {
            return [];
        }

        $names = config('docket.hosted') ? [] : array_column(Permission::cases(), 'value');
        $names = $this->hooks->filter('docket.permissions', $names, $user);

        return is_array($names) ? array_values(array_unique(array_filter($names, 'is_string'))) : [];
    }

    /**
     * @since 0.23.0
     */
    public function allows(Permission|string $permission, ?User $user = null): bool
    {
        return in_array($permission instanceof Permission ? $permission->value : $permission, $this->granted($user), true);
    }

    /**
     * @since 0.23.0
     */
    public function jobStarted(): void
    {
        $this->jobs++;
    }

    /**
     * @since 0.23.0
     */
    public function jobEnded(): void
    {
        $this->jobs = max(0, $this->jobs - 1);
    }

    /**
     * The signed-in user; in console and queue code, the library's owner.
     * Web cron runs queued jobs inside a request, so jobs are counted.
     */
    private function account(): ?User
    {
        $user = auth()->user();

        if ($user instanceof User) {
            return $user;
        }

        $background = $this->jobs > 0 || (app()->runningInConsole() && request()->route() === null);

        return $background ? User::query()->oldest('id')->first() : null;
    }
}
