<?php

namespace App\Services;

use App\Exceptions\FetchFailedException;
use App\Exceptions\ResponseTooLargeException;
use App\Models\Item;
use App\Services\Fetching\SafeHttpClient;
use App\Support\MediaBudget;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Masterminds\HTML5;
use Throwable;

/**
 * Downloads an article's images to private storage and points their src
 * at the app's own image route, so a saved article keeps its pictures
 * after the original site changes or disappears.
 *
 * Images go through SafeHttpClient like any other fetch. Only raster
 * formats are kept (SVG can carry scripts and would be served from this
 * origin); anything that fails, is too big, or is past the article's
 * budget loses its src, so no saved article loads from elsewhere. The budget (ImageDownloads) is shared by the
 * inline images and the lead image of one article.
 */
class ImageLocaliser
{
    /**
     * Content types stored, and the extension each is saved under.
     */
    public const TYPES = [
        'image/jpeg' => 'jpg',
        'image/pjpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/avif' => 'avif',
    ];

    /**
     * Matches a stored image filename (and nothing else) for the route.
     */
    public const FILENAME_PATTERN = '[a-f0-9]{40}(?:[a-f0-9]{24})?\.(?:jpg|png|gif|webp|avif)';

    public function __construct(
        protected SafeHttpClient $http,
        protected ImageOptimizer $optimizer,
    ) {}

    /**
     * A download budget for one article: use it for the inline images and
     * then the lead image, so both share one set of limits and the lead
     * image reuses an inline copy.
     */
    public function forItem(Item $item): ImageDownloads
    {
        return new ImageDownloads($this, $item, app(Usage::class)->mediaBudget($item));
    }

    /**
     * Rewrite every <img> in already-sanitised article HTML, with a fresh
     * budget. Use forItem() when the lead image should share it.
     */
    public function localise(Item $item, string $html): string
    {
        return $this->forItem($item)->localise($html);
    }

    /** Where an article keeps the web address of an image it stored, for a restore. */
    public const ORIGINAL = 'data-docket-original';

    /**
     * Rewrite every <img> src that $download stores to the local copy.
     *
     * @param  callable(string): ?string  $download  URL in, stored filename (or null) out
     * @param  bool  $dropUnstored  Remove an image that has no stored copy, leaving no gap.
     */
    public function rewrite(Item $item, string $html, callable $download, bool $dropUnstored = false): string
    {
        return $this->eachImage($html, function (DOMElement $img) use ($item, $download, $dropUnstored): void {
            $src = $img->getAttribute('src');
            $local = preg_match('#^/items/\d+/images/'.self::FILENAME_PATTERN.'/view$#', $src) === 1;

            // Only Docket says where an image came from, never the page.
            if (! $local) {
                $img->removeAttribute(self::ORIGINAL);
            }

            if (preg_match('#^https?://#i', $src)) {
                $filename = $download($src);

                if ($filename !== null) {
                    $img->setAttribute('src', $this->url($item, $filename));

                    if (self::isWebAddress($src)) {
                        $img->setAttribute(self::ORIGINAL, $src);
                    }
                } else {
                    $img->removeAttribute('src');
                }
            } elseif (! $local) {
                $img->removeAttribute('src');
            }

            $this->size($item, $img);

            if ($dropUnstored && ! $img->hasAttribute('src')) {
                $img->parentNode?->removeChild($img);
            }
        });
    }

    /**
     * Give a restored article's images their pictures back, from the addresses
     * they kept. One that cannot be stored stays as it is.
     *
     * @since 0.23.0
     *
     * @param  callable(string): ?string  $download  URL in, stored filename (or null) out
     */
    public function restore(Item $item, string $html, callable $download): string
    {
        return $this->eachImage($html, function (DOMElement $img) use ($item, $download): void {
            $original = $img->getAttribute(self::ORIGINAL);

            if ($img->getAttribute('src') === '' && self::isWebAddress($original)) {
                $filename = $download($original);

                if ($filename !== null) {
                    $img->setAttribute('src', $this->url($item, $filename));
                    $this->size($item, $img);
                }
            }
        });
    }

    /**
     * Give an article saved earlier the image sizes it lacks, so the page
     * keeps its height while lazy images load.
     *
     * @since 0.31.0
     */
    public function fillSizes(Item $item): void
    {
        $original = (string) $item->content_html;
        $changed = false;

        preg_match_all('#<img\b(?:[^>"]|"[^"]*")*>#i', $original, $images);
        $unsized = array_filter($images[0], fn (string $image): bool => preg_match('#\swidth="\d+"#', $image) !== 1 || preg_match('#\sheight="\d+"#', $image) !== 1);

        if ($unsized === []) {
            return;
        }

        $html = $this->eachImage($original, function (DOMElement $img) use ($item, &$changed): void {
            if (! ctype_digit($img->getAttribute('width')) || ! ctype_digit($img->getAttribute('height'))) {
                $changed = $this->size($item, $img) || $changed;
            }
        });

        if (! $changed) {
            return;
        }

        // Only over the text just read: a refresh meanwhile wins. Not an edit, so updated_at stays.
        Item::query()->whereKey($item->getKey())->toBase()->where('content_html', $original)->update(['content_html' => $html]);
        $item->setAttribute('content_html', $html);
        $item->syncOriginalAttribute('content_html');
    }

    /**
     * Put a stored image's size on its tag. A width the page chose is kept and
     * the height follows the picture's shape.
     *
     * @return bool whether the tag changed
     */
    private function size(Item $item, DOMElement $img): bool
    {
        if (preg_match('#^/items/'.$item->getKey().'/images/('.self::FILENAME_PATTERN.')/view$#', $img->getAttribute('src'), $match) !== 1) {
            return false;
        }

        $given = $img->getAttribute('width');

        // A percentage or other unit still decides the display, so leave it.
        if ($given !== '' && ! ctype_digit($given)) {
            return false;
        }

        $dimensions = $this->dimensions($item->storageDirectory().'/'.$match[1]);

        if ($dimensions === null) {
            return false;
        }

        [$naturalWidth, $naturalHeight] = $dimensions;
        $width = (int) $given > 0 ? (int) $given : $naturalWidth;
        $height = (string) max(1, (int) round($width * $naturalHeight / $naturalWidth));
        $changed = $given !== (string) $width || $img->getAttribute('height') !== $height;

        $img->setAttribute('width', (string) $width);
        $img->setAttribute('height', $height);

        return $changed;
    }

    /**
     * @return array{0: int, 1: int}|null width and height as a browser shows them
     */
    private function dimensions(string $path): ?array
    {
        try {
            $body = Storage::disk(Item::disk())->get($path);
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        $size = $body === null ? false : @getimagesizefromstring($body);

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            return null;
        }

        // Browsers turn a JPEG as its EXIF orientation says; 5 to 8 swap the sides.
        if ($size[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $stream = fopen('php://temp', 'r+b');
            fwrite($stream, $body);
            rewind($stream);
            $exif = @exif_read_data($stream);
            fclose($stream);

            if (($exif['Orientation'] ?? 1) >= 5) {
                return [$size[1], $size[0]];
            }
        }

        return [$size[0], $size[1]];
    }

    /**
     * Whether it may be kept as an image's original address.
     *
     * @since 0.23.0
     */
    public static function isWebAddress(string $address): bool
    {
        return strlen($address) <= 2048 && preg_match('~^https?://[^\s"<>]+$~iD', $address) === 1;
    }

    /**
     * @param  callable(DOMElement): void  $change
     */
    private function eachImage(string $html, callable $change): string
    {
        if (! str_contains($html, '<img')) {
            return $html;
        }

        // Parsed as a whole document (wrapped in a marker element) rather
        // than a fragment, so getElementsByTagName() can see the images.
        $html5 = new HTML5(['disable_html_ns' => true]);
        $dom = $html5->loadHTML('<!DOCTYPE html><html><body><div id="docket-article">'.$html.'</div></body></html>');
        $matches = (new DOMXPath($dom))->query('//*[@id="docket-article"]');
        $root = $matches === false ? null : $matches->item(0);

        if (! $root instanceof DOMElement) {
            return (string) preg_replace('#<img\b[^>]*>#i', '', $html);
        }

        foreach (iterator_to_array($root->getElementsByTagName('img')) as $img) {
            $change($img);
        }

        return $html5->saveHTML($root->childNodes);
    }

    /**
     * Download one image into the item's directory.
     *
     * @param  ?MediaBudget  $budget  The job's room for media; one is made when null.
     * @return array{0: string|null, 1: int} the stored filename (null if
     *                                       not stored) and bytes downloaded
     */
    public function store(Item $item, string $url, int $maxBytes, int $timeout, ?MediaBudget $budget = null): array
    {
        $budget ??= app(Usage::class)->mediaBudget($item);

        try {
            $response = $this->http->get($url, $maxBytes, 'image/avif,image/webp,image/png,image/jpeg,image/gif;q=0.9,*/*;q=0.1', $timeout);
        } catch (FetchFailedException $e) {
            Log::debug('Image not stored', ['item' => $item->id, 'url' => $url, 'reason' => $e->getMessage()]);

            // An abandoned oversized download spent (up to) its cap.
            return [null, $e instanceof ResponseTooLargeException ? $e->limit : 0];
        }

        $bytes = strlen($response->body);

        // Trust the bytes, not the header: a server can label anything
        // image/png.
        $sniffed = (new \finfo(FILEINFO_MIME_TYPE))->buffer($response->body);
        $extension = self::TYPES[$sniffed] ?? null;

        if ($extension === null) {
            return [null, $bytes];
        }

        $storedBody = $this->optimizer->webp($response->body, $sniffed) ?? $response->body;

        if ($storedBody !== $response->body) {
            $extension = 'webp';
        }

        $filename = hash('sha256', $storedBody).'.'.$extension;
        $path = $item->storageDirectory().'/'.$filename;

        // An image already on disk takes no more room, so a refetch keeps it.
        $existed = $budget->limited() && Storage::disk(Item::disk())->exists($path);

        if (! $existed && ! $budget->fits(strlen($storedBody))) {
            return [null, $bytes];
        }

        // A failed write (full disk, permissions) must leave the working
        // remote src in place, not point the article at a missing file.
        try {
            $written = Storage::disk(Item::disk())->put($path, $storedBody);
        } catch (Throwable $e) {
            report($e);
            $written = false;
        }

        if ($written === false) {
            Log::warning('Could not store an article image; keeping its remote address.', ['item' => $item->id, 'path' => $path]);

            return [null, $bytes];
        }

        if (! $existed) {
            $budget->spend(strlen($storedBody));
        }

        return [$filename, $bytes];
    }

    /**
     * The app-relative URL an image is served from. Relative, so stored
     * articles survive a change of domain or scheme.
     */
    public function url(Item $item, string $filename): string
    {
        return route('items.image', ['item' => $item, 'filename' => $filename], false);
    }

    /**
     * MIME type for a stored filename, for serving it back.
     */
    public static function mimeFor(string $filename): string
    {
        $extension = pathinfo($filename, PATHINFO_EXTENSION);

        return match ($extension) {
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'avif' => 'image/avif',
            default => 'application/octet-stream',
        };
    }
}
