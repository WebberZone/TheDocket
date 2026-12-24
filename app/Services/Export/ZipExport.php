<?php

namespace App\Services\Export;

use RuntimeException;

/**
 * A zip that BuildExport makes a slice at a time.
 *
 * @since 0.23.0
 */
interface ZipExport
{
    /**
     * Why the finished zip needs a warning, if it does.
     *
     * @since 0.23.0
     */
    public function warning(): ?string;

    /**
     * A rough size of the finished zip and its working copies.
     *
     * @since 0.23.0
     */
    public function estimate(): int;

    /**
     * The checkpoint a new zip starts from.
     *
     * @since 0.23.0
     *
     * @return array<string, mixed>
     */
    public function begin(): array;

    /**
     * Build into $folder from a checkpoint until done or the deadline passes.
     *
     * @since 0.23.0
     *
     * @param  array<string, mixed>  $at
     * @return array<string, mixed>|null null once the zip is finished
     *
     * @throws RuntimeException
     */
    public function build(string $folder, array $at, ?float $deadline = null): ?array;

    /**
     * Delete the working copies, once the finished zip has been recorded.
     *
     * @since 0.23.0
     */
    public function tidy(string $folder): void;
}
