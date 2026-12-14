<?php

declare(strict_types=1);

namespace App\Services\ForestVision;

final class ForestVisionSubmissionException extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $rejected)
    {
        parent::__construct($message);
    }
}
