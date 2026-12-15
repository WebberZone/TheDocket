<?php

namespace App\Http\Controllers;

use App\Services\GitHubReleaseUpdater;
use App\Services\InstallationResetter;
use App\Services\Installer;
use App\Services\UpdateLauncher;
use App\Services\UpdateProgress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * FreeScout-style maintenance tools: each button on /tools runs one
 * pre-defined artisan command and shows its console output. The rebuild tool
 * is isolated in a sub-process so it can cache config/routes/views/events
 * without mutating the current request's session. The registry below is a hard
 * whitelist — the route only ever accepts a registry key, never a command string,
 * so nothing user-supplied reaches the console.
 */
class ToolsController extends Controller
{
    private const UPDATED_MESSAGE = 'Docket was updated successfully. Your links, account, settings and stored images were preserved.';

    /**
     * The available tools, keyed by the slug used in the /tools/{tool} URL.
     *
     * @return array<string, array{label: string, description: string, command: string, params: array<string, mixed>}>
     */
    public static function tools(): array
    {
        return [
            'clear-cache' => [
                'label' => 'Clear cache',
                'description' => 'Flush every cache — config, routes, views, events, and the application cache (optimize:clear). The safe first step when the app behaves oddly after a change.',
                'command' => 'optimize:clear',
                'params' => [],
            ],
            'optimize' => [
                'label' => 'Rebuild caches',
                'description' => 'Re-cache events, routes and views for faster requests (docket:optimize). Run after deploying; config cache is skipped because it must be rebuilt from the command line in the correct environment.',
                'command' => 'docket:optimize',
                'params' => [],
            ],
            'migrate' => [
                'label' => 'Run migrations',
                'description' => 'Apply any pending database migrations (migrate --force). Safe to run repeatedly — it does nothing when the schema is already up to date.',
                'command' => 'migrate',
                'params' => ['--force' => true],
            ],
            'queue-restart' => [
                'label' => 'Restart queue worker',
                'description' => 'Signal the queue worker to restart after it finishes its current job (queue:restart). Needed after deploying code changes — workers keep the old code in memory until restarted.',
                'command' => 'queue:restart',
                'params' => [],
            ],
            'failed-jobs' => [
                'label' => 'List failed jobs',
                'description' => 'Show jobs that crashed outright (queue:failed). Ordinary fetch failures are recorded on the item instead and do not appear here.',
                'command' => 'queue:failed',
                'params' => [],
            ],
            'retry-failed' => [
                'label' => 'Retry failed jobs',
                'description' => 'Push every failed job back onto the queue (queue:retry all).',
                'command' => 'queue:retry',
                'params' => ['id' => ['all']],
            ],
            'refetch' => [
                'label' => 'Fetch failed and pending items',
                'description' => 'Queue extraction again for every item that failed or is still waiting (docket:refetch) — e.g. links saved while the queue worker was down.',
                'command' => 'docket:refetch',
                'params' => [],
            ],
            'backup-run' => [
                'label' => 'Run backup now',
                'description' => 'Take an off-site backup immediately (backup:run) instead of waiting for the nightly scheduled one. Can take a minute — the saved images are zipped and uploaded.',
                'command' => 'backup:run',
                'params' => [],
            ],
            'backup-list' => [
                'label' => 'List backups',
                'description' => 'Show existing backups per destination with sizes and dates (backup:list).',
                'command' => 'backup:list',
                'params' => [],
            ],
            'schedule-list' => [
                'label' => 'List scheduled tasks',
                'description' => 'Show everything on the scheduler and when it next runs (schedule:list) — the nightly backup, cleanup and monitor.',
                'command' => 'schedule:list',
                'params' => [],
            ],
        ];
    }

    public function index(Request $request, GitHubReleaseUpdater $updater): View
    {
        return view('tools.index', [
            'tools' => self::tools(),
            'updaterSupported' => $updater->supported(),
            'releaseUpdate' => $request->session()->get('release_update'),
        ]);
    }

    public function checkRelease(GitHubReleaseUpdater $updater): RedirectResponse
    {
        try {
            return redirect('/tools')->with('release_update', $updater->check());
        } catch (Throwable $exception) {
            return redirect('/tools')->with('release_update_error', $exception->getMessage());
        }
    }

    /**
     * Cumulative notes for the update already shown on the Tools page.
     * A failure here only affects the details dialog; installation still
     * uses the latest-release check.
     */
    public function releaseHistory(Request $request, GitHubReleaseUpdater $updater): JsonResponse
    {
        $release = $request->session()->get('release_update');
        $latest = is_array($release) ? ($release['latest'] ?? null) : null;
        if (! is_array($release) || ($release['available'] ?? false) !== true
            || ! is_string($latest) || preg_match('/^\d+\.\d+\.\d+$/', $latest) !== 1) {
            return response()->json([
                'ok' => false,
                'message' => 'Check for updates again before viewing release details.',
            ], 409);
        }

        try {
            $history = $updater->history($latest);
        } catch (RuntimeException $exception) {
            return response()->json([
                'ok' => false,
                'message' => $exception->getMessage(),
            ]);
        } catch (Throwable) {
            return response()->json([
                'ok' => false,
                'message' => 'Release history could not be loaded. Showing the latest release notes instead.',
            ]);
        }

        return response()->json([
            'ok' => true,
            'incomplete' => $history['incomplete'],
            'releases' => array_map(fn (array $entry): array => [
                'version' => $entry['version'],
                'published_at' => $entry['published_at'],
                'published_label' => $this->releaseDateLabel($entry['published_at']),
                'latest' => $entry['version'] === $latest,
                'html' => $this->releaseNotesHtml($entry['notes']),
            ], $history['releases']),
        ]);
    }

    private function releaseNotesHtml(string $notes): string
    {
        if (trim($notes) === '') {
            return '<p>'.e('This release has no notes.').'</p>';
        }

        return (string) Str::markdown($notes, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
    }

    private function releaseDateLabel(string $publishedAt): string
    {
        if ($publishedAt === '') {
            return '';
        }

        try {
            return Carbon::parse($publishedAt)->timezone((string) config('app.timezone'))->format('j F Y');
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * Start an update. Where the server can run a background process the
     * update runs there and the answer is the progress screen; otherwise it
     * runs inside this request, as it always did.
     */
    public function installRelease(
        Request $request,
        GitHubReleaseUpdater $updater,
        UpdateProgress $progress,
        UpdateLauncher $launcher,
    ): RedirectResponse|View {
        $data = $request->validate([
            'version' => ['required', 'regex:/^\d+\.\d+\.\d+$/'],
        ]);

        $run = $progress->read();
        if ($progress->isActive() && $run !== null) {
            return $this->progressScreen($progress, $run['token']);
        }

        if ($launcher->available()) {
            $token = $progress->begin($data['version']);

            if ($launcher->launch($data['version'], $token) && $progress->waitForClaim($token, 8)) {
                return $this->progressScreen($progress, $token);
            }

            // A process that starts after this must find its run withdrawn.
            $progress->abandon($token);
        }

        $progress->claim($progress->begin($data['version']));

        try {
            $updater->install($data['version'], $progress);
            $progress->succeed();

            return redirect('/tools')->with('status', self::UPDATED_MESSAGE);
        } catch (Throwable $exception) {
            $progress->fail($exception->getMessage());

            return redirect('/tools')->with('release_update_error', $exception->getMessage());
        }
    }

    /**
     * The progress screen again, for a reload or a second tab.
     */
    public function updateProgress(UpdateProgress $progress): RedirectResponse|View
    {
        $run = $progress->read();

        if ($run === null || ! in_array($run['state'], ['queued', 'running'], true)) {
            return redirect()->route('tools.updates.finished');
        }

        return $this->progressScreen($progress, $run['token']);
    }

    /**
     * Where the progress screen lands when the run ends: one notice, on Tools.
     */
    public function updateFinished(UpdateProgress $progress): RedirectResponse
    {
        $run = $progress->read();

        return match ($run['state'] ?? null) {
            'succeeded' => redirect('/tools')->with('status', self::UPDATED_MESSAGE),
            'failed' => redirect('/tools')->with('release_update_error', (string) ($run['error'] ?? 'The update failed.')),
            default => redirect('/tools'),
        };
    }

    private function progressScreen(UpdateProgress $progress, string $token): View
    {
        return view('tools.update-progress', [
            'run' => $progress->forToken($token),
            'statusUrl' => route('tools.updates.status', $token, false),
            'pageUrl' => route('tools.updates.progress', [], false),
            'finishedUrl' => route('tools.updates.finished', [], false),
        ]);
    }

    /**
     * Run one whitelisted tool and flash its console output back to the page.
     */
    public function run(string $tool): RedirectResponse
    {
        $definition = self::tools()[$tool] ?? abort(404);

        if ($tool === 'optimize') {
            try {
                $process = new Process([app(Installer::class)->cliPhp(), 'artisan', $definition['command']], base_path());
                $process->run();
                $exitCode = $process->getExitCode() ?? 1;
                $output = trim($process->getOutput());
                if ($output === '') {
                    $output = trim($process->getErrorOutput()) ?: '(no output)';
                }
            } catch (Throwable $e) {
                $exitCode = 1;
                $output = $e->getMessage();
            }
        } else {
            $exitCode = Artisan::call($definition['command'], $definition['params']);
            $output = trim(Artisan::output());
        }

        return redirect('/tools')->with([
            'tool_ran' => $definition['label'],
            'tool_exit_code' => $exitCode,
            'tool_output' => $output !== '' ? $output : '(no output)',
        ]);
    }

    public function reset(Request $request, string $mode, InstallationResetter $resetter): RedirectResponse
    {
        abort_unless(in_array($mode, ['content', 'installation'], true), 404);

        $phrase = $mode === 'content' ? 'RESET CONTENT' : 'RESET INSTALLATION';

        $request->validate([
            'password' => ['required', 'string', 'current_password'],
            'confirmation' => ['required', 'string', Rule::in([$phrase])],
        ]);

        if ($mode === 'content') {
            $resetter->resetContent();

            return redirect('/tools')->with('status', 'Saved links, tags, lists and article images have been reset. Your account and settings remain.');
        }

        $token = $resetter->resetInstallation();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $cookie = Cookie::create('docket_install_reset')
            ->withValue($token)
            ->withExpires(now()->addYear())
            ->withPath('/install')
            ->withSecure($request->isSecure())
            ->withHttpOnly(true)
            ->withSameSite(Cookie::SAMESITE_STRICT);

        return redirect()->route('install.requirements')->withCookie($cookie);
    }
}
