<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The signed-in browsers and connected extensions of one account.
 *
 * @since 0.22.0
 */
class DeviceSessions
{
    /**
     * Only database sessions can be listed, and so ended one by one.
     *
     * @since 0.22.0
     */
    public function listable(): bool
    {
        return config('session.driver') === 'database';
    }

    /**
     * Keys are hashes: a session id in a page would let its reader use it.
     *
     * @since 0.22.0
     *
     * @return list<array{key: string, label: string, address: ?string, active: Carbon, current: bool}>
     */
    public function web(User $user, string $currentId): array
    {
        if (! $this->listable()) {
            return [];
        }

        return $this->rows($user)
            ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->timestamp)
            ->orderByDesc('last_activity')
            ->get()
            ->map(fn (object $row): array => [
                'key' => hash('sha256', $row->id),
                'label' => $this->describe((string) $row->user_agent),
                'address' => $row->ip_address,
                'active' => Carbon::createFromTimestamp($row->last_activity),
                'current' => $row->id === $currentId,
            ])->values()->all();
    }

    /**
     * @since 0.22.0
     *
     * @return Collection<int, PersonalAccessToken>
     */
    public function extensions(User $user): Collection
    {
        return $user->tokens()->whereNotNull('client')->latest()->get();
    }

    /**
     * @since 0.22.0
     *
     * @param  list<string>  $sessionKeys
     * @param  list<int>  $tokenIds
     * @return array{ended: int, missing: int, current: bool} current: this browser's own session was chosen
     */
    public function end(User $user, array $sessionKeys, array $tokenIds, string $currentId): array
    {
        $sessions = [];

        if ($this->listable() && $sessionKeys !== []) {
            $sessions = $this->rows($user)->pluck('id')
                ->filter(fn (string $id): bool => in_array(hash('sha256', $id), $sessionKeys, true))
                ->values()->all();
        }

        $ended = $sessions === [] ? 0 : $this->rows($user)->whereIn('id', $sessions)->delete();
        $ended += $tokenIds === [] ? 0 : $user->tokens()->whereNotNull('client')->whereKey($tokenIds)->delete();

        return [
            'ended' => $ended,
            'missing' => count($sessionKeys) + count($tokenIds) - $ended,
            'current' => in_array($currentId, $sessions, true),
        ];
    }

    /**
     * Every web session and extension. Tokens made by hand stay.
     *
     * @since 0.22.0
     */
    public function endAll(User $user): void
    {
        if ($this->listable()) {
            $this->rows($user)->delete();
        }

        $user->tokens()->whereNotNull('client')->delete();
        $this->forgetRememberedBrowsers($user);
    }

    /**
     * A "remember me" cookie would sign an ended session straight back in,
     * and the account has one such token, so every browser loses it.
     *
     * @since 0.22.0
     */
    public function forgetRememberedBrowsers(User $user): void
    {
        $user->setRememberToken(Str::random(60));
        $user->save();
    }

    private function rows(User $user): Builder
    {
        return DB::connection(config('session.connection'))->table((string) config('session.table'))->where('user_id', $user->id);
    }

    // Browser family and system, from the user agent; nothing is guessed beyond that.
    private function describe(string $agent): string
    {
        $browser = '';
        $system = '';

        foreach (['iPhone' => 'iOS', 'iPad' => 'iPadOS', 'Android' => 'Android', 'Windows' => 'Windows', 'Mac OS X' => 'macOS', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux'] as $mark => $name) {
            if (str_contains($agent, $mark)) {
                $system = $name;
                break;
            }
        }

        // Chrome and others also name Safari, so the first match by priority wins.
        foreach (['Edg/' => 'Edge', 'OPR/' => 'Opera', 'Firefox/' => 'Firefox', 'FxiOS/' => 'Firefox', 'CriOS/' => 'Chrome', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari'] as $mark => $name) {
            if (str_contains($agent, $mark)) {
                $browser = $name;
                break;
            }
        }

        return trim(($browser ?: 'Unknown browser').($system === '' ? '' : ' on '.$system));
    }
}
