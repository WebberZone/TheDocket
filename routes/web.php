<?php

use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\BulkItemController;
use App\Http\Controllers\CaptureController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\ItemImageController;
use App\Http\Controllers\ItemStateController;
use App\Http\Controllers\OfflineController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReadingListController;
use App\Http\Controllers\SaveController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\StatusController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\ToolsController;
use App\Services\ImageLocaliser;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(
    function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('capture', CaptureController::class)->name('capture.index');
        Route::get('downloads/Share to Docket.shortcut', [CaptureController::class, 'download'])->name('capture.shortcut.download');
        Route::get('status', StatusController::class)->name('status');
        // The lists. The route default picks the view (the tag list has
        // its own action), and ?sort= / ?q= refine it.
        Route::get('unread', [ItemController::class, 'index'])->defaults('view', 'unread')->name('items.index');
        Route::get('archive', [ItemController::class, 'index'])->defaults('view', 'archive')->name('items.archive');
        Route::get('favourites', [ItemController::class, 'index'])->defaults('view', 'favourites')->name('items.favourites');
        Route::get('search', [ItemController::class, 'index'])->defaults('view', 'search')->name('items.search');
        Route::get('tags/{tag}', [ItemController::class, 'tagged'])->whereNumber('tag')->name('items.tagged');

        Route::post('items', [ItemController::class, 'store'])->name('items.store');
        Route::post('items/bulk', BulkItemController::class)->name('items.bulk');
        Route::get('items/{item}/offline', [ItemController::class, 'offline'])->name('items.offline');
        Route::get('items/{item}', [ItemController::class, 'show'])->name('items.show');
        Route::patch('items/{item}', [ItemController::class, 'update'])->name('items.update');
        Route::delete('items/{item}', [ItemController::class, 'destroy'])->name('items.destroy');

        Route::post('items/{item}/archive', [ItemStateController::class, 'archive'])->name('items.archive.store');
        Route::delete('items/{item}/archive', [ItemStateController::class, 'unarchive'])->name('items.archive.destroy');
        Route::post('items/{item}/favourite', [ItemStateController::class, 'favourite'])->name('items.favourite.store');
        Route::delete('items/{item}/favourite', [ItemStateController::class, 'unfavourite'])->name('items.favourite.destroy');
        Route::post('items/{item}/retry', [ItemStateController::class, 'retry'])->name('items.retry');
        Route::post('items/{item}/screenshot', [ItemStateController::class, 'screenshot'])
            ->middleware('throttle:3,1')
            ->name('items.screenshot');
        Route::post('items/{item}/progress', [ItemStateController::class, 'progress'])->name('items.progress');

        Route::get('items/{item}/images/{filename}/view', ItemImageController::class)
            ->where('filename', ImageLocaliser::FILENAME_PATTERN)
            ->name('items.image');

        // What the service worker keeps on the device for offline reading.
        Route::get('offline/articles', OfflineController::class)->name('offline.articles');

        // Bookmarklet and PWA share target. GET displays confirmation;
        // the following POST routes require an explicit, CSRF-protected save.
        Route::get('save', [SaveController::class, 'bookmarklet'])->name('save.bookmarklet');
        Route::post('save', [SaveController::class, 'bookmarkletStore'])->name('save.bookmarklet.store');
        Route::get('share', [SaveController::class, 'share'])->name('save.share');
        Route::post('share', [SaveController::class, 'shareStore'])->name('save.share.store');

        Route::get('tags', [TagController::class, 'index'])->name('tags.index');
        Route::patch('tags/{tag}', [TagController::class, 'update'])->whereNumber('tag')->name('tags.update');
        Route::delete('tags/{tag}', [TagController::class, 'destroy'])->whereNumber('tag')->name('tags.destroy');

        Route::get('lists', [ReadingListController::class, 'index'])->name('lists.index');
        Route::post('lists', [ReadingListController::class, 'store'])->name('lists.store');
        Route::get('lists/{list}', [ReadingListController::class, 'show'])->whereNumber('list')->name('lists.show');
        Route::delete('lists/{list}', [ReadingListController::class, 'destroy'])->whereNumber('list')->name('lists.destroy');

        Route::get('import', [ImportController::class, 'index'])->name('import.index');
        Route::post('import', [ImportController::class, 'store'])->name('import.store');

        Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::patch('settings', [SettingsController::class, 'update'])->name('settings.update');
        Route::delete('settings/backups', [SettingsController::class, 'removeBackups'])->name('settings.backups.destroy');
        Route::delete('settings/mail', [SettingsController::class, 'resetMail'])->name('settings.mail.destroy');
        Route::post('settings/mail/test', [SettingsController::class, 'testMail'])->middleware('throttle:5,1')->name('settings.mail.test');
        Route::delete('settings/cloudflare-token', [SettingsController::class, 'clearCloudflareToken'])->name('settings.cloudflare-token.destroy');
        Route::post('settings/cron-token', [SettingsController::class, 'regenerateCronToken'])->name('settings.cron-token');
        Route::delete('settings/tokens/{token}', [ApiTokenController::class, 'destroy'])->whereNumber('token')->name('tokens.destroy');

        // Maintenance tools: {tool} is a key into ToolsController::tools(),
        // never a raw command; unknown keys 404.
        Route::get('tools', [ToolsController::class, 'index'])->name('tools.index');
        Route::post('tools/{tool}', [ToolsController::class, 'run'])->name('tools.run');
        Route::post('tools/updates/check', [ToolsController::class, 'checkRelease'])
            ->middleware('throttle:10,1')
            ->name('tools.updates.check');

        // Changing the email needs the current password (ProfileUpdateRequest).
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

        // Password confirmed within auth.password_timeout (three hours),
        // only for actions that someone at an unlocked, signed-in browser
        // could use to take the library or keep access to the account:
        // exporting everything, issuing an API token, pointing backups or
        // mail (and so password-reset emails) somewhere else, installing
        // code on the server and wiping data.
        Route::middleware('password.confirm')->group(function (): void {
            Route::get('export/csv', [ExportController::class, 'csv'])->name('export.csv');
            Route::get('export/json', [ExportController::class, 'json'])->name('export.json');

            Route::put('settings/backups', [SettingsController::class, 'updateBackups'])->name('settings.backups.update');
            Route::put('settings/mail', [SettingsController::class, 'updateMail'])->name('settings.mail.update');
            Route::post('settings/tokens', [ApiTokenController::class, 'store'])->name('tokens.store');

            Route::post('tools/updates/install', [ToolsController::class, 'installRelease'])
                ->middleware('throttle:10,1')
                ->name('tools.updates.install');
            Route::post('tools/reset/{mode}', [ToolsController::class, 'reset'])
                ->whereIn('mode', ['content', 'installation'])
                ->middleware('throttle:5,1')
                ->name('tools.reset');
        });
    }
);

require __DIR__.'/auth.php';
