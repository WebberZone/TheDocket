<?php

namespace App\Services;

use App\Models\Highlight;
use App\Models\Item;

/**
 * Highlights and notes as Markdown for notes apps. Everything taken from a
 * page or typed by the owner is escaped, so it reads as text: no formatting,
 * links or HTML of its own.
 *
 * @since 0.22.0
 */
class HighlightsMarkdown
{
    /**
     * Write one article's section.
     *
     * @since 0.22.0
     *
     * @param  resource  $handle
     */
    public function writeItem($handle, Item $item): void
    {
        $lines = [
            '# '.$this->escape($this->oneLine($item->displayTitle())),
            '',
            '- Saved: '.$item->added_at?->format('Y-m-d'),
            '',
        ];

        $url = $item->originalUrl();

        if ($url !== null) {
            array_splice($lines, 2, 0, ['- URL: <'.strtr($url, [' ' => '%20', '<' => '%3C', '>' => '%3E', "\r" => '', "\n" => '']).'>']);
        }

        foreach ($item->highlights as $highlight) {
            array_push($lines, ...$this->highlight($highlight));
        }

        fwrite($handle, implode("\n", $lines)."\n");
    }

    /**
     * Write every article that has highlights, leaving out the Trash.
     *
     * @since 0.22.0
     *
     * @param  resource  $handle
     */
    public function writeAll($handle): void
    {
        $items = Item::query()->withoutBodies()->has('highlights')->with('highlights')->lazyById(100, 'items.id', 'id');

        foreach ($items as $item) {
            $this->writeItem($handle, $item);
        }
    }

    /**
     * @return list<string>
     */
    private function highlight(Highlight $highlight): array
    {
        $lines = array_map(fn (string $line): string => rtrim('> '.$this->escape($line)), $this->lines($highlight->quote));
        $lines[] = '';

        if ($highlight->note !== null) {
            foreach ($this->lines($highlight->note) as $line) {
                $lines[] = $this->escape($line);
            }
            $lines[] = '';
        }

        return $lines;
    }

    /**
     * @return list<string> without leading space, which would make a code block
     */
    private function lines(string $text): array
    {
        return array_map('trim', preg_split('/\R/u', trim($text)) ?: []);
    }

    private function oneLine(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Characters that format anywhere are escaped everywhere; those that only
     * do at the start of a line, there.
     */
    private function escape(string $line): string
    {
        $line = (string) preg_replace('/[\\\\`*_\[\]<>#|~&$%=]/', '\\\\$0', $line);

        return (string) preg_replace('/^(?:([-+])|(\d{1,9})([.)]))/', '$2\\\\$1$3', $line);
    }
}
