<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when a unique slug cannot be generated within the retry limit
 * (UrlShortenerService::generateSlug). Extends RuntimeException so existing
 * broad catches still work, while letting callers catch this case specifically
 * and return a friendly error instead of an unhandled 500 (issue #45).
 */
class SlugGenerationException extends RuntimeException {}
