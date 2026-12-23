<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\ReadingList;
use App\Models\Tag;
use App\Services\Epub\EpubBuilder;
use App\Services\Epub\EpubException;
use App\Services\Epub\Kindle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Articles, lists and tags as EPUB books, downloaded or sent to a Kindle.
 *
 * @since 0.22.0
 */
class EpubController extends Controller
{
    /** Articles in one book. */
    public const MAX_ITEMS = 100;

    public function __construct(private readonly EpubBuilder $builder, private readonly Kindle $kindle) {}

    /**
     * @since 0.22.0
     */
    public function item(Item $item): BinaryFileResponse|RedirectResponse
    {
        return $this->download($item->displayTitle(), $this->articles([$item->id]));
    }

    /**
     * @since 0.22.0
     */
    public function readingList(ReadingList $list): BinaryFileResponse|RedirectResponse
    {
        return $this->download($list->name, $this->articles($list->items()->pluck('items.id')->all()));
    }

    /**
     * @since 0.22.0
     */
    public function tag(Tag $tag): BinaryFileResponse|RedirectResponse
    {
        return $this->download($tag->name, $this->articles(Item::query()->tagged($tag)->pluck('items.id')->all()));
    }

    /**
     * @since 0.22.0
     */
    public function sendItem(Item $item): RedirectResponse
    {
        return $this->send($item->displayTitle(), $this->articles([$item->id]));
    }

    /**
     * @since 0.22.0
     */
    public function sendList(ReadingList $list): RedirectResponse
    {
        return $this->send($list->name, $this->articles($list->items()->pluck('items.id')->all()));
    }

    /**
     * @since 0.22.0
     */
    public function sendTag(Tag $tag): RedirectResponse
    {
        return $this->send($tag->name, $this->articles(Item::query()->tagged($tag)->pluck('items.id')->all()));
    }

    /**
     * @since 0.22.0
     */
    public function configure(Request $request): RedirectResponse
    {
        abort_unless($this->kindle->available(), 404);
        $data = $request->validate(
            ['kindle_email' => ['nullable', 'email', 'max:200', 'regex:'.Kindle::PATTERN]],
            ['kindle_email.regex' => 'Enter your Send to Kindle address, ending @kindle.com.'],
        );
        $this->kindle->save($data['kindle_email'] ?? null);

        return redirect()->route('settings.show', 'kindle')->with('status', 'Kindle address saved.');
    }

    /**
     * The newest saved, up to the most a book holds, that have an article.
     *
     * @param  array<int, mixed>  $ids
     * @return Collection<int, Item>
     */
    private function articles(array $ids): Collection
    {
        $items = Item::query()->whereIn('id', $ids)->whereNotNull('content_html')->where('content_html', '!=', '')
            ->orderByDesc('added_at')->orderByDesc('id')->limit(self::MAX_ITEMS)->get();

        abort_if($items->isEmpty() || ! EpubBuilder::supported(), 404, 'There is no article here to put in a book.');

        return $items->toBase();
    }

    /**
     * @param  Collection<int, Item>  $items
     */
    private function download(string $title, Collection $items): BinaryFileResponse|RedirectResponse
    {
        try {
            $path = $this->builder->build($title, $items);
        } catch (EpubException $e) {
            return $this->failed($e, 'The book could not be made.');
        }

        return response()->download($path, $this->filename($title), ['Content-Type' => 'application/epub+zip'])
            ->deleteFileAfterSend();
    }

    private function failed(EpubException $e, string $message): RedirectResponse
    {
        Log::warning('Could not make a book.', ['exception' => ($e->getPrevious() ?? $e)::class]);

        return back()->with('status', $message);
    }

    /**
     * @param  Collection<int, Item>  $items
     */
    private function send(string $title, Collection $items): RedirectResponse
    {
        abort_unless($this->kindle->available(), 404);
        $address = $this->kindle->address();

        if ($address === null) {
            return back()->with('status', 'Set your Kindle address under Settings, Kindle first.');
        }

        if (config('mail.default') === 'log') {
            return back()->with('status', 'Outgoing email is not set up, so nothing was sent.');
        }

        try {
            $path = $this->builder->build($title, $items);
        } catch (EpubException $e) {
            return $this->failed($e, 'The book could not be made, so nothing was sent.');
        }

        try {
            if (filesize($path) > (int) config('docket.epub.max_kb') * 1024) {
                return back()->with('status', 'That book is too large to email. Download it instead.');
            }

            Mail::raw(__('Sent from :app.'), function (Message $message) use ($address, $title, $path): void {
                $message->to($address)->subject(Str::limit($title, 150))
                    ->attach($path, ['as' => $this->filename($title), 'mime' => 'application/epub+zip']);
            });
        } catch (Throwable $e) {
            Log::warning('Could not send a book to Kindle.', ['exception' => $e::class]);

            return back()->with('status', 'The email could not be sent. Check the email settings.');
        } finally {
            @unlink($path);
        }

        return back()->with('status', 'Sent to your Kindle. Amazon only accepts it from an address on your approved list.');
    }

    private function filename(string $title): string
    {
        return (Str::slug(Str::limit($title, 80, '')) ?: 'docket').'.epub';
    }
}
