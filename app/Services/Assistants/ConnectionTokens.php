<?php

namespace App\Services\Assistants;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The Sanctum row is the connection; its access credential rotates. A refresh
 * credential belongs to that same row, and disconnecting cascades to the family.
 *
 * @since 0.28.0
 */
class ConnectionTokens
{
    private const ACCESS_MINUTES = 60;

    /** @return array{access_token: string, token_type: string, scope: string, expires_in: int, refresh_token: string} */
    public function start(NewAccessToken $issued, string $resource): array
    {
        $token = $issued->accessToken;
        $token->forceFill([
            'assistant_resource' => $resource,
            'connection_expires_at' => $token->expires_at,
            'expires_at' => $this->accessExpiry($token->expires_at),
        ])->save();

        return $this->response($token, $issued->plainTextToken);
    }

    /**
     * The first write atomically claims the credential. Replaying a used
     * credential for its original client and resource ends the whole grant.
     *
     * @return array{access_token: string, token_type: string, scope: string, expires_in: int, refresh_token: string}|null
     */
    public function refresh(string $plain, string $client, string $resource, ?string $scope): ?array
    {
        $hash = hash('sha256', $plain);

        return DB::transaction(function () use ($hash, $client, $resource, $scope): ?array {
            $matching = DB::table('assistant_refresh_tokens')->where('hash', $hash)
                ->whereExists(function (Builder $query) use ($client, $resource, $scope): void {
                    $query->selectRaw('1')->from('personal_access_tokens')
                        ->whereColumn('id', 'assistant_refresh_tokens.personal_access_token_id')
                        ->where('client', $client)->where('assistant_resource', $resource)
                        ->where(fn (Builder $expiry): Builder => $expiry->whereNull('connection_expires_at')->orWhere('connection_expires_at', '>', now()));
                    if ($scope !== null) {
                        $query->where('abilities', json_encode(explode(' ', $scope), JSON_THROW_ON_ERROR));
                    }
                });

            $claimed = (clone $matching)->whereNull('used_at')->update(['used_at' => now()]);
            $row = $matching->first();

            if ($row === null) {
                return null;
            }

            $token = PersonalAccessToken::query()->find($row->personal_access_token_id);
            $user = $token?->tokenable;
            if ($token === null || ! $user instanceof User) {
                return null;
            }

            if ($claimed !== 1) {
                $token->delete();

                return null;
            }

            $access = $user->generateTokenString();
            $token->forceFill([
                'token' => hash('sha256', $access),
                'expires_at' => $this->accessExpiry($token->getAttribute('connection_expires_at')),
            ])->save();

            return $this->response($token, $token->getKey().'|'.$access);
        });
    }

    private function accessExpiry(mixed $connectionExpiry): Carbon
    {
        $access = now()->addMinutes(self::ACCESS_MINUTES);

        return $connectionExpiry === null ? $access : $access->min(Carbon::parse($connectionExpiry));
    }

    /** @return array{access_token: string, token_type: string, scope: string, expires_in: int, refresh_token: string} */
    private function response(PersonalAccessToken $token, string $access): array
    {
        $refresh = config('sanctum.token_prefix', '').'refresh_'.Str::random(64);
        DB::table('assistant_refresh_tokens')->insert([
            'hash' => hash('sha256', $refresh),
            'personal_access_token_id' => $token->getKey(),
        ]);

        return [
            'access_token' => $access,
            'token_type' => 'Bearer',
            'scope' => implode(' ', $token->abilities ?? []),
            'expires_in' => max(0, (int) now()->diffInSeconds($token->expires_at, false)),
            'refresh_token' => $refresh,
        ];
    }
}
