<?php

use App\Http\Controllers\AddonController;
use App\Http\Controllers\AiController;
use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\AssistantConnectionController;
use App\Http\Controllers\AssistantPromptController;
use App\Http\Controllers\BrokenLinkController;
use App\Http\Controllers\BulkItemController;
use App\Http\Controllers\CaptureController;
use App\Http\Controllers\ChatGptController;
use App\Http\Controllers\CommandController;
use App\Http\Controllers\ConnectionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeviceSessionController;
use App\Http\Controllers\DigestController;
use App\Http\Controllers\EmailCaptureController;
use App\Http\Controllers\EmptyMediaController;
use App\Http\Controllers\EpubController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\ExtensionConnectionController;
use App\Http\Controllers\FeatureController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\HighlightController;
use App\Http\Controllers\HighlightExportController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\ItemImageController;
use App\Http\Controllers\ItemImageManagementController;
use App\Http\Controllers\ItemStateController;
use App\Http\Controllers\LayoutController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\MediaDeletionController;
use App\Http\Controllers\MediaOptimizationController;
use App\Http\Controllers\OfflineController;
use App\Http\Controllers\PageCopyController;
use App\Http\Controllers\PdfController;
use App\Http\Controllers\PdfExportController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReadingListController;
use App\Http\Controllers\ReminderController;
use App\Http\Controllers\RuleController;
use App\Http\Controllers\SaveController;
use App\Http\Controllers\SavedViewController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SharingController;
use App\Http\Controllers\StatusController;
use App\Http\Controllers\StorageController;
use App\Http\Controllers\SyncController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\ToolsController;
use App\Http\Controllers\TrashController;
use App\Services\ImageLocaliser;
use Illuminate\Support\Facades\Route;

Route::get('connect/prompt.md', AssistantPromptController::class)->middleware('feature:assistants')->name('assistants.prompt');

Route::middleware('auth')->group(
    function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('media', MediaController::class)->name('media.index')->middleware('feature:media');
        Route::get('media/optimize/status', [MediaOptimizationController::class, 'status'])->name('media.optimize.status')->middleware('feature:media');
        Route::post('media/optimize', [MediaOptimizationController::class, 'store'])->name('media.optimize')->middleware('feature:media');
        Route::post('media/optimize/all', [MediaOptimizationController::class, 'store'])->name('media.optimize.all')->middleware('feature:media');
        Route::post('media/optimize/retry', [MediaOptimizationController::class, 'store'])->name('media.optimize.retry')->middleware('feature:media');
        Route::post('media/remove', MediaDeletionController::class)->name('media.destroy')->middleware('feature:media');
        Route::post('media/empty', EmptyMediaController::class)->name('media.empty')->middleware(['feature:media', 'throttle:6,1,empty-media']);
        Route::post('layout', LayoutController::class)->name('layout.update');
        Route::get('capture', CaptureController::class)->name('capture.index');
        Route::get('downloads/Share to Docket.shortcut', [CaptureController::class, 'download'])->name('capture.shortcut.download');
        Route::get('status', StatusController::class)->name('status')->middleware('permission:view-status');
        // The lists. The route default picks the view (the tag list has
        // its own action), and ?sort= / ?q= refine it.
        Route::get('unread', [ItemController::class, 'index'])->defaults('view', 'unread')->name('items.index');
        Route::get('archive', [ItemController::class, 'index'])->defaults('view', 'archive')->name('items.archive');
        Route::get('favorites', [ItemController::class, 'index'])->defaults('view', 'favourites')->name('items.favourites');
        Route::get('search', [ItemController::class, 'index'])->defaults('view', 'search')->name('items.search');
        Route::get('commands', CommandController::class)->name('commands');
        Route::get('tags/{tag}', [ItemController::class, 'tagged'])->whereNumber('tag')->name('items.tagged');

        Route::get('storage', [StorageController::class, 'index'])->name('storage.index');
        Route::delete('storage/page-copies', [StorageController::class, 'destroyPageCopies'])->middleware('throttle:5,1,page-copies')->name('storage.page-copies.destroy');
        Route::get('trash', [TrashController::class, 'index'])->name('trash.index');
        Route::post('trash/restore', [TrashController::class, 'restore'])->name('trash.restore');
        Route::delete('trash', [TrashController::class, 'empty'])
            ->middleware('throttle:5,1,trash-empty')
            ->name('trash.empty');
        Route::post('trash/delete', [TrashController::class, 'bulkDestroy'])
            ->middleware('throttle:10,1,trash-bulk')
            ->name('trash.bulk-destroy');
        Route::delete('trash/{item}', [TrashController::class, 'destroy'])
            ->whereNumber('item')
            ->middleware('throttle:60,1,trash-destroy')
            ->name('trash.destroy');

        Route::get('saved-views', [SavedViewController::class, 'index'])->name('saved-views.index')->middleware('feature:saved-views');
        Route::post('saved-views', [SavedViewController::class, 'store'])->name('saved-views.store')->middleware('feature:saved-views');
        Route::get('saved-views/{savedView}/edit', [SavedViewController::class, 'edit'])->whereNumber('savedView')->name('saved-views.edit')->middleware('feature:saved-views');
        Route::get('saved-views/{savedView}', [SavedViewController::class, 'show'])->whereNumber('savedView')->name('saved-views.show')->middleware('feature:saved-views');
        Route::patch('saved-views/{savedView}', [SavedViewController::class, 'update'])->whereNumber('savedView')->name('saved-views.update')->middleware('feature:saved-views');
        Route::delete('saved-views/{savedView}', [SavedViewController::class, 'destroy'])->whereNumber('savedView')->name('saved-views.destroy')->middleware('feature:saved-views');

        Route::post('items', [ItemController::class, 'store'])->name('items.store');
        Route::post('items/bulk', BulkItemController::class)->name('items.bulk');
        Route::scopeBindings()->controller(HighlightController::class)->group(function (): void {
            Route::post('items/{item}/highlights', 'store')->name('items.highlights.store');
            Route::patch('items/{item}/highlights/{highlight}', 'update')->name('items.highlights.update');
            Route::delete('items/{item}/highlights/{highlight}', 'destroy')->name('items.highlights.destroy');
        });
        Route::get('items/{item}/highlights.md', [HighlightExportController::class, 'item'])->name('items.highlights.export');
        Route::get('items/{item}/offline', [ItemController::class, 'offline'])->name('items.offline');
        Route::get('items/{item}/images', [ItemImageManagementController::class, 'show'])->name('items.images');
        Route::delete('items/{item}/images', [ItemImageManagementController::class, 'destroy'])->name('items.images.destroy');
        Route::delete('items/{item}/images/{filename}/remove', [ItemImageManagementController::class, 'destroy'])
            ->where('filename', ImageLocaliser::FILENAME_PATTERN)
            ->name('items.image.destroy');
        Route::get('items/{item}', [ItemController::class, 'show'])->name('items.show');
        Route::patch('items/{item}', [ItemController::class, 'update'])->name('items.update');
        Route::delete('items/{item}', [ItemController::class, 'destroy'])->name('items.destroy');
        Route::patch('items/{item}/note', [ItemController::class, 'updateNote'])->name('items.note.update')->middleware('feature:notes');

        Route::post('items/{item}/archive', [ItemStateController::class, 'archive'])->name('items.archive.store');
        Route::delete('items/{item}/archive', [ItemStateController::class, 'unarchive'])->name('items.archive.destroy');
        Route::post('items/{item}/favorite', [ItemStateController::class, 'favourite'])->name('items.favourite.store');
        Route::delete('items/{item}/favorite', [ItemStateController::class, 'unfavourite'])->name('items.favourite.destroy');
        Route::post('items/{item}/keep-link', [ItemStateController::class, 'keepLink'])->name('items.keep-link');
        Route::post('items/{item}/retry', [ItemStateController::class, 'retry'])->name('items.retry');
        Route::post('items/{item}/screenshot', [ItemStateController::class, 'screenshot'])
            ->middleware('throttle:3,1')
            ->name('items.screenshot')->middleware('feature:screenshots');
        Route::post('items/{item}/progress', [ItemStateController::class, 'progress'])->name('items.progress');

        Route::post('pdfs', [PdfController::class, 'store'])->middleware('throttle:10,1,pdf-upload')->name('pdfs.store')->middleware('feature:pdfs');
        Route::get('items/{item}/pdf', [PdfController::class, 'show'])->name('items.pdf')->middleware('feature:pdfs');

        Route::get('items/{item}/epub', [EpubController::class, 'item'])->middleware('throttle:10,1,epub')->name('items.epub')->middleware('feature:epub');
        Route::controller(EpubController::class)->middleware('throttle:10,1,kindle')->group(function (): void {
            Route::post('items/{item}/kindle', 'sendItem')->name('items.kindle')->middleware('feature:epub');
            Route::post('lists/{list}/kindle', 'sendList')->whereNumber('list')->name('lists.kindle')->middleware('feature:epub');
            Route::post('tags/{tag}/kindle', 'sendTag')->whereNumber('tag')->name('tags.kindle')->middleware('feature:epub');
        });

        Route::get('items/{item}/page', [PageCopyController::class, 'show'])->name('items.page')->middleware('feature:page-copies');
        Route::post('items/{item}/page', [PageCopyController::class, 'store'])->middleware('throttle:10,1,page-copy')->name('items.page.store')->middleware('feature:page-copies');
        Route::delete('items/{item}/page', [PageCopyController::class, 'destroy'])->name('items.page.destroy')->middleware('feature:page-copies');

        Route::get('items/{item}/images/{filename}/view', ItemImageController::class)
            ->whereNumber('item')
            ->where('filename', ImageLocaliser::FILENAME_PATTERN)
            ->name('items.image');

        Route::get('items/{item}/thumbnails/{filename}/view', [ItemImageController::class, 'thumbnail'])
            ->whereNumber('item')
            ->where('filename', ImageLocaliser::FILENAME_PATTERN.'\\.webp')
            ->name('items.thumbnail');

        // What the service worker keeps on the device for offline reading.
        Route::get('offline/articles', OfflineController::class)->name('offline.articles');

        // Bookmarklet and PWA share target. GET displays confirmation;
        // the following POST routes require an explicit, CSRF-protected save.
        Route::get('save', [SaveController::class, 'bookmarklet'])->name('save.bookmarklet');
        Route::post('save', [SaveController::class, 'bookmarkletStore'])->name('save.bookmarklet.store');
        Route::get('share', [SaveController::class, 'share'])->name('save.share');
        Route::post('share', [SaveController::class, 'shareStore'])->name('save.share.store');

        Route::get('tags', [TagController::class, 'index'])->name('tags.index');
        Route::get('tags/suggest', [TagController::class, 'suggest'])->name('tags.suggest');
        Route::post('tags', [TagController::class, 'store'])->name('tags.store');
        Route::post('tags/bulk-delete', [TagController::class, 'bulkDestroy'])->name('tags.bulk-destroy');
        Route::patch('tags/{tag}', [TagController::class, 'update'])->whereNumber('tag')->name('tags.update');
        Route::delete('tags/{tag}', [TagController::class, 'destroy'])->whereNumber('tag')->name('tags.destroy');

        Route::get('lists', [ReadingListController::class, 'index'])->name('lists.index');
        Route::post('lists', [ReadingListController::class, 'store'])->name('lists.store');
        Route::post('lists/bulk-delete', [ReadingListController::class, 'bulkDestroy'])->name('lists.bulk-destroy');
        Route::get('lists/{list}', [ReadingListController::class, 'show'])->whereNumber('list')->name('lists.show');
        Route::patch('lists/{list}', [ReadingListController::class, 'update'])->whereNumber('list')->name('lists.update');
        Route::delete('lists/{list}', [ReadingListController::class, 'destroy'])->whereNumber('list')->name('lists.destroy');

        Route::controller(EmailCaptureController::class)->prefix('email-capture')->name('email.')->middleware('feature:email')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('captures/{capture}', 'save')->name('save');
            Route::delete('captures/{capture}', 'dismiss')->name('dismiss');
            // Who may put mail in front of the owner: confirm the password.
            Route::middleware('password.confirm')->group(function (): void {
                Route::post('settings', 'configure')->name('configure');
                Route::post('token', 'token')->name('token');
                Route::post('senders', 'addSender')->name('senders.store');
                Route::delete('senders', 'removeSender')->name('senders.destroy');
            });
        });

        Route::get('import', [ImportController::class, 'index'])->name('import.index');
        Route::post('import', [ImportController::class, 'store'])->name('import.store')
            ->middleware('throttle:10,1,import-upload');
        Route::get('import/columns', [ImportController::class, 'columns'])->name('import.columns');
        Route::post('import/columns', [ImportController::class, 'storeColumns'])->name('import.columns.store');

        Route::get('feeds', [FeedController::class, 'index'])->name('feeds.index')->middleware('feature:feeds');
        Route::post('feeds', [FeedController::class, 'store'])->middleware('throttle:20,1,feeds')->name('feeds.store')->middleware('feature:feeds');
        Route::post('feeds/import', [FeedController::class, 'import'])->middleware('throttle:10,1,opml')->name('feeds.import')->middleware('feature:feeds');
        Route::delete('feeds/{feed}', [FeedController::class, 'destroy'])->name('feeds.destroy')->middleware('feature:feeds');

        Route::controller(AiController::class)->group(function (): void {
            Route::middleware('throttle:5,1,ai')->group(function (): void {
                Route::post('items/{item}/ai/summary', 'summarise')->name('items.ai.summary')->middleware('feature:ai');
                Route::post('items/{item}/ai/tags', 'suggest')->name('items.ai.tags')->middleware('feature:ai');
                Route::post('ai/test', 'test')->name('ai.test')->middleware('feature:ai');
            });
            Route::post('items/{item}/ai/apply', 'apply')->name('items.ai.apply')->middleware('feature:ai');
            Route::delete('items/{item}/ai', 'destroy')->name('items.ai.destroy')->middleware('feature:ai');
            Route::post('ai/models', 'refreshModels')->name('ai.models.refresh')->middleware('feature:ai');
        });
        Route::post('sync', [SyncController::class, 'now'])->middleware('throttle:3,1,sync')->name('sync.now')->middleware('feature:highlight-sync');
        Route::put('digest', [DigestController::class, 'update'])->name('digest.update')->middleware('feature:digest');
        Route::get('reminders', [ReminderController::class, 'index'])->name('reminders.index')->middleware('feature:reminders');
        Route::put('reminders/email', [ReminderController::class, 'email'])->name('reminders.email')->middleware('feature:reminders');
        Route::get('broken-links', [BrokenLinkController::class, 'index'])->name('broken-links.index')->middleware('feature:link-checks');
        Route::put('items/{item}/reminder', [ReminderController::class, 'store'])->name('items.remind')->middleware('feature:reminders');
        Route::delete('items/{item}/reminder', [ReminderController::class, 'destroy'])->name('items.unremind')->middleware('feature:reminders');
        Route::post('items/{item}/check-link', [BrokenLinkController::class, 'recheck'])->middleware('throttle:20,1,check-link')->name('items.check-link')->middleware('feature:link-checks');

        Route::post('rules', [RuleController::class, 'store'])->name('rules.store')->middleware('feature:rules');
        Route::post('rules/{rule}/apply', [RuleController::class, 'apply'])->middleware('throttle:10,1,rules')->name('rules.apply')->middleware('feature:rules');
        Route::delete('rules/{rule}', [RuleController::class, 'destroy'])->name('rules.destroy')->middleware('feature:rules');

        Route::put('settings/features', [FeatureController::class, 'update'])->name('settings.features.update');
        Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::get('settings/admin', [SettingsController::class, 'admin'])->name('settings.admin');
        Route::get('settings/{section}', [SettingsController::class, 'show'])->name('settings.show');
        Route::patch('settings', [SettingsController::class, 'update'])->name('settings.update');
        Route::post('settings/mail/test', [SettingsController::class, 'testMail'])->middleware('throttle:5,1')->name('settings.mail.test')->middleware('self-hosted')->middleware('permission:manage-server');
        Route::delete('settings/cloudflare-token', [SettingsController::class, 'clearCloudflareToken'])->name('settings.cloudflare-token.destroy')->middleware('self-hosted');
        Route::post('settings/cron-token', [SettingsController::class, 'regenerateCronToken'])->name('settings.cron-token')->middleware('self-hosted')->middleware('permission:manage-server');
        Route::delete('settings/tokens/{token}', [ApiTokenController::class, 'destroy'])->whereNumber('token')->name('tokens.destroy');
        Route::delete('settings/sessions', [DeviceSessionController::class, 'destroy'])->name('sessions.destroy');
        Route::delete('settings/sessions/all', [DeviceSessionController::class, 'destroyAll'])->name('sessions.destroy-all');

        // Maintenance tools: {tool} is a key into ToolsController::tools(),
        // never a raw command; unknown keys 404.
        Route::prefix('addons')->name('addons.')->middleware(['self-hosted', 'permission:install-updates'])->group(function (): void {
            Route::get('/', [AddonController::class, 'index'])->name('index');
            Route::middleware(['password.confirm', 'throttle:10,1'])->group(function (): void {
                Route::post('/', [AddonController::class, 'install'])->name('install');
                Route::post('{addon}/enabled', [AddonController::class, 'enabled'])->name('enabled');
                Route::post('{addon}/automatic', [AddonController::class, 'automatic'])->name('automatic');
                Route::post('{addon}/update', [AddonController::class, 'update'])->name('update');
                Route::delete('{addon}', [AddonController::class, 'delete'])->name('delete');
            });
        });

        Route::get('tools', [ToolsController::class, 'index'])->name('tools.index')->middleware('permission:run-tools');
        Route::post('tools/{tool}', [ToolsController::class, 'run'])->name('tools.run')->middleware('permission:run-tools');
        Route::post('tools/updates/check', [ToolsController::class, 'checkRelease'])
            ->middleware('throttle:10,1')
            ->name('tools.updates.check')->middleware('self-hosted')->middleware('permission:install-updates');
        Route::get('tools/updates/history', [ToolsController::class, 'releaseHistory'])
            ->middleware('throttle:30,1')
            ->name('tools.updates.history')->middleware('self-hosted')->middleware('permission:install-updates');
        Route::post('tools/updates/install', [ToolsController::class, 'installRelease'])
            ->middleware('throttle:10,1')
            ->name('tools.updates.install')->middleware('self-hosted')->middleware('permission:install-updates');
        Route::get('tools/updates/progress', [ToolsController::class, 'updateProgress'])->name('tools.updates.progress')->middleware('self-hosted')->middleware('permission:install-updates');
        Route::get('tools/updates/finished', [ToolsController::class, 'updateFinished'])->name('tools.updates.finished')->middleware('self-hosted')->middleware('permission:install-updates');

        // Changing the email needs the current password (ProfileUpdateRequest).
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

        // Password confirmed within auth.password_timeout (three hours),
        // only for actions that someone at an unlocked, signed-in browser
        // could use to take the library or keep access to the account:
        // exporting the library, issuing an API token, changing or removing
        // backups or mail (which carries password-reset emails), and
        // wiping data. Choices, and turning sharing off, ask for nothing.
        Route::delete('lists/{list}/share', [SharingController::class, 'destroy'])->whereNumber('list')->name('lists.unshare')->middleware('feature:sharing');
        Route::delete('lists/{list}/feed', [SharingController::class, 'destroyListFeed'])->whereNumber('list')->name('lists.unfeed')->middleware('feature:sharing');
        Route::delete('tags/{tag}/feed', [SharingController::class, 'destroyTagFeed'])->whereNumber('tag')->name('tags.unfeed')->middleware('feature:sharing');
        Route::put('ai', [AiController::class, 'update'])->name('ai.update')->middleware('feature:ai');

        Route::middleware('password.confirm')->group(function (): void {
            // Connecting an extension issues a token, like creating one by hand.
            Route::get('extensions/connect', [ExtensionConnectionController::class, 'show'])->name('extensions.connect');
            Route::post('extensions/connect', [ExtensionConnectionController::class, 'store'])->name('extensions.approve');
            Route::get('assistants/authorize', [AssistantConnectionController::class, 'show'])->name('assistants.connect')->middleware('feature:assistants');
            Route::post('assistants/authorize', [AssistantConnectionController::class, 'store'])->name('assistants.approve')->middleware('feature:assistants');
            Route::get('export/csv', [ExportController::class, 'csv'])->name('export.csv');
            Route::get('export/links', [ExportController::class, 'links'])->name('export.links');
            Route::post('export/full', [ExportController::class, 'start'])->middleware('throttle:10,1,export')->name('export.start');
            Route::get('export/full', [ExportController::class, 'download'])->name('export.download');
            Route::post('media/pdfs', [PdfExportController::class, 'store'])->middleware(['feature:media', 'feature:pdfs', 'throttle:10,1,export-pdfs'])->name('media.pdfs.start');
            Route::get('media/pdfs', [PdfExportController::class, 'show'])->middleware(['feature:media', 'feature:pdfs'])->name('media.pdfs.download');
            Route::get('lists/{list}/epub', [EpubController::class, 'readingList'])->whereNumber('list')->middleware('throttle:10,1,epub')->name('lists.epub')->middleware('feature:epub');
            Route::get('tags/{tag}/epub', [EpubController::class, 'tag'])->whereNumber('tag')->middleware('throttle:10,1,epub')->name('tags.epub')->middleware('feature:epub');
            Route::post('lists/{list}/share', [SharingController::class, 'store'])->whereNumber('list')->name('lists.share')->middleware('feature:sharing');
            Route::post('lists/{list}/feed', [SharingController::class, 'storeListFeed'])->whereNumber('list')->name('lists.feed')->middleware('feature:sharing');
            Route::post('tags/{tag}/feed', [SharingController::class, 'storeTagFeed'])->whereNumber('tag')->name('tags.feed')->middleware('feature:sharing');
            Route::post('connections/ai/chatgpt/start', [ChatGptController::class, 'start'])->name('ai.chatgpt.start')->middleware(['feature:ai', 'self-hosted']);
            Route::post('connections/ai/chatgpt/finish', [ChatGptController::class, 'finish'])->name('ai.chatgpt.finish')->middleware(['feature:ai', 'self-hosted']);
            Route::put('connections/ai/{connection}', [ConnectionController::class, 'update'])->name('ai.connect')->defaults('kind', 'ai')->middleware('feature:ai');
            Route::delete('connections/ai/{connection}', [ConnectionController::class, 'destroy'])->name('ai.disconnect')->defaults('kind', 'ai')->middleware('feature:ai');
            Route::put('connections/highlights/{connection}', [ConnectionController::class, 'update'])->name('highlights.connect')->defaults('kind', 'highlights')->middleware('feature:highlight-sync');
            Route::delete('connections/highlights/{connection}', [ConnectionController::class, 'destroy'])->name('highlights.disconnect')->defaults('kind', 'highlights')->middleware('feature:highlight-sync');
            // Where a connection card leads before the password is confirmed.
            Route::get('connections/{kind}/{connection}/unlock', [ConnectionController::class, 'unlock'])
                ->whereIn('kind', ['ai', 'highlights', 'mail'])
                ->name('connections.unlock');
            Route::get('settings/{section}/unlock', [SettingsController::class, 'unlock'])->name('settings.unlock');
            Route::put('kindle', [EpubController::class, 'configure'])->name('kindle.update')->middleware('feature:epub');
            Route::get('export/opml', [FeedController::class, 'export'])->name('feeds.export')->middleware('feature:feeds');
            Route::get('export/highlights', [HighlightExportController::class, 'all'])->name('export.highlights');

            Route::put('settings/backups', [SettingsController::class, 'updateBackups'])->name('settings.backups.update')->middleware('self-hosted')->middleware('permission:manage-server');
            Route::delete('settings/backups', [SettingsController::class, 'removeBackups'])->name('settings.backups.destroy')->middleware('self-hosted')->middleware('permission:manage-server');
            Route::put('connections/mail/{connection}', [ConnectionController::class, 'update'])->name('mail.connect')->defaults('kind', 'mail')->middleware('self-hosted')->middleware('permission:manage-server');
            Route::delete('connections/mail/{connection}', [ConnectionController::class, 'destroy'])->name('mail.disconnect')->defaults('kind', 'mail')->middleware('self-hosted')->middleware('permission:manage-server');
            Route::post('settings/tokens', [ApiTokenController::class, 'store'])->name('tokens.store');

            Route::post('tools/reset/{mode}', [ToolsController::class, 'reset'])
                ->whereIn('mode', ['content', 'installation'])
                ->middleware(['throttle:5,1', 'self-hosted:installation', 'permission:run-tools', 'permission:manage-server,installation'])
                ->name('tools.reset');
        });
    }
);

require __DIR__.'/auth.php';

// Where an extension reads its one-time code; it carries no account data.
Route::get('extensions/connected', [ExtensionConnectionController::class, 'connected'])->name('extensions.connected');
