<?php

namespace App\Services;

use RuntimeException;

final class PublicComparisonContentException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        // Never include a corpus payload or internal path in an HTTP/log message.
        parent::__construct('Published comparison content is unavailable.');
    }
}
