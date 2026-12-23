<?php

namespace App\Http\Controllers;

use App\Enums\Feature;
use App\Services\Features;
use App\Services\Installer;
use App\Support\Cloudflare;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\Cookie;
use Throwable;

/**
 * The browser installer (/install). Runs outside the 'web' middleware
 * group — no session, cookies or CSRF exist this early — so validation
 * is done manually and errors are re-rendered directly instead of being
 * flashed to a session that has nowhere to live yet.
 */
class InstallController extends Controller
{
    public function __construct(protected Installer $installer) {}

    /**
     * Step 1: the requirements checklist.
     */
    public function requirements(): View
    {
        return view('install.requirements', [
            'checks' => $this->installer->requirements(),
            'canProceed' => $this->installer->blockingProblems() === [],
        ]);
    }

    /**
     * Step 2: the setup form (site URL + owner account).
     */
    public function form(Request $request): Response|RedirectResponse
    {
        if ($this->installer->blockingProblems() !== []) {
            return redirect()->route('install.requirements');
        }

        return $this->setupView([
            'url' => $request->getSchemeAndHttpHost(),
            // Pre-ticked when this very request came through Cloudflare.
            'behind_cloudflare' => Cloudflare::isEdge($request->server->get('REMOTE_ADDR')) ? '1' : '0',
        ], new MessageBag(), null);
    }

    /**
     * The "Choose your features" switches, as submitted or on their defaults.
     *
     * @since 0.23.0
     *
     * @param  array<string, mixed>  $input
     * @return list<array{feature: Feature, on: bool}>
     */
    private function featureChoices(array $input): array
    {
        $features = app(Features::class);
        $submitted = isset($input['features_submitted']);

        return array_map(fn (Feature $feature): array => [
            'feature' => $feature,
            'on' => $submitted ? ! empty($input['features'][$feature->value]) : $features->onByDefault($feature),
        ], $features->offeredByLabel());
    }

    /**
     * Step 3: perform the installation and show the closing checklist.
     */
    public function store(Request $request): View|RedirectResponse|Response
    {
        if ($this->installer->blockingProblems() !== []) {
            return redirect()->route('install.requirements');
        }

        $validator = Validator::make($request->all(), [
            'url' => ['required', 'string', 'url', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'timezone' => ['required', 'string', 'timezone'],
            'behind_cloudflare' => ['nullable', 'boolean'],
            'features_submitted' => ['nullable', 'boolean'],
            'features' => ['nullable', 'array'],
            'features.*' => ['boolean'],
        ]);

        $safeInput = $request->except(['password', 'password_confirmation']);

        if ($validator->fails()) {
            return $this->setupView($safeInput, $validator->errors(), null, 422);
        }

        $data = $validator->validated();

        // One installation at a time, and the "already installed?" question
        // asked again inside the lock: two requests that both got past the
        // middleware can't both create an owner.
        $lock = $this->installer->acquireLock();

        if ($lock === null) {
            return $this->setupView($safeInput, new MessageBag(), 'Another installation is running right now. Wait a moment, then reload.', 409);
        }

        try {
            if ($this->installer->isInstalled()) {
                return redirect()->route('login');
            }

            $this->installer->ensureEnvFile();

            // A non-local install is hardened to production values (debug
            // off, Secure session cookie over HTTPS) before anything that
            // can fail: .env.example ships with debug on, and an install
            // that stops part-way on a public host must not leave debug
            // pages behind. Localhost keeps the developer defaults.
            if (! $this->installer->isLocalUrl($data['url'])) {
                $this->installer->writeEnvValues($this->installer->productionEnvValues($data['url']));
            }

            $this->installer->ensureAppKey();
            $this->installer->ensureSqliteDatabase();

            if (! $this->installer->migrate()) {
                throw new RuntimeException('Database migrations failed — check storage/logs/laravel.log.');
            }

            $this->installer->createOwner($data['name'], $data['email'], $data['password']);

            // The site's address and time zone are written only once the
            // account exists. Neither the name nor the password is written
            // to .env: the owner's identity lives only in the database.
            $this->installer->writeEnvValues([
                'APP_URL' => $data['url'],
                'APP_TIMEZONE' => $data['timezone'],
            ]);

            // The form's tick box, pre-ticked when the installer was
            // reached through Cloudflare; without it, the same detection.
            $behindCloudflare = $request->has('behind_cloudflare')
                ? $request->boolean('behind_cloudflare')
                : Cloudflare::isEdge($request->server->get('REMOTE_ADDR'));

            if ($behindCloudflare) {
                settings()->set('network.behind_cloudflare', true);
            }

            if ($request->boolean('features_submitted')) {
                $features = app(Features::class);

                foreach ($this->featureChoices($request->all()) as ['feature' => $feature, 'on' => $on]) {
                    if ($on !== $features->onByDefault($feature)) {
                        $features->set($feature, $on);
                    }
                }
            }

            $this->installer->markInstalled();
        } catch (Throwable $e) {
            report($e);

            return $this->setupView($safeInput, new MessageBag(), $this->failureMessage($e), 500);
        } finally {
            $this->installer->releaseLock($lock);
        }

        return response()->view('install.complete', [
            'url' => $data['url'],
            'email' => $data['email'],
            'assetsBuilt' => file_exists(public_path('build/manifest.json')),
            'cronLine' => $this->installer->cronLine(),
        ])->withCookie(Cookie::create('docket_install_reset')
            ->withExpires(1)
            ->withPath('/install')
            ->withSecure($request->isSecure())
            ->withHttpOnly(true)
            ->withSameSite(Cookie::SAMESITE_STRICT));
    }

    /**
     * What an anonymous visitor is told when installation fails. Docket's
     * own messages are written for them; anything else (a database driver
     * or filesystem error) can carry server paths and SQL, so it goes only
     * to the log.
     */
    protected function failureMessage(Throwable $e): string
    {
        // Plain RuntimeExceptions are the installer's own; subclasses such
        // as PDOException or Symfony's process errors are not.
        if ($e::class === RuntimeException::class) {
            return $e->getMessage();
        }

        return 'Installation failed. The details are in storage/logs/laravel.log.';
    }

    /**
     * @param  array<string, mixed>  $input
     */
    protected function setupView(array $input, MessageBag $errors, ?string $installError, int $status = 200): Response
    {
        return response()->view('install.setup', [
            'input' => $input,
            'errors' => $errors,
            'installError' => $installError,
            'timezones' => timezone_identifiers_list(),
            'choices' => $this->featureChoices($input),
        ], $status);
    }
}
