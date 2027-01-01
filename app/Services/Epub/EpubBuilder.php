<?php

namespace App\Services\Epub;

use App\Models\Item;
use App\Services\ImageLocaliser;
use App\Services\ImageOptimizer;
use App\Services\SvgSanitiser;
use App\Support\Branding;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * An EPUB 3 book of saved articles, one chapter each, with their stored images.
 *
 * @since 0.22.0
 */
class EpubBuilder
{
    private const IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif'];

    private int $imageBytes = 0;

    /**
     * @since 0.22.0
     */
    public static function supported(): bool
    {
        return class_exists(ZipArchive::class);
    }

    /**
     * @since 0.22.0
     *
     * @param  Collection<int, Item>  $items  each with an article
     * @return string the finished file's path, for the caller to delete
     *
     * @throws EpubException
     */
    public function build(string $title, Collection $items): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'epub');

        $zip = new ZipArchive();

        try {
            $this->write($zip, $path, $title, $items);
        } catch (Throwable $e) {
            // An archive left open writes its file again when it is destroyed.
            try {
                $zip->unchangeAll();
                @$zip->close();
            } catch (Throwable) {
                // It was never opened, or is already closed.
            }

            @unlink($path);

            throw new EpubException(__(':app could not make the book.'), 0, $e);
        }

        return $path;
    }

    /**
     * @param  Collection<int, Item>  $items
     */
    private function write(ZipArchive $zip, string $path, string $title, Collection $items): void
    {
        if (! self::supported() || $zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException(__(':app could not make the book.'));
        }

        $this->imageBytes = 0;
        // First in the file and uncompressed, as the format requires.
        $zip->addFromString('mimetype', 'application/epub+zip');
        $zip->setCompressionName('mimetype', ZipArchive::CM_STORE);
        $zip->addFromString('META-INF/container.xml', '<?xml version="1.0" encoding="UTF-8"?><container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="OEBPS/content.opf" media-type="application/oebps-package+xml"/></rootfiles></container>');

        $manifest = ['<item id="nav" href="nav.xhtml" media-type="application/xhtml+xml" properties="nav"/>', '<item id="ncx" href="toc.ncx" media-type="application/x-dtbncx+xml"/>'];
        $spine = [];
        $links = [];
        $points = [];

        foreach ($items->values() as $index => $item) {
            $number = $index + 1;
            $heading = $this->xml($item->displayTitle());
            $byline = $this->xml(implode(' · ', array_filter([$item->author, $item->site_name ?: $item->host()])));
            $body = $this->body($item, $zip, $manifest);

            $zip->addFromString("OEBPS/chapter-{$number}.xhtml", $this->page($heading, "<h1>{$heading}</h1>".($byline === '' ? '' : "<p><em>{$byline}</em></p>").$body));
            $properties = str_contains($body, '<svg') ? ' properties="svg"' : '';
            $manifest[] = "<item id=\"c{$number}\" href=\"chapter-{$number}.xhtml\" media-type=\"application/xhtml+xml\"{$properties}/>";
            $spine[] = "<itemref idref=\"c{$number}\"/>";
            $links[] = "<li><a href=\"chapter-{$number}.xhtml\">{$heading}</a></li>";
            $points[] = "<navPoint id=\"p{$number}\" playOrder=\"{$number}\"><navLabel><text>{$heading}</text></navLabel><content src=\"chapter-{$number}.xhtml\"/></navPoint>";
        }

        $book = $this->xml($title);
        $id = 'urn:sha256:'.hash('sha256', $title.'|'.$items->pluck('id')->implode(','));
        $zip->addFromString('OEBPS/nav.xhtml', $this->page($book, '<nav xmlns:epub="http://www.idpf.org/2007/ops" epub:type="toc"><h1>Contents</h1><ol>'.implode('', $links).'</ol></nav>'));
        $zip->addFromString('OEBPS/toc.ncx', "<?xml version=\"1.0\" encoding=\"UTF-8\"?><ncx xmlns=\"http://www.daisy.org/z3986/2005/ncx/\" version=\"2005-1\"><head><meta name=\"dtb:uid\" content=\"{$id}\"/></head><docTitle><text>{$book}</text></docTitle><navMap>".implode('', $points).'</navMap></ncx>');
        $zip->addFromString('OEBPS/content.opf', '<?xml version="1.0" encoding="UTF-8"?><package xmlns="http://www.idpf.org/2007/opf" version="3.0" unique-identifier="id"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/">'
            ."<dc:identifier id=\"id\">{$id}</dc:identifier><dc:title>{$book}</dc:title><dc:language>en</dc:language><dc:creator>{$this->xml(Branding::name())}</dc:creator>"
            .'<meta property="dcterms:modified">'.now()->utc()->format('Y-m-d\TH:i:s\Z').'</meta></metadata><manifest>'.implode('', $manifest).'</manifest><spine toc="ncx">'.implode('', $spine).'</spine></package>');

        if (! $zip->close()) {
            throw new RuntimeException(__(':app could not make the book: the server may be out of disk space.'));
        }
    }

    /**
     * The article as well-formed XHTML, its stored images packed beside it.
     *
     * @param  list<string>  $manifest
     */
    protected function body(Item $item, ZipArchive $zip, array &$manifest): string
    {
        // libxml's HTML parser would lowercase viewBox, which XHTML does not allow.
        [$content, $drawings] = (new SvgSanitiser())->extract($this->clean((string) $item->content_html));

        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><body>'.$content.'</body>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($document);

        foreach (iterator_to_array($xpath->query('//img') ?: []) as $image) {
            if (! $image instanceof DOMElement) {
                continue;
            }

            $name = $this->image($item, $image->getAttribute('src'), $zip, $manifest);

            if ($name === null) {
                $image->parentNode?->removeChild($image);

                continue;
            }

            $image->setAttribute('src', $name);
            $image->setAttribute('alt', $image->getAttribute('alt'));

            foreach (['height', 'srcset', 'sizes', 'loading', 'decoding', ImageLocaliser::ORIGINAL] as $attribute) {
                $image->removeAttribute($attribute);
            }
        }

        // A link into Docket would go nowhere from an e-reader.
        foreach ($xpath->query('//a[@href]') ?: [] as $link) {
            if ($link instanceof DOMElement && preg_match('~^(?:https?:|mailto:|#)~i', $link->getAttribute('href')) !== 1) {
                $link->removeAttribute('href');
            }
        }

        $body = $document->getElementsByTagName('body')->item(0);
        $html = '';

        foreach ($body === null ? [] : $body->childNodes as $node) {
            $html .= $document->saveXML($node);
        }

        return strtr($html, $drawings);
    }

    /**
     * Pack one stored image, turning WebP and the like into PNG.
     *
     * @param  list<string>  $manifest
     */
    private function image(Item $item, string $source, ZipArchive $zip, array &$manifest): ?string
    {
        if (preg_match('#^/items/'.$item->id.'/images/('.ImageLocaliser::FILENAME_PATTERN.')/view$#', $source, $match) !== 1) {
            return null;
        }

        $name = "images/{$item->id}-".pathinfo($match[1], PATHINFO_FILENAME);

        foreach (self::IMAGE_TYPES as $extension) {
            if ($zip->locateName("OEBPS/{$name}.{$extension}") !== false) {
                return "{$name}.{$extension}";
            }
        }

        $room = (int) config('docket.epub.max_kb') * 1024 - $this->imageBytes;

        if ($room <= 0) {
            return null;
        }

        $contents = Storage::disk(Item::disk())->get($item->storageDirectory().'/'.$match[1]);
        $info = $contents === null ? false : @getimagesizefromstring($contents);

        if ($contents === null || $info === false) {
            return null;
        }

        $type = $info['mime'];

        // A conversion to PNG is no smaller, so a source over the room left is not decoded.
        if (strlen($contents) > $room) {
            return null;
        }

        if (! isset(self::IMAGE_TYPES[$type])) {
            $contents = $info[0] > 0 && $info[1] > 0 && $info[0] <= intdiv(ImageOptimizer::MAX_PIXELS, $info[1]) ? $this->toPng($contents) : null;
            $type = 'image/png';
        }

        if ($contents === null || strlen($contents) > $room) {
            return null;
        }

        $this->imageBytes += strlen($contents);
        $name .= '.'.self::IMAGE_TYPES[$type];
        $zip->addFromString("OEBPS/{$name}", $contents);
        $manifest[] = '<item id="i'.count($manifest)."\" href=\"{$name}\" media-type=\"{$type}\"/>";

        return $name;
    }

    /**
     * @since 0.22.0
     */
    protected function toPng(string $contents): ?string
    {
        $picture = function_exists('imagecreatefromstring') ? @imagecreatefromstring($contents) : false;

        if ($picture === false) {
            return null;
        }

        imagesavealpha($picture, true);
        ob_start();
        imagepng($picture);

        return (string) ob_get_clean();
    }

    private function page(string $title, string $body): string
    {
        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?><!DOCTYPE html><html xmlns=\"http://www.w3.org/1999/xhtml\"><head><meta charset=\"utf-8\"/><title>{$title}</title></head><body>{$body}</body></html>";
    }

    // Characters XML cannot hold at all.
    private function clean(string $text): string
    {
        return (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($text, 'UTF-8'));
    }

    private function xml(string $text): string
    {
        return htmlspecialchars($this->clean($text), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
