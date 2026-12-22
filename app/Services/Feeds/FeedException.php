<?php

namespace App\Services\Feeds;

use RuntimeException;

/**
 * A feed or OPML file that cannot be used; the message is shown to the owner.
 *
 * @since 0.22.0
 */
class FeedException extends RuntimeException {}
