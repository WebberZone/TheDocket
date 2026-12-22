<?php

/**
 * Runs the PHP PDF parser on its own, so a hostile file can only take this
 * process down: php worker.php <autoload> <pdf> <output> <max pages> <max characters>
 *
 * @since 0.22.0
 */

use PrinsFrank\PdfParser\PdfParser;

if (PHP_SAPI !== 'cli' || ! isset($argv[5])) {
    exit(2);
}

[, $autoload, $pdf, $output, $maxPages, $maxChars] = $argv;

require $autoload;

$pages = (new PdfParser())->parseFile($pdf)->getPages();

if (count($pages) > (int) $maxPages) {
    file_put_contents($output, json_encode(['too_long' => true, 'pages' => [], 'truncated' => false]));

    exit(0);
}

$text = [];
$left = (int) $maxChars;

foreach ($pages as $page) {
    if ($left <= 0) {
        break;
    }

    $text[] = $one = mb_scrub($page->getText());
    $left -= mb_strlen($one);
}

file_put_contents($output, json_encode(['pages' => $text, 'truncated' => count($text) < count($pages)], JSON_THROW_ON_ERROR));
