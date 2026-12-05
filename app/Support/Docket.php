<?php

namespace App\Support;

/**
 * The Docket codebase version — the single source of truth for releases.
 * Bump it together with the changelog heading when cutting a release; the
 * release workflow refuses to build a tag that does not match it. The
 * app footer shows it, so a running install is self-describing.
 */
final class Docket
{
    public const VERSION = '0.10.0';
}
