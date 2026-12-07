<?php

namespace App\Http\Controllers;

use App\Http\Requests\BackupSettingsRequest;
use App\Http\Requests\MailSettingsRequest;
use App\Http\Requests\SettingsRequest;
use App\Notifications\BackupNotifiable;
use App\Services\BackupSettings;
use App\Services\CloudflareBrowserRun;
use App\Services\EncryptedSetting;
use App\Services\Installer;
use App\Services\MailSettings;
use App\Services\SchedulerHeartbeat;
use App\Services\Settings;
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
     * Settings: the editable knobs, the ways to save links (bookmarklet,
     * share target, API tokens) and read-only info.
     */
    public function edit(Request $request): View
    {
        $lastBeat = app(SchedulerHeartbeat::class)->lastBeat();
        $installer = app(Installer::class);

        return view('settings.edit', [
            'schedulerHealthy' => app(SchedulerHeartbeat::class)->isHealthy(),
            'schedulerLastBeat' => $lastBeat,
            'cronLine' => $installer->cronLine(),
            'cronUrl' => route('cron.run', $installer->cronToken()),
            'fields' => Settings::fields(),
            'settings' => $this->settings,
            'backupSettings' => app(BackupSettings::class)->status(),
            'mailSettings' => app(MailSettings::class)->form(),
            'sendmailAvailable' => app(MailSettings::class)->sendmailBinary() !== null,
            'cloudflareTokenConfigured' => app(EncryptedSetting::class)->get('screenshots.cloudflare_api_token') !== null,
            'bookmarklet' => self::bookmarklet(route('save.bookmarklet')),
            'tokens' => $request->user()->tokens()->latest()->get(),
            'plainToken' => $request->session()->get('plain_token'),
            'apiUrl' => route('api.items.store'),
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
        ]);
    }

    /**
     * Persist the editable overrides.
     */
    public function update(SettingsRequest $request): RedirectResponse
    {
        foreach (array_keys(Settings::fields()) as $key) {
            if (! $request->exists(Settings::formKey($key))) {
                continue;
            }

            if ($key === 'screenshots.cloudflare_api_token') {
                $token = $request->input(Settings::formKey($key));
                if (filled($token)) {
                    app(EncryptedSetting::class)->set($key, (string) $token);
                }

                continue;
            }

            $this->settings->set($key, $request->input(Settings::formKey($key)));
        }

        return Redirect::route('settings.edit')->with('status', 'Settings updated successfully.');
    }

    public function clearCloudflareToken(): RedirectResponse
    {
        app(EncryptedSetting::class)->set('screenshots.cloudflare_api_token', null);

        return Redirect::route('settings.edit')->with('status', 'The Cloudflare API token was removed.');
    }

    public function updateBackups(BackupSettingsRequest $request, BackupSettings $backupSettings): RedirectResponse
    {
        $backupSettings->save($request->validated());

        return Redirect::route('settings.edit')->with('status', 'Backup settings saved securely. Run a backup from Tools to confirm the connection.');
    }

    public function removeBackups(BackupSettings $backupSettings): RedirectResponse
    {
        $backupSettings->remove();

        return Redirect::route('settings.edit')->with('status', 'Saved backup credentials were removed. Server environment settings, if present, still apply.');
    }

    public function updateMail(MailSettingsRequest $request, MailSettings $mail): RedirectResponse
    {
        $mail->save($request->validated());

        return Redirect::route('settings.edit')->with('status', 'Email settings saved. Send a test email to confirm they work.');
    }

    public function resetMail(MailSettings $mail): RedirectResponse
    {
        $mail->reset();

        return Redirect::route('settings.edit')->with('status', 'Saved email settings were removed. Server environment settings, if present, now apply.');
    }

    public function testMail(Request $request, MailSettings $mail): RedirectResponse
    {
        $mail->apply();
        $to = $request->user()->email;

        if (config('mail.default') === 'log') {
            return Redirect::to(route('settings.edit').'#mail-heading')
                ->with('mail_test_error', 'Email is set to "Log only" (or the server mail program is missing), so nothing is sent. Choose SMTP or Server mail, save, then try again.');
        }

        try {
            Mail::raw('This is a test email from Docket. If you can read it, your email settings work.', function ($message) use ($to): void {
                $message->to($to)->subject('Docket test email');
            });
        } catch (Throwable $e) {
            return Redirect::to(route('settings.edit').'#mail-heading')
                ->with('mail_test_error', 'The test email could not be sent: '.str($e->getMessage())->limit(300));
        }

        return Redirect::to(route('settings.edit').'#mail-heading')
            ->with('mail_test_status', 'Test email sent to '.$to.'. Check your inbox (and spam folder).');
    }

    /**
     * New web cron URL: the old token stops working at once.
     */
    public function regenerateCronToken(): RedirectResponse
    {
        app(Installer::class)->regenerateCronToken();

        return Redirect::route('settings.edit')->with('status', 'The cron URL was regenerated. Update any pinger using the old one.');
    }

    /**
     * The bookmarklet: opens a small window on /save with the current
     * page's URL and title, or navigates there if a popup blocker
     * interferes.
     */
    public static function bookmarklet(string $saveUrl): string
    {
        $js = sprintf(
            "(function(){var u=%s+'?url='+encodeURIComponent(location.href)+'&title='+encodeURIComponent(document.title);"
            ."if(!window.open(u,'docket','width=440,height=320,menubar=no,toolbar=no')){location.href=u;}})();",
            json_encode($saveUrl, JSON_UNESCAPED_SLASHES)
        );

        return 'javascript:'.$js;
    }
}
