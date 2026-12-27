<?php

namespace App\Http\Controllers;

use App\Services\Addons\AddonArchive;
use App\Services\Addons\AddonFiles;
use App\Services\Addons\AddonManager;
use App\Services\Addons\AddonUpdates;
use App\Services\Addons\Manifest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class AddonController extends Controller
{
    public function index(AddonFiles $files, AddonUpdates $updates): View
    {
        $addons = [];
        foreach ($files->installed() as $id => $path) {
            $state = $files->state($id);
            try {
                $manifest = Manifest::read($path, $id);
                $update = $updates->available($manifest);
            } catch (RuntimeException) {
                $manifest = $update = null;
                $state['error'] ??= 'The add-on manifest is missing or invalid.';
            }
            $addons[$id] = ['manifest' => $manifest, 'update' => $update, 'state' => $state];
        }

        return view('addons.index', ['addons' => $addons, 'paused' => $files->disabled()]);
    }

    public function install(Request $request, AddonManager $manager): RedirectResponse
    {
        $data = $request->validate([
            'archive' => ['required', 'file', 'extensions:zip', 'max:'.(AddonArchive::MAX_BYTES / 1024)],
            'trust' => ['accepted'],
        ]);
        /** @var UploadedFile $archive */
        $archive = $data['archive'];

        return $this->perform(fn () => $manager->install($archive->getPathname())
            ? 'Add-on installed and turned on.'
            : 'Add-on installed and left off. See its status below.');
    }

    public function enabled(Request $request, AddonManager $manager, string $addon): RedirectResponse
    {
        $request->validate(['enabled' => ['required', 'boolean']]);

        return $this->perform(function () use ($request, $manager, $addon): string {
            $manager->setEnabled($addon, $request->boolean('enabled'));

            return $request->boolean('enabled') ? 'Add-on turned on.' : 'Add-on turned off.';
        });
    }

    public function automatic(Request $request, AddonManager $manager, string $addon): RedirectResponse
    {
        $request->validate(['automatic' => ['required', 'boolean']]);

        return $this->perform(function () use ($request, $manager, $addon): string {
            $manager->setAutomatic($addon, $request->boolean('automatic'));

            return 'Automatic update preference saved.';
        });
    }

    public function update(Request $request, AddonManager $manager, string $addon): RedirectResponse
    {
        $data = $request->validate(['version' => ['required', 'string', 'max:100']]);

        return $this->perform(function () use ($manager, $addon, $data): string {
            $manager->update($addon, $data['version']);

            return 'Add-on updated.';
        });
    }

    public function delete(AddonManager $manager, string $addon): RedirectResponse
    {
        return $this->perform(function () use ($manager, $addon): string {
            $manager->delete($addon);

            return 'Add-on deleted.';
        });
    }

    /** @param callable(): string $action */
    private function perform(callable $action): RedirectResponse
    {
        try {
            return redirect()->route('addons.index')->with('addon_status', __($action()));
        } catch (RuntimeException $exception) {
            return redirect()->route('addons.index')->withErrors(__($exception->getMessage()));
        } catch (Throwable $exception) {
            Log::warning('Docket could not complete an add-on change.', ['exception' => $exception]);

            return redirect()->route('addons.index')->withErrors(__('Docket could not complete the add-on change. Check the application log for details.'));
        }
    }
}
