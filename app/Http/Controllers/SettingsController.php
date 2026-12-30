<?php

namespace App\Http\Controllers;

use App\Enums\SettingsSection;
use App\Http\Requests\BackupSettingsRequest;
use App\Http\Requests\MailSettingsRequest;
use App\Http\Requests\SettingsRequest;
use App\Models\Item;
use App\Models\ReadingList;
use App\Models\Rule;
use App\Models\SignIn;
use App\Notifications\BackupNotifiable;
use App\Services\Ai\AiSettings;
use App\Services\Ai\Providers;
use App\Services\BackupSettings;
use App\Services\CloudflareBrowserRun;
use App\Services\DeviceSessions;
use App\Services\Email\EmailInbox;
use App\Services\EncryptedSetting;
use App\Services\Epub\Kindle;
use App\Services\Features;
use App\Services\Installer;
use App\Services\Mail\MailProviders;
use App\Services\MailSettings;
use App\Services\RuleLimits;
use App\Services\SchedulerHeartbeat;
use App\Services\Settings;
use App\Services\Sync\Destinations;
use App\Support\Cloudflare;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;
use Throwable;

class SettingsController extends Controller
{
    public function __construct(
        private readonly Settings $settings,
    ) {}

    /**
     * /settings opens the first tab.
     */
    public function edit(): RedirectResponse
    {
        return Redirect::route('settings.show', collect(SettingsSection::available())->first(fn (SettingsSection $tab): bool => ! $tab->isAdmin()));
    }

    /**
     * /settings/admin opens the first admin tab this account may see.
     *
     * @since 0.23.0
     */
    public function admin(): RedirectResponse
    {
        $section = collect(SettingsSection::available())->first(fn (SettingsSection $tab): bool => $tab->isAdmin());
        abort_if($section === null, 404);

        return Redirect::route('settings.show', $section);
    }

    /**
     * One Settings tab. Each tab loads only the data it displays.
     */
    public function show(Request $request, SettingsSection $section): View
    {
        abort_unless($section->isAvailable(), 404);

        return view('settings.'.$section->value, ['section' => $section] + match ($section) {
            SettingsSection::Reading, SettingsSection::Fetching => [
                'fields' => Settings::fieldsFor($section),
                'settings' => $this->settings,
            ],
            SettingsSection::Features => [
                'features' => app(Features::class),
            ],
            SettingsSection::Screenshots => [
                'settings' => $this->settings,
                'cloudflareTokenConfigured' => app(EncryptedSetting::class)->get('screenshots.cloudflare_api_token') !== null,
                'cloudflareTokenUnreadable' => app(EncryptedSetting::class)->unreadable('screenshots.cloudflare_api_token'),
            ],
            SettingsSection::Rules => [
                'rules' => Rule::query()->with('readingList')->orderBy('id')->get(),
                'lists' => ReadingList::query()->orderBy('name')->get(['id', 'name']),
                'limit' => app(RuleLimits::class)->limit(),
                'prefill' => array_map(fn (string $key): string => is_string($request->query($key)) ? $request->query($key) : '', ['field' => 'field', 'value' => 'value', 'tag' => 'tag']),
            ],
            SettingsSection::EmailCapture => [
                'inbox' => app(EmailInbox::class),
            ],
            SettingsSection::Kindle => [
                'kindle' => app(Kindle::class),
            ],
            SettingsSection::Ai => [
                'ai' => app(AiSettings::class),
                'providers' => app(Providers::class)->all(),
            ],
            SettingsSection::Sync => [
                'destinations' => app(Destinations::class)->all(),
                'hasHighlights' => Item::query()->annotated()->exists(),
            ],
            SettingsSection::Email => [
                'providers' => app(MailProviders::class)->all(),
                'mail' => app(MailSettings::class),
                'preset' => is_string($request->query('preset')) ? $request->query('preset') : null,
            ],
            SettingsSection::Backups => [
                'backupSettings' => app(BackupSettings::class)->status(),
            ],
            SettingsSection::Security => [
                'tokens' => $request->user()->tokens()->whereNull('client')->latest()->get(),
                'extensions' => app(DeviceSessions::class)->extensions($request->user()),
                'webSessions' => app(DeviceSessions::class)->web($request->user(), $request->session()->getId()),
                'signIns' => SignIn::where('created_at', '>=', now()->subDays(SignIn::KEPT_DAYS))->latest('id')->limit(50)->get(),
                'sessionsListable' => app(DeviceSessions::class)->listable(),
                'passkeys' => $request->user()->passkeys()->latest()->get(),
                'plainToken' => $request->session()->get('plain_token'),
            ],
            SettingsSection::Server => $this->serverData($request),
            SettingsSection::Assistants => [],
        });
    }

    /**
     * Back to a tab, once the password has been confirmed.
     *
     * @since 0.23.0
     */
    public function unlock(SettingsSection $section): RedirectResponse
    {
        return Redirect::route('settings.show', $section);
    }

    /**
     * Persist the editable overrides, then return to the tab they belong to.
     */
    public function update(SettingsRequest $request): RedirectResponse
    {
        $section = null;

        // Refused before anything is written.
        foreach (array_keys(Settings::fields()) as $key) {
            $offered = Settings::sectionFor($key)?->isAvailable() !== false && Settings::isOffered($key);
            abort_if($request->exists(Settings::formKey($key)) && ! $offered, 404);
        }

        foreach (array_keys(Settings::fields()) as $key) {
            if (! $request->exists(Settings::formKey($key))) {
                continue;
            }

            $section ??= Settings::sectionFor($key);

            if ($key === 'screenshots.cloudflare_api_token') {
                $token = $request->input(Settings::formKey($key));
                if (filled($token)) {
                    app(EncryptedSetting::class)->set($key, (string) $token);
                }

                continue;
            }

            $this->settings->set($key, $request->input(Settings::formKey($key)));
        }

        return Redirect::route('settings.show', $section ?? SettingsSection::Reading)->with('status', 'Settings updated successfully.');
    }

    public function clearCloudflareToken(): RedirectResponse
    {
        app(EncryptedSetting::class)->set('screenshots.cloudflare_api_token', null);

        return Redirect::route('settings.show', SettingsSection::Screenshots)->with('status', 'The Cloudflare API token was removed.');
    }

    public function updateBackups(BackupSettingsRequest $request, BackupSettings $backupSettings): RedirectResponse
    {
        $backupSettings->save($request->validated());

        return Redirect::route('settings.show', SettingsSection::Backups)->with('status', 'Backup settings saved securely. Run a backup from Tools to confirm the connection.');
    }

    public function removeBackups(BackupSettings $backupSettings): RedirectResponse
    {
        $backupSettings->remove();

        return Redirect::route('settings.show', SettingsSection::Backups)->with('status', 'Saved backup credentials were removed. Server environment settings, if present, still apply.');
    }

    /**
     * Send a test email now, to the owner or the address they give.
     */
    public function testMail(MailSettingsRequest $request, MailSettings $mail): RedirectResponse
    {
        $mail->apply();
        $to = (string) ($request->validated('to') ?? $request->user()->email);
        $back = Redirect::route('settings.show', SettingsSection::Email);

        if (config('mail.default') === 'log') {
            return $back->with('mail_test_error', 'Email is not set up, so nothing is sent. Connect a way to send it, then try again.');
        }

        try {
            Mail::raw(__('This is a test email from :app. If you can read it, your email settings work.'), function ($message) use ($to): void {
                $message->to($to)->subject(__(':app test email'));
            });
        } catch (Throwable $e) {
            return $back->with('mail_test_error', 'The test email could not be sent: '.$mail->scrub($e->getMessage()));
        }

        $mail->markTested($to);

        return $back->with('mail_test_status', 'Test email sent to '.$to.'. Check your inbox (and spam folder).');
    }

    /**
     * New web cron URL: the old token stops working at once.
     */
    public function regenerateCronToken(): RedirectResponse
    {
        app(Installer::class)->regenerateCronToken();

        return Redirect::route('settings.show', SettingsSection::Server)->with('status', 'The cron URL was regenerated. Update any pinger using the old one.');
    }

    /**
     * @return array<string, mixed>
     */
    private function serverData(Request $request): array
    {
        $lastBeat = app(SchedulerHeartbeat::class)->lastBeat();
        $installer = app(Installer::class);

        return [
            'fields' => Settings::fieldsFor(SettingsSection::Server),
            'settings' => $this->settings,
            'schedulerHealthy' => app(SchedulerHeartbeat::class)->isHealthy(),
            'schedulerLastBeat' => $lastBeat,
            'cronLine' => $installer->cronLine(),
            'cronUrl' => route('cron.run', $installer->cronToken()),
            // Reached through Cloudflare but not yet told so: every visitor
            // shares Cloudflare's address until the setting is ticked.
            'cloudflareUnconfigured' => Cloudflare::isEdge($request->server->get('REMOTE_ADDR'))
                && ! $this->settings->get('network.behind_cloudflare')
                && config('trustedproxy.proxies') === null,
            // Read-only values displayed for context (not editable here).
            'info' => [
                'Environment' => config('app.env'),
                'App URL' => config('app.url'),
                'Debug mode' => config('app.debug') ? 'On — should be off in production' : 'Off',
                'Database' => config('database.default'),
                'Queue driver' => config('queue.default').(config('queue.default') === 'sync' ? ' — pages are fetched during the save request' : (config('docket.queue.via_scheduler') ? ' — worked through by the cron line or cron URL' : '')),
                'Scheduler (cron)' => $lastBeat ? 'Last ran '.$lastBeat->diffForHumans() : 'Never ran — see Background tasks above',
                'Filesystem disk' => config('filesystems.default'),
                'Mail driver' => config('mail.default'),
                'Fetch User-Agent' => config('docket.fetch.user_agent'),
                'Off-site backups' => config('filesystems.disks.offsite.bucket')
                    ? config('filesystems.disks.offsite.bucket').' @ '.config('filesystems.disks.offsite.endpoint')
                    : 'Not configured',
                'Backup failure notifications' => app(BackupNotifiable::class)->email() ?? 'Not set',
                'Screenshot provider' => app(CloudflareBrowserRun::class)->configured() ? 'Cloudflare Browser Run is configured' : 'Cloudflare Browser Run is not configured',
            ],
        ];
    }
}
