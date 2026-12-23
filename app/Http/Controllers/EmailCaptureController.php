<?php

namespace App\Http\Controllers;

use App\Enums\ItemSource;
use App\Exceptions\InvalidUrlException;
use App\Exceptions\UsageLimitReached;
use App\Models\EmailCapture;
use App\Models\Item;
use App\Services\Email\EmailArticle;
use App\Services\Email\EmailInbox;
use App\Services\ItemSaver;
use App\Services\Rules;
use App\Services\Usage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Reviewing captured email, and the setup actions of its Settings tab.
 *
 * @since 0.22.0
 */
class EmailCaptureController extends Controller
{
    public function __construct(private readonly EmailInbox $inbox)
    {
        abort_unless($inbox->available(), 404);
    }

    /**
     * @since 0.22.0
     */
    public function index(): View
    {
        return view('email.index', [
            'inbox' => $this->inbox,
            'ready' => $this->inbox->hasToken() && $this->inbox->address() !== ''
                && collect($this->inbox->senders())->contains(fn (array $sender): bool => (bool) $sender['verified']),
            'captures' => $this->inbox->enabled()
                ? EmailCapture::query()->where('status', EmailCapture::PENDING)->latest('id')->get()
                : collect(),
        ]);
    }

    /**
     * Save the ticked links, or the message itself as an article.
     *
     * @since 0.22.0
     */
    public function save(Request $request, EmailCapture $capture, ItemSaver $saver): RedirectResponse
    {
        abort_unless($capture->status === EmailCapture::PENDING, 404);

        $data = $request->validate([
            'links' => ['array'],
            'links.*' => ['integer', 'min:0'],
            'article' => ['sometimes', 'boolean'],
        ]);
        $links = array_values(array_intersect_key($capture->links ?? [], array_flip($data['links'] ?? [])));
        $article = $request->boolean('article') && $capture->html !== null;

        if ($links === [] && ! $article) {
            return back()->withErrors(['capture' => 'Choose what to save.']);
        }

        $status = 'Saved to your Inbox.';

        try {
            if ($article && ! $this->saveArticle($capture) && $links === []) {
                $status = 'That email was already saved. It is in your Inbox.';
            }

            foreach ($links as $link) {
                $saver->save($link['url'], $link['title'], [], ItemSource::Email);
            }
        } catch (UsageLimitReached|InvalidUrlException $e) {
            return back()->withErrors(['capture' => $e->getMessage()]);
        }

        $capture->close();

        return redirect()->route('email.index')->with('status', $status);
    }

    /**
     * @since 0.22.0
     */
    public function dismiss(EmailCapture $capture): RedirectResponse
    {
        $capture->close();

        return redirect()->route('email.index')->with('status', 'Dismissed.');
    }

    /**
     * @since 0.22.0
     */
    public function configure(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'address' => ['nullable', 'email', 'max:254'],
            'authserv' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9.-]+$/'],
        ]);

        $this->inbox->configure(null, (string) ($data['address'] ?? ''), (string) ($data['authserv'] ?? ''));

        return redirect()->route('settings.show', 'email-capture')->with('status', 'Email capture settings saved.');
    }

    /**
     * @since 0.22.0
     */
    public function token(): RedirectResponse
    {
        return redirect()->route('settings.show', 'email-capture')->with('email_token', $this->inbox->newToken());
    }

    /**
     * @since 0.22.0
     */
    public function addSender(Request $request): RedirectResponse
    {
        $data = $request->validate(['sender' => ['required', 'email', 'max:254']]);

        $this->inbox->addSender($data['sender']);

        return redirect()->route('settings.show', 'email-capture')->with('status', 'Address added. Verify it to start using it.');
    }

    /**
     * @since 0.22.0
     */
    public function removeSender(Request $request): RedirectResponse
    {
        $data = $request->validate(['sender' => ['required', 'string', 'max:254']]);

        $this->inbox->removeSender($data['sender']);

        return redirect()->route('settings.show', 'email-capture')->with('status', 'Address removed.');
    }

    /**
     * The message as an article of its own. Its address can never resolve,
     * so nothing is ever fetched for it. One saved before is brought back
     * to the Inbox instead.
     *
     * @return bool whether a new article was made
     */
    private function saveArticle(EmailCapture $capture): bool
    {
        $url = 'https://'.Item::EMAIL_HOST.'/'.$capture->message_hash;
        $usage = app(Usage::class);

        $created = $usage->exclusively(function () use ($usage, $capture, $url): bool {
            if (Item::withTrashed()->where('normalized_url', $url)->exists()) {
                return false;
            }

            $usage->assertCanSave();

            $fields = [
                'url' => $url,
                'normalized_url' => $url,
                'title' => $capture->subject !== '' ? $capture->subject : 'Email from '.$capture->sender,
                'site_name' => $capture->author ?? $capture->sender,
                ...app(EmailArticle::class)->fields((string) $capture->html),
            ];

            try {
                app(Rules::class)->apply(Item::query()->create($fields));
            } catch (UniqueConstraintViolationException) {
                // Submitted twice at once.
                return false;
            }

            $usage->recordSave();

            return true;
        });

        if (! $created) {
            $existing = Item::withTrashed()->where('normalized_url', $url)->firstOrFail();
            $existing->restore();
            $existing->unarchive();
        }

        return $created;
    }
}
