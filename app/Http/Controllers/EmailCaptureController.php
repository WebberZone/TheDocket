<?php

namespace App\Http\Controllers;

use App\Enums\FetchStatus;
use App\Enums\ItemSource;
use App\Exceptions\InvalidUrlException;
use App\Exceptions\UsageLimitReached;
use App\Models\EmailCapture;
use App\Models\Item;
use App\Services\Email\EmailInbox;
use App\Services\HtmlSanitiser;
use App\Services\ItemSaver;
use App\Services\Usage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Reviewing captured email, and setting capture up.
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

        try {
            if ($article) {
                $this->saveArticle($capture);
            }

            foreach ($links as $link) {
                $saver->save($link['url'], $link['title'], [], ItemSource::Email);
            }
        } catch (UsageLimitReached|InvalidUrlException $e) {
            return back()->withErrors(['capture' => $e->getMessage()]);
        }

        $capture->close();

        return redirect()->route('email.index')->with('status', 'Saved to your Inbox.');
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
            'enabled' => ['sometimes', 'boolean'],
            'address' => ['required_if:enabled,1', 'nullable', 'email', 'max:254'],
            'authserv' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9.-]+$/'],
        ]);

        $this->inbox->configure($request->boolean('enabled'), (string) ($data['address'] ?? ''), (string) ($data['authserv'] ?? ''));

        return redirect()->route('email.index')->with('status', 'Email capture settings saved.');
    }

    /**
     * @since 0.22.0
     */
    public function token(): RedirectResponse
    {
        return redirect()->route('email.index')->with('email_token', $this->inbox->newToken());
    }

    /**
     * @since 0.22.0
     */
    public function addSender(Request $request): RedirectResponse
    {
        $data = $request->validate(['sender' => ['required', 'email', 'max:254']]);

        $this->inbox->addSender($data['sender']);

        return redirect()->route('email.index')->with('status', 'Address added. Verify it to start using it.');
    }

    /**
     * @since 0.22.0
     */
    public function removeSender(Request $request): RedirectResponse
    {
        $data = $request->validate(['sender' => ['required', 'string', 'max:254']]);

        $this->inbox->removeSender($data['sender']);

        return redirect()->route('email.index')->with('status', 'Address removed.');
    }

    /**
     * The message as an article of its own. Its address can never resolve,
     * so nothing is ever fetched for it.
     */
    private function saveArticle(EmailCapture $capture): void
    {
        $url = 'https://'.Item::EMAIL_HOST.'/'.$capture->message_hash;
        $existing = Item::withTrashed()->where('normalized_url', $url)->first();

        if ($existing !== null) {
            $existing->restore();

            return;
        }

        $usage = app(Usage::class);

        $usage->exclusively(function () use ($usage, $capture, $url): void {
            $usage->assertCanSave();

            $text = HtmlSanitiser::toText((string) $capture->html);
            $words = HtmlSanitiser::wordCount($text);

            Item::query()->create([
                'url' => $url,
                'normalized_url' => $url,
                'title' => $capture->subject !== '' ? $capture->subject : 'Email from '.$capture->sender,
                'site_name' => $capture->author ?? $capture->sender,
                'source' => ItemSource::Email,
                'content_html' => $capture->html,
                'content_text' => $text,
                'excerpt' => Str::limit(str_replace("\n", ' ', $text), 280),
                'word_count' => $words,
                'reading_time' => (int) max(1, ceil($words / max(1, (int) settings('words_per_minute')))),
                'fetch_status' => FetchStatus::Fetched,
                'fetched_at' => now(),
            ]);

            $usage->recordSave();
        });
    }
}
