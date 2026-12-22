<?php

namespace App\Services\Ai;

use RuntimeException;

/**
 * A summary or suggestion could not be made. The message is shown to the owner.
 *
 * @since 0.22.0
 */
class AiException extends RuntimeException {}
