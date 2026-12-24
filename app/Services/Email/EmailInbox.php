<?php

namespace App\Services\Email;

use App\Enums\Feature;
use App\Models\EmailCapture;
use App\Models\Setting;
use App\Services\Features;
use Illuminate\Support\Str;

/**
 * The owner's email capture settings, kept in the library's settings table.
 *
 * @since 0.22.0
 *
 * @phpstan-type Sender array{address: string, code: string, verified: bool}
 */
class EmailInbox
{
    private const KEY = 'email_capture';

    public const DEFAULT_AUTHSERV = 'mx.cloudflare.net';

    /**
     * Hosted libraries have no email capture unless the service turns it on
     * for them with the "email_capture.hosted" setting.
     *
     * @since 0.22.0
     */
    public function available(): bool
    {
        return ! config('docket.hosted') || (bool) Setting::query()->where('key', self::KEY.'.hosted')->value('value');
    }

    /**
     * @since 0.22.0
     */
    public function enabled(): bool
    {
        return app(Features::class)->enabled(Feature::EmailCapture);
    }

    /**
     * @since 0.22.0
     */
    public function address(): string
    {
        return (string) ($this->all()['address'] ?? '');
    }

    /**
     * The name the receiving mail server signs its checks with.
     *
     * @since 0.22.0
     */
    public function authserv(): string
    {
        return (string) ($this->all()['authserv'] ?? '') ?: self::DEFAULT_AUTHSERV;
    }

    /**
     * A null switch leaves the switch as it is.
     *
     * @since 0.22.0
     */
    public function configure(?bool $enabled, string $address, string $authserv): void
    {
        $this->put(($enabled === null ? [] : ['enabled' => $enabled]) + ['address' => Str::lower(trim($address)), 'authserv' => Str::lower(trim($authserv))]);
    }

    /**
     * Replace the intake token. Only its hash is kept.
     *
     * @since 0.22.0
     */
    public function newToken(): string
    {
        $token = Str::random(48);
        $this->put(['token' => hash('sha256', $token)]);

        return $token;
    }

    /**
     * @since 0.22.0
     */
    public function hasToken(): bool
    {
        return (string) ($this->all()['token'] ?? '') !== '';
    }

    /**
     * @since 0.22.0
     */
    public function accepts(string $token): bool
    {
        return $token !== '' && $this->hasToken() && hash_equals((string) $this->all()['token'], hash('sha256', $token));
    }

    /**
     * @since 0.22.0
     *
     * @return list<Sender>
     */
    public function senders(): array
    {
        return array_values((array) ($this->all()['senders'] ?? []));
    }

    /**
     * Add an address; it counts once a message from it carries its code.
     *
     * @since 0.22.0
     */
    public function addSender(string $address): void
    {
        $address = Str::lower(trim($address));
        $senders = $this->senders();

        if (! in_array($address, array_column($senders, 'address'), true)) {
            $senders[] = ['address' => $address, 'code' => 'docket-'.Str::lower(Str::random(8)), 'verified' => false];
            $this->put(['senders' => $senders]);
        }
    }

    /**
     * @since 0.22.0
     */
    public function removeSender(string $address): void
    {
        $this->put(['senders' => array_values(array_filter($this->senders(), fn (array $sender): bool => $sender['address'] !== $address))]);
    }

    /**
     * @since 0.22.0
     *
     * @return Sender|null
     */
    public function sender(string $address): ?array
    {
        foreach ($this->senders() as $sender) {
            if ($sender['address'] === $address) {
                return $sender;
            }
        }

        return null;
    }

    /**
     * @since 0.22.0
     */
    public function verify(string $address): void
    {
        $this->put(['senders' => array_map(
            fn (array $sender): array => $sender['address'] === $address ? ['verified' => true] + $sender : $sender,
            $this->senders(),
        )]);
    }

    /**
     * Note what happened to the latest message, to help with setting up.
     *
     * @since 0.22.0
     */
    public function record(string $outcome): void
    {
        $this->put(['last' => ['at' => now()->toIso8601String(), 'outcome' => $outcome]]);
    }

    /**
     * @since 0.22.0
     *
     * @return array{at: string, outcome: string}|null
     */
    public function last(): ?array
    {
        return $this->all()['last'] ?? null;
    }

    /**
     * @since 0.22.0
     */
    public function pendingCount(): int
    {
        return EmailCapture::query()->where('status', EmailCapture::PENDING)->count();
    }

    /**
     * @return array<string, mixed>
     */
    private function all(): array
    {
        $value = Setting::query()->where('key', self::KEY)->value('value');

        return is_array($value) ? $value : [];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function put(array $values): void
    {
        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $values + $this->all()]);
    }
}
