<?php

namespace App\Http\Controllers;

use App\Enums\SettingsSection;
use App\Services\DeviceSessions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Ending web sessions and disconnecting extensions from Settings.
 *
 * @since 0.22.0
 */
class DeviceSessionController extends Controller
{
    /**
     * End the chosen rows.
     *
     * @since 0.22.0
     */
    public function destroy(Request $request, DeviceSessions $devices): RedirectResponse
    {
        $data = $request->validate([
            'sessions' => ['nullable', 'array', 'max:200'],
            'sessions.*' => ['string', 'size:64'],
            'extensions' => ['nullable', 'array', 'max:200'],
            'extensions.*' => ['integer'],
        ]);
        $sessions = array_values($data['sessions'] ?? []);
        $extensions = array_values(array_map(intval(...), $data['extensions'] ?? []));
        $back = redirect()->route('settings.show', SettingsSection::Security);

        if ($sessions === [] && $extensions === []) {
            return $back->with('status', 'Nothing was selected.');
        }

        $user = $request->user();
        $result = $devices->end($user, $sessions, $extensions, $request->session()->getId());

        if ($sessions !== []) {
            $devices->forgetRememberedBrowsers($user);
        }

        if ($result['current']) {
            return $this->signOut($request);
        }

        $status = "Ended {$result['ended']}.";

        if ($result['missing'] > 0) {
            $status .= " {$result['missing']} could not be ended: already gone, or not yours.";
        }

        return $back->with('status', $status);
    }

    /**
     * Sign out everywhere, this browser included.
     *
     * @since 0.22.0
     */
    public function destroyAll(Request $request, DeviceSessions $devices): RedirectResponse
    {
        $devices->endAll($request->user());

        return $this->signOut($request);
    }

    private function signOut(Request $request): RedirectResponse
    {
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'You have been signed out.')->header('Clear-Site-Data', '"cache", "storage"');
    }
}
